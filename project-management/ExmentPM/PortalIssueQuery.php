<?php

namespace App\Plugins\ExmentPM;

/**
 * The project list's filters and sort on the server, for a paged project whose rows are still being read
 * (exment.pmportal.paged_issues): the same rows, in the same order, as the list of the page finds among all
 * of them (list.js filteredIssues and sortCmp).
 *
 * The page sends its conditions already worked out (list.js pagedQuery): the statuses that match, the rank of
 * each value of the sorted column as the page orders them (its collation of the names), the reader's day
 * and time. What is left here is the same test of each row. Plain PHP: tools/test-pm-paged-query.js runs it
 * beside the page's own script and compares.
 *
 * The rows are the list's rows as issueRowsWith builds them (not packed).
 */
final class PortalIssueQuery
{
    /** the columns sorted on the server; the others (a custom attribute) stay on the page */
    const SORTS = ['key', 'ty', 'pr', 'st', 'df', 'sd', 'dd', 'pg', 'up', 'as', 'sa', 'mg', 'rv', 'ms', 'cat', 'subject', 'al'];

    /** the columns sorted by the page's rank of their value (the value: the first of a list) */
    const RANKED = ['ty', 'pr', 'st', 'df', 'as', 'sa', 'mg', 'rv', 'ms', 'cat'];

    /**
     * Whether the query can be answered here (a collation of the subjects needs intl).
     *
     * @param array<string, mixed> $q
     */
    public static function supported(array $q): bool
    {
        $by = strval($q['by'] ?? 'dd');
        if (!in_array($by, self::SORTS, true)) {
            return false;
        }

        return !in_array($by, ['subject', 'al'], true) || class_exists('\Collator');
    }

    /**
     * The rows that match, in the list's order.
     *
     * @param array<int, array<string, mixed>> $rows
     * @param array<string, mixed> $q the conditions (list.js pagedQuery)
     * @param string $keyPrefix the project's key, as the page's row_pack (the key of a row: <prefix>-<id>)
     * @return array<int, array<string, mixed>>
     */
    public static function run(array $rows, array $q, string $keyPrefix): array
    {
        $out = [];
        foreach ($rows as $row) {
            $row = self::complete($row, $keyPrefix);
            if (self::matches($row, $q)) {
                $out[] = $row;
            }
        }
        self::sort($out, $q);

        return $out;
    }

    /**
     * What the page puts back into a packed row (core.js unpackRows): the key and the time shown.
     *
     * @param array<string, mixed> $row
     * @return array<string, mixed>
     */
    public static function complete(array $row, string $keyPrefix): array
    {
        if (!array_key_exists('key', $row) || $row['key'] === null) {
            $row['key'] = $keyPrefix . '-' . strval($row['id']);
        }
        if (!array_key_exists('up', $row) || $row['up'] === null) {
            $ua = strval($row['ua'] ?? '');
            $row['up'] = $ua !== '' ? str_replace('-', '/', substr($ua, 0, 16)) : '';
        }

        return $row;
    }

    /**
     * @param array<string, mixed> $i
     * @param array<string, mixed> $q
     */
    public static function matches(array $i, array $q): bool
    {
        $me = strval($q['me'] ?? '');
        $done = array_flip(array_map('strval', (array) ($q['done'] ?? [])));
        switch (strval($q['q'] ?? '')) {
            case 'mine':
                if ($me === '' || !in_array($me, self::strs($i['as'] ?? []), true)) {
                    return false;
                }
                break;
            case 'overdue':
                if (isset($done[strval($i['st'] ?? '')]) || !self::dueOver($i, $q)) {
                    return false;
                }
                break;
            case 'soon':
                if (isset($done[strval($i['st'] ?? '')]) || empty($i['dd']) || self::dueOver($i, $q)) {
                    return false;
                }
                $d = self::daysTo(strval($i['dd']), strval($q['today'] ?? ''));
                if ($d === null || $d < 0 || $d > 1) {
                    return false;
                }
                break;
            case 'created':
                if ($me === '' || strval($i['by'] ?? '') !== $me) {
                    return false;
                }
                break;
            case 'watch':
                if (empty($i['my_watch'])) {
                    return false;
                }
                break;
            case 'unread':
                if (empty($i['unread'])) {
                    return false;
                }
                break;
            case 'review':
                if (empty($i['my_rv'])) {
                    return false;
                }
                break;
        }
        // the statuses that match (a status of the project's list, or the one asked for), and whether one
        // the list does not know does (完了以外)
        if (isset($q['st']) && is_array($q['st'])) {
            $st = strval($i['st'] ?? '');
            $in = array_map('strval', (array) ($q['st']['in'] ?? []));
            $known = array_map('strval', (array) ($q['st']['known'] ?? []));
            if (in_array($st, $known, true) ? !in_array($st, $in, true) : empty($q['st']['other'])) {
                return false;
            }
        }
        foreach (['as' => 'as', 'ty' => 'ty', 'pr' => 'pr', 'ms' => 'ms', 'cat' => 'cat'] as $f => $k) {
            $want = strval($q[$f] ?? '');
            if ($want !== '' && !self::has($want, is_array($i[$k] ?? null) ? $i[$k] : [$i[$k] ?? null])) {
                return false;
            }
        }
        $rd = strval($q['rd'] ?? '');
        if (($rd === 'unread' && empty($i['unread'])) || ($rd === 'read' && !empty($i['unread']))) {
            return false;
        }
        $rl = strval($q['rl'] ?? '');
        if ($rl !== '' && !self::rlMatch($i, $rl)) {
            return false;
        }
        $df = strval($q['df'] ?? '');
        if ($df !== '' && strval($i['df'] ?? '') !== $df) {
            return false;
        }
        // the keyword as the page writes it in small letters
        $kw = strval($q['kw'] ?? '');
        if ($kw !== '') {
            $text = self::lower(strval($i['key'] ?? '') . ' ' . strval($i['ik'] ?? '') . ' ' . strval($i['subject'] ?? '') . ' ' . strval($i['sub'] ?? ''));
            if (strpos($text, $kw) === false) {
                return false;
            }
        }

        return true;
    }

    /** the quick chips counted for the page (list.js QCHIPS, but those of the due date: see summary) */
    const CHIPS = ['mine', 'created', 'watch', 'unread', 'review'];

    /**
     * The numbers a paged page shows before its rows are all there (list.js pagedTally): the quick chips
     * that do not depend on the time, the open issues, those due before today, the open issues due in the
     * next days by date and time (the page tells overdue and soon from these with its own clock), and each
     * milestone's issues and finished ones.
     *
     * @param array<int, array<string, mixed>> $rows the rows of the page (issueRowsWith)
     * @param array<int, string> $done the statuses that are done (the page's statuses, "done")
     * @return array<string, mixed>
     */
    public static function summary(array $rows, array $done, string $me, string $today): array
    {
        $done = array_flip(array_map('strval', $done));
        $chips = array_fill_keys(self::CHIPS, 0);
        $open = 0;
        $past = 0;
        $near = [];
        $ms = [];
        foreach ($rows as $row) {
            foreach (self::CHIPS as $k) {
                if (self::matches($row, ['q' => $k, 'me' => $me])) {
                    $chips[$k]++;
                }
            }
            $isDone = isset($done[strval($row['st'] ?? '')]);
            $m = strval($row['ms'] ?? '');
            if ($m !== '') {
                $ms[$m] = $ms[$m] ?? [0, 0];
                $ms[$m][0]++;
                if ($isDone) {
                    $ms[$m][1]++;
                }
            }
            if ($isDone) {
                continue;
            }
            $open++;
            $dd = strval($row['dd'] ?? '');
            $days = $dd !== '' ? self::daysTo($dd, $today) : null;
            if ($days === null) {
                continue;
            }
            if ($days < 0) {
                $past++;
            } elseif ($days <= 3) {
                $key = $dd . '|' . strval($row['dt'] ?? '');
                $near[$key] = ($near[$key] ?? 0) + 1;
            }
        }

        return ['chips' => (object) $chips, 'open' => $open, 'past' => $past, 'near' => (object) $near, 'ms' => (object) $ms];
    }

    /**
     * The list's order: the value of the column, an empty one last whichever way, then the id.
     *
     * @param array<int, array<string, mixed>> $rows
     * @param array<string, mixed> $q
     */
    public static function sort(array &$rows, array $q): void
    {
        $by = strval($q['by'] ?? 'dd');
        $sign = strval($q['dir'] ?? 'asc') === 'desc' ? -1 : 1;
        $rank = (array) ($q['rank'] ?? []);
        $unknown = $q['unk'] ?? null;
        $coll = null;
        if ($by === 'subject' || $by === 'al') {
            $coll = new \Collator('ja');
            if ($by === 'al') {
                // localeCompare(..., {numeric: true, sensitivity: 'base'})
                $coll->setAttribute(\Collator::NUMERIC_COLLATION, \Collator::ON);
                $coll->setStrength(\Collator::PRIMARY);
            }
        }
        $keyed = [];
        foreach ($rows as $n => $row) {
            $keyed[] = [self::sortValue($row, $by, $rank, $unknown), intval($row['id']), $n];
        }
        usort($keyed, function ($a, $b) use ($sign, $coll) {
            $x = $a[0];
            $y = $b[0];
            $ex = $x === null;
            $ey = $y === null;
            if ($ex !== $ey) {
                return $ex ? 1 : -1;
            }
            if (!$ex) {
                if ($coll !== null) {
                    $c = intval($coll->compare(strval($x), strval($y)));
                    if ($c !== 0) {
                        return ($c < 0 ? -1 : 1) * $sign;
                    }
                } elseif (is_string($x) && is_string($y)) {
                    // the page compares the strings by their code units; these (dates, times) are ASCII
                    $c = strcmp($x, $y);
                    if ($c !== 0) {
                        return ($c < 0 ? -1 : 1) * $sign;
                    }
                } elseif (floatval($x) !== floatval($y)) {
                    return (floatval($x) < floatval($y) ? -1 : 1) * $sign;
                }
            }

            return $a[1] <=> $b[1];
        });
        $sorted = [];
        foreach ($keyed as $k) {
            $sorted[] = $rows[$k[2]];
        }
        $rows = $sorted;
    }

    /**
     * The value of the sorted column (list.js SORT_COLS), null when empty (sortBlank).
     *
     * @param array<string, mixed> $i
     * @param array<string, mixed> $rank
     * @param mixed $unknown the rank of a person the page does not know ("?")
     * @return string|int|float|null
     */
    protected static function sortValue(array $i, string $by, array $rank, $unknown)
    {
        switch ($by) {
            case 'key':
                return intval($i['id']);
            case 'sd':
                return !empty($i['sd']) ? strval($i['sd']) . ' ' . (strval($i['stm'] ?? '') !== '' ? strval($i['stm']) : '00:00') : null;
            case 'dd':
                return !empty($i['dd']) ? strval($i['dd']) . ' ' . (strval($i['dt'] ?? '') !== '' ? strval($i['dt']) : '99:99') : null;
            case 'pg':
                return isset($i['pg']) && is_numeric($i['pg']) ? floatval($i['pg']) : null;
            case 'up':
                $up = strval($i['up'] ?? '');
                return $up === '' ? null : $up;
            case 'subject':
                $s = strval($i['subject'] ?? '');
                return $s === '' ? null : $s;
            case 'al':
                $s = strval($i['al'] ?? '');
                return $s === '' ? null : $s;
        }
        if (!in_array($by, self::RANKED, true)) {
            return null;
        }
        $v = $i[$by] ?? null;
        $person = in_array($by, ['as', 'sa', 'mg', 'rv'], true);
        if (is_array($v)) {
            if ($v === []) {
                return null;
            }
            $v = reset($v);
        }
        $v = strval($v ?? '');
        if (array_key_exists($v, $rank)) {
            return is_numeric($rank[$v]) ? floatval($rank[$v]) : null;
        }

        // a person the page does not know reads as "?"; any other value it does not know is empty
        return $person && is_numeric($unknown) ? floatval($unknown) : null;
    }

    /** One of the values (or several, joined by commas) in a row's value or values (list.js fHas). */
    protected static function has(string $filter, array $values): bool
    {
        $want = explode(',', $filter);
        foreach ($values as $v) {
            if ($v !== null && in_array(self::str($v), $want, true)) {
                return true;
            }
        }

        return false;
    }

    /** One of the other people of an issue, "<sa|mg|rv>:<user>" (list.js rlMatch). */
    protected static function rlMatch(array $i, string $v): bool
    {
        $at = strpos($v, ':');
        if ($at === false) {
            return true;
        }
        $k = substr($v, 0, $at);
        $u = substr($v, $at + 1);
        if (!in_array($k, ['sa', 'mg', 'rv'], true)) {
            return true;
        }

        return in_array($u, self::strs($i[$k] ?? []), true);
    }

    /** Past due (errors.js dueOver): a day before the reader's today, or today at a time gone by. */
    protected static function dueOver(array $i, array $q): bool
    {
        if (empty($i['dd'])) {
            return false;
        }
        $days = self::daysTo(strval($i['dd']), strval($q['today'] ?? ''));
        if ($days === null) {
            return false;
        }
        $dt = strval($i['dt'] ?? '');

        return $days < 0 || ($days === 0 && $dt !== '' && strcmp(strval($q['now'] ?? ''), $dt) > 0);
    }

    /** The days from today to a date (errors.js daysTo), null when either is not a date. */
    protected static function daysTo(string $date, string $today): ?int
    {
        // the page reads "<date>T00:00:00": anything but a date is no day there
        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $date) || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $today)) {
            return null;
        }
        $a = \DateTimeImmutable::createFromFormat('!Y-m-d', $date, new \DateTimeZone('UTC'));
        $b = \DateTimeImmutable::createFromFormat('!Y-m-d', $today, new \DateTimeZone('UTC'));
        if ($a === false || $b === false) {
            return null;
        }

        return intval(round(($a->getTimestamp() - $b->getTimestamp()) / 86400));
    }

    /** As JavaScript writes a value in a string (String(v)): a whole number without ".0", true as "true". */
    protected static function str($v): string
    {
        if (is_bool($v)) {
            return $v ? 'true' : 'false';
        }
        if (is_float($v) && floor($v) === $v && abs($v) < 1e15) {
            return strval(intval($v));
        }

        return strval($v);
    }

    /**
     * @param mixed $values
     * @return array<int, string>
     */
    protected static function strs($values): array
    {
        return array_map(function ($v) {
            return self::str($v);
        }, array_values(is_array($values) ? $values : []));
    }

    /** toLowerCase */
    protected static function lower(string $s): string
    {
        return function_exists('mb_strtolower') ? mb_strtolower($s, 'UTF-8') : strtolower($s);
    }
}
