<?php

namespace App\Plugins\ExmentPM;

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
 * What says "nothing changed" (validator()):
 *  - who and what: the site's database, this plugin and its version, the person, the project,
 *    the language, the time zone and the day (late and "today" are days);
 *  - the project's stamp (the count and the newest change of its issues, the number of their
 *    saves, the project's own row: its members, its switches) - the stamp the page already
 *    asks about to know whether to read again;
 *  - the number of saves of the issues of all projects (children and related issues elsewhere);
 *  - a number that grows with every save, delete or restore of any record of the site
 *    (anyChanged(): comments, wiki pages, milestones, categories, states, people, teams);
 *  - a number that grows with everything this person changes through the portal that is not a
 *    record (userChanged(): a read mark, a star, a watch, a reaction, a setting of the project);
 *  - the shares of the issues and the projects, and who is in which role group (their count and
 *    newest row), read from the database each time.
 *
 * What none of these sees - a star, a read mark or a setting changed by somebody else, a
 * setting of the site, a record written past Exment's own saving - is seen when the kept copy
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

    public static function seconds(): int
    {
        return max(0, intval(config('exment.pmportal.payload_cache_seconds', static::SECONDS)));
    }

    /** A record of the site was saved, deleted or restored (PluginEvent). */
    public static function anyChanged(): void
    {
        static::bump(static::genKey('any'));
    }

    /** The person changed something through the portal that is not a record (a mark, a setting). */
    public static function userChanged($userId = null): void
    {
        try {
            $userId = $userId ?? \Exment::getUserId();
        } catch (\Throwable $e) {
            $userId = null;
        }
        if (!is_nullorempty($userId)) {
            static::bump(static::genKey('user:' . $userId));
        }
    }

    /**
     * What the kept copy of a project's data depends on, as one word; null when nothing is kept
     * (switched off, no person, no working cache).
     *
     * @param \Exceedone\Exment\Model\CustomValue $project
     * @param string $projectStamp the project's stamp (projectStampValue)
     * @param array<int, string> $shareTypes the tables whose shares decide what the person sees
     */
    public static function validator($project, string $projectStamp, array $shareTypes): ?string
    {
        if (static::seconds() <= 0) {
            return null;
        }
        try {
            $me = \Exment::getUserId();
            if (is_nullorempty($me)) {
                return null;
            }
            // the numbers live in the cache the copy lives in: no working cache, no copy
            $any = Cache::get(static::genKey('any'), 0);
            $mine = Cache::get(static::genKey('user:' . $me), 0);
            $parts = [
                DB::connection()->getDatabaseName(),
                __DIR__,
                static::version(),
                strval($me),
                strval($project->id),
                strval(app()->getLocale()),
                PortalTime::today(),
                PortalTime::differs() ? PortalTime::now()->format('P') : '',
                $projectStamp,
                strval(PortalIssueGen::get(null)),
                strval($any),
                strval($mine),
                static::rowsStamp('custom_value_authoritables', 'parent_type', $shareTypes),
                static::rowsStamp('role_group_user_organizations'),
                static::rowsStamp('role_group_permissions'),
            ];

            return md5(implode('|', $parts));
        } catch (\Throwable $e) {
            return null;
        }
    }

    /** The kept text of the project's data for this person, when it is the one the word names. */
    public static function get($project, string $validator): ?string
    {
        try {
            $kept = Cache::get(static::key($project));
            if (!is_array($kept) || ($kept['v'] ?? null) !== $validator || !is_string($kept['z'] ?? null)) {
                return null;
            }
            $json = !empty($kept['gz']) ? @gzinflate($kept['z']) : $kept['z'];

            return is_string($json) && $json !== '' ? $json : null;
        } catch (\Throwable $e) {
            return null;
        }
    }

    public static function put($project, string $validator, string $json): void
    {
        try {
            $gz = function_exists('gzdeflate');
            $body = $gz ? gzdeflate($json, 1) : $json;
            if (!is_string($body) || strlen($body) > static::MAX_BYTES) {
                return;
            }
            Cache::put(static::key($project), ['v' => $validator, 'gz' => $gz, 'z' => $body], static::seconds());
        } catch (\Throwable $e) {
            // not kept: built again next time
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

    /** The plugin as it is installed: its version and when its files were written. */
    protected static function version(): string
    {
        static $version = null;
        if ($version === null) {
            $version = '';
            foreach (['config.json', 'PmPortalController.php', 'resources/js/script.js'] as $file) {
                $version .= '/' . intval(@filemtime(__DIR__ . '/' . $file));
            }
        }

        return $version;
    }

    protected static function key($project): string
    {
        return 'pmportal_payload:' . md5(DB::connection()->getDatabaseName() . '|' . __DIR__ . '|' . \Exment::getUserId() . '|' . $project->id);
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
            // no working cache: nothing is kept either (validator)
        }
    }
}
