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

    /** @var array<int, array<string, string>> year => [date => name] */
    protected static $cache = [];

    /** the weekly days off when none is set: Sunday and Saturday (0 = Sunday … 6 = Saturday) */
    const WEEKLY_DEFAULT = [0, 6];

    /** @var int[]|null */
    protected static $weekly;

    /** @var int|null the person whose days are worked out now (their department's shift) */
    protected static $current;

    /** @var array<int, int[]> user => weekly days off */
    protected static $byUser = [];

    /** @var array<int, int[]>|null organization => weekly days off (the departments with a shift of their own) */
    protected static $byOrg;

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

    /** @var array<int, int[]> user => their departments, each followed by its parents */
    protected static $orgsOfUser = [];

    /** @return int[] the departments of a person in id order, each followed by its parents (up to 10 levels) */
    public static function userOrgs(int $user): array
    {
        if (isset(static::$orgsOfUser[$user])) {
            return static::$orgsOfUser[$user];
        }
        $list = [];
        try {
            $model = \Exceedone\Exment\Model\CustomTable::getEloquent(\Exceedone\Exment\Enums\SystemTableName::USER)->getValueModel()->query()->withoutGlobalScopes()->whereKey($user)->first();
            $belong = isset($model) ? $model->belong_organizations->sortBy('id') : collect();
            // a person in several departments with a main one chosen: only the main one (and its parents)
            $main = static::mainOrg($user);
            if (isset($main) && $belong->contains('id', $main)) {
                $belong = $belong->where('id', $main);
            }
            foreach ($belong as $org) {
                for ($i = 0; isset($org) && $i < 10; $i++) {
                    $list[] = intval($org->id);
                    $org = $org->getValue('parent_organization');
                }
            }
        } catch (\Throwable $e) {
            $list = [];
        }

        return static::$orgsOfUser[$user] = array_values(array_unique($list));
    }

    /** @var array<int, int>|null user => main department */
    protected static $mains;

    /** @return array<int, int> user id => their main department, for the people who have one chosen */
    public static function mainOrgs(): array
    {
        if (!isset(static::$mains)) {
            static::$mains = [];
            try {
                $table = Att::table(Att::T_SETTING);
                if (isset($table)) {
                    foreach ($table->getValueModel()->query()->withoutGlobalScopes()->whereNull('deleted_at')->where(Att::key(Att::T_SETTING, 'setting_key'), 'like', 'main_org:user:%')->get() as $row) {
                        $v = (array) $row->value;
                        static::$mains[intval(substr(strval($v['setting_key'] ?? ''), strlen('main_org:user:')))] = intval($v['setting_value'] ?? 0);
                    }
                }
            } catch (\Throwable $e) {
                static::$mains = [];
            }
        }

        return static::$mains;
    }

    public static function mainOrg(int $user): ?int
    {
        return static::mainOrgs()[$user] ?? null;
    }

    /** Choose the main department of a person (null: none, the department made first is used). */
    public static function saveMainOrg(int $user, ?int $org): void
    {
        $key = 'main_org:user:' . $user;
        $row = static::settingRow($key);
        if (!isset($org)) {
            if (isset($row)) {
                $row->delete();
            }
        } else {
            $row = $row ?? Att::table(Att::T_SETTING)->getValueModel();
            $row->setValue(['setting_key' => $key, 'setting_value' => strval($org)]);
            $row->save();
        }
        static::$mains = null;
        static::$orgsOfUser = [];
        static::$byUser = [];
    }

    /** @return int[]|null the shift of the departments of a person (or their parents); null when none has one */
    protected static function userWeekly(int $user): ?array
    {
        $orgs = static::orgWeekly();
        if (count($orgs) === 0) {
            return null;
        }
        foreach (static::userOrgs($user) as $org) {
            if (isset($orgs[$org])) {
                return $orgs[$org];
            }
        }

        return null;
    }

    /** @return array<int, int[]> organization id => weekly days off, for the departments with a shift of their own */
    public static function orgWeekly(): array
    {
        if (!isset(static::$byOrg)) {
            static::$byOrg = [];
            try {
                $table = Att::table(Att::T_SETTING);
                if (isset($table)) {
                    $key = Att::key(Att::T_SETTING, 'setting_key');
                    foreach ($table->getValueModel()->query()->withoutGlobalScopes()->whereNull('deleted_at')->where($key, 'like', 'weekly_off:org:%')->get() as $row) {
                        $v = (array) $row->value;
                        $id = intval(substr(strval($v['setting_key'] ?? ''), strlen('weekly_off:org:')));
                        static::$byOrg[$id] = static::parse(strval($v['setting_value'] ?? ''));
                    }
                }
            } catch (\Throwable $e) {
                static::$byOrg = [];
            }
        }

        return static::$byOrg;
    }

    /** Give a department a shift of its own (days), or make it follow the company again (null). */
    public static function saveOrgWeekly(int $org, ?array $days): void
    {
        $key = 'weekly_off:org:' . $org;
        $row = static::settingRow($key);
        if ($days === null) {
            if (isset($row)) {
                $row->delete();
            }
        } else {
            $row = $row ?? Att::table(Att::T_SETTING)->getValueModel();
            $row->setValue(['setting_key' => $key, 'setting_value' => implode(',', static::clean($days))]);
            $row->save();
        }
        static::$byOrg = null;
        static::$byUser = [];
    }

    /** @return int[] */
    protected static function parse(string $v): array
    {
        return $v === '' ? [] : array_values(array_map('intval', explode(',', $v)));
    }

    /** @return int[] */
    protected static function clean(array $days): array
    {
        $days = array_values(array_unique(array_filter(array_map('intval', $days), function ($d) {
            return $d >= 0 && $d <= 6;
        })));
        sort($days);

        return $days;
    }

    /** The weekly days off of the company as a whole. */
    public static function companyWeekly(): array
    {
        if (!isset(static::$weekly)) {
            static::$weekly = static::WEEKLY_DEFAULT;
            try {
                $row = static::settingRow('weekly_off');
                if (isset($row)) {
                    $v = strval(array_get((array) $row->value, 'setting_value', ''));
                    static::$weekly = static::parse($v);
                }
            } catch (\Throwable $e) {
                // no table yet (before the upgrade): Saturdays and Sundays
            }
        }

        return static::$weekly;
    }

    /** Set the weekly days off (any of 0 to 6; none is allowed: a company open every day). */
    public static function saveWeeklyOff(array $days): void
    {
        $days = static::clean($days);
        $row = static::settingRow('weekly_off') ?? Att::table(Att::T_SETTING)->getValueModel();
        $row->setValue(['setting_key' => 'weekly_off', 'setting_value' => implode(',', $days)]);
        $row->save();
        static::$weekly = $days;
        static::$byUser = [];
    }

    /** @var string|null */
    protected static $unit;

    /** How the timesheets are closed and approved: 'half' (1st–15th, 16th–end) or 'month'. */
    public static function closeUnit(): string
    {
        if (!isset(static::$unit)) {
            static::$unit = 'half';
            try {
                $row = static::settingRow('close_unit');
                if (isset($row) && strval(array_get((array) $row->value, 'setting_value', '')) === 'month') {
                    static::$unit = 'month';
                }
            } catch (\Throwable $e) {
                // no table yet: by half months
            }
        }

        return static::$unit;
    }

    public static function saveCloseUnit(string $unit): void
    {
        $row = static::settingRow('close_unit') ?? Att::table(Att::T_SETTING)->getValueModel();
        $row->setValue(['setting_key' => 'close_unit', 'setting_value' => $unit === 'month' ? 'month' : 'half']);
        $row->save();
        static::$unit = $unit === 'month' ? 'month' : 'half';
    }

    protected static function settingRow(string $key)
    {
        $table = Att::table(Att::T_SETTING);
        if (!isset($table)) {
            return null;
        }

        return $table->getValueModel()->query()->withoutGlobalScopes()->whereNull('deleted_at')->where(Att::key(Att::T_SETTING, 'setting_key'), $key)->first();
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
            $org = $v['off_org'] ?? null;
            $result[] = ['id' => intval($row->id), 'date' => substr(strval($v['off_date'] ?? ''), 0, 10), 'name' => strval($v['off_name'] ?? ''), 'org' => is_numeric($org) ? intval($org) : 0, 'kind' => ($v['off_kind'] ?? 'off') === 'work' ? 'work' : 'off'];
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
        foreach (isset(static::$current) ? static::userOrgs(static::$current) : [] as $org) {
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
        $added = 0;
        for ($d = $f; $d <= $t; $d = $d->modify('+1 day')) {
            $date = $d->format('Y-m-d');
            $q = $table->getValueModel()->query()->withoutGlobalScopes()->whereNull('deleted_at')->where($key, $date);
            $orgKey = Att::key(Att::T_HOLIDAY, 'off_org');
            $org > 0 ? $q->where($orgKey, $org) : $q->whereNull($orgKey);
            if ($q->exists()) {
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
