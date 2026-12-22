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
 *  - marks: a number of THIS project, grown when anybody puts or takes a mark on something of
 *    it (markChanged()): a star, a watch, a reaction, a review - everybody's page of the project
 *    shows the counts. A reading only when the page shows who has read (readChanged());
 *  - changes: a number of THIS project, grown by every request that is not a reading under
 *    the project's address or through the portal's API for one of its records
 *    (projectChanged()): a setting of the project, a file - what no save of a record tells of;
 *  - mine, mine-here: numbers of this person: a reading of an issue (only their own "unread"
 *    can change, readChanged()), a write through the portal that names no project;
 *  - shares, roles, role-rights: the shares of the issues and the projects, who is in which
 *    role group and what a group may do (their count and newest row), read each time;
 *  - site-settings: the settings of the site a project's page depends on (SITE_SETTINGS: the
 *    feature switches, who may see what) - their values, not the newest row of the table: a
 *    site writes other rows there on its own (the log of its maintenance, notices sent);
 *  - plugins: which plugins there are, in which version, switched on or off, and this
 *    plugin's own settings - not when a row was written: another plugin that keeps its own
 *    notes in its row (when it last ran) wrote there every few minutes;
 *  - columns: the columns of the issues' and the projects' tables (count and newest row);
 *  - attributes: the custom attributes of this project and the shared ones (project_id 0) in
 *    pm_portal_attributes (count, deleted marks, newest row, newest change), read each time: a row added or
 *    deleted there by SQL, past the settings' save, is seen at once (an UPDATE by SQL only when
 *    it also sets updated_at);
 *  - plugin: the plugin as it is installed - its config.json and the content of its code (the
 *    PHP files and the words). An update that keeps the version in config.json (it is raised
 *    only at a release) is a new plugin all the same: a copy built by the code before is not
 *    used by the code after.
 * A copy also notes the other projects it shows issues of (children and related issues
 * elsewhere) with the number of saves of each: it is not used once one of them has moved.
 *
 * What none of these sees is seen when the kept copy ends: seconds() after it was built (ten
 * minutes; exment.pmportal.payload_cache_seconds, 0 keeps nothing) - a copy is not kept longer
 * for being used. That is: a row written past Exment's own saving (SQL, a tool that does not
 * save through the models), the time shown beside somebody's reading when they read an issue
 * again, a person's picture or their own notice settings, a view of a table. The "refresh"
 * button and the reading that follows a person's own change never use a kept copy.
 *
 * The copies and the numbers are in Laravel's cache store (CACHE_STORE / CACHE_DRIVER): on a
 * site whose cache is Redis, memcached or the database, deleting storage/framework/cache/data
 * does not reach them. After writing rows by SQL, `php artisan cache:clear` (as the user PHP
 * runs as) ends every copy, whatever the store; a save of the portal's settings ends the copies
 * of every project (portalChanged).
 *
 * A copy is one person's, under a key that holds the person and the site: it is never given to
 * anybody else. It is kept as the text the page sends (JSON), compressed.
 */
class PortalPayloadCache
{
    const SECONDS = 600;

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
     * Something of a project was changed through the portal that no save of a record tells of
     * (a setting of the project, a file, whatever a request that is not a reading did under
     * the project's address): everybody's kept data of that project is not used again.
     *
     * @param mixed $projectId
     */
    public static function projectChanged($projectId): void
    {
        if (is_numeric($projectId)) {
            static::bump(static::genKey('project-changes:' . intval($projectId)));
        }
    }

    /** A setting of the portal as a whole was changed: every project's kept data. */
    public static function portalChanged(): void
    {
        static::bump(static::genKey('masters'));
    }

    /**
     * Only this person's own view can have changed: of one project, or of none in particular.
     *
     * @param mixed $projectId
     */
    public static function userChanged($projectId = null): void
    {
        try {
            static::userChangedFor(\Exment::getUserId(), $projectId);
        } catch (\Throwable $e) {
            // not noted
        }
    }

    /**
     * Only the view of this person (not the one signed in, necessarily) can have changed.
     *
     * @param mixed $userId
     * @param mixed $projectId
     */
    protected static function userChangedFor($userId, $projectId = null): void
    {
        if (is_nullorempty($userId)) {
            return;
        }
        static::bump(static::genKey('user:' . strval($userId) . (is_numeric($projectId) ? ':' . intval($projectId) : '')));
    }

    /**
     * The person wrote through the portal's API (lightapi/data/<table>[/<id>] ...): the number
     * of the project of what was written - an issue (by its id, or the project it is made
     * under), a project, a comment (by its issue), a row made under a project or naming one.
     * Saving an issue of one project used to move the person's number of no one project, and
     * with it the kept data of every other project they had open. Only a write that names no
     * project moves that number.
     *
     * @param string $rest the address after the plugin's own (lightapi/...)
     * @param array<string, mixed> $input what the request carries
     */
    public static function apiChanged(string $rest, array $input): void
    {
        try {
            $def = PortalDefinition::config();
            $issues = strval(array_get($def, 'issue_table'));
            $projects = strval(array_get($def, 'project_table'));
            $project = null;
            $num = function ($key) use ($input) {
                $v = $input[$key] ?? null;

                return is_numeric($v) ? intval($v) : null;
            };
            if (preg_match('~^lightapi/data/([^/?]+)(?:/(\d+))?~', $rest, $m)) {
                $table = $m[1];
                $id = isset($m[2]) ? intval($m[2]) : null;
                if ($table === $issues) {
                    $project = $id !== null ? static::projectOfIssue($id) : ($num('parent_id') ?? $num('project'));
                } elseif ($table === $projects) {
                    $project = $id;
                } elseif ($table === SystemTableName::COMMENT) {
                    if ($id !== null) {
                        $project = static::projectOfComment($id);
                    } elseif (strval($input['parent_type'] ?? $issues) === $issues && $num('parent_id') !== null) {
                        $project = static::projectOfIssue($num('parent_id'));
                    }
                } elseif (strval($input['parent_type'] ?? $projects) === $projects && $num('parent_id') !== null) {
                    // a row made under a project (a milestone, a wiki page ...)
                    $project = $num('parent_id');
                }
            }
            $project = $project ?? $num('project');
            if ($project !== null) {
                static::projectChanged($project);
            } else {
                static::userChanged();
            }
        } catch (\Throwable $e) {
            static::userChanged();
        }
    }

    /**
     * A mark (read, star, watch, reaction, review) was put on or taken from an issue, a comment
     * or a project: the number of that project - not of every project. For everybody, whose
     * pages show the counts and who has read; $everyone false when only the person's own view
     * can have changed (an issue already read, read again).
     *
     * @param mixed $targetId
     */
    public static function markChanged(string $targetType, $targetId, bool $everyone = true): void
    {
        try {
            $project = static::projectOfTarget($targetType, $targetId);
            if ($project !== null && $everyone) {
                static::bump(static::genKey('project-marks:' . $project));
            } else {
                static::userChanged($project);
            }
        } catch (\Throwable $e) {
            static::userChanged();
        }
    }

    /**
     * The person read a target (an issue opened, "mark all read"), or marked it unread again.
     *
     * Their own page of that project changes (its "unread" marks); nobody else's does: the list of
     * another person carries their own unread marks only (unreadIssues), never who has read. Who
     * has read is shown on an issue's screen, and an issue's screen comes with the project's page
     * only when exment.pmportal.embed_details is set (readersKept): then a change of who has read
     * ($whoChanged: a first reading, a mark taken back) is everybody's, as before. Every first
     * reading in a busy project used to end everybody's kept copy of it, so nearly every opening
     * of the project built it again.
     *
     * @param mixed $targetId
     * @param mixed $userId the reader
     */
    public static function readChanged(string $targetType, $targetId, $userId, bool $whoChanged = true): void
    {
        if ($whoChanged && static::readersKept()) {
            static::markChanged($targetType, $targetId, true);

            return;
        }
        try {
            static::userChangedFor($userId, static::projectOfTarget($targetType, $targetId));
        } catch (\Throwable $e) {
            try {
                static::userChangedFor($userId);
            } catch (\Throwable $e2) {
                // not noted
            }
        }
    }

    /**
     * Whether the kept data of a project's page shows who has read an issue: only the screens of
     * issues that come with the page do (exment.pmportal.embed_details, none by default).
     */
    public static function readersKept(): bool
    {
        return intval(config('exment.pmportal.embed_details', 0)) > 0;
    }

    /**
     * The project a marked target belongs to: an issue, a project, a comment on an issue; null else.
     *
     * @param mixed $targetId
     */
    protected static function projectOfTarget(string $targetType, $targetId): ?int
    {
        $def = PortalDefinition::config();
        if ($targetType === strval(array_get($def, 'issue_table'))) {
            return static::projectOfIssue($targetId);
        }
        if ($targetType === strval(array_get($def, 'project_table'))) {
            return is_numeric($targetId) ? intval($targetId) : null;
        }
        if ($targetType === 'comment') {
            return static::projectOfComment($targetId);
        }

        return null;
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
            // the numbers live in the store the copy lives in: no working store, no copy. Read
            // together (one round trip of the store, not seven)
            $gen = static::numbers([
                'records' => 'project:' . $pid,
                'marks' => 'project-marks:' . $pid,
                'changes' => 'project-changes:' . $pid,
                'people' => 'people',
                'masters' => 'masters',
                'mine' => 'user:' . $me,
                'mine-here' => 'user:' . $me . ':' . $pid,
            ]);

            return [
                'site' => strval(DB::connection()->getDatabaseName()),
                'plugin' => static::version(),
                'user' => strval($me),
                'project' => strval($pid),
                'locale' => strval(app()->getLocale()),
                'zone' => PortalTime::differs() ? PortalTime::now()->format('P') : '',
                'day' => strval(PortalTime::today()),
                'stamp' => $projectStamp,
                'records' => $gen['records'],
                'marks' => $gen['marks'],
                'changes' => $gen['changes'],
                'people' => $gen['people'],
                'masters' => $gen['masters'],
                'mine' => $gen['mine'],
                'mine-here' => $gen['mine-here'],
                'shares' => static::rowsStamp('custom_value_authoritables', 'parent_type', $shareTypes),
                // numbers that only grow beside the counts (a row deleted for good takes them back):
                // who may see what, the tables' columns
                'rights-gen' => strval(PortalIssueGen::named(PortalIssueGen::RIGHTS)),
                'schema-gen' => strval(PortalIssueGen::named(PortalIssueGen::SCHEMA)),
                'roles' => static::rowsStamp('role_group_user_organizations'),
                'role-rights' => static::rowsStamp('role_group_permissions'),
                'site-settings' => static::siteSettingsStamp(),
                'plugins' => static::pluginsStamp(),
                'columns' => static::rowsStamp('custom_columns', 'custom_table_id', static::tableIds($shareTypes)),
                'attributes' => static::attributesStamp($pid),
                // how many comments an issue's screen carries (CP-1): the screens the data may carry
                'comments-page' => strval(max(0, intval(config('exment.pmportal.comments_page', 50)))),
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
            // the other projects this copy shows issues of (their numbers read together)
            $others = (array) ($kept['others'] ?? []);
            $now = $others === [] ? [] : PortalIssueGen::many(array_keys($others));
            foreach ($others as $other => $saves) {
                if (intval($now[intval($other)] ?? 0) !== intval($saves)) {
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
            $ids = [];
            foreach (array_slice(array_values(array_unique(array_map('intval', $others))), 0, 200) as $other) {
                if ($other > 0 && $other !== intval($project->id)) {
                    $ids[] = $other;
                }
            }
            // their numbers read together (one round trip), as get() reads them
            $saves = $ids === [] ? [] : PortalIssueGen::many($ids);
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
     * The project of the issue a comment is on.
     *
     * @param mixed $commentId
     */
    protected static function projectOfComment($commentId): ?int
    {
        if (!is_numeric($commentId)) {
            return null;
        }
        $comments = CustomTable::getEloquent(SystemTableName::COMMENT);
        $row = $comments ? DB::table(getDBTableName($comments))->where('id', intval($commentId))->first(['parent_type', 'parent_id']) : null;
        if ($row && strval($row->parent_type) === strval(array_get(PortalDefinition::config(), 'issue_table'))) {
            return static::projectOfIssue($row->parent_id);
        }

        return null;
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

    /** The settings of the site a project's page depends on: the feature switches, who may see what. */
    const SITE_SETTINGS = [
        'features', 'system_admin_users', 'permission_available', 'organization_available', 'custom_value_save_autoshare',
        'filter_multi_user', 'org_joined_type_role_group', 'org_joined_type_custom_value', 'comment_markdown_start',
    ];

    /** The values of SITE_SETTINGS as one word, or '' when they cannot be read. */
    protected static function siteSettingsStamp(): string
    {
        try {
            $rows = DB::table('systems')->whereIn('system_name', static::SITE_SETTINGS)->orderBy('system_name')->get(['system_name', 'system_value']);
            $text = '';
            foreach ($rows as $row) {
                $text .= strval($row->system_name) . '=' . strval($row->system_value) . chr(10);
            }

            return md5($text);
        } catch (\Throwable $e) {
            return '';
        }
    }

    /**
     * The plugins of the site as a project's page depends on them: each one's id, version and
     * whether it is switched on, and this plugin's own settings. '' when they cannot be read.
     */
    protected static function pluginsStamp(): string
    {
        try {
            $text = '';
            foreach (DB::table('plugins')->orderBy('id')->get(['id', 'version', 'active_flg']) as $row) {
                $text .= intval($row->id) . ':' . strval($row->version) . ':' . intval($row->active_flg) . chr(10);
            }
            $own = PortalDefinition::plugin();
            if (isset($own)) {
                $row = DB::table('plugins')->where('id', $own->id)->first(['options', 'custom_options']);
                $text .= 'own:' . strval($row->options ?? '') . '|' . strval($row->custom_options ?? '');
            }

            return md5($text);
        } catch (\Throwable $e) {
            return '';
        }
    }

    /**
     * The custom attributes the project's issues show (its own and the shared ones), as rows of
     * pm_portal_attributes: count, newest row, newest change. '' without the table.
     */
    protected static function attributesStamp(int $projectId): string
    {
        try {
            if (!class_exists(PortalAttributes::class) || !PortalAttributes::exists()) {
                return '';
            }
            // a row's deleted mark counts too: the settings set it with updated_at, SQL perhaps without
            $row = DB::table(PortalAttributes::TABLE)->whereIn('project_id', [PortalAttributes::SHARED, $projectId])
                ->selectRaw('count(*) as pm_n, count(deleted_at) as pm_d, max(id) as pm_id, max(updated_at) as pm_at')->first();

            return intval($row->pm_n ?? 0) . '/' . intval($row->pm_d ?? 0) . '/' . intval($row->pm_id ?? 0) . '/' . strval($row->pm_at ?? '');
        } catch (\Throwable $e) {
            return '';
        }
    }

    /**
     * @param array<int, string> $tableNames
     * @return array<int, int>
     */
    protected static function tableIds(array $tableNames): array
    {
        $ids = [];
        foreach ($tableNames as $name) {
            $table = CustomTable::getEloquent($name);
            if ($table) {
                $ids[] = intval($table->id);
            }
        }

        return $ids;
    }

    /**
     * Who may see what, as one word: the shares of the issues and the projects, who is in which role
     * group, what a group may do (their count, newest row and newest change), and the number of the
     * saves of people and teams. For a list kept for a reader that was read through their rights
     * (PortalDashboardTrait): a share, a role or a team that changes ends it.
     *
     * @param array<int, string> $shareTypes the tables whose shares decide what the reader sees
     */
    public static function rightsStamp(array $shareTypes): string
    {
        try {
            $people = strval(Cache::get(static::genKey('people'), 0));
        } catch (\Throwable $e) {
            $people = '';
        }

        // the counts and newest rows (what is written past the models: SQL) and a number that only grows
        // (a share or a member deleted for good took the count and the newest row back)
        return md5(PortalIssueGen::named(PortalIssueGen::RIGHTS) . '|' . static::rowsStamp('custom_value_authoritables', 'parent_type', $shareTypes) . '|'
            . static::rowsStamp('role_group_user_organizations') . '|' . static::rowsStamp('role_group_permissions') . '|' . $people);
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
     * The plugin as it is installed: what its config.json says and the content of its code (the
     * PHP files that build the data, and its words). Not where its files are or when they were
     * written - a site that keeps its plugins elsewhere and copies them in gives them another
     * place or time on each copy, and nothing kept under those was ever found again. The code
     * counts because the version in config.json stays the same between releases: a copy built
     * by the code before an update was used after it (until its ten minutes ended).
     */
    public static function version(): string
    {
        static $version = null;
        if ($version === null) {
            $file = __DIR__ . '/config.json';
            $version = is_file($file) ? strval(@md5_file($file)) : '';
            try {
                if (class_exists(AssetVersion::class)) {
                    $code = array_merge(glob(__DIR__ . '/*.php') ?: [], glob(__DIR__ . '/resources/lang/*/*.php') ?: []);
                    $version .= ':' . AssetVersion::ofFiles($code);
                }
            } catch (\Throwable $e) {
                // config.json alone
            }
        }

        return $version;
    }

    protected static function key($project): string
    {
        return 'pmportal_payload:' . md5(DB::connection()->getDatabaseName() . '|' . \Exment::getUserId() . '|' . $project->id);
    }

    /**
     * The numbers by the names of the parts: '0' for a number never raised. One read of the store.
     *
     * @param array<string, string> $names part => the name of its number (genKey)
     * @return array<string, string>
     */
    protected static function numbers(array $names): array
    {
        $keys = [];
        foreach ($names as $part => $name) {
            $keys[$part] = static::genKey($name);
        }
        // a number not in the store starts from the time, never again from 0 (PortalIssueGen::seed)
        $found = PortalIssueGen::values(array_values(array_unique($keys)));
        $out = [];
        foreach ($keys as $part => $key) {
            $out[$part] = strval($found[$key] ?? 0);
        }

        return $out;
    }

    protected static function genKey(string $name): string
    {
        return 'pmportal_payload_gen:' . DB::connection()->getDatabaseName() . ':' . $name;
    }

    protected static function bump(string $key): void
    {
        try {
            PortalIssueGen::bumpKey($key);
        } catch (\Throwable $e) {
            // no working store: nothing is kept either (parts)
        }
    }
}
