<?php

namespace App\Plugins\ExmentAttendance;

/**
 * The days off of the company (年末年始・夏季休暇・創立記念日など): one row a day in the table
 * 会社の休み. A day here starts as 休み on the timesheet, as a national holiday does. Days already
 * entered keep their kind: adding a day off later does not change them.
 */
class CompanyHolidays
{
    /** the most days one addition may cover (a range such as 12/29 to 1/3) */
    const MAX_DAYS = 31;

    /** @var array<int, array<string, array<int, array{name: string, kind: string}>>> year => date => department (0: all) => the day */
    protected static $cache = [];

    /** the weekly days off when none is set: Sunday and Saturday (0 = Sunday … 6 = Saturday) */
    const WEEKLY_DEFAULT = [0, 6];

    /** @var int|null the person whose days are worked out now (their department's shift) */
    protected static $current;

    /** @var array<int, int[]> user => weekly days off */
    protected static $byUser = [];

    /** Work out the days of this person from now on (their department's shift). */
    public static function forUser(?int $user): void
    {
        static::$current = $user;
    }

    /**
     * The weekly days off (shift) as weekdays 0 (Sunday) to 6 (Saturday): of the department of the
     * person (forUser), of its parent when it has none, else of the company. A person in several
     * departments with shifts takes the one of the lowest id.
     */
    public static function weeklyOff(?int $user = null): array
    {
        $user = $user ?? static::$current;
        if (isset($user)) {
            if (!isset(static::$byUser[$user])) {
                static::$byUser[$user] = static::userWeekly($user) ?? static::companyWeekly();
            }

            return static::$byUser[$user];
        }

        return static::companyWeekly();
    }

    /** @return array<int, int> user id => their main department, for the people who have one chosen */
    public static function mainOrgs(): array
    {
        return array_map('intval', Settings::numbered('main_org:user:'));
    }

    public static function mainOrg(int $user): ?int
    {
        $org = Settings::get('main_org:user:' . $user);

        return isset($org) ? intval($org) : null;
    }

    /** Choose the main department of a person (null: none, the department made first is used). */
    public static function saveMainOrg(int $user, ?int $org): void
    {
        Settings::set('main_org:user:' . $user, isset($org) ? strval($org) : null);
        static::forget();
    }

    /** @return int[]|null the shift of the departments of a person (or their parents); null when none has one */
    protected static function userWeekly(int $user): ?array
    {
        $orgs = static::orgWeekly();
        if (count($orgs) === 0) {
            return null;
        }
        foreach (Orgs::effective($user) as $org) {
            if (isset($orgs[$org])) {
                return $orgs[$org];
            }
        }

        return null;
    }

    /** @return array<int, int[]> organization id => weekly days off, for the departments with a shift of their own */
    public static function orgWeekly(): array
    {
        return array_map([static::class, 'parse'], Settings::numbered('weekly_off:org:'));
    }

    /** Give a department a shift of its own (days), or make it follow the company again (null). */
    public static function saveOrgWeekly(int $org, ?array $days): void
    {
        Settings::set('weekly_off:org:' . $org, $days === null ? null : implode(',', static::clean($days)));
        static::forget();
    }

    /** @return int[] */
    protected static function parse(string $v): array
    {
        return $v === '' ? [] : array_values(array_map('intval', explode(',', $v)));
    }

    /** @return int[] */
    public static function clean(array $days): array
    {
        $days = array_values(array_unique(array_map('intval', array_filter($days, function ($d) {
            return is_numeric($d) && $d >= 0 && $d <= 6;
        }))));
        sort($days);

        return $days;
    }

    /** The weekly days off of the company as a whole. */
    public static function companyWeekly(): array
    {
        $value = Settings::get('weekly_off');

        return isset($value) ? static::parse($value) : static::WEEKLY_DEFAULT;
    }

    /** Set the weekly days off (any of 0 to 6; none is allowed: a company open every day). */
    public static function saveWeeklyOff(array $days): void
    {
        Settings::set('weekly_off', implode(',', static::clean($days)));
        static::forget();
    }

    /** What is kept for the request. */
    public static function forget(): void
    {
        static::$byUser = [];
        static::$cache = [];
    }

    /** @return array<int, array{id: int, date: string, name: string, org: int, kind: string}> the days of a year (kind off: a day off, work: a working day on a day off), in date order (org 0: the whole company) */
    public static function forYear(int $year): array
    {
        $table = Att::table(Att::T_HOLIDAY);
        if (!isset($table)) {
            return [];
        }
        $key = Att::key(Att::T_HOLIDAY, 'off_date');
        $rows = $table->getValueModel()->query()->withoutGlobalScopes()->whereNull('deleted_at')
            ->where($key, '>=', $year . '-01-01')->where($key, '<=', $year . '-12-31')->orderBy($key)->orderBy('id')->get();
        $result = [];
        foreach ($rows as $row) {
            $v = (array) $row->value;
            $result[] = ['id' => intval($row->id), 'date' => substr(strval($v['off_date'] ?? ''), 0, 10), 'name' => strval($v['off_name'] ?? ''), 'org' => Att::person($v['off_org'] ?? null), 'kind' => ($v['off_kind'] ?? 'off') === 'work' ? 'work' : 'off'];
        }

        return $result;
    }

    /**
     * The registered day for the person of forUser on a date: of their department (or of a parent
     * of it) first, else of the whole company; null when none.
     *
     * @return array{name: string, kind: string}|null
     */
    public static function entry(string $date): ?array
    {
        $year = intval(substr($date, 0, 4));
        if (!isset(static::$cache[$year])) {
            static::$cache[$year] = [];
            try {
                foreach (static::forYear($year) as $d) {
                    static::$cache[$year][$d['date']][$d['org']] = static::$cache[$year][$d['date']][$d['org']] ?? $d;
                }
            } catch (\Throwable $e) {
                // no table yet (before the upgrade): no days of the company
            }
        }
        $day = static::$cache[$year][substr($date, 0, 10)] ?? null;
        if (!isset($day)) {
            return null;
        }
        foreach (isset(static::$current) ? Orgs::effective(static::$current) : [] as $org) {
            if (isset($day[$org])) {
                return $day[$org];
            }
        }

        return $day[0] ?? null;
    }

    /** The name of the day off on a date for the person of forUser; null when it is not one. */
    public static function name(string $date): ?string
    {
        $e = static::entry($date);

        return isset($e) && $e['kind'] === 'off' ? $e['name'] : null;
    }

    /** Whether the date is made a working day (出勤日) for the person of forUser, over any day off. */
    public static function isWorkDay(string $date): bool
    {
        $e = static::entry($date);

        return isset($e) && $e['kind'] === 'work';
    }

    /**
     * Add the days from $from to $to (or the one day $from) with a name. A day already registered
     * is left as it is.
     *
     * @return array{ok: bool, error?: string, added?: int}
     */
    public static function add(string $from, string $to, string $name, int $org = 0, string $kind = 'off'): array
    {
        $name = trim($name);
        $to = trim($to) === '' ? $from : $to;
        $f = \DateTimeImmutable::createFromFormat('!Y-m-d', $from);
        $t = \DateTimeImmutable::createFromFormat('!Y-m-d', $to);
        if ($f === false || $t === false || $f->format('Y-m-d') !== $from || $t->format('Y-m-d') !== $to || $t < $f) {
            return ['ok' => false, 'error' => 'holiday_date'];
        }
        if ($f->diff($t)->days + 1 > static::MAX_DAYS) {
            return ['ok' => false, 'error' => 'holiday_range'];
        }
        if ($name === '' || mb_strlen($name) > 50) {
            return ['ok' => false, 'error' => 'holiday_name'];
        }
        $table = Att::table(Att::T_HOLIDAY);
        $key = Att::key(Att::T_HOLIDAY, 'off_date');
        // the days that are there already, read once; "01" for the department 1 too (Att::whereUsers)
        $have = [];
        foreach ($table->getValueModel()->query()->withoutGlobalScopes()->whereNull('deleted_at')->where($key, '>=', $from)->where($key, '<=', $to)->get() as $row) {
            $v = (array) $row->value;
            $have[substr(Att::text($v['off_date'] ?? ''), 0, 10) . ' ' . Att::person($v['off_org'] ?? null)] = true;
        }
        $added = 0;
        for ($d = $f; $d <= $t; $d = $d->modify('+1 day')) {
            $date = $d->format('Y-m-d');
            if (isset($have[$date . ' ' . max(0, $org)])) {
                continue;
            }
            $row = $table->getValueModel();
            $row->setValue(['off_date' => $date, 'off_name' => $name, 'off_org' => $org > 0 ? $org : null, 'off_kind' => $kind === 'work' ? 'work' : 'off']);
            $row->save();
            $added++;
        }
        static::$cache = [];

        return ['ok' => true, 'added' => $added];
    }

    public static function delete(int $id): bool
    {
        $row = Att::table(Att::T_HOLIDAY)->getValueModel()->query()->withoutGlobalScopes()->whereNull('deleted_at')->whereKey($id)->first();
        if (!isset($row)) {
            return false;
        }
        $row->delete();
        static::$cache = [];

        return true;
    }
}
