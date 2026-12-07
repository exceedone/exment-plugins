<?php

namespace App\Plugins\ExmentPM;

/**
 * Whether a table of the portal is there, asked of the database once per request.
 *
 * Each Schema::hasTable() is a query of information_schema. The project page asked
 * it 12 times for 5 tables (8107, 1.13.1: pm_portal_schedules 3, document_versions 3,
 * git_hooks 3, issue_aliases 2, reminder_rules 1). A table that is there is
 * remembered for the request; one that is not is asked again, since an update of the
 * data structure in the same request can make it.
 */
class PortalTables
{
    /** @var array<string, bool> */
    protected static $there = [];

    public static function hasTable(string $table): bool
    {
        if (isset(static::$there[$table])) {
            return true;
        }
        if (!\Illuminate\Support\Facades\Schema::hasTable($table)) {
            return false;
        }
        static::$there[$table] = true;

        return true;
    }

    /** For the tests, and after a table is dropped. */
    public static function forget(): void
    {
        static::$there = [];
    }
}
