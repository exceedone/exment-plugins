<?php

namespace App\Plugins\ExmentAttendance;

/**
 * The arithmetic of a timesheet, without Exment (tools/test-calc.php runs it alone).
 *
 * - hours worked = end − start − time away (中抜け) − break; an end before the start, or with 「退勤は翌日」, is the next day
 * - no break entered: the least the law asks (Labour Standards Act art. 34): none up to 6 hours
 *   at work, 45 minutes up to 8 hours, an hour over that
 * - overtime = what is over 8 hours on a working day
 * - night = the part between 22:00 and 5:00, less the part of the break and of the time away taken then (「うち深夜」)
 * - holiday = the hours worked on a holiday, split at 0:00 (no overtime on top)
 * - what a company decides otherwise is in Rules: no break by itself, the statutory days off only, no split at 0:00
 * - the periods of a month: the 1st to the 15th, and the 16th to the end of the month
 */
class Calc
{
    const DAY_MINUTES = 480;

    const NIGHT_FROM = 22 * 60;

    const NIGHT_TO = 29 * 60; // 5:00 of the next day

    /** Kinds of a day with times. */
    const TIMED = ['work', 'holiday_work'];

    /** Kinds of a day where times may be entered: a day off (paid, substitute, compensatory) with an hour of work too. */
    const WITH_TIMES = ['work', 'holiday_work', 'off', 'paid', 'absent', 'transfer_off', 'comp_off'];

    /** "9:00", "09:00" or "09:00:00" → 540; null for an empty or wrong value. */
    public static function minutes($value): ?int
    {
        $value = is_scalar($value) ? trim(strval($value)) : '';
        if ($value === '' || !preg_match('/^(\d{1,2}):(\d{2})(?::\d{2})?$/', $value, $m)) {
            return null;
        }
        $h = intval($m[1]);
        $i = intval($m[2]);
        if ($h > 23 || $i > 59) {
            return null;
        }

        return $h * 60 + $i;
    }

    /** 540 → "9:00" (null and 0 → ""). */
    public static function hm(?int $minutes): string
    {
        if (!isset($minutes) || $minutes <= 0) {
            return '';
        }

        return intdiv($minutes, 60) . ':' . str_pad(strval($minutes % 60), 2, '0', STR_PAD_LEFT);
    }

    /** "9:00" → "09:00" for an input of type time ("" when empty or wrong). */
    public static function hhmm($value): string
    {
        $m = static::minutes($value);

        return isset($m) ? sprintf('%02d:%02d', intdiv($m, 60), $m % 60) : '';
    }

    /**
     * The hours of a day.
     *
     * $nightBreak is the part of the break taken between 22:00 and 5:00 (「うち深夜」): it is taken off
     * the night hours. $date is the day of the start: with it, a shift past midnight is split at
     * 0:00 and each part counts as holiday only when its own day is a holiday (the start day of a
     * holiday_work, and the next day when it is a day off). The break and the time away are taken
     * off the two parts in proportion to their length. $nightAway is the part of the time away
     * between 22:00 and 5:00.
     *
     * @return array{ok: bool, error?: string, work?: int, overtime?: int, night?: int, holiday?: int, break?: int, away?: int}
     *         error: 'times' (a timed day without a start or an end), 'break' (a break as long as the day or wrong),
     *         'away' (time away too long or wrong), 'night_break' (more than the break or the night),
     *         'night_away' (more than the time away or what is left of the night)
     */
    public static function day(string $kind, $start, $end, $break, $away = '', $nightBreak = '', ?string $date = null, bool $nextDay = false, $nightAway = ''): array
    {
        // a day off of these kinds has times only when some work was done that day (both empty: none)
        $noTimes = trim(strval($start ?? '')) === '' && trim(strval($end ?? '')) === '';
        if (!in_array($kind, static::WITH_TIMES, true) || (!in_array($kind, static::TIMED, true) && $noTimes)) {
            return ['ok' => true, 'work' => 0, 'overtime' => 0, 'night' => 0, 'holiday' => 0, 'break' => 0, 'away' => 0];
        }
        $s = static::minutes($start);
        $e = static::minutes($end);
        if (!isset($s, $e) || ($s === $e && !$nextDay)) {
            return ['ok' => false, 'error' => 'times'];
        }
        // 「退勤は翌日」: the end is on the next day whatever the time (up to 48 hours); without it,
        // an end before the start is the next day
        if ($nextDay || $e < $s) {
            $e += 24 * 60;
        }
        // time away in the middle of the day (中抜け): not work and not a break; the law's break
        // is worked out from the span less the time away
        $a = static::breakMinutes($away);
        if (!isset($a) || $a >= $e - $s) {
            return ['ok' => false, 'error' => 'away'];
        }
        $span = $e - $s - $a;
        $b = trim(strval($break ?? '')) === '' ? (Rules::autoBreak() ? static::autoBreak($span) : 0) : static::breakMinutes($break);
        if (!isset($b) || $b >= $span) {
            return ['ok' => false, 'error' => trim(strval($break ?? '')) === '' ? 'away' : 'break'];
        }
        $work = $span - $b;
        $nightSpan = static::nightSpan($s, $e);
        $nb = static::breakMinutes($nightBreak);
        if (!isset($nb) || $nb > $b || $nb > $nightSpan) {
            return ['ok' => false, 'error' => 'night_break'];
        }
        $na = static::breakMinutes($nightAway);
        if (!isset($na) || $na > $a || $na > $nightSpan - $nb) {
            return ['ok' => false, 'error' => 'night_away'];
        }
        $night = max(0, min($nightSpan - $nb - $na, $work));

        // the part on the start day and the part after 0:00
        $first = min($e, 24 * 60) - $s;
        $work1 = $e > 24 * 60 ? intval(round($work * $first / ($e - $s))) : $work;
        $work2 = $work - $work1;
        $legal = Rules::legalOff();
        $holiday1 = $kind === 'holiday_work' && (!isset($legal, $date) || static::isLegalOff($date, $legal));
        $holiday2 = $holiday1;
        if (isset($date) && Rules::splitsAtMidnight()) {
            $next = date('Y-m-d', strtotime($date . ' +1 day'));
            $holiday2 = isset($legal) ? static::isLegalOff($next, $legal) : static::defaultKind($next) === 'off';
        }
        $holiday = ($holiday1 ? $work1 : 0) + ($holiday2 ? $work2 : 0);

        return ['ok' => true, 'work' => $work, 'overtime' => max(0, $work - $holiday - static::DAY_MINUTES), 'night' => $night, 'holiday' => $holiday, 'break' => $b, 'away' => $a];
    }

    /** @param int[] $legal the weekdays of the statutory days off */
    protected static function isLegalOff(string $date, array $legal): bool
    {
        return in_array(intval(date('w', strtotime($date))), $legal, true) && !CompanyHolidays::isWorkDay($date);
    }

    /** The minutes between 22:00 and 5:00 in a span from $s to $e (minutes from 0:00 of the first day, up to 48 hours). */
    protected static function nightSpan(int $s, int $e): int
    {
        $minutes = 0;
        foreach ([-1, 0, 1] as $k) {
            $minutes += static::overlap($s, $e, static::NIGHT_FROM + $k * 24 * 60, static::NIGHT_TO + $k * 24 * 60);
        }

        return $minutes;
    }

    /** Whether a shift touches the night (22:00 to 5:00). */
    public static function hasNight($start, $end, bool $nextDay = false): bool
    {
        $s = static::minutes($start);
        $span = static::span($start, $end, $nextDay);

        return isset($s, $span) && static::nightSpan($s, $s + $span) > 0;
    }

    /** The minutes from the start to the end (null when a time is missing); for the warning of a long day. */
    public static function span($start, $end, bool $nextDay = false): ?int
    {
        $s = static::minutes($start);
        $e = static::minutes($end);
        if (!isset($s, $e)) {
            return null;
        }

        return $e - $s + (($nextDay || $e < $s) ? 24 * 60 : 0);
    }

    /** The break the law asks for a span at work (start to end): 0, 45 or 60 minutes. */
    public static function autoBreak(int $span): int
    {
        // the hours worked are what counts: 6 h of work need a span over 6 h, 8 h one over 8 h 45 min
        if ($span <= 360) {
            return 0;
        }

        return $span - 45 <= 480 ? 45 : 60;
    }

    /** A break as "1:00" or as minutes ("60"); "" is no break; null when wrong. */
    public static function breakMinutes($value): ?int
    {
        $value = trim(strval($value ?? ''));
        if ($value === '') {
            return 0;
        }
        if (preg_match('/^\d{1,3}$/', $value)) {
            return intval($value);
        }
        if (preg_match('/^(\d{1,2}):(\d{2})$/', $value, $m) && intval($m[2]) < 60) {
            return intval($m[1]) * 60 + intval($m[2]);
        }

        return null;
    }

    protected static function overlap(int $a1, int $a2, int $b1, int $b2): int
    {
        return max(0, min($a2, $b2) - max($a1, $b1));
    }

    /** The period with that half (0: the whole month, 1, 2); the first one when there is none. */
    public static function pick(array $periods, int $half): ?array
    {
        foreach ($periods as $p) {
            if ($p['half'] === $half) {
                return $p;
            }
        }

        return $periods[0] ?? null;
    }

    /**
     * The periods of a month: the 1st–15th and the 16th–end, or the whole month (Rules::closeUnit).
     *
     * @return array<int, array{from: string, to: string, half: int}>
     */
    public static function periods(string $month): array
    {
        $first = \DateTimeImmutable::createFromFormat('!Y-m', $month);
        if ($first === false) {
            return [];
        }
        $last = $first->modify('last day of this month');
        if (Rules::closeUnit($month) === 'month') {
            return [['from' => $first->format('Y-m-01'), 'to' => $last->format('Y-m-d'), 'half' => 0]];
        }

        return [
            ['from' => $first->format('Y-m-01'), 'to' => $first->format('Y-m-15'), 'half' => 1],
            ['from' => $first->format('Y-m-16'), 'to' => $last->format('Y-m-d'), 'half' => 2],
        ];
    }

    /**
     * A place from the browser (Geolocation API): latitude, longitude and accuracy in metres, or
     * null when it is missing or out of range.
     *
     * @return array{lat: string, lng: string, accuracy: int}|null
     */
    public static function place($lat, $lng, $accuracy): ?array
    {
        if (!is_numeric($lat) || !is_numeric($lng)) {
            return null;
        }
        $lat = floatval($lat);
        $lng = floatval($lng);
        if ($lat < -90 || $lat > 90 || $lng < -180 || $lng > 180) {
            return null;
        }
        $acc = is_numeric($accuracy) ? max(0, min(100000, intval(round(floatval($accuracy))))) : 0;

        return ['lat' => number_format($lat, 7, '.', ''), 'lng' => number_format($lng, 7, '.', ''), 'accuracy' => $acc];
    }

    /** The distance in metres between two points (haversine; the earth as a ball of 6,371 km). */
    public static function distance(float $lat1, float $lng1, float $lat2, float $lng2): float
    {
        $r = 6371000.0;
        $p1 = deg2rad($lat1);
        $p2 = deg2rad($lat2);
        $a = sin(($p2 - $p1) / 2) ** 2 + cos($p1) * cos($p2) * sin(deg2rad($lng2 - $lng1) / 2) ** 2;

        return 2 * $r * asin(min(1.0, sqrt($a)));
    }

    /** 850 m, 1.2 km, 35 km */
    public static function meters(float $m): string
    {
        if ($m < 1000) {
            return intval(round($m)) . ' m';
        }

        return ($m < 10000 ? number_format($m / 1000, 1) : number_format($m / 1000)) . ' km';
    }

    /** The kind a day starts with: off on the weekly days off of the company (Saturdays and Sundays unless set), national holidays and days off of the company. */
    public static function defaultKind(string $date): string
    {
        $w = intval(date('w', strtotime($date)));

        if (CompanyHolidays::isWorkDay($date)) {
            return '';
        }

        return (in_array($w, CompanyHolidays::weeklyOff(), true) || static::holidayName($date) !== null) ? 'off' : '';
    }

    /** The name of a national holiday or of a day off of the company; null on other days. */
    public static function holidayName(string $date): ?string
    {
        // a day made a working day (出勤日) for the department is not a holiday for its people
        if (CompanyHolidays::isWorkDay($date)) {
            return null;
        }

        return CompanyHolidays::name($date) ?? JapaneseHolidays::name($date);
    }
}
