<?php

namespace App\Plugins\ExmentPM;

use Exceedone\Exment\Model\CustomValue;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * A number that grows each time an issue is saved, deleted or restored: of one project, and of all.
 *
 * issueStamp() (the count and the newest updated_at of the issues) keys the caches of what is costly
 * (the rows of a project, the burndown, the counts). A time alone misses an edit when an issue keeps
 * a time in the future (an import or a sync that keeps the times of the other side) or when two
 * edits fall in the same second (Surface, exment-plugins #358). This number does not depend on time.
 *
 * Bumped from PluginEvent::registerGuards(), which listens to every save of a custom value: the
 * screen, the API, an import, a sync, a command. When the cache is cleared it starts again from 0,
 * which only makes the costly reads read again once.
 *
 * Read once a request: a project's page asks for the number of its own project and of every other
 * project it shows issues of (children, related issues) - read one by one, a dozen reads of the
 * store each time. They are read together (one round trip: Cache::many) and kept for the rest of
 * the web request (a command or a worker reads them each time). A number never raised was not in the store at all, so every request missed it again:
 * the first reading puts it there (0, for SEED_SECONDS - Cache::add, which does not overwrite a
 * number raised in between on a store that adds at once: Redis, the database, memcached).
 */
class PortalIssueGen
{
    /**
     * How long a 0 put by a reading is kept. A number raised keeps this end (the stores keep the
     * time of a key they count up); when it ends the number starts from 0 again, which is safe:
     * what was kept under the old numbers (a day at most: pmCached) is gone by then.
     */
    const SEED_SECONDS = 2592000;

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
                static::bumpKey(static::commentsKey());

                return;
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
        $key = static::commentsKey();

        return static::read([$key])[$key] ?? 0;
    }

    protected static function commentsKey(): string
    {
        return 'pmportal_issue_gen:' . DB::connection()->getDatabaseName() . ':comments';
    }

    protected static function bump(?int $projectId): void
    {
        static::bumpKey(static::key($projectId));
    }

    protected static function bumpKey(string $key): void
    {
        $value = Cache::increment($key);
        if ($value === false) {
            Cache::forever($key, 1);
            $value = 1;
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
                if ($value === null && !Cache::add($key, 0, static::SEED_SECONDS)) {
                    // raised (or put) by another request in between
                    $value = Cache::get($key);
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
