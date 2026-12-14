<?php

namespace App\Plugins\ExmentPM;

/**
 * The ranking over time (ranking?v=ts): the periods of a series and what is shown of them, without
 * a database. The database gives one count per day, person, project and category
 * (PortalRankingTrait::rankDaily, grouped by the day in SQL); a week or a month is the sum of its
 * days here. The categories and the points of 総合 are those of the ranking.
 *
 * A day is a 'Y-m-d' string in the site's time zone, as the ranking reads created_at. A week
 * starts on Monday, as in the ranking.
 */
class PortalRankingSeries
{
    /** For each unit: the most periods one series shows, the default, and the choices offered. */
    const UNITS = [
        'day' => ['max' => 92, 'default' => 30, 'choices' => [7, 14, 30, 60, 90]],
        'week' => ['max' => 104, 'default' => 12, 'choices' => [4, 8, 12, 26, 52]],
        'month' => ['max' => 36, 'default' => 12, 'choices' => [3, 6, 12, 24, 36]],
    ];

    /** Rows of people (or projects) sent to the page; the file has them all. */
    const LIMIT = 50;

    /**
     * The unit, the number of periods and the last day asked for, made safe: a unit it knows, 1 to
     * its maximum periods, a real day not after today.
     *
     * @param mixed $unit
     * @param mixed $n
     * @param mixed $end
     * @return array{0: string, 1: int, 2: string}
     */
    public static function normalize($unit, $n, $end, string $today): array
    {
        $unit = is_string($unit) && isset(static::UNITS[$unit]) ? $unit : 'week';
        $max = static::UNITS[$unit]['max'];
        $n = is_numeric($n) ? intval($n) : static::UNITS[$unit]['default'];
        $n = max(1, min($max, $n));
        $day = $today;
        if (is_string($end) && preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $end, $m) && checkdate(intval($m[2]), intval($m[3]), intval($m[1]))) {
            $day = $end;
        }
        if (strcmp($day, $today) > 0) {
            $day = $today;
        }

        return [$unit, $n, $day];
    }

    /** The first day of the period (of this unit) that holds $day. */
    public static function bucketKey(string $unit, string $day): string
    {
        $d = new \DateTimeImmutable($day);
        if ($unit === 'month') {
            return $d->format('Y-m-01');
        }
        if ($unit === 'week') {
            return $d->modify('-' . (intval($d->format('N')) - 1) . ' days')->format('Y-m-d');
        }

        return $d->format('Y-m-d');
    }

    /** The first day of the period after the one starting on $key. */
    protected static function nextKey(string $unit, string $key): string
    {
        $d = new \DateTimeImmutable($key);

        return $d->modify($unit === 'month' ? '+1 month' : ($unit === 'week' ? '+7 days' : '+1 day'))->format('Y-m-d');
    }

    /**
     * The $n periods that end with the one holding $end, oldest first: k = first day, to = the day
     * after the last one (not in it), l = the label shown under the chart.
     *
     * @return array<int, array{k: string, to: string, l: string}>
     */
    public static function buckets(string $unit, int $n, string $end): array
    {
        $last = new \DateTimeImmutable(static::bucketKey($unit, $end));
        $step = $unit === 'month' ? 'month' : ($unit === 'week' ? 'week' : 'day');
        $first = $last->modify('-' . ($n - 1) . ' ' . $step . ($n - 1 === 1 ? '' : 's'));
        $out = [];
        $k = $first->format('Y-m-d');
        for ($i = 0; $i < $n; $i++) {
            $to = static::nextKey($unit, $k);
            $d = new \DateTimeImmutable($k);
            $out[] = ['k' => $k, 'to' => $to, 'l' => $unit === 'month' ? $d->format('Y/m') : $d->format('n/j')];
            $k = $to;
        }

        return $out;
    }

    /**
     * The same number of periods just before these: what the series is compared with.
     *
     * @param array<int, array{k: string, to: string, l: string}> $buckets
     * @return array<int, array{k: string, to: string, l: string}>
     */
    public static function previous(string $unit, array $buckets): array
    {
        $dayBefore = (new \DateTimeImmutable($buckets[0]['k']))->modify('-1 day')->format('Y-m-d');

        return static::buckets($unit, count($buckets), $dayBefore);
    }

    /**
     * The last day of the series $step series later (-1: the one before), for the arrows: never
     * after today.
     */
    public static function shift(string $unit, int $n, string $end, int $step, string $today): string
    {
        $key = new \DateTimeImmutable(static::bucketKey($unit, $end));
        $what = $unit === 'month' ? 'months' : ($unit === 'week' ? 'weeks' : 'days');
        $day = $key->modify(($step * $n >= 0 ? '+' : '') . ($step * $n) . ' ' . $what);
        if ($unit !== 'day') {
            // the last day of that period, so that the period is whole
            $day = (new \DateTimeImmutable(static::nextKey($unit, $day->format('Y-m-d'))))->modify('-1 day');
        }
        $day = $day->format('Y-m-d');

        return strcmp($day, $today) > 0 ? $today : $day;
    }

    /**
     * The daily counts of one category as [day, user, project, n]; 総合 is the points of the
     * ranking (PortalRankingTrait::$rank_weights) over the categories that have them.
     *
     * @param array<int, array{d: string, c: string, u: int, p: int, n: int}> $daily
     * @param array<string, int> $weights
     * @return array<int, array{d: string, u: int, p: int, n: int}>
     */
    public static function score(array $daily, string $category, array $weights): array
    {
        $out = [];
        foreach ($daily as $row) {
            if ($category === 'total') {
                $n = intval($row['n']) * intval($weights[$row['c']] ?? 0);
            } else {
                $n = $row['c'] === $category ? intval($row['n']) : 0;
            }
            if ($n === 0 || intval($row['u']) <= 0) {
                continue;
            }
            $out[] = ['d' => $row['d'], 'u' => intval($row['u']), 'p' => intval($row['p']), 'n' => $n];
        }

        return $out;
    }

    /**
     * The scored days summed per person ('u') or project ('p') and period: id => [k => n]. A day
     * outside the periods is left out.
     *
     * @param array<int, array{d: string, u: int, p: int, n: int}> $scored
     * @param array<int, array{k: string, to: string, l: string}> $buckets
     * @return array<int, array<string, int>>
     */
    public static function fold(array $scored, string $unit, array $buckets, string $by): array
    {
        $keys = [];
        foreach ($buckets as $b) {
            $keys[$b['k']] = true;
        }
        $out = [];
        foreach ($scored as $row) {
            $k = static::bucketKey($unit, $row['d']);
            if (!isset($keys[$k])) {
                continue;
            }
            $id = intval($row[$by]);
            $out[$id][$k] = ($out[$id][$k] ?? 0) + intval($row['n']);
        }

        return $out;
    }

    /**
     * The rows of the table and the lines of the chart: everyone with something in the series or
     * in the one before, the most first (ties share a rank, then by name), with the value of each
     * period (pts), the total, the total before and the difference. Only the ids in $names (people
     * still there, projects the viewer can open).
     *
     * @param array<int, array<string, int>> $series
     * @param array<int, array<string, int>> $before
     * @param array<int, array{k: string, to: string, l: string}> $buckets
     * @param array<int|string, string> $names
     * @return array<int, array{id: int, n: string, pts: array<int, int>, total: int, prev: int, diff: int, rank: int}>
     */
    public static function table(array $series, array $before, array $buckets, array $names): array
    {
        $rows = [];
        foreach (array_unique(array_merge(array_keys($series), array_keys($before))) as $id) {
            if (!array_key_exists($id, $names) && !array_key_exists(strval($id), $names)) {
                continue;
            }
            $pts = [];
            foreach ($buckets as $b) {
                $pts[] = intval($series[$id][$b['k']] ?? 0);
            }
            $total = array_sum($pts);
            $prev = array_sum($before[$id] ?? []);
            $rows[] = ['id' => intval($id), 'n' => strval($names[$id] ?? $names[strval($id)]), 'pts' => $pts,
                'total' => $total, 'prev' => $prev, 'diff' => $total - $prev, 'rank' => 0];
        }
        usort($rows, function ($a, $b) {
            return $b['total'] <=> $a['total'] ?: ($b['prev'] <=> $a['prev'] ?: (strcmp($a['n'], $b['n']) ?: $a['id'] <=> $b['id']));
        });
        $rank = 0;
        $last = null;
        foreach ($rows as $i => $row) {
            if ($row['total'] !== $last) {
                $rank = $i + 1;
                $last = $row['total'];
            }
            $rows[$i]['rank'] = $rank;
        }

        return $rows;
    }

    /**
     * The sum of each period over everyone (the bars), in the order of the periods.
     *
     * @param array<int, array<string, int>> $series
     * @param array<int, array{k: string, to: string, l: string}> $buckets
     * @return array<int, int>
     */
    public static function totals(array $series, array $buckets): array
    {
        $out = [];
        foreach ($buckets as $b) {
            $sum = 0;
            foreach ($series as $byKey) {
                $sum += intval($byKey[$b['k']] ?? 0);
            }
            $out[] = $sum;
        }

        return $out;
    }

    /**
     * The lines of the file: one row a person or project with the value of each period, the total,
     * the total before and the difference; then a row of the sums.
     *
     * @param array<int, array{id: int, n: string, pts: array<int, int>, total: int, prev: int, diff: int, rank: int}> $rows
     * @param array<int, int> $totals
     * @return array<int, array<int, mixed>>
     */
    public static function lines(array $rows, array $totals, int $prevSum, string $sumLabel): array
    {
        $out = [];
        foreach ($rows as $row) {
            $out[] = array_merge([$row['rank'], $row['n']], $row['pts'], [$row['total'], $row['prev'], $row['diff']]);
        }
        $sum = array_sum($totals);
        $out[] = array_merge(['', $sumLabel], $totals, [$sum, $prevSum, $sum - $prevSum]);

        return $out;
    }
}
