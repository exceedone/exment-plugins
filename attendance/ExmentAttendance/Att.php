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

    /** @var array<string, string> */
    protected static $keys = [];

    /** The column used in a query (its index column when it has one). */
    public static function key(string $table, string $column): string
    {
        if (!isset(static::$keys[$table . '.' . $column])) {
            $model = CustomColumn::getEloquent($column, static::table($table));
            static::$keys[$table . '.' . $column] = isset($model) ? strval($model->getQueryKey()) : 'value->' . $column;
        }

        return static::$keys[$table . '.' . $column];
    }

    /**
     * Narrow a query to the rows of one person or of several.
     *
     * The index column of a user is a text: compared with a number, the index is not used and the
     * whole table is read, so the ids go as texts. An import can have left "01" or "1.0" in a row
     * (until Exment 8.0): these rows are asked for too, and who a row belongs to is decided by
     * person() afterwards. The typed column of 8.0 ("pcol_") holds numbers only.
     *
     * @param \Illuminate\Database\Eloquent\Builder $query
     * @param int[] $users at most Orgs::CHUNK
     */
    public static function whereUsers($query, string $table, array $users): void
    {
        $key = static::key($table, 'user');
        $ids = array_map('strval', array_values($users));
        if (str_contains($key, 'pcol_')) {
            $query->whereIn($key, $ids);

            return;
        }
        $query->where(function ($q) use ($key, $ids) {
            $q->whereIn($key, $ids);
            $q->orWhere($key, 'like', '0%');
            // one person: only their own "1.0", which the index finds
            $q->orWhere($key, 'like', count($ids) === 1 ? $ids[0] . '.%' : '%.%');
        });
    }

    /**
     * whereUsers() for the rows whose date is between two days.
     *
     * The search columns of SQL Server have no index and are taken out of the JSON row by row, so the
     * order counts: first the month is looked for in the text of the row, then the date is taken out,
     * and the person only where the date fits. CASE keeps this order; conditions side by side do not.
     * The people are looked for in one text: a list would take the person out again for each id.
     *
     * @param \Illuminate\Database\Eloquent\Builder $query
     * @param int[] $users at most Orgs::CHUNK
     * @param string $from "2026-12-01", and $to in the same month
     * @param string|null $also another month ("2026-10"), all of it, read along with the first one (SQL Server only: see readsAll())
     */
    public static function whereUsersBetween($query, string $table, array $users, string $column, string $from, string $to, ?string $also = null): void
    {
        [$date, $person] = [static::key($table, $column), static::key($table, 'user')];
        if (!static::readsAll($query, $table, $column) || substr($from, 0, 7) !== substr($to, 0, 7)) {
            $query->where($date, '>=', $from)->where($date, '<=', $to);
            static::whereUsers($query, $table, $users);

            return;
        }
        $grammar = $query->getQuery()->getGrammar();
        [$value, $date, $person] = [$grammar->wrap('value'), $grammar->wrap($date), $grammar->wrap($person)];
        $months = [[substr($from, 0, 7), $from, $to]];
        if (isset($also)) {
            $months[] = [$also, $also . '-01', date('Y-m-t', strtotime($also . '-01'))];
        }
        $text = implode(' and ', array_fill(0, count($months), "charindex(?, $value collate Latin1_General_BIN2) = 0"));
        $days = implode(' and ', array_fill(0, count($months), "($date < ? or $date > ?)"));
        $query->whereRaw(
            "case when $text then 0 when $days or $date is null then 0"
            . " when charindex(',' + $person + ',', ?) > 0 or $person like '0%' or $person like '%.%' then 1 else 0 end = 1",
            array_merge(array_column($months, 0), ...array_merge(array_map(function ($m) {
                return [$m[1], $m[2]];
            }, $months), [[',' . implode(',', $users) . ',']]))
        );
    }

    /**
     * Whether a reading by date goes through the whole table: the search columns of SQL Server have
     * no index. Two months then cost about as much as one when they are read together.
     *
     * @param \Illuminate\Database\Eloquent\Builder $query
     */
    public static function readsAll($query, string $table, string $column): bool
    {
        return $query->getModel()->getConnection()->getDriverName() === 'sqlsrv'
            && !str_contains(static::key($table, $column) . static::key($table, 'user'), 'pcol_');
    }

    /** Whose row it is (0: nobody's), also for "01" and "1.0". */
    public static function person($value): int
    {
        $value = static::text($value);

        return is_numeric($value) ? intval(floatval($value)) : 0;
    }

    /** A value as a text; "" for a list or an object (a request can send anything). */
    public static function text($value): string
    {
        return is_scalar($value) ? strval($value) : '';
    }

    /** A day as the language writes it, short: 12/1. $key: md_long on the page for phones. */
    public static function md(string $date, string $key = 'md'): string
    {
        return static::trans($key, ['m' => strval(intval(substr($date, 5, 2))), 'd' => strval(intval(substr($date, 8, 2)))]);
    }

    /** @param string[] $words */
    public static function join(array $words): string
    {
        return implode(static::trans('list_sep'), $words);
    }

    /** A value of the request as a text. */
    public static function input(string $key, string $default = ''): string
    {
        $value = request()->get($key);

        return is_scalar($value) ? strval($value) : $default;
    }

    /**
     * Do something to the rows of a person, one request at a time: two tabs that both found no row
     * for a day made one each. The row of the person among the users is held until the end; that is
     * the first thing done, before any reading, since MySQL shows a transaction to its end what
     * there was at its first one. It works over several web servers and needs no cache.
     *
     * @template T
     * @param \Closure(): T $do reads the rows again itself
     * @return T
     * @throws Busy when the other request takes too long
     */
    public static function alone(int $user, \Closure $do)
    {
        try {
            return \DB::transaction(function () use ($user, $do) {
                \DB::table(getDBTableName(\Exceedone\Exment\Enums\SystemTableName::USER))->where('id', $user)->lockForUpdate()->value('id');
                Timesheet::forget();

                return $do();
            }, 3);
        } catch (\Illuminate\Database\QueryException $e) {
            Timesheet::forget();
            // MySQL and MariaDB 1205, SQL Server 1222: waited too long; 1213 and 1205 of SQL Server: a deadlock, three times
            if (in_array(intval($e->errorInfo[1] ?? 0), [1205, 1213, 1222], true)) {
                throw new Busy($e->getMessage(), 0, $e);
            }
            throw $e;
        }
    }

    /** What is kept for the request about the tables, once they are changed. */
    public static function forget(): void
    {
        static::$keys = [];
        static::$approver = [];
        Settings::forget();
        Orgs::forget();
        Timesheet::forget();
        CompanyHolidays::forget();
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

    /** @var array<int, bool> */
    protected static $approver = [];

    /**
     * Who approves everyone and keeps the places, the days off and the settings: a system
     * administrator, one chosen for the whole company on the page 設定, or one who may edit every
     * row of the periods (a role group given "edit all" on 勤怠（締め）, as the HR manager).
     */
    public static function isApprover(): bool
    {
        $me = static::me();

        return static::$approver[$me] = static::$approver[$me] ?? static::approvesAll($me);
    }

    /** Who checks timesheets: these, and the approvers of a department (Approval::visible). */
    public static function isChecker(): bool
    {
        return static::isApprover() || count(Rules::approves(static::me())) > 0;
    }

    protected static function approvesAll(int $me): bool
    {
        if (static::isAdmin() || in_array(0, Rules::approves($me), true)) {
            return true;
        }
        $table = static::table(static::T_PERIOD);

        return isset($table) && boolval($table->hasPermission(\Exceedone\Exment\Enums\Permission::CUSTOM_VALUE_EDIT_ALL));
    }

    /**
     * @param int[] $users
     * @return array<int, string> id => name of these users of Exment, the deleted ones left out
     */
    public static function names(array $users): array
    {
        $names = [];
        foreach (array_chunk($users, Orgs::CHUNK) as $chunk) {
            foreach (CustomTable::getEloquent(\Exceedone\Exment\Enums\SystemTableName::USER)->getValueModel()->query()->withoutGlobalScopes()
                ->whereNull('deleted_at')->whereIn('id', $chunk)->orderBy('id')->get() as $row) {
                $names[intval($row->id)] = static::text(array_get((array) $row->value, 'user_name'));
            }
        }

        return $names;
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
