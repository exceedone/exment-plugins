<?php

namespace App\Plugins\ExmentAttendance;

use Exceedone\Exment\Model\CustomValue;

/**
 * The timesheet of one person: reading a month, saving what was entered, the clock-in and
 * clock-out buttons and the application of a period.
 *
 * Everything is the person's own: every query is narrowed to the user id of the person, so the
 * permissions of Exment on the tables are not needed (and not widened) to use the app. A period
 * applied for or approved is locked: nothing in it is written.
 */
class Timesheet
{
    /** The days of a month, by date, each with the values the screen shows. */
    public static function month(int $user, string $month): array
    {
        CompanyHolidays::forUser($user);
        $periods = static::periods($user, $month);
        $rows = static::rows($user, $month);
        $days = [];
        $first = new \DateTimeImmutable($month . '-01');
        $count = intval($first->format('t'));
        for ($d = 1; $d <= $count; $d++) {
            $date = $first->format('Y-m-') . str_pad(strval($d), 2, '0', STR_PAD_LEFT);
            $v = isset($rows[$date]) ? (array) $rows[$date]->value : [];
            $period = $d <= 15 ? $periods[0] : ($periods[1] ?? $periods[0]);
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
                'break' => isset($v['break_minutes']) && $v['break_minutes'] !== '' ? Calc::hm(intval($v['break_minutes'])) ?: '0' : '',
                'night_break' => !empty($v['night_break_minutes']) ? Calc::hm(intval($v['night_break_minutes'])) : '',
                'away' => !empty($v['away_minutes']) ? Calc::hm(intval($v['away_minutes'])) : '',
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
                'locked' => $period['locked'],
            ];
        }

        return $days;
    }

    /**
     * The two periods of the month with their state.
     *
     * @return array<int, array{from: string, to: string, half: int, status: string, locked: bool, id: int|null, reason: string}>
     */
    public static function periods(int $user, string $month): array
    {
        $result = [];
        foreach (Calc::periods($month) as $p) {
            $row = static::periodRow($user, $p['from']);
            $status = isset($row) ? strval(array_get((array) $row->value, 'status', 'draft')) : 'draft';
            $result[] = $p + [
                'status' => $status,
                'locked' => in_array($status, ['applied', 'approved'], true),
                'id' => isset($row) ? intval($row->id) : null,
                'reason' => $status === 'returned' ? strval(array_get((array) $row->value, 'return_reason', '')) : '',
            ];
        }

        return $result;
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
     * Save the rows entered for a month. Only the days of a period that is not locked are written;
     * a day with nothing in it and no row is left without a row.
     *
     * @param array<string, array<string, string>> $input date => [kind, start, end, break, night_break, away, note]
     * @return array{ok: bool, errors: array<string, string>, saved: int}
     */
    public static function save(int $user, string $month, array $input): array
    {
        CompanyHolidays::forUser($user);
        $periods = static::periods($user, $month);
        $rows = static::rows($user, $month);
        $errors = [];
        $writes = [];
        foreach ($input as $date => $in) {
            $date = strval($date);
            if (strpos($date, $month . '-') !== 0 || !checkdate(intval(substr($date, 5, 2)), intval(substr($date, 8, 2)), intval(substr($date, 0, 4)))) {
                continue;
            }
            $period = intval(substr($date, 8, 2)) <= 15 ? $periods[0] : ($periods[1] ?? $periods[0]);
            if ($period['locked']) {
                continue;
            }
            $kind = strval($in['kind'] ?? '');
            if ($kind !== '' && !isset(Schema::KINDS[$kind])) {
                continue;
            }
            $start = Calc::hhmm($in['start'] ?? '');
            $end = Calc::hhmm($in['end'] ?? '');
            $break = trim(strval($in['break'] ?? ''));
            $away = trim(strval($in['away'] ?? ''));
            $nightBreak = trim(strval($in['night_break'] ?? ''));
            $nextDay = !empty($in['next_day']);
            $note = mb_substr(trim(strval($in['note'] ?? '')), 0, 200);
            if (!in_array($kind, Calc::WITH_TIMES, true)) {
                $start = $end = $break = $away = $nightBreak = '';
                $nextDay = false;
            }
            // a day left as it starts (empty, or "off" on a weekend or holiday) needs no row
            $untouched = ($kind === '' || $kind === Calc::defaultKind($date)) && $note === '' && $start === '' && $end === '';
            if ($untouched && !isset($rows[$date])) {
                continue;
            }
            $calc = Calc::day($kind, $start, $end, $break, $away, $nightBreak, $date, $nextDay);
            if (!$calc['ok']) {
                // a day of work being entered (no end yet) is kept as it is, without hours
                if (!($calc['error'] === 'times' && $start !== '' && $end === '')) {
                    $errors[$date] = Att::trans('error.' . $calc['error']);
                    continue;
                }
                $calc = ['work' => 0, 'overtime' => 0, 'night' => 0, 'holiday' => 0, 'break' => null];
            }
            $writes[$date] = [
                'kind' => $kind,
                'start_time' => $start !== '' ? $start . ':00' : null,
                'end_time' => $end !== '' ? $end . ':00' : null,
                'end_next_day' => $nextDay ? 1 : 0,
                // a day off with no times (paid, substitute, compensatory) has no break either
                'break_minutes' => in_array($kind, Calc::WITH_TIMES, true) && ($start !== '' || $end !== '') ? ($break === '' ? $calc['break'] : Calc::breakMinutes($break)) : null,
                'night_break_minutes' => in_array($kind, Calc::WITH_TIMES, true) && $nightBreak !== '' ? Calc::breakMinutes($nightBreak) : null,
                'away_minutes' => in_array($kind, Calc::WITH_TIMES, true) && $away !== '' ? Calc::breakMinutes($away) : null,
                'work_minutes' => $calc['work'],
                'overtime_minutes' => $calc['overtime'],
                'night_minutes' => $calc['night'],
                'holiday_minutes' => $calc['holiday'],
                'note' => $note,
            ];
        }
        if (count($errors) > 0) {
            return ['ok' => false, 'errors' => $errors, 'saved' => 0];
        }
        foreach ($writes as $date => $values) {
            static::write($user, $date, $values, $rows[$date] ?? null);
        }

        return ['ok' => true, 'errors' => [], 'saved' => count($writes)];
    }

    /**
     * The day a punch now belongs to: today, or yesterday when today has nothing yet and the shift
     * of yesterday was begun and not ended (a night shift clocked out after midnight). A locked
     * yesterday is not reopened.
     */
    public static function shiftDay(int $user): string
    {
        CompanyHolidays::forUser($user);
        $now = now();
        $today = $now->format('Y-m-d');
        $v = static::value($user, $today);
        if (!empty($v['punch_in']) || !empty($v['start_time'])) {
            return $today;
        }
        $prev = $now->copy()->subDay();
        $date = $prev->format('Y-m-d');
        $pv = static::value($user, $date);
        $periods = static::periods($user, $prev->format('Y-m'));
        $locked = (intval($prev->format('d')) <= 15 ? $periods[0] : ($periods[1] ?? $periods[0]))['locked'];
        if (!$locked && (!empty($pv['punch_in']) || !empty($pv['start_time'])) && empty($pv['punch_out']) && empty($pv['end_time'])) {
            return $date;
        }

        return $today;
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
     * @return array{ok: bool, error?: string, time?: string}
     */
    public static function punch(int $user, string $type, string $ip, ?array $place = null, bool $mobile = false): array
    {
        CompanyHolidays::forUser($user);
        $now = now();
        $date = $now->format('Y-m-d');
        $month = $now->format('Y-m');
        $periods = static::periods($user, $month);
        if ((intval($now->format('d')) <= 15 ? $periods[0] : ($periods[1] ?? $periods[0]))['locked']) {
            return ['ok' => false, 'error' => 'locked'];
        }
        $row = static::rows($user, $month)[$date] ?? null;
        $v = isset($row) ? (array) $row->value : [];
        $time = $now->format('H:i');
        if ($type === 'in') {
            if (!empty($v['punch_in'])) {
                return ['ok' => false, 'error' => 'already_in'];
            }
            $v['punch_in'] = $time . ':00';
            if (empty($v['start_time'])) {
                $v['start_time'] = $time . ':00';
            }
            if (!in_array(strval($v['kind'] ?? ''), array_merge(Calc::TIMED, ['paid', 'transfer_off', 'comp_off']), true)) {
                $v['kind'] = Calc::defaultKind($date) === 'off' ? 'holiday_work' : 'work';
            }
        } else {
            // past midnight: the shift begun the day before and not ended yet (shiftDay)
            if ($date !== static::shiftDay($user)) {
                $date = static::shiftDay($user);
                $row = static::rows($user, substr($date, 0, 7))[$date] ?? null;
                $v = (array) $row->value;
            }
            if (empty($v['punch_in']) && empty($v['start_time'])) {
                return ['ok' => false, 'error' => 'not_in'];
            }
            $v['punch_out'] = $time . ':00';
            if (empty($v['end_time'])) {
                $v['end_time'] = $time . ':00';
                // clocked out on a later day than the start (a night shift past midnight)
                $v['end_next_day'] = $date !== $now->format('Y-m-d') ? 1 : 0;
            }
        }
        $v['punch_ip'] = mb_substr($ip, 0, 64);
        // where the button was pressed (a phone): kept only when the browser gave it; none is no place
        foreach (['lat', 'lng', 'accuracy'] as $k) {
            $v['punch_' . $type . '_' . $k] = isset($place) ? $place[$k] : null;
        }
        // in which registered place (screen 16), judged now and kept: empty without a place or with none registered
        // what the place of the punch was (screen 16). From the phone page a punch without a place is
        // 範囲外 (the phone did not give it); from the PC, no place is asked, so nothing is kept.
        if (isset($place)) {
            $v['punch_' . $type . '_area'] = Places::judge(floatval($place['lat']), floatval($place['lng']), $place['accuracy']);
            // the address from the GSI (only the point is sent); empty when it does not answer
            $v['punch_' . $type . '_address'] = Geocoder::address(floatval($place['lat']), floatval($place['lng']));
        } else {
            $v['punch_' . $type . '_area'] = $mobile ? Places::NO_POINT : null;
            $v['punch_' . $type . '_address'] = null;
        }
        $calc = Calc::day(strval($v['kind'] ?? ''), $v['start_time'] ?? '', $v['end_time'] ?? '', strval($v['break_minutes'] ?? ''), strval($v['away_minutes'] ?? ''), strval($v['night_break_minutes'] ?? ''), $date, !empty($v['end_next_day']));
        foreach (['work', 'overtime', 'night', 'holiday'] as $k) {
            $v[$k . '_minutes'] = $calc['ok'] ? $calc[$k] : 0;
        }
        // the break worked out from the span, shown in the row, once the day has an end
        if ($calc['ok'] && (!isset($v['break_minutes']) || $v['break_minutes'] === '' || $v['break_minutes'] === null)) {
            $v['break_minutes'] = $calc['break'];
        }
        static::write($user, $date, $v, $row);

        return ['ok' => true, 'time' => $time];
    }

    /**
     * Apply for a period: every day of work in it needs a start and an end. The period is locked
     * from then on.
     *
     * @return array{ok: bool, error?: string, days?: string[]}
     */
    public static function apply(int $user, string $month, int $half): array
    {
        $periods = static::periods($user, $month);
        $period = Calc::pick($periods, $half);
        if (!isset($period)) {
            return ['ok' => false, 'error' => 'not_found'];
        }
        if ($period['locked']) {
            return ['ok' => false, 'error' => 'locked'];
        }
        $missing = [];
        foreach (static::month($user, $month) as $date => $d) {
            if ($date < $period['from'] || $date > $period['to']) {
                continue;
            }
            if (in_array($d['kind'], Calc::TIMED, true) && ($d['start'] === '' || $d['end'] === '')) {
                $missing[] = intval(substr($date, 5, 2)) . '/' . $d['day'];
            }
        }
        if (count($missing) > 0) {
            return ['ok' => false, 'error' => 'missing', 'days' => $missing];
        }
        $table = Att::table(Att::T_PERIOD);
        $row = isset($period['id']) ? $table->getValueModel()->query()->withoutGlobalScopes()->whereKey($period['id'])->first() : null;
        if (!isset($row)) {
            $row = $table->getValueModel();
        }
        $row->setValue([
            'user' => $user,
            'period_from' => $period['from'],
            'period_to' => $period['to'],
            'status' => 'applied',
            'applied_at' => now()->format('Y-m-d H:i:s'),
        ]);
        $row->save();

        return ['ok' => true];
    }

    // ---- reading and writing ---------------------------------------------

    /** @return array<string, CustomValue> the rows of the person in the month, by date */
    protected static function rows(int $user, string $month): array
    {
        $table = Att::table(Att::T_DAY);
        $first = $month . '-01';
        $last = date('Y-m-t', strtotime($first));
        $date = Att::key(Att::T_DAY, 'work_date');
        $result = [];
        foreach ($table->getValueModel()->query()->withoutGlobalScopes()
            ->whereNull('deleted_at')
            ->where(Att::key(Att::T_DAY, 'user'), $user)
            ->where($date, '>=', $first)->where($date, '<=', $last)
            ->orderBy('id')->get() as $row) {
            $d = substr(strval(array_get((array) $row->value, 'work_date')), 0, 10);
            $result[$d] = $row; // a second row of a day (made outside the app): the last one wins
        }

        return $result;
    }

    protected static function periodRow(int $user, string $from): ?CustomValue
    {
        $table = Att::table(Att::T_PERIOD);

        return $table->getValueModel()->query()->withoutGlobalScopes()
            ->whereNull('deleted_at')
            ->where(Att::key(Att::T_PERIOD, 'user'), $user)
            ->where(Att::key(Att::T_PERIOD, 'period_from'), $from)
            ->orderByDesc('id')->first();
    }

    /** @param array<string, mixed> $values */
    protected static function write(int $user, string $date, array $values, ?CustomValue $row): void
    {
        if (!isset($row)) {
            $row = Att::table(Att::T_DAY)->getValueModel();
        }
        $row->setValue(array_merge((array) $row->value, $values, ['user' => $user, 'work_date' => $date]));
        $row->save();
    }
}
