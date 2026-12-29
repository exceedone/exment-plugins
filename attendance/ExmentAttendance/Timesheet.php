<?php

namespace App\Plugins\ExmentAttendance;

use Exceedone\Exment\Model\CustomValue;

/**
 * The timesheet of one person: reading a month, saving what was entered, the clock-in and
 * clock-out buttons and the application of a period.
 *
 * Everything is the person's own: every query is narrowed to the user id of the person, so the
 * permissions of Exment on the tables are not needed (and not widened) to use the app. A period
 * applied for or approved is locked: nothing in it is written. What is written is read again
 * inside Att::alone(), so that two requests at once make one row a day and one a period.
 */
class Timesheet
{
    /** @var array<string, array<int, array<string, CustomValue>>> month => person => the rows of the days, by date */
    protected static $days = [];

    /** @var array<string, array<int, CustomValue[]>> month => person => the rows of the periods, the newest last */
    protected static $periods = [];

    /** The days of a month, by date, each with the values the screen shows. */
    public static function month(int $user, string $month): array
    {
        CompanyHolidays::forUser($user);
        $rows = static::rows($user, $month);
        $days = [];
        $first = new \DateTimeImmutable($month . '-01');
        $count = intval($first->format('t'));
        for ($d = 1; $d <= $count; $d++) {
            $date = $first->format('Y-m-') . str_pad(strval($d), 2, '0', STR_PAD_LEFT);
            $v = isset($rows[$date]) ? (array) $rows[$date]->value : [];
            // a break worked out by the app is told from one entered: the field stays empty for it
            $auto = !empty($v['break_auto']);
            $break = isset($v['break_minutes']) && $v['break_minutes'] !== '' ? (Calc::hm(intval($v['break_minutes'])) ?: '0') : '';
            $kind = strval($v['kind'] ?? '');
            if (!isset($rows[$date])) {
                $kind = Calc::defaultKind($date);
            }
            $days[$date] = [
                'date' => $date,
                'day' => $d,
                'weekday' => intval(date('w', strtotime($date))),
                'holiday' => Calc::holidayName($date),
                'kind' => $kind,
                'start' => Calc::hhmm($v['start_time'] ?? ''),
                'end' => Calc::hhmm($v['end_time'] ?? ''),
                'next_day' => !empty($v['end_next_day']) || (Calc::minutes($v['end_time'] ?? '') ?? 9999) < (Calc::minutes($v['start_time'] ?? '') ?? -1),
                'break' => $auto ? '' : $break,
                'break_auto' => $auto ? $break : '',
                'night_break' => !empty($v['night_break_minutes']) ? Calc::hm(intval($v['night_break_minutes'])) : '',
                'away' => !empty($v['away_minutes']) ? Calc::hm(intval($v['away_minutes'])) : '',
                'night_away' => !empty($v['night_away_minutes']) ? Calc::hm(intval($v['night_away_minutes'])) : '',
                'work' => intval($v['work_minutes'] ?? 0),
                'overtime' => intval($v['overtime_minutes'] ?? 0),
                'night' => intval($v['night_minutes'] ?? 0),
                'holiday_minutes' => intval($v['holiday_minutes'] ?? 0),
                'punch_in' => Calc::hhmm($v['punch_in'] ?? ''),
                'punch_out' => Calc::hhmm($v['punch_out'] ?? ''),
                'in_area' => strval($v['punch_in_area'] ?? ''),
                'out_area' => strval($v['punch_out_area'] ?? ''),
                'in_address' => strval($v['punch_in_address'] ?? ''),
                'out_address' => strval($v['punch_out_address'] ?? ''),
                'note' => strval($v['note'] ?? ''),
                'locked' => static::isLocked($user, $date),
            ];
        }

        return $days;
    }

    /**
     * The periods of the month with their state. A period whose own row is missing takes the state
     * of a row that covers all of it, or of a part of it that waits for its approval (applied for
     * under another closing unit). Whether a day may be changed is not asked here but of isLocked().
     *
     * @return array<int, array{from: string, to: string, half: int, status: string, locked: bool, id: int|null, reason: string, self: bool}>
     */
    public static function periods(int $user, string $month): array
    {
        $rows = static::periodRows($user, $month);
        $result = [];
        foreach (Calc::periods($month) as $p) {
            $row = null;
            $best = 0;
            foreach ($rows as $r) {
                [$from, $to] = static::range($r);
                if ($from > $p['to'] || $to < $p['from']) {
                    continue;
                }
                if ($from === $p['from'] && $to === $p['to']) {
                    $rank = 3;
                } elseif ($from <= $p['from'] && $to >= $p['to']) {
                    $rank = 2;
                } else {
                    $rank = static::status($r) === 'applied' ? 1 : 0;
                }
                // the newest of the best
                if ($rank > 0 && $rank >= $best) {
                    $row = $r;
                    $best = $rank;
                }
            }
            $status = isset($row) ? (static::status($row) ?: 'draft') : 'draft';
            $result[] = $p + [
                'status' => $status,
                'locked' => in_array($status, static::LOCKED, true),
                'id' => isset($row) ? intval($row->id) : null,
                'reason' => $status === 'returned' ? Att::text(array_get((array) $row->value, 'return_reason')) : '',
                'self' => $status === 'approved' && Att::person(array_get((array) $row->value, 'checked_by')) === $user,
            ];
        }

        return $result;
    }

    /** The states in which the days of a period cannot be changed. */
    const LOCKED = ['applied', 'approved'];

    /**
     * Whether a day is applied for or approved: any row of the person in such a state whose
     * period the day is in, also of another closing unit than the one of now.
     */
    public static function isLocked(int $user, string $date): bool
    {
        foreach (static::periodRows($user, substr($date, 0, 7)) as $row) {
            [$from, $to] = static::range($row);
            if ($from <= $date && $date <= $to && in_array(static::status($row), static::LOCKED, true)) {
                return true;
            }
        }

        return false;
    }

    /** @return array{0: string, 1: string} the first and the last day of the row of a period */
    public static function range(CustomValue $row): array
    {
        $v = (array) $row->value;

        return [substr(Att::text($v['period_from'] ?? ''), 0, 10), substr(Att::text($v['period_to'] ?? ''), 0, 10)];
    }

    public static function status(CustomValue $row): string
    {
        return Att::text(array_get((array) $row->value, 'status'));
    }

    /** The totals of the month (days worked, hours, overtime, night, holiday, paid days). */
    public static function totals(array $days): array
    {
        $t = ['days' => 0, 'work' => 0, 'overtime' => 0, 'night' => 0, 'holiday' => 0, 'paid' => 0, 'transfer_off' => 0, 'comp_off' => 0];
        foreach ($days as $d) {
            if (in_array($d['kind'], Calc::TIMED, true) && $d['work'] > 0) {
                $t['days']++;
            }
            if (in_array($d['kind'], ['paid', 'transfer_off', 'comp_off'], true)) {
                $t[$d['kind']]++;
            }
            $t['work'] += $d['work'];
            $t['overtime'] += $d['overtime'];
            $t['night'] += $d['night'];
            $t['holiday'] += $d['holiday_minutes'];
        }

        return $t;
    }

    /**
     * Save the rows entered for a month. Only the days that are not locked are written, and of
     * them the ones that are changed; a day with nothing in it and no row is left without a row.
     *
     * @param array<string, mixed> $input date => [kind, start, end, break, night_break, away, night_away, note]
     * @return array{ok: bool, errors: array<string, string>, saved: int, locked: int}
     * @throws Busy
     */
    public static function save(int $user, string $month, array $input): array
    {
        return Att::alone($user, function () use ($user, $month, $input) {
            return static::saveNow($user, $month, $input);
        });
    }

    /** @return array{ok: bool, errors: array<string, string>, saved: int, locked: int} */
    protected static function saveNow(int $user, string $month, array $input): array
    {
        CompanyHolidays::forUser($user);
        $rows = static::rows($user, $month);
        $errors = [];
        $writes = [];
        $locked = 0;
        foreach ($input as $date => $in) {
            $date = strval($date);
            if (!is_array($in) || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $date) || strpos($date, $month . '-') !== 0
                || !checkdate(intval(substr($date, 5, 2)), intval(substr($date, 8, 2)), intval(substr($date, 0, 4)))) {
                continue;
            }
            if (static::isLocked($user, $date)) {
                $locked++;
                continue;
            }
            $in = array_map([Att::class, 'text'], $in);
            $kind = $in['kind'] ?? '';
            if ($kind !== '' && !isset(Schema::KINDS[$kind])) {
                continue;
            }
            $start = Calc::hhmm($in['start'] ?? '');
            $end = Calc::hhmm($in['end'] ?? '');
            $break = trim($in['break'] ?? '');
            $away = trim($in['away'] ?? '');
            $nightBreak = trim($in['night_break'] ?? '');
            $nightAway = trim($in['night_away'] ?? '');
            $nextDay = !empty($in['next_day']);
            $note = mb_substr(trim($in['note'] ?? ''), 0, 200);
            if (!in_array($kind, Calc::WITH_TIMES, true)) {
                $start = $end = $break = $away = $nightBreak = $nightAway = '';
                $nextDay = false;
            }
            // a day left as it starts (empty, or "off" on a weekend or holiday) needs no row
            $untouched = ($kind === '' || $kind === Calc::defaultKind($date)) && $note === '' && $start === '' && $end === '';
            if ($untouched && !isset($rows[$date])) {
                continue;
            }
            $calc = Calc::day($kind, $start, $end, $break, $away, $nightBreak, $date, $nextDay, $nightAway);
            if (!$calc['ok']) {
                // a day of work being entered (no end yet) is kept as it is, without hours
                if (!($calc['error'] === 'times' && $start !== '' && $end === '')) {
                    $errors[$date] = Att::trans('error.' . $calc['error']);
                    continue;
                }
                $calc = ['work' => 0, 'overtime' => 0, 'night' => 0, 'holiday' => 0, 'break' => null];
            }
            // a day off with no times (paid, substitute, compensatory) has no break either
            $times = $start !== '' || $end !== '';
            $writes[$date] = [
                'kind' => $kind,
                'start_time' => $start !== '' ? $start . ':00' : null,
                'end_time' => $end !== '' ? $end . ':00' : null,
                'end_next_day' => $nextDay ? 1 : 0,
                'break_minutes' => $times ? ($break === '' ? $calc['break'] : Calc::breakMinutes($break)) : null,
                'break_auto' => $times && $break === '' && isset($calc['break']) && Rules::autoBreak() ? 1 : 0,
                'night_break_minutes' => $nightBreak !== '' ? Calc::breakMinutes($nightBreak) : null,
                'away_minutes' => $away !== '' ? Calc::breakMinutes($away) : null,
                'night_away_minutes' => $nightAway !== '' ? Calc::breakMinutes($nightAway) : null,
                'work_minutes' => $calc['work'],
                'overtime_minutes' => $calc['overtime'],
                'night_minutes' => $calc['night'],
                'holiday_minutes' => $calc['holiday'],
                'note' => $note,
            ];
        }
        if (count($errors) > 0) {
            return ['ok' => false, 'errors' => $errors, 'saved' => 0, 'locked' => $locked];
        }
        $saved = 0;
        foreach ($writes as $date => $values) {
            if (!isset($rows[$date]) || static::differs((array) $rows[$date]->value, $values)) {
                static::write($user, $date, $values, $rows[$date] ?? null);
                $saved++;
            }
        }

        return ['ok' => true, 'errors' => [], 'saved' => $saved, 'locked' => $locked];
    }

    /**
     * Whether a row would change: a month has 31 of them, and most are sent back as they are.
     *
     * @param array<string, mixed> $old
     * @param array<string, mixed> $new
     */
    protected static function differs(array $old, array $new): bool
    {
        foreach ($new as $name => $value) {
            $before = Att::text($old[$name] ?? null);
            $after = Att::text($value);
            // a mark that was never set is "no"
            if (in_array($name, ['end_next_day', 'break_auto'], true)) {
                $before = $before === '' ? '0' : $before;
            }
            // 60 and "60.0" are one number; no minutes and 0 minutes are not one break
            $same = is_numeric($before) && is_numeric($after) ? floatval($before) === floatval($after) : $before === $after;
            if (!$same) {
                return true;
            }
        }

        return false;
    }

    /**
     * The day a punch now belongs to: today, or yesterday when today has nothing yet and the shift
     * of yesterday was begun and not ended (a night shift clocked out after midnight), as long as
     * it is not longer ago than a shift can be (Rules::shiftHours): who forgot to clock out
     * begins the next day anew. A locked yesterday is not reopened.
     */
    public static function shiftDay(int $user): string
    {
        $now = now();
        $today = $now->format('Y-m-d');
        $v = static::value($user, $today);
        if (!empty($v['punch_in']) || !empty($v['start_time'])) {
            return $today;
        }
        $date = $now->copy()->subDay()->format('Y-m-d');
        $hours = static::openFor($user, $date);

        return isset($hours) && $hours <= Rules::shiftHours() ? $date : $today;
    }

    /** Yesterday when its shift was begun and never ended, and it is too late to clock out for it now; null: nothing forgotten. */
    public static function forgotten(int $user): ?string
    {
        $date = now()->subDay()->format('Y-m-d');
        $hours = static::openFor($user, $date);

        return isset($hours) && $hours > Rules::shiftHours() ? $date : null;
    }

    /** The hours since the start of a shift that has no end yet; null when the day has none, or is locked. */
    protected static function openFor(int $user, string $date): ?float
    {
        $v = static::value($user, $date);
        $start = Calc::minutes($v['start_time'] ?? '') ?? Calc::minutes($v['punch_in'] ?? '');
        if (!isset($start) || !empty($v['punch_out']) || !empty($v['end_time']) || static::isLocked($user, $date)) {
            return null;
        }

        return now()->diffInMinutes(now()->parse($date)->addMinutes($start), true) / 60;
    }

    /** @return array<string, mixed> the values of the row of a day (empty when there is none) */
    protected static function value(int $user, string $date): array
    {
        $row = static::rows($user, substr($date, 0, 7))[$date] ?? null;

        return isset($row) ? (array) $row->value : [];
    }

    /**
     * Clock in or out now: the time goes to the record of the punch and, when the time of the day
     * is still empty, to the time of the day too (a time entered by hand is not overwritten).
     *
     * @return array{ok: bool, error?: string, time?: string, kept?: string} kept: the end entered by hand that stays
     * @throws Busy
     */
    public static function punch(int $user, string $type, string $ip, ?array $place = null, bool $mobile = false): array
    {
        // a punch that is refused anyway asks no one for an address; without a place none is asked
        $refused = isset($place) ? static::refused($user, $type) : null;
        if (isset($refused)) {
            return ['ok' => false, 'error' => $refused];
        }
        $at = ['punch_ip' => mb_substr($ip, 0, 64)];
        // where the button was pressed (a phone): kept only when the browser gave it; none is no place
        foreach (['lat', 'lng', 'accuracy'] as $k) {
            $at['punch_' . $type . '_' . $k] = isset($place) ? $place[$k] : null;
        }
        // what the place of the punch was (screen 16), judged now and kept. From the phone page a punch
        // without a place is 位置なし; from the PC no place is asked, so nothing is kept. The address
        // is asked of the GSI (only the point is sent; empty when it does not answer), before the rows
        // of the person are held: it can take seconds.
        $at['punch_' . $type . '_area'] = isset($place) ? Places::judge(floatval($place['lat']), floatval($place['lng']), $place['accuracy']) : ($mobile ? Places::NO_POINT : null);
        $at['punch_' . $type . '_address'] = isset($place) ? Geocoder::address(floatval($place['lat']), floatval($place['lng'])) : null;

        return Att::alone($user, function () use ($user, $type, $at) {
            // here in any case: another tab may have been first
            $refused = static::refused($user, $type);

            return isset($refused) ? ['ok' => false, 'error' => $refused] : static::punchNow($user, $type, $at);
        });
    }

    /** Why the person cannot clock in or out now; null when they can. */
    protected static function refused(int $user, string $type): ?string
    {
        // the day first: the end of a night shift belongs to the day before, whose period may be open while that of today is not
        $date = $type === 'in' ? now()->format('Y-m-d') : static::shiftDay($user);
        if (static::isLocked($user, $date)) {
            return 'locked';
        }
        $v = static::value($user, $date);
        if ($type === 'in') {
            return !empty($v['punch_in']) ? 'already_in' : null;
        }

        return empty($v['punch_in']) && empty($v['start_time']) ? 'not_in' : null;
    }

    /**
     * @param array<string, mixed> $at the address of the computer and the place of the punch
     * @return array{ok: bool, time: string, kept?: string}
     */
    protected static function punchNow(int $user, string $type, array $at): array
    {
        CompanyHolidays::forUser($user);
        $now = now();
        $time = $now->format('H:i');
        $date = $type === 'in' ? $now->format('Y-m-d') : static::shiftDay($user);
        $row = static::rows($user, substr($date, 0, 7))[$date] ?? null;
        $v = isset($row) ? (array) $row->value : [];
        $kept = null;
        if ($type === 'in') {
            $v['punch_in'] = $time . ':00';
            if (empty($v['start_time'])) {
                $v['start_time'] = $time . ':00';
            }
            if (!in_array(strval($v['kind'] ?? ''), array_merge(Calc::TIMED, ['paid', 'transfer_off', 'comp_off']), true)) {
                $v['kind'] = Calc::defaultKind($date) === 'off' ? 'holiday_work' : 'work';
            }
        } else {
            // pressed again: the end the punch before had written follows, one entered by hand stays
            $before = Calc::hhmm($v['punch_out'] ?? '');
            $end = Calc::hhmm($v['end_time'] ?? '');
            $v['punch_out'] = $time . ':00';
            if ($end === '' || $end === $before) {
                $v['end_time'] = $time . ':00';
                // clocked out on a later day than the start (a night shift past midnight)
                $v['end_next_day'] = $date !== $now->format('Y-m-d') ? 1 : 0;
            } elseif ($end !== $time) {
                $kept = Calc::hm(Calc::minutes($end)) ?: '0:00';
            }
        }
        $v = array_merge($v, $at);
        $break = !empty($v['break_auto']) ? '' : Att::text($v['break_minutes'] ?? '');
        $calc = Calc::day(strval($v['kind'] ?? ''), $v['start_time'] ?? '', $v['end_time'] ?? '', $break, Att::text($v['away_minutes'] ?? ''), Att::text($v['night_break_minutes'] ?? ''), $date, !empty($v['end_next_day']), Att::text($v['night_away_minutes'] ?? ''));
        foreach (['work', 'overtime', 'night', 'holiday'] as $k) {
            $v[$k . '_minutes'] = $calc['ok'] ? $calc[$k] : 0;
        }
        // the break worked out from the span, shown in the row, once the day has an end
        if ($calc['ok'] && $break === '') {
            $v['break_minutes'] = $calc['break'];
            $v['break_auto'] = Rules::autoBreak() ? 1 : 0;
        }
        static::write($user, $date, $v, $row);

        return ['ok' => true, 'time' => $time] + (isset($kept) ? ['kept' => $kept] : []);
    }

    /**
     * Apply for a period: every day of work in it needs a start and an end. The period is locked
     * from then on.
     *
     * @return array{ok: bool, error?: string, days?: string[]}
     * @throws Busy
     */
    public static function apply(int $user, string $month, int $half): array
    {
        return Att::alone($user, function () use ($user, $month, $half) {
            $period = Calc::pick(static::periods($user, $month), $half);
            if (!isset($period)) {
                return ['ok' => false, 'error' => 'not_found'];
            }
            if ($period['locked']) {
                return ['ok' => false, 'error' => 'locked'];
            }
            if ($month > static::lastMonth()) {
                return ['ok' => false, 'error' => 'far'];
            }
            $days = static::within(static::month($user, $month), $period);
            $missing = static::labels(array_filter($days, [static::class, 'lacksTime']));
            if (count($missing) > 0) {
                return ['ok' => false, 'error' => 'missing', 'days' => $missing];
            }
            $values = [
                'user' => $user,
                'period_from' => $period['from'],
                'period_to' => $period['to'],
                'status' => 'applied',
                'applied_at' => now()->format('Y-m-d H:i:s'),
            ];
            // two rows of a period made at once before this version: both, as the approval does
            $rows = static::sameRows($user, $period);
            Guard::app(function () use ($rows, $values) {
                foreach (count($rows) > 0 ? $rows : [Att::table(Att::T_PERIOD)->getValueModel()] as $row) {
                    $row->setValue($values);
                    $row->save();
                }
            });
            static::forget();

            return ['ok' => true];
        });
    }

    /** The last month that can be applied for: the next one. The days of the months after it can be entered. */
    public static function lastMonth(): string
    {
        return date('Y-m', strtotime(now()->format('Y-m') . '-01 +1 month'));
    }

    /** @param array<string, mixed> $day whether it is a day of work without a start or an end */
    public static function lacksTime(array $day): bool
    {
        return in_array($day['kind'], Calc::TIMED, true) && ($day['start'] === '' || $day['end'] === '');
    }

    /**
     * The working days with nothing entered, up to today: a period can be applied for with them,
     * but the person is asked and the approver sees how many.
     *
     * @param array<string, array<string, mixed>> $days
     * @return array<string, array<string, mixed>>
     */
    public static function blank(array $days): array
    {
        $today = now()->format('Y-m-d');

        return array_filter($days, function ($d) use ($today) {
            return $d['kind'] === '' && $d['date'] <= $today;
        });
    }

    /**
     * The days of a period.
     *
     * @param array<string, array<string, mixed>> $days as month() gives them
     * @param array<string, mixed> $period
     * @return array<string, array<string, mixed>>
     */
    public static function within(array $days, array $period): array
    {
        return array_filter($days, function ($d) use ($period) {
            return $d['date'] >= $period['from'] && $d['date'] <= $period['to'];
        });
    }

    /**
     * @param array<string, array<string, mixed>> $days
     * @return string[] "12/1"
     */
    public static function labels(array $days): array
    {
        return array_values(array_map(function ($d) {
            return intval(substr($d['date'], 5, 2)) . '/' . $d['day'];
        }, $days));
    }

    // ---- reading and writing ---------------------------------------------

    /**
     * Read the rows of these people for a month in one query each for the days and the periods;
     * month(), periods() and isLocked() then ask nothing.
     *
     * @param int[] $users
     * @param array{from: string, to: string}|null $only the days of this part only (the periods are read in any case)
     */
    public static function load(array $users, string $month, ?array $only = null): void
    {
        static::loadPeriods($users, $month);
        $users = array_values(array_diff($users, array_keys(static::$days[$month] ?? [])));
        [$from, $to] = [$only['from'] ?? $month . '-01', $only['to'] ?? date('Y-m-t', strtotime($month . '-01'))];
        foreach (array_chunk($users, Orgs::CHUNK) as $chunk) {
            $rows = array_fill_keys($chunk, []);
            foreach (static::between(Att::T_DAY, $chunk, 'work_date', $from, $to)->get() as $row) {
                $v = (array) $row->value;
                $user = Att::person($v['user'] ?? null);
                if (isset($rows[$user])) {
                    $rows[$user][substr(Att::text($v['work_date'] ?? ''), 0, 10)] = $row; // a second row of a day (made outside the app): the last one wins
                }
            }
            static::$days[$month] = (static::$days[$month] ?? []) + $rows;
        }
    }

    /**
     * Read the days of one person for two months, in one query where each one goes through the whole
     * table (SQL Server); elsewhere month() reads each of them by the index.
     */
    public static function loadBoth(int $user, string $month, string $other): void
    {
        if ($month === $other || isset(static::$days[$month][$user]) || isset(static::$days[$other][$user])
            || !Att::readsAll(static::query(Att::T_DAY), Att::T_DAY, 'work_date')) {
            return;
        }
        $query = static::query(Att::T_DAY);
        Att::whereUsersBetween($query, Att::T_DAY, [$user], 'work_date', $month . '-01', date('Y-m-t', strtotime($month . '-01')), $other);
        static::$days[$month][$user] = static::$days[$other][$user] = [];
        foreach ($query->get() as $row) {
            $v = (array) $row->value;
            $date = substr(Att::text($v['work_date'] ?? ''), 0, 10);
            if (Att::person($v['user'] ?? null) === $user && in_array(substr($date, 0, 7), [$month, $other], true)) {
                static::$days[substr($date, 0, 7)][$user][$date] = $row;
            }
        }
    }

    /** @param int[] $users */
    public static function loadPeriods(array $users, string $month): void
    {
        $users = array_values(array_diff($users, array_keys(static::$periods[$month] ?? [])));
        // a period never goes past the end of its month
        [$from, $to] = [$month . '-01', date('Y-m-t', strtotime($month . '-01'))];
        foreach (array_chunk($users, Orgs::CHUNK) as $chunk) {
            $rows = array_fill_keys($chunk, []);
            foreach (static::between(Att::T_PERIOD, $chunk, 'period_from', $from, $to)->get() as $row) {
                $user = Att::person(((array) $row->value)['user'] ?? null);
                if (isset($rows[$user])) {
                    $rows[$user][] = $row;
                }
            }
            static::$periods[$month] = (static::$periods[$month] ?? []) + $rows;
        }
    }

    /** @param int[] $users */
    protected static function between(string $table, array $users, string $column, string $from, string $to)
    {
        $query = static::query($table);
        Att::whereUsersBetween($query, $table, $users, $column, $from, $to);

        return $query;
    }

    /** The rows of a table that are not deleted, the oldest first. */
    protected static function query(string $table)
    {
        return Att::table($table)->getValueModel()->query()->withoutGlobalScopes()->whereNull('deleted_at')->orderBy('id');
    }

    /** @return array<string, CustomValue> the rows of the person in the month, by date */
    protected static function rows(int $user, string $month): array
    {
        static::load([$user], $month);

        return static::$days[$month][$user];
    }

    /** @return CustomValue[] */
    protected static function periodRows(int $user, string $month): array
    {
        static::loadPeriods([$user], $month);

        return static::$periods[$month][$user];
    }

    /**
     * All rows of a person for exactly this period: two when two requests at once made them.
     *
     * @param array<string, mixed> $period
     * @return CustomValue[]
     */
    public static function sameRows(int $user, array $period): array
    {
        return array_values(array_filter(static::periodRows($user, substr($period['from'], 0, 7)), function ($row) use ($period) {
            return static::range($row) === [$period['from'], $period['to']];
        }));
    }

    /**
     * All rows of a person whose days are in this period, also of another closing unit.
     *
     * @param array<string, mixed> $period
     * @return CustomValue[]
     */
    public static function touching(int $user, array $period): array
    {
        return array_values(array_filter(static::periodRows($user, substr($period['from'], 0, 7)), function ($row) use ($period) {
            [$from, $to] = static::range($row);

            return $from <= $period['to'] && $to >= $period['from'];
        }));
    }

    /** The rows read before are read again: something was written. */
    public static function forget(): void
    {
        static::$days = [];
        static::$periods = [];
    }

    /** @param array<string, mixed> $values */
    protected static function write(int $user, string $date, array $values, ?CustomValue $row): void
    {
        if (!isset($row)) {
            $row = Att::table(Att::T_DAY)->getValueModel();
        }
        $row->setValue(array_merge((array) $row->value, $values, ['user' => $user, 'work_date' => $date]));
        Guard::app(function () use ($row) {
            $row->save();
        });
        static::forget();
    }
}
