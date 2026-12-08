<?php

namespace App\Plugins\ExmentPM;

use Exceedone\Exment\Enums\SystemTableName;
use Exceedone\Exment\Model\CustomTable;
use Exceedone\Exment\Model\CustomValue;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * The data of a project's page (PmPortalController::buildPayload), kept for the person it was
 * built for while nothing it shows has changed - at most for a minute.
 *
 * Building it is most of what a project's page costs on the server (its issues, their shares,
 * the lists, the screens of the issues changed last). A person who goes from a project to an
 * issue and back, or opens the same project in a second tab, asked for all of it again each
 * time although nothing had changed.
 *
 * What says "nothing changed" (parts(); each has a name, so a copy that is not used can say why):
 *  - site, plugin, user, project, locale, zone, day: who and what (late and "today" are days);
 *  - stamp: the project's stamp (the count and the newest change of its issues, the number of
 *    their saves, the project's own row: its members, its switches) - the stamp the page
 *    already asks about to know whether to read again;
 *  - records: a number of THIS project, grown when one of its records is saved, deleted or
 *    restored (recordChanged()): a comment on one of its issues, its milestones, categories,
 *    states and wiki pages, a relation that touches one of its issues, an issue elsewhere put
 *    under one of its issues. A save in another project does not move it - on a site where
 *    people and programs write all day, a number for the whole site never stood still;
 *  - people: a number grown when a person or a team is saved;
 *  - masters: a number grown when a row that belongs to no one project is saved (a state, a
 *    kind or a priority shared by all projects);
 *  - mine, mine-here: numbers grown by what this person changes through the portal that is not
 *    a record (userChanged(), markChanged()): a read mark, a star, a watch, a reaction, a
 *    setting - in this project, or not of one project;
 *  - shares, roles, role-rights: the shares of the issues and the projects, who is in which
 *    role group and what a group may do (their count and newest row), read each time.
 * A copy also notes the other projects it shows issues of (children and related issues
 * elsewhere) with the number of saves of each: it is not used once one of them has moved.
 *
 * What none of these sees - a star, a read mark or a setting changed by somebody else, a
 * setting of the site, a row written past Exment's own saving - is seen when the kept copy
 * ends: seconds() (a minute; exment.pmportal.payload_cache_seconds, 0 keeps nothing). The
 * "refresh" button and the reading that follows a person's own change never use a kept copy.
 *
 * A copy is one person's, under a key that holds the person and the site: it is never given to
 * anybody else. It is kept as the text the page sends (JSON), compressed.
 */
class PortalPayloadCache
{
    const SECONDS = 60;

    /** A copy larger than this (compressed) is not kept. */
    const MAX_BYTES = 3000000;

    /** @var string why the last parts() / get() / put() kept or gave nothing (for Server-Timing) */
    public static $why = '';

    /** @var array<string, int|null> issue id => its project, looked up in this request */
    protected static $projectOf = [];

    public static function seconds(): int
    {
        return max(0, intval(config('exment.pmportal.payload_cache_seconds', static::SECONDS)));
    }

    // ---- what moves the numbers --------------------------------------------------------

    /**
     * A record was saved, deleted or restored (PluginEvent): the number of the project it
     * belongs to, of the people, or of the rows of no one project. A record of a table the
     * page of a project does not show moves nothing.
     */
    public static function recordChanged(CustomValue $model): void
    {
        try {
            $table = $model->custom_table;
            $name = $table ? strval($table->table_name) : '';
            if ($name === '') {
                return;
            }
            if ($name === SystemTableName::USER || $name === SystemTableName::ORGANIZATION) {
                static::bump(static::genKey('people'));

                return;
            }
            $def = PortalDefinition::config();
            $issues = strval(array_get($def, 'issue_table'));
            $projects = strval(array_get($def, 'project_table'));
            if ($name === SystemTableName::COMMENT) {
                // a comment on an issue: that issue's project
                if (strval($model->parent_type) === $issues) {
                    static::bumpProjects([static::projectOfIssue($model->parent_id)], true);
                }

                return;
            }
            // the project's own row and its issues are in the project's stamp
            if ($name === $projects) {
                return;
            }
            if ($name === $issues) {
                // an issue put under an issue of another project: that project shows it too
                $parent = array_get((array) $model->value, strval(array_get($def, 'issue.parent', 'parent_issue')));
                $elsewhere = is_numeric($parent) ? static::projectOfIssue($parent) : null;
                if ($elsewhere !== null && $elsewhere !== intval($model->parent_id)) {
                    static::bumpProjects([$elsewhere]);
                }

                return;
            }
            if (!in_array($name, static::portalTables($def), true)) {
                return;
            }
            if ($name === strval(array_get($def, 'related_table'))) {
                // a relation between two issues: the projects of both
                $rel = (array) array_get($def, 'related_row', []);
                $ends = [];
                foreach (['from', 'to'] as $end) {
                    $id = array_get((array) $model->value, strval(array_get($rel, $end)));
                    $ends[] = is_numeric($id) ? static::projectOfIssue($id) : null;
                }
                static::bumpProjects($ends, true);

                return;
            }
            // a row of a project (under it, or naming it in its column "project"); else of all
            $of = [];
            if (strval($model->parent_type) === $projects && is_numeric($model->parent_id)) {
                $of[] = intval($model->parent_id);
            }
            $named = array_get((array) $model->value, 'project');
            if (is_numeric($named)) {
                $of[] = intval($named);
            }
            static::bumpProjects($of, true);
        } catch (\Throwable $e) {
            // not noted: the kept copies end within their minute
        }
    }

    /**
     * The person changed something through the portal that is not a record: of one project
     * (a request under that project's address), or of none.
     *
     * @param mixed $projectId
     */
    public static function userChanged($projectId = null): void
    {
        try {
            $me = \Exment::getUserId();
            if (is_nullorempty($me)) {
                return;
            }
            static::bump(static::genKey('user:' . $me . (is_numeric($projectId) ? ':' . intval($projectId) : '')));
        } catch (\Throwable $e) {
            // not noted
        }
    }

    /**
     * The person put or took a mark (read, star, watch, reaction, review) on an issue, a
     * comment or a project: the number of that project for this person - not of every project.
     *
     * @param mixed $targetId
     */
    public static function markChanged(string $targetType, $targetId): void
    {
        try {
            $def = PortalDefinition::config();
            $project = null;
            if ($targetType === strval(array_get($def, 'issue_table'))) {
                $project = static::projectOfIssue($targetId);
            } elseif ($targetType === strval(array_get($def, 'project_table'))) {
                $project = is_numeric($targetId) ? intval($targetId) : null;
            } elseif ($targetType === 'comment' && is_numeric($targetId)) {
                $comments = CustomTable::getEloquent(SystemTableName::COMMENT);
                $row = $comments ? DB::table(getDBTableName($comments))->where('id', intval($targetId))->first(['parent_type', 'parent_id']) : null;
                if ($row && strval($row->parent_type) === strval(array_get($def, 'issue_table'))) {
                    $project = static::projectOfIssue($row->parent_id);
                }
            }
            static::userChanged($project);
        } catch (\Throwable $e) {
            static::userChanged();
        }
    }

    // ---- the copy ----------------------------------------------------------------------

    /**
     * What the kept copy of a project's data depends on, by name; null when nothing is kept
     * ($why: off, no-user, store-failed).
     *
     * @param \Exceedone\Exment\Model\CustomValue $project
     * @param string $projectStamp the project's stamp (projectStampValue)
     * @param array<int, string> $shareTypes the tables whose shares decide what the person sees
     * @return array<string, string>|null
     */
    public static function parts($project, string $projectStamp, array $shareTypes): ?array
    {
        static::$why = '';
        if (static::seconds() <= 0) {
            static::$why = 'off';

            return null;
        }
        try {
            $me = \Exment::getUserId();
        } catch (\Throwable $e) {
            $me = null;
        }
        if (is_nullorempty($me)) {
            static::$why = 'no-user';

            return null;
        }
        try {
            $pid = intval($project->id);
            // the numbers live in the store the copy lives in: no working store, no copy
            return [
                'site' => strval(DB::connection()->getDatabaseName()),
                'plugin' => static::version(),
                'user' => strval($me),
                'project' => strval($pid),
                'locale' => strval(app()->getLocale()),
                'zone' => PortalTime::differs() ? PortalTime::now()->format('P') : '',
                'day' => strval(PortalTime::today()),
                'stamp' => $projectStamp,
                'records' => strval(Cache::get(static::genKey('project:' . $pid), 0)),
                'people' => strval(Cache::get(static::genKey('people'), 0)),
                'masters' => strval(Cache::get(static::genKey('masters'), 0)),
                'mine' => strval(Cache::get(static::genKey('user:' . $me), 0)),
                'mine-here' => strval(Cache::get(static::genKey('user:' . $me . ':' . $pid), 0)),
                'shares' => static::rowsStamp('custom_value_authoritables', 'parent_type', $shareTypes),
                'roles' => static::rowsStamp('role_group_user_organizations'),
                'role-rights' => static::rowsStamp('role_group_permissions'),
            ];
        } catch (\Throwable $e) {
            static::$why = 'store-failed';

            return null;
        }
    }

    /**
     * The word that names the data (its ETag).
     *
     * @param array<string, string> $parts
     */
    public static function word(array $parts): string
    {
        return md5(json_encode($parts));
    }

    /**
     * The kept text of the project's data for this person, when nothing it depends on has
     * moved; else null, with why in $why: no-copy (none kept, or its minute is over),
     * key-changed:<the names of the parts that moved>, store-failed.
     *
     * @param \Exceedone\Exment\Model\CustomValue $project
     * @param array<string, string> $parts
     */
    public static function get($project, array $parts): ?string
    {
        try {
            $kept = Cache::get(static::key($project));
            if (!is_array($kept) || !is_array($kept['parts'] ?? null) || !is_string($kept['z'] ?? null)) {
                static::$why = 'no-copy';

                return null;
            }
            $moved = [];
            foreach ($parts as $name => $value) {
                if (strval($kept['parts'][$name] ?? '') !== $value) {
                    $moved[] = $name;
                }
            }
            // the other projects this copy shows issues of
            foreach ((array) ($kept['others'] ?? []) as $other => $saves) {
                if (PortalIssueGen::get(intval($other)) !== intval($saves)) {
                    $moved[] = 'other-project';
                    break;
                }
            }
            if (!empty($moved)) {
                static::$why = 'key-changed:' . implode(',', $moved);

                return null;
            }
            $json = !empty($kept['gz']) ? @gzinflate($kept['z']) : $kept['z'];
            if (!is_string($json) || $json === '') {
                static::$why = 'store-failed';

                return null;
            }
            static::$why = 'hit';

            return $json;
        } catch (\Throwable $e) {
            static::$why = 'store-failed';

            return null;
        }
    }

    /**
     * @param \Exceedone\Exment\Model\CustomValue $project
     * @param array<string, string> $parts
     * @param array<int, int> $others the other projects the data shows issues of
     */
    public static function put($project, array $parts, string $json, array $others = []): bool
    {
        try {
            $gz = function_exists('gzdeflate');
            $body = $gz ? gzdeflate($json, 1) : $json;
            if (!is_string($body) || strlen($body) > static::MAX_BYTES) {
                static::$why = 'too-large';

                return false;
            }
            $saves = [];
            foreach (array_slice(array_values(array_unique(array_map('intval', $others))), 0, 200) as $other) {
                if ($other > 0 && $other !== intval($project->id)) {
                    $saves[$other] = PortalIssueGen::get($other);
                }
            }
            $stored = Cache::put(static::key($project), ['parts' => $parts, 'others' => $saves, 'gz' => $gz, 'z' => $body], static::seconds());
            if ($stored === false) {
                static::$why = 'store-failed';

                return false;
            }

            return true;
        } catch (\Throwable $e) {
            static::$why = 'store-failed';

            return false;
        }
    }

    /**
     * The kept text as the arrays the view reads ($payload['project']['features'] ...). An empty
     * map stays an object, so that what the view hands on again is the text it would have been.
     *
     * @return array<string, mixed>|null
     */
    public static function decode(string $json): ?array
    {
        $data = json_decode($json);
        if (!is_object($data)) {
            return null;
        }
        $out = static::arrays($data);

        return is_array($out) ? $out : null;
    }

    /**
     * @param mixed $value
     * @return mixed
     */
    protected static function arrays($value)
    {
        if (is_object($value)) {
            $vars = get_object_vars($value);
            if ($vars === []) {
                return $value;
            }
            foreach ($vars as $k => $v) {
                $vars[$k] = static::arrays($v);
            }

            return $vars;
        }
        if (is_array($value)) {
            foreach ($value as $k => $v) {
                $value[$k] = static::arrays($v);
            }
        }

        return $value;
    }

    // ---- inside ------------------------------------------------------------------------

    /**
     * The tables whose rows a project's page shows, beside the issues, the projects and the
     * comments: the ones the portal's definition names (states, kinds, priorities, milestones,
     * categories, wiki, relations ...).
     *
     * @param array<string, mixed> $def
     * @return array<int, string>
     */
    protected static function portalTables(array $def): array
    {
        $names = [];
        foreach ($def as $key => $value) {
            if (is_string($value) && $value !== '' && substr(strval($key), -6) === '_table') {
                $names[] = $value;
            }
        }
        try {
            foreach ((array) PortalDefinition::tableRoles() as $name) {
                if (is_string($name) && $name !== '') {
                    $names[] = $name;
                }
            }
        } catch (\Throwable $e) {
            // the names of the definition are enough
        }

        return array_values(array_unique($names));
    }

    /**
     * @param array<int, int|null> $projectIds
     * @param bool $elseAll none of them is a project: a row of no one project (every project shows it)
     */
    protected static function bumpProjects(array $projectIds, bool $elseAll = false): void
    {
        $ids = array_values(array_unique(array_filter(array_map(function ($id) {
            return is_numeric($id) ? intval($id) : 0;
        }, $projectIds))));
        foreach ($ids as $id) {
            static::bump(static::genKey('project:' . $id));
        }
        if (empty($ids) && $elseAll) {
            static::bump(static::genKey('masters'));
        }
    }

    /**
     * @param mixed $issueId
     */
    protected static function projectOfIssue($issueId): ?int
    {
        if (!is_numeric($issueId)) {
            return null;
        }
        $key = strval(intval($issueId));
        if (!array_key_exists($key, static::$projectOf)) {
            $table = CustomTable::getEloquent(array_get(PortalDefinition::config(), 'issue_table'));
            $parent = $table ? DB::table(getDBTableName($table))->where('id', intval($issueId))->value('parent_id') : null;
            static::$projectOf[$key] = is_numeric($parent) ? intval($parent) : null;
        }

        return static::$projectOf[$key];
    }

    /** The count and the newest row of a table (of some kinds of rows), or '' when it cannot be read. */
    protected static function rowsStamp(string $table, ?string $column = null, array $values = []): string
    {
        try {
            $query = DB::table($table);
            if ($column !== null) {
                $query->whereIn($column, $values);
            }
            $row = $query->selectRaw('count(*) as pm_n, max(id) as pm_id, max(updated_at) as pm_at')->first();

            return intval($row->pm_n ?? 0) . '/' . intval($row->pm_id ?? 0) . '/' . strval($row->pm_at ?? '');
        } catch (\Throwable $e) {
            return '';
        }
    }

    /**
     * The plugin as it is installed: what its config.json says. Not where its files are or
     * when they were written - a site that keeps its plugins elsewhere and copies them in gives
     * them another place or time on each copy, and nothing kept under those was ever found again.
     */
    public static function version(): string
    {
        static $version = null;
        if ($version === null) {
            $file = __DIR__ . '/config.json';
            $version = is_file($file) ? strval(@md5_file($file)) : '';
        }

        return $version;
    }

    protected static function key($project): string
    {
        return 'pmportal_payload:' . md5(DB::connection()->getDatabaseName() . '|' . \Exment::getUserId() . '|' . $project->id);
    }

    protected static function genKey(string $name): string
    {
        return 'pmportal_payload_gen:' . DB::connection()->getDatabaseName() . ':' . $name;
    }

    protected static function bump(string $key): void
    {
        try {
            if (Cache::increment($key) === false) {
                Cache::forever($key, 1);
            }
        } catch (\Throwable $e) {
            // no working store: nothing is kept either (parts)
        }
    }
}
