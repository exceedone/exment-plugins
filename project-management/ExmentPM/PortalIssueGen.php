<?php

namespace App\Plugins\ExmentPM;

use Exceedone\Exment\Model\CustomValue;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * Numbers that only grow, for the keys of what is kept: one per project (each time one of its issues is
 * saved, deleted, restored or deleted for good) and one of all the issues; and the named ones (named()):
 * the comments on issues, every record of the portal's tables, who may see what, the tables' columns.
 *
 * issueStamp() (the count and the newest updated_at of the issues) keys the caches of what is costly
 * (the rows of a project, the burndown, the counts). A time alone misses an edit when an issue keeps
 * a time in the future (an import or a sync that keeps the times of the other side) or when two
 * edits fall in the same second (Surface, exment-plugins #358). A count or a newest id alone can go
 * back: a row deleted for good takes the newest id (and its history) with it, and a key made of them
 * is then one that was made before - its kept list, of before, was used again (a comment deleted for
 * good shown again on the home, 207 on rc.12). These numbers never go back.
 *
 * Raised from PluginEvent::registerGuards(), which listens to every save, delete (to the trash or for
 * good) and restore of a model: the portal, Exment's screens, the API, an import, a sync, a command.
 * What is written past the models (SQL) is seen as before, by the counts and times kept beside them.
 *
 * A number that is not in the store (never raised, its time over, the cache emptied or the key put out
 * by the store) starts again from the time in microseconds (seed()), never from 0: it is then larger
 * than anything it was before, so a key never comes back to one made earlier while what was kept under
 * it may still be there.
 *
 * Read once a request: a project's page asks for the number of its own project and of every other
 * project it shows issues of (children, related issues). They are read together (one round trip:
 * Cache::many) and kept for the rest of the web request (a command or a worker reads them each time).
 */
class PortalIssueGen
{
    /**
     * How long a number put by a reading is kept. A number raised keeps this end (the stores keep the
     * time of a key they count up); when it ends it starts again from the time (seed()), larger.
     */
    const SEED_SECONDS = 2592000;

    /** The named numbers (named()). */
    const COMMENTS = 'comments';
    const PORTAL = 'portal';
    const RIGHTS = 'rights';
    const SCHEMA = 'schema';

    /** @var array<string, int> key => the number read (or raised) in this request */
    protected static $memo = [];

    /** @var \WeakReference<object>|null the request the numbers were read in */
    protected static $memoRequest = null;

    /**
     * The number of a project (or of all the issues: null).
     */
    public static function get(?int $projectId = null): int
    {
        $key = static::key($projectId);

        return static::read([$key])[$key] ?? 0;
    }

    /**
     * The numbers of several projects, by id: one read of the store for those not read yet.
     *
     * @param array<int, int|string> $projectIds
     * @return array<int, int>
     */
    public static function many(array $projectIds): array
    {
        $keys = [];
        foreach ($projectIds as $id) {
            $keys[intval($id)] = static::key(intval($id));
        }
        $read = static::read(array_values($keys));
        $out = [];
        foreach ($keys as $id => $key) {
            $out[$id] = $read[$key] ?? 0;
        }

        return $out;
    }

    /**
     * An issue was saved, deleted or restored: its project (and the one it left, when moved) and all.
     */
    public static function changed(CustomValue $model): void
    {
        try {
            $def = PortalDefinition::config();
            $table = $model->custom_table;
            // a comment on an issue: added, edited, put in the trash, restored or deleted for good
            // (SystemTableName::COMMENT)
            if ($table && $table->table_name === 'comment' && strval($model->parent_type) === strval(array_get($def, 'issue_table'))) {
                static::bumpKey(static::namedKey(static::COMMENTS));
            }
            // any record the portal shows (the feed of a project and of the home, the names of the lists)
            if ($table && in_array(strval($table->table_name), static::portalTables($def), true)) {
                static::bumpKey(static::namedKey(static::PORTAL));
            }
            if (!$table || $table->table_name !== array_get($def, 'issue_table')) {
                return;
            }
            $projects = [intval($model->parent_id)];
            if ($model->isDirty('parent_id') || $model->wasChanged('parent_id')) {
                $projects[] = intval($model->getOriginal('parent_id'));
            }
            foreach (array_unique(array_filter($projects)) as $projectId) {
                static::bump($projectId);
            }
            static::bump(null);
        } catch (\Throwable $e) {
            // a cache that cannot be written: the stamp is as it was before this number
        }
    }

    /**
     * The tables of the records the portal shows: the ones its definition names (issues, projects,
     * the lists, wiki, relations ...), the comments and the files (Exment's document table).
     *
     * @param array<string, mixed> $def
     * @return array<int, string>
     */
    protected static function portalTables(array $def): array
    {
        $names = ['comment', 'document'];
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

    /** Forgets the numbers read in this request (the tests; a long command that waits for others). */
    public static function forgetRead(): void
    {
        static::$memo = [];
        static::$memoRequest = null;
    }

    /**
     * The number of the changes of the comments on issues (added, edited, put in the trash, restored,
     * deleted for good), for what is kept of them (the newest comment of others on each issue).
     */
    public static function comments(): int
    {
        return static::named(static::COMMENTS);
    }

    /**
     * A named number: COMMENTS (the comments on issues), PORTAL (any record of the portal's tables:
     * issues, projects, comments, files, the lists, wiki pages), RIGHTS (shares, role groups, their
     * members and rights), SCHEMA (the tables and their columns).
     */
    public static function named(string $name): int
    {
        $key = static::namedKey($name);

        return static::read([$key])[$key] ?? 0;
    }

    /**
     * Raises the number of all the issues (rows written past the models: the data migration). The
     * numbers of the projects are not listed anywhere; their stamps hold the count and the newest
     * change of their issues beside it.
     */
    public static function raiseIssues(): void
    {
        try {
            static::bump(null);
        } catch (\Throwable $e) {
            // a cache that cannot be written: nothing is kept either
        }
    }

    /** Raises a named number (named()). */
    public static function raise(string $name): void
    {
        try {
            static::bumpKey(static::namedKey($name));
        } catch (\Throwable $e) {
            // a cache that cannot be written: nothing is kept either
        }
    }

    /**
     * Numbers by their keys in the store (PortalPayloadCache's): one read of the store, a number not
     * there put from the time (seed()).
     *
     * @param array<int, string> $keys
     * @return array<string, int>
     */
    public static function values(array $keys): array
    {
        return static::read($keys);
    }

    /**
     * Where a number starts when it is not in the store: the time in microseconds - larger than any
     * value it had before (a number is raised once a save; more than once a microsecond it is not).
     */
    public static function seed(): int
    {
        return intval(floor(microtime(true) * 1000000));
    }

    protected static function namedKey(string $name): string
    {
        return 'pmportal_issue_gen:' . DB::connection()->getDatabaseName() . ':' . $name;
    }

    protected static function bump(?int $projectId): void
    {
        static::bumpKey(static::key($projectId));
    }

    /** @var array<string, true> keys raised again once the transaction they were raised in commits */
    protected static $afterCommit = [];

    /**
     * Raises the number of a key of the store (a missing one starts from the time first: seed()): at
     * once, and once more after the commit when this runs in a transaction (DB::afterCommit).
     *
     * The events of the models fire inside the transaction of their save or delete (Exment 8.0 saves
     * every row in one; the API, the trash and the purge delete in one). A reader who came between the
     * raise and the commit read the rows of before - a comment deleted for good still there - and kept
     * them under the new key, which nothing changed again: they were shown until the kept copy ended (a
     * day). Raised again after the commit, the key moves past what that reader kept. Once per key and
     * transaction: an import of thousands of rows in one transaction is not slower for it.
     */
    public static function bumpKey(string $key): void
    {
        static::bumpNow($key);
        try {
            $connection = DB::connection();
            if ($connection->transactionLevel() <= 0 || isset(static::$afterCommit[$key])) {
                return;
            }
            static::$afterCommit[$key] = true;
            $connection->afterCommit(function () use ($key) {
                unset(static::$afterCommit[$key]);
                static::bumpNow($key);
            });
        } catch (\Throwable $e) {
            // no transactions manager: raised at once only, as before
            unset(static::$afterCommit[$key]);
        }
    }

    /**
     * A transaction was rolled back: the raises it was to make after its commit are dropped with it
     * (PluginEvent), so the next transaction asks for its own.
     */
    public static function rolledBack(): void
    {
        static::$afterCommit = [];
    }

    protected static function bumpNow(string $key): void
    {
        // a store that counts up a missing key from 0 (Redis) must not start below what it was
        if (Cache::get($key) === null) {
            Cache::add($key, static::seed(), static::SEED_SECONDS);
        }
        $value = Cache::increment($key);
        if ($value === false) {
            $value = static::seed();
            Cache::put($key, $value, static::SEED_SECONDS);
        }
        // read again in this request: the number as it is now
        if (static::current()) {
            static::$memo[$key] = intval($value);
        }
    }

    /**
     * @param array<int, string> $keys
     * @return array<string, int>
     */
    protected static function read(array $keys): array
    {
        $memo = static::current();
        $out = [];
        $ask = [];
        foreach (array_unique($keys) as $key) {
            if ($memo && array_key_exists($key, static::$memo)) {
                $out[$key] = static::$memo[$key];
            } else {
                $ask[] = $key;
            }
        }
        if ($ask === []) {
            return $out;
        }
        try {
            $found = count($ask) === 1 ? [$ask[0] => Cache::get($ask[0])] : (array) Cache::many($ask);
            foreach ($ask as $key) {
                $value = $found[$key] ?? null;
                if ($value === null) {
                    $seed = static::seed();
                    // raised (or put) by another request in between: read as it is
                    $value = Cache::add($key, $seed, static::SEED_SECONDS) ? $seed : Cache::get($key);
                }
                $out[$key] = intval($value ?? 0);
                if ($memo) {
                    static::$memo[$key] = $out[$key];
                }
            }
        } catch (\Throwable $e) {
            // no working store: 0, read again next time
            foreach ($ask as $key) {
                $out[$key] = $out[$key] ?? 0;
            }
        }

        return $out;
    }

    /**
     * Whether the numbers kept are this request's (and may be kept further): a web request, the same
     * request object. A command or a queue's worker keeps one request object for all its work and
     * must see what other processes raised (or a cache emptied in between): it reads each time.
     */
    protected static function current(): bool
    {
        try {
            $request = app('request');
            $console = app()->runningInConsole();
        } catch (\Throwable $e) {
            $request = null;
            $console = true;
        }
        if ($console || !is_object($request)) {
            static::$memo = [];
            static::$memoRequest = null;

            return false;
        }
        if (static::$memoRequest === null || static::$memoRequest->get() !== $request) {
            static::$memo = [];
            static::$memoRequest = \WeakReference::create($request);
        }

        return true;
    }

    protected static function key(?int $projectId): string
    {
        return 'pmportal_issue_gen:' . DB::connection()->getDatabaseName() . ':' . ($projectId === null ? 'all' : strval($projectId));
    }
}
