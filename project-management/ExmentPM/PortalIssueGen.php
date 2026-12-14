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
 * screen, the API, an import, a sync, a command. Kept in the cache without an end; when the cache is
 * cleared it starts again from 0, which only makes the costly reads read again once.
 */
class PortalIssueGen
{
    /**
     * The number of a project (or of all the issues: null).
     */
    public static function get(?int $projectId = null): int
    {
        try {
            return intval(Cache::get(static::key($projectId), 0));
        } catch (\Throwable $e) {
            return 0;
        }
    }

    /**
     * An issue was saved, deleted or restored: its project (and the one it left, when moved) and all.
     */
    public static function changed(CustomValue $model): void
    {
        try {
            $def = PortalDefinition::config();
            $table = $model->custom_table;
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

    protected static function bump(?int $projectId): void
    {
        $key = static::key($projectId);
        if (Cache::increment($key) === false) {
            Cache::forever($key, 1);
        }
    }

    protected static function key(?int $projectId): string
    {
        return 'pmportal_issue_gen:' . DB::connection()->getDatabaseName() . ':' . ($projectId === null ? 'all' : strval($projectId));
    }
}
