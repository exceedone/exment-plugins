<?php

namespace App\Plugins\ExmentAttendance;

use Exceedone\Exment\Model\CustomValue;
use Illuminate\Support\Facades\Event;
use Illuminate\Validation\ValidationException;

/**
 * The lock of a period on the other ways to the same rows: the data screens of Exment, an import,
 * the API, a former version brought back, the trash.
 *
 * - a day of a period applied for or approved is not changed, deleted or brought back, nor is a
 *   day moved into one; administrators included: the period is returned first, so it stays known
 *   who changed what
 * - the day of somebody else is changed only by those who may edit every row
 * - the row of a period (its state) and the settings are written by the app alone: who may change
 *   which setting is decided there
 *
 * What it does not reach: a query of someone's own on the database, and any change while the
 * plugin is off.
 */
class Guard
{
    /** @var bool */
    protected static $listening = false;

    /** @var bool whether the app itself is writing */
    protected static $app = false;

    /** Exment builds the class of the page on every request; the listeners are added once. */
    public static function listen(): void
    {
        if (static::$listening) {
            return;
        }
        static::$listening = true;
        foreach (['saving', 'deleting', 'restoring'] as $what) {
            Event::listen('eloquent.' . $what . ': *', function (string $event, array $data) {
                if (!static::$app && ($data[0] ?? null) instanceof CustomValue) {
                    static::check($data[0]);
                }
            });
        }
    }

    /**
     * Write as the app does.
     *
     * @template T
     * @param \Closure(): T $do
     * @return T
     */
    public static function app(\Closure $do)
    {
        $before = static::$app;
        static::$app = true;
        try {
            return $do();
        } finally {
            static::$app = $before;
        }
    }

    /** @throws ValidationException shown under the field on the data screen, and given as an error by the API and the import */
    protected static function check(CustomValue $row): void
    {
        $table = optional($row->custom_table)->table_name;
        if ($table === Att::T_PERIOD) {
            static::refuse('status', 'guard.period');
        }
        if ($table === Att::T_SETTING) {
            static::refuse('setting_value', 'guard.setting');
        }
        if ($table !== Att::T_DAY || Att::table(Att::T_PERIOD) === null) {
            return;
        }
        // where the row was and where it goes: a day moved out of a locked period is a change of it too
        $places = [(array) $row->value];
        if ($row->exists) {
            $stored = $row->newQueryWithoutScopes()->whereKey($row->getKey())->first();
            if (isset($stored)) {
                $places[] = (array) $stored->value;
            }
        }
        // somebody else's day: only for those who may edit every row. "Edit own rows" on the table
        // is of who made the row, not of whose day it is
        $me = Att::me();
        if ($me > 0 && !Att::isApprover() && !static::editsAll($row)) {
            foreach ($places as $v) {
                if (Att::person($v['user'] ?? null) !== $me) {
                    static::refuse('user', 'guard.person');
                }
            }
        }
        // the state of now, not the one this request (an import of many rows) read before
        Timesheet::forget();
        foreach ($places as $v) {
            $user = Att::person($v['user'] ?? null);
            $date = str_replace('/', '-', substr(Att::text($v['work_date'] ?? ''), 0, 10));
            if ($user > 0 && preg_match('/^\d{4}-\d{2}-\d{2}$/', $date) && Timesheet::isLocked($user, $date)) {
                static::refuse('work_date', 'guard.day', ['date' => $date]);
            }
        }
    }

    protected static function editsAll(CustomValue $row): bool
    {
        return boolval($row->custom_table->hasPermission(\Exceedone\Exment\Enums\Permission::CUSTOM_VALUE_EDIT_ALL));
    }

    /**
     * @param array<string, string> $replace
     * @return never
     * @throws ValidationException
     */
    protected static function refuse(string $column, string $word, array $replace = []): void
    {
        throw ValidationException::withMessages(['value.' . $column => [Att::trans($word, $replace)]]);
    }
}
