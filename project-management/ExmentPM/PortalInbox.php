<?php

namespace App\Plugins\ExmentPM;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;

/**
 * The inbox of each person (ISS02971 item 3): where the quick add puts an issue when no project
 * is named, to be moved to a real project later.
 *
 * It is a project of the person's own, made the first time it is needed (as the person, through
 * the portal's own create of a project: their right to add a project is asked, and they are its
 * manager and only member), and kept out of the portal's lists of projects - the bar's menu,
 * the dashboard, the moves, the ranking, all issues. A project rather than an issue with no
 * project, because every part of ExmentPM and Exment's shares hang an issue off its project:
 * an issue in the inbox has its key, its permissions (the person's alone, as for any project
 * they are the only one on), its history, and moves out with the portal's own 「移動」, which
 * already maps the status and the type to the other project's.
 *
 * This table says which projects are inboxes, one a person. project_id 0: being made.
 * Exment's own data screens still list the inbox projects (for whoever may see them).
 */
class PortalInbox
{
    const TABLE = 'pm_portal_inboxes';

    /** The code of an inbox project starts with this (the rest is the user's id). */
    const CODE_PREFIX = 'INBOX_U';

    /** @var bool|null */
    protected static $ready;

    /** @var array<int, int>|null project id => user id, read once a request */
    protected static $projects;

    public static function ready(): bool
    {
        if (static::$ready === null) {
            try {
                static::$ready = Schema::hasTable(static::TABLE);
            } catch (\Throwable $e) {
                static::$ready = false;
            }
        }

        return static::$ready;
    }

    /** @return array<int, int> project id => the user it is the inbox of */
    public static function projects(): array
    {
        if (static::$projects === null) {
            static::$projects = [];
            if (static::ready()) {
                try {
                    foreach (DB::table(static::TABLE)->where('project_id', '>', 0)->get(['user_id', 'project_id']) as $row) {
                        static::$projects[intval($row->project_id)] = intval($row->user_id);
                    }
                } catch (\Throwable $e) {
                    Log::warning('ExmentPM inbox list: ' . $e->getMessage());
                }
            }
        }

        return static::$projects;
    }

    /** Whether a project is somebody's inbox (left out of the lists of projects). */
    public static function isInbox($projectId): bool
    {
        return isset(static::projects()[intval($projectId)]);
    }

    /** The project id of the user's inbox, or null when there is none yet. */
    public static function of(int $userId): ?int
    {
        foreach (static::projects() as $projectId => $owner) {
            if ($owner === $userId) {
                return $projectId;
            }
        }

        return null;
    }

    /** The code a new inbox project of the user is given (a second try adds _2, _3, ...). */
    public static function code(int $userId, int $try = 1): string
    {
        return self::CODE_PREFIX . $userId . ($try > 1 ? '_' . $try : '');
    }

    /**
     * Claim the making of the user's inbox: true when this request makes it. A second request at
     * the same time is told no (the unique key), and so is one when the inbox is there.
     */
    public static function claim(int $userId): bool
    {
        if (!static::ready() || $userId <= 0) {
            return false;
        }
        $now = now();
        try {
            DB::table(static::TABLE)->insert(['user_id' => $userId, 'project_id' => 0, 'created_at' => $now, 'updated_at' => $now]);

            return true;
        } catch (\Throwable $e) {
            // there already: a row of a project that has gone may be taken again
            $row = DB::table(static::TABLE)->where('user_id', $userId)->first();
            if ($row !== null && intval($row->project_id) > 0 && !static::projectExists(intval($row->project_id))) {
                return DB::table(static::TABLE)->where('user_id', $userId)->where('project_id', intval($row->project_id))
                    ->update(['project_id' => 0, 'updated_at' => $now]) === 1;
            }

            return false;
        }
    }

    /** The inbox is made: its project. */
    public static function made(int $userId, int $projectId): void
    {
        DB::table(static::TABLE)->where('user_id', $userId)->update(['project_id' => $projectId, 'updated_at' => now()]);
        static::$projects = null;
    }

    /** Making it failed: the claim is given back. */
    public static function release(int $userId): void
    {
        try {
            DB::table(static::TABLE)->where('user_id', $userId)->where('project_id', 0)->delete();
        } catch (\Throwable $e) {
            Log::warning('ExmentPM inbox release: ' . $e->getMessage());
        }
    }

    /** Whether the project row is there (not in the trash). */
    protected static function projectExists(int $projectId): bool
    {
        try {
            $table = \Exceedone\Exment\Model\CustomTable::getEloquent(array_get(PortalDefinition::config(), 'project_table'));

            return $table !== null && $table->getValueModel()->newQueryWithoutScopes()->whereKey($projectId)->whereNull('deleted_at')->exists();
        } catch (\Throwable $e) {
            return true;
        }
    }

    /** For the tests and after a change in this request. */
    public static function forget(): void
    {
        static::$projects = null;
        static::$ready = null;
    }
}
