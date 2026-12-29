<?php

namespace App\Plugins\ExmentAttendance;

use Exceedone\Exment\Model\CustomColumn;
use Exceedone\Exment\Model\CustomTable;
use Exceedone\Exment\Model\Plugin;

/**
 * What the screens share: the plugin row, the addresses, the names of its views and words, the
 * two tables of the app, and who the person is.
 */
class Att
{
    const PLUGIN_NAME = 'ExmentAttendance';

    /** The namespace of the words (Exment: "exment_" + snake_case of the plugin name). */
    const LANG = 'exment_exment_attendance::att.';

    /** One row a day and person: the times, the kind of day and the hours worked out from them. */
    const T_DAY = 'att_day';

    /** One row a period and person: the state of the period (being entered, applied for, approved). */
    const T_PERIOD = 'att_period';

    /** @var Plugin|false|null */
    protected static $plugin = false;

    public static function plugin(): ?Plugin
    {
        if (static::$plugin === false) {
            static::$plugin = Plugin::where('plugin_name', static::PLUGIN_NAME)->first();
        }

        return static::$plugin ?: null;
    }

    public static function table(string $name): ?CustomTable
    {
        $table = CustomTable::getEloquent($name);

        return $table instanceof CustomTable ? $table : null;
    }

    /** The column used in a query (its index column when it has one). */
    public static function key(string $table, string $column): string
    {
        $model = CustomColumn::getEloquent($column, static::table($table));

        return isset($model) ? strval($model->getQueryKey()) : 'value->' . $column;
    }

    /** The places where people may clock (screen 16). */
    const T_PLACE = 'att_place';

    /** The days off of the company (年末年始・夏季休暇など), besides the national holidays. */
    const T_HOLIDAY = 'att_holiday';

    /** Settings of the app, one row a key (the weekly days off). */
    const T_SETTING = 'att_setting';

    public static function installed(): bool
    {
        return static::table(static::T_DAY) !== null && static::table(static::T_PERIOD) !== null;
    }

    /** The user id of the person (0: none). */
    public static function me(): int
    {
        $user = \Exment::user();

        return isset($user) ? intval($user->getUserId()) : 0;
    }

    public static function isAdmin(): bool
    {
        $user = \Exment::user();

        return isset($user) && $user->isAdministrator();
    }

    /**
     * Who approves: a system administrator, or one who may edit every row of the periods
     * (a role group given "edit all" on 勤怠（締め）, as the HR manager).
     */
    public static function isApprover(): bool
    {
        if (static::isAdmin()) {
            return true;
        }
        $table = static::table(static::T_PERIOD);

        return isset($table) && boolval($table->hasPermission(\Exceedone\Exment\Enums\Permission::CUSTOM_VALUE_EDIT_ALL));
    }

    public static function url(string ...$parts): string
    {
        $plugin = static::plugin();
        if (!isset($plugin)) {
            return admin_url(implode('/', array_merge(['plugins', 'exment_attendance'], $parts)));
        }

        return admin_url($plugin->getRouteUri(...$parts));
    }

    public static function view(string $name): string
    {
        return 'exment_' . snake_case(static::PLUGIN_NAME) . '::' . $name;
    }

    /**
     * A word of the plugin.
     *
     * @param array<string, mixed> $replace
     */
    public static function trans(string $key, array $replace = []): string
    {
        return strval(trans(static::LANG . $key, $replace));
    }
}
