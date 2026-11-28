<?php

namespace App\Plugins\ExmentPM;

/**
 * Repeats written in plain words, for the quick add (QuickAddParser):
 *
 *   毎日 / 平日毎日 / 毎週月曜 / 毎週月・水 / 隔週金曜 / 3日ごと
 *   毎月1日 / 毎月末 / 毎月第2火曜 / 毎月最終金曜 / 毎年4/1
 *   every day / every weekday / every monday / every mon, wed / every other week
 *   every 3 days / every month on the 1st / every 2nd tuesday / every last friday / every apr 1
 *
 * A repeat is read into the fields of the schedule form (PortalSchedule::buildRule: kind,
 * interval, weekdays, by, monthday, nth, weekday, month), so it is the same rule a project's
 * recurring schedule keeps, and its dates are PortalRrule's. Nothing new is stored: the quick
 * add saves it as the issue's own recurrence (PortalRecurrence, when its five kinds say exactly
 * the same) or as a recurring schedule of the project (PortalSchedule).
 *
 * What neither can say (after it is done, every hour, the 5th Tuesday, a date that does not
 * exist) is an error, never a nearby rule. Plain PHP: no Exment, no database.
 */
class QuickAddRepeat
{
    const DAYS = ['MO', 'TU', 'WE', 'TH', 'FR', 'SA', 'SU'];
    const JA_DAYS = ['月' => 'MO', '火' => 'TU', '水' => 'WE', '木' => 'TH', '金' => 'FR', '土' => 'SA', '日' => 'SU'];
    const WEEKDAYS = ['MO', 'TU', 'WE', 'TH', 'FR'];

    /** The errors a repeat can have (the lang keys quick.rep_err_<code>). */
    const ERRORS = ['after_done', 'hourly', 'nth', 'no_date', 'unknown', 'never'];

    /** The days looked ahead for the first date (a 29 February is at most 8 years away). */
    const LOOK_AHEAD_DAYS = 3000;

    // ---- Japanese ------------------------------------------------------------------------

    /** Whether a word may start a Japanese repeat (毎…, 隔週, 平日毎日, 3日ごと, 完了から…). */
    public static function startsJa(string $s): bool
    {
        return preg_match('/^(毎|隔|平日|(完了|終わって|済んで)(後|から|したら|して)|\d{1,3}(日|週間?|か月|ヶ月|カ月|ヵ月|ケ月|箇月|年|時間|分)(ごと|毎|おき))/u', $s) === 1;
    }

    /**
     * A Japanese repeat that is the whole of $s, with a time after it (毎週月曜10時) and から / に
     * at the end. Null when $s is not one.
     *
     * @return array{0: array<string, mixed>, 1: ?string}|null the form (or ['error' => code]), the time
     */
    public static function ja(string $s, \DateTimeImmutable $today): ?array
    {
        if (!static::startsJa($s)) {
            return null;
        }
        if (preg_match('/^(完了|終わって|済んで)(後|から|したら|して)/u', $s)) {
            return [['error' => 'after_done'], null];
        }
        $s = strval(preg_replace('/(から|より|に|は)$/u', '', $s));
        $time = null;
        if (preg_match('/^(.+?)((?:午前|午後)?\d{1,2}時(?:半|\d{1,2}分)?|\d{1,2}:\d{2})$/u', $s, $m)) {
            $t = static::timeJa($m[2]);
            if ($t !== null) {
                $time = $t;
                $s = $m[1];
            }
        }
        $form = static::jaRule($s, $today);

        return $form === null ? null : [$form, $time];
    }

    /**
     * The rule part of a Japanese repeat (no time, no particle).
     *
     * @return array<string, mixed>|null
     */
    protected static function jaRule(string $s, \DateTimeImmutable $today): ?array
    {
        if (preg_match('/^(毎時|毎分|\d{1,3}(時間|分)(ごと|毎|おき))/u', $s)) {
            return ['error' => 'hourly'];
        }
        if ($s === '毎日') {
            return ['kind' => 'daily', 'interval' => 1];
        }
        if (in_array($s, ['平日毎日', '毎平日', '平日は毎日', '毎日平日', '平日のみ毎日', '平日'], true)) {
            return ['kind' => 'weekly', 'interval' => 1, 'weekdays' => self::WEEKDAYS];
        }
        if ($s === '隔日') {
            return ['kind' => 'daily', 'interval' => 2];
        }
        if (preg_match('/^(\d{1,3})日(ごと|毎|おき)$/u', $s, $m)) {
            return static::every('daily', intval($m[1]), $m[2]);
        }
        // weekly: 毎週, 毎週月曜, 毎週月・水, 隔週金曜, 2週間ごとの火曜
        if (preg_match('/^(毎週|隔週|(\d{1,2})週間?(ごと|毎|おき))(?:の)?(.*)$/u', $s, $m)) {
            $f = $m[1] === '毎週' ? ['kind' => 'weekly', 'interval' => 1] : ($m[1] === '隔週' ? ['kind' => 'weekly', 'interval' => 2] : static::every('weekly', intval($m[2]), $m[3]));
            if (isset($f['error'])) {
                return $f;
            }
            if ($m[4] === '') {
                $f['weekdays'] = [self::DAYS[intval($today->format('N')) - 1]];

                return $f;
            }
            if (preg_match('/^(平日|平日のみ)$/u', $m[4])) {
                $f['weekdays'] = self::WEEKDAYS;

                return $f;
            }
            $days = static::jaDays($m[4]);
            if ($days === null) {
                return null;
            }
            $f['weekdays'] = $days;

            return $f;
        }
        // monthly: 毎月, 毎月1日, 毎月末, 毎月第2火曜, 毎月最終金曜, 隔月15日, 3か月ごとの1日
        if (preg_match('/^(毎月|隔月|(\d{1,2})(?:か月|ヶ月|カ月|ヵ月|ケ月|箇月)(ごと|毎|おき))(?:の)?(.*)$/u', $s, $m)) {
            $f = $m[1] === '毎月' ? ['kind' => 'monthly', 'interval' => 1] : ($m[1] === '隔月' ? ['kind' => 'monthly', 'interval' => 2] : static::every('monthly', intval($m[2]), $m[3]));
            if (isset($f['error'])) {
                return $f;
            }
            if ($m[4] === '') {
                return $f + ['by' => 'day', 'monthday' => intval($today->format('j'))];
            }
            $day = static::jaMonthDay($m[4]);

            return $day === null ? null : (isset($day['error']) ? $day : $f + $day);
        }
        // yearly: 毎年, 毎年4/1, 毎年4月1日, 毎年3月末, 毎年11月第3木曜
        if (preg_match('/^毎年(?:の)?(.*)$/u', $s, $m)) {
            $f = ['kind' => 'yearly', 'interval' => 1];
            if ($m[1] === '') {
                return $f + ['month' => intval($today->format('n')), 'by' => 'day', 'monthday' => intval($today->format('j'))];
            }
            if (preg_match('/^(\d{1,2})(?:\/|月)(\d{1,2})日?$/u', $m[1], $d)) {
                $mo = intval($d[1]);
                $dd = intval($d[2]);
                // 2028 has a 29 February
                if (!checkdate($mo, $dd, 2028)) {
                    return ['error' => 'no_date'];
                }

                return $f + ['month' => $mo, 'by' => 'day', 'monthday' => $dd];
            }
            if (preg_match('/^(\d{1,2})月(?:の)?(.+)$/u', $m[1], $d) && intval($d[1]) >= 1 && intval($d[1]) <= 12) {
                $day = static::jaMonthDay($d[2]);
                if ($day === null) {
                    return null;
                }

                return isset($day['error']) ? $day : $f + ['month' => intval($d[1])] + $day;
            }

            return null;
        }
        return null;
    }

    /**
     * The day of a month: 1日, 末, 末日, 最終日, 第2火曜, 最終金曜.
     *
     * @return array<string, mixed>|null
     */
    protected static function jaMonthDay(string $s): ?array
    {
        if (preg_match('/^(\d{1,2})日$/u', $s, $m)) {
            $d = intval($m[1]);

            return ($d >= 1 && $d <= 31) ? ['by' => 'day', 'monthday' => $d] : ['error' => 'no_date'];
        }
        if (in_array($s, ['末', '末日', '最終日', '月末'], true)) {
            return ['by' => 'day', 'monthday' => -1];
        }
        if (preg_match('/^(?:第(\d{1,2})|(最終|最後の?))([月火水木金土日])(?:曜日|曜)?$/u', $s, $m)) {
            $n = $m[1] !== '' ? intval($m[1]) : -1;
            if ($n === 0 || $n > 4) {
                return ['error' => 'nth'];
            }

            return ['by' => 'nth', 'nth' => $n, 'weekday' => self::JA_DAYS[$m[3]]];
        }

        return null;
    }

    /**
     * Days of the week: 月曜, 月・水, 月水金, 月曜と木曜, 土日.
     *
     * @return array<int, string>|null
     */
    protected static function jaDays(string $s): ?array
    {
        if (!preg_match('/^[月火水木金土日](?:曜日|曜)?(?:(?:[・、,，\/と]|及び)?[月火水木金土日](?:曜日|曜)?)*$/u', $s)) {
            return null;
        }
        // 曜日 counts its 日 once: take the weekday characters that are not the 日 of 曜日
        $clean = strval(preg_replace('/曜日?/u', '', $s));
        $out = [];
        foreach (preg_split('//u', $clean, -1, PREG_SPLIT_NO_EMPTY) ?: [] as $c) {
            if (isset(self::JA_DAYS[$c])) {
                $out[] = self::JA_DAYS[$c];
            }
        }

        return empty($out) ? null : static::sortDays($out);
    }

    /** n days / weeks / months: ごと and 毎 are every n, おき skips n (1日おき is every 2 days). */
    protected static function every(string $kind, int $n, string $how): array
    {
        $interval = $how === 'おき' ? $n + 1 : $n;
        if ($interval < 1 || $interval > 99) {
            return ['error' => 'unknown'];
        }

        return ['kind' => $kind, 'interval' => $interval];
    }

    /** A Japanese or numeric time: 15時, 午後3時半, 15:30. */
    public static function timeJa(string $s): ?string
    {
        if (preg_match('/^(午前|午後)?(\d{1,2})時(半|(\d{1,2})分)?$/u', $s, $m)) {
            $h = intval($m[2]);
            $min = ($m[3] ?? '') === '半' ? 30 : intval($m[4] ?? 0);
            if (($m[1] ?? '') !== '') {
                if ($h > 12) {
                    return null;
                }
                $h = $m[1] === '午後' ? ($h % 12) + 12 : $h % 12;
            }
        } elseif (preg_match('/^(\d{1,2}):(\d{2})$/', $s, $m)) {
            $h = intval($m[1]);
            $min = intval($m[2]);
        } else {
            return null;
        }
        if ($h > 23 || $min > 59) {
            return null;
        }

        return sprintf('%02d:%02d', $h, $min);
    }

    // ---- English -------------------------------------------------------------------------

    /** The words that start an English repeat. */
    public static function startsEn(string $l): bool
    {
        return in_array($l, ['every', 'every!', 'daily', 'everyday', 'weekly', 'monthly', 'yearly', 'annually', 'biweekly'], true);
    }

    /**
     * An English repeat from $words[$i] on (lower case, no commas).
     *
     * @param array<int, string> $w
     * @return array{0: int, 1: array<string, mixed>}|null words used, the form (or ['error' => code])
     */
    public static function en(array $w, int $i, \DateTimeImmutable $today): ?array
    {
        $n = count($w);
        $at = function (int $k) use ($w, $i, $n) {
            return $i + $k < $n ? $w[$i + $k] : null;
        };
        $first = $at(0);
        if ($first === null || !static::startsEn($first)) {
            return null;
        }
        $todayDay = self::DAYS[intval($today->format('N')) - 1];
        switch ($first) {
            case 'daily':
            case 'everyday':
                return [1, ['kind' => 'daily', 'interval' => 1]];
            case 'weekly':
                return [1, ['kind' => 'weekly', 'interval' => 1, 'weekdays' => [$todayDay]]];
            case 'biweekly':
                return [1, ['kind' => 'weekly', 'interval' => 2, 'weekdays' => [$todayDay]]];
            case 'monthly':
                return [1, ['kind' => 'monthly', 'interval' => 1, 'by' => 'day', 'monthday' => intval($today->format('j'))]];
            case 'yearly':
            case 'annually':
                return [1, ['kind' => 'yearly', 'interval' => 1, 'month' => intval($today->format('n')), 'by' => 'day', 'monthday' => intval($today->format('j'))]];
            case 'every!':
                return [1 + static::tailLength($w, $i + 1), ['error' => 'after_done']];
        }

        // every …
        $k = 1;
        $interval = 1;
        $x = $at($k);
        if ($x === 'other') {
            $interval = 2;
            $x = $at(++$k);
        } elseif ($x !== null && preg_match('/^\d{1,3}$/', $x) && static::enDate($w, $i + $k) === null) {
            // every 3 days (but every 1 apr is a date)
            $interval = intval($x);
            $x = $at(++$k);
            if ($interval < 1 || $interval > 99) {
                return [$k + 1, ['error' => 'unknown']];
            }
        }
        if ($x === null) {
            // "every" at the end, "every other" alone: words of the title
            return $k === 1 ? null : [$k, ['error' => 'unknown']];
        }
        $unit = rtrim($x, 's');
        $form = null;
        $used = $k + 1;

        if (in_array($unit, ['hour', 'minute', 'min'], true)) {
            $form = ['error' => 'hourly'];
        } elseif ($unit === 'day') {
            $form = ['kind' => 'daily', 'interval' => $interval];
        } elseif (in_array($unit, ['weekday', 'workday'], true)) {
            $form = $interval === 1 ? ['kind' => 'weekly', 'interval' => 1, 'weekdays' => self::WEEKDAYS] : ['error' => 'unknown'];
        } elseif ($unit === 'week') {
            $form = ['kind' => 'weekly', 'interval' => $interval, 'weekdays' => [$todayDay]];
            if ($at($used) === 'on') {
                [$days, $len] = static::enDays($w, $i + $used + 1);
                if ($days !== null) {
                    $form['weekdays'] = $days;
                    $used += 1 + $len;
                }
            }
        } elseif (static::enDay(explode('/', $x)[0]) !== null) {
            [$days, $len] = static::enDays($w, $i + $k);
            $form = ['kind' => 'weekly', 'interval' => $interval, 'weekdays' => $days];
            $used = $k + $len;
        } elseif ($unit === 'month') {
            $form = ['kind' => 'monthly', 'interval' => $interval, 'by' => 'day', 'monthday' => intval($today->format('j'))];
            $o = $at($used) === 'on' ? $used + 1 : $used;
            if ($at($o) === 'the') {
                $o++;
            }
            if ($o > $used || static::enOrdinal(strval($at($o))) !== null || $at($o) === 'day') {
                $hit = static::enMonthDay($w, $i + $o);
                if ($hit !== null) {
                    [$day, $len] = $hit;
                    $form = isset($day['error']) ? $day : ['kind' => 'monthly', 'interval' => $interval] + $day;
                    $used = $o + $len;
                }
            }
        } elseif ($unit === 'year') {
            $form = ['kind' => 'yearly', 'interval' => $interval, 'month' => intval($today->format('n')), 'by' => 'day', 'monthday' => intval($today->format('j'))];
            $o = $at($used) === 'on' ? $used + 1 : $used;
            $hit = static::enDate($w, $i + $o);
            if ($hit !== null) {
                [$date, $len] = $hit;
                $form = isset($date['error']) ? $date : ['kind' => 'yearly', 'interval' => $interval] + $date;
                $used = $o + $len;
            }
        } elseif (static::enOrdinal($x) !== null || $x === 'last') {
            // every 1st, every 15th, every 2nd tuesday, every last friday, every last day
            $hit = static::enMonthDay($w, $i + $k);
            if ($hit !== null) {
                [$day, $len] = $hit;
                $form = isset($day['error']) ? $day : ['kind' => 'monthly', 'interval' => $interval] + $day;
                $used = $k + $len;
            }
        } else {
            // every apr 1, every 1 apr
            $hit = static::enDate($w, $i + $k);
            if ($hit !== null && $interval === 1) {
                [$date, $len] = $hit;
                $form = isset($date['error']) ? $date : ['kind' => 'yearly', 'interval' => 1] + $date;
                $used = $k + $len;
            }
        }
        if ($form === null) {
            // every file, every time: words of the title; every 2nd blah: a repeat not understood
            $tail = static::tailLength($w, $i + 1);

            return $tail === 0 ? null : [1 + $tail, ['error' => 'unknown']];
        }
        // … of the month, … of every month
        if (($form['kind'] ?? '') === 'monthly' && $at($used) === 'of') {
            $o = $used + 1;
            if (in_array($at($o), ['the', 'every', 'each'], true)) {
                $o++;
            }
            if ($at($o) === 'month') {
                $used = $o + 1;
            }
        }
        // after it is done: not a rule of dates
        if ($at($used) === 'after' && in_array($at($used + 1), ['done', 'completion', 'completed', 'complete', 'completing', 'finishing'], true)) {
            return [$used + 2, ['error' => 'after_done']];
        }

        return [$used, $form];
    }

    /** How many words after a repeat word belong to it, when it could not be read. */
    protected static function tailLength(array $w, int $from): int
    {
        $len = 0;
        for ($j = $from; $j < count($w); $j++) {
            $x = $w[$j];
            if (static::enDay($x) !== null || static::enOrdinal($x) !== null || preg_match('/^\d{1,3}$/', $x)
                || in_array(rtrim($x, 's'), ['day', 'week', 'month', 'year', 'hour', 'minute', 'other', 'weekday', 'workday', 'last', 'on', 'the', 'and', 'of', 'after', 'done'], true)) {
                $len++;
                continue;
            }
            break;
        }

        return $len;
    }

    /**
     * monday, mon and wed, mon, wed, fri, mon/wed
     *
     * @return array{0: ?array<int, string>, 1: int}
     */
    protected static function enDays(array $w, int $from): array
    {
        $days = [];
        $j = $from;
        $len = 0;
        while ($j < count($w)) {
            $parts = explode('/', $w[$j]);
            $ok = true;
            $found = [];
            foreach ($parts as $p) {
                $d = static::enDay($p);
                if ($d === null) {
                    $ok = false;
                    break;
                }
                $found[] = $d;
            }
            if (!$ok) {
                break;
            }
            $days = array_merge($days, $found);
            $j++;
            $len = $j - $from;
            if ($j < count($w) && in_array($w[$j], ['and', '&'], true) && $j + 1 < count($w) && static::enDay($w[$j + 1]) !== null) {
                $j++;
            }
        }

        return [empty($days) ? null : static::sortDays($days), $len];
    }

    protected static function enDay(string $x): ?string
    {
        $map = [
            'mon' => 'MO', 'monday' => 'MO', 'tue' => 'TU', 'tues' => 'TU', 'tuesday' => 'TU',
            'wed' => 'WE', 'weds' => 'WE', 'wednesday' => 'WE', 'thu' => 'TH', 'thur' => 'TH', 'thurs' => 'TH', 'thursday' => 'TH',
            'fri' => 'FR', 'friday' => 'FR', 'sat' => 'SA', 'saturday' => 'SA', 'sun' => 'SU', 'sunday' => 'SU',
        ];
        $x = strtolower($x);
        if (isset($map[$x])) {
            return $map[$x];
        }
        // mondays
        if (substr($x, -1) === 's' && isset($map[substr($x, 0, -1)]) && strlen($x) > 4) {
            return $map[substr($x, 0, -1)];
        }

        return null;
    }

    /** 1st, 2nd, 23rd, first … fifth; last is -1. */
    protected static function enOrdinal(string $x): ?int
    {
        $words = ['first' => 1, 'second' => 2, 'third' => 3, 'fourth' => 4, 'fifth' => 5, 'last' => -1];
        if (isset($words[$x])) {
            return $words[$x];
        }
        if (preg_match('/^(\d{1,2})(st|nd|rd|th)$/', $x, $m)) {
            return intval($m[1]);
        }

        return null;
    }

    /**
     * The 1st, the last day, the 2nd tuesday, day 15.
     *
     * @return array{0: array<string, mixed>, 1: int}|null
     */
    protected static function enMonthDay(array $w, int $from): ?array
    {
        $x = $w[$from] ?? null;
        $y = $w[$from + 1] ?? null;
        if ($x === null) {
            return null;
        }
        if ($x === 'day' && $y !== null && preg_match('/^\d{1,2}$/', $y)) {
            $d = intval($y);

            return [($d >= 1 && $d <= 31) ? ['by' => 'day', 'monthday' => $d] : ['error' => 'no_date'], 2];
        }
        $o = static::enOrdinal($x);
        if ($o === null) {
            return null;
        }
        if ($y !== null && ($wd = static::enDay($y)) !== null) {
            if ($o === 0 || $o > 4) {
                return [['error' => 'nth'], 2];
            }

            return [['by' => 'nth', 'nth' => $o, 'weekday' => $wd], 2];
        }
        if ($o === -1) {
            return $y === 'day' ? [['by' => 'day', 'monthday' => -1], 2] : null;
        }
        if ($y === 'day') {
            // the 1st day
            return [($o >= 1 && $o <= 31) ? ['by' => 'day', 'monthday' => $o] : ['error' => 'no_date'], 2];
        }
        if (preg_match('/^\d/', $x)) {
            return [($o >= 1 && $o <= 31) ? ['by' => 'day', 'monthday' => $o] : ['error' => 'no_date'], 1];
        }

        return null;
    }

    /**
     * apr 1, april 1st, 1 apr, 4/1.
     *
     * @return array{0: array<string, mixed>, 1: int}|null
     */
    protected static function enDate(array $w, int $from): ?array
    {
        $months = [
            'jan' => 1, 'january' => 1, 'feb' => 2, 'february' => 2, 'mar' => 3, 'march' => 3,
            'apr' => 4, 'april' => 4, 'may' => 5, 'jun' => 6, 'june' => 6, 'jul' => 7, 'july' => 7,
            'aug' => 8, 'august' => 8, 'sep' => 9, 'sept' => 9, 'september' => 9,
            'oct' => 10, 'october' => 10, 'nov' => 11, 'november' => 11, 'dec' => 12, 'december' => 12,
        ];
        $x = $w[$from] ?? null;
        $y = $w[$from + 1] ?? null;
        $mo = null;
        $d = null;
        $len = 0;
        if ($x !== null && isset($months[$x]) && $y !== null && preg_match('/^(\d{1,2})(st|nd|rd|th)?$/', $y, $m)) {
            [$mo, $d, $len] = [$months[$x], intval($m[1]), 2];
        } elseif ($x !== null && $y !== null && preg_match('/^(\d{1,2})(st|nd|rd|th)?$/', $x, $m) && isset($months[$y])) {
            [$mo, $d, $len] = [$months[$y], intval($m[1]), 2];
        } elseif ($x !== null && preg_match('#^(\d{1,2})/(\d{1,2})$#', $x, $m)) {
            [$mo, $d, $len] = [intval($m[1]), intval($m[2]), 1];
        }
        if ($mo === null) {
            return null;
        }
        if (!checkdate($mo, $d, 2028)) {
            return [['error' => 'no_date'], $len];
        }

        return [['month' => $mo, 'by' => 'day', 'monthday' => $d], $len];
    }

    // ---- the rule and its dates ------------------------------------------------------------

    /**
     * What a form saves as, from a start date: the RRULE of the schedule form, the first date on
     * or after $start, and the issue's own recurrence when one of its five kinds says exactly the
     * same (null: only a schedule can say it).
     *
     * @param array<string, mixed> $form
     * @return array<string, mixed> rrule, first, simple; or error
     */
    public static function plan(array $form, string $start): array
    {
        if (isset($form['error'])) {
            return ['error' => strval($form['error'])];
        }
        $rule = PortalSchedule::buildRule($form);
        if ($rule === null || $rule === '') {
            return ['error' => 'unknown'];
        }
        $to = (new \DateTimeImmutable($start))->modify('+' . self::LOOK_AHEAD_DAYS . ' day')->format('Y-m-d');
        // every other Friday from a Saturday is the next Friday, and the schedule starts on it: the
        // periods of an interval count from the first date, not from the week (month) of today
        $one = PortalSchedule::buildRule(['interval' => 1] + $form);
        $dates = $one === null ? [] : PortalRrule::between($one, $start, $start, $to);
        if (empty($dates)) {
            return ['error' => 'never'];
        }
        $first = $dates[0];
        $again = PortalRrule::between($rule, $first, $first, $first);
        if ($again !== [$first]) {
            return ['error' => 'never'];
        }

        return ['rrule' => $rule, 'first' => $first, 'simple' => static::simpleKind($form)];
    }

    /**
     * The issue's own recurrence (PortalRecurrence) that makes the same dates, or null.
     *
     * It moves the due date on by whole days, weeks, months or years (a month that has no such
     * day: its last day, and the chain then stays on it), and skips Saturdays and Sundays for
     * weekdays. So: every day, Monday to Friday, one day of the week, a day of the month up to
     * the 28th, a date of the year that every year has.
     *
     * @param array<string, mixed> $form
     */
    public static function simpleKind(array $form): ?string
    {
        if (intval($form['interval'] ?? 1) !== 1) {
            return null;
        }
        switch ($form['kind'] ?? '') {
            case 'daily':
                return 'daily';
            case 'weekly':
                $days = array_values((array) ($form['weekdays'] ?? []));
                if ($days === self::WEEKDAYS) {
                    return 'weekdays';
                }

                return count($days) === 1 ? 'weekly' : null;
            case 'monthly':
                $d = intval($form['monthday'] ?? 0);

                return (($form['by'] ?? 'day') === 'day' && $d >= 1 && $d <= 28) ? 'monthly' : null;
            case 'yearly':
                $d = intval($form['monthday'] ?? 0);
                $mo = intval($form['month'] ?? 0);

                return (($form['by'] ?? 'day') === 'day' && $d >= 1 && checkdate($mo, $d, 2027)) ? 'yearly' : null;
        }

        return null;
    }

    /** @param array<int, string> $days */
    protected static function sortDays(array $days): array
    {
        $days = array_values(array_unique($days));
        usort($days, function ($a, $b) {
            return array_search($a, self::DAYS, true) <=> array_search($b, self::DAYS, true);
        });

        return $days;
    }
}
