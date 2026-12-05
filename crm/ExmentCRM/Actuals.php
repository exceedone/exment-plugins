<?php

namespace App\Plugins\ExmentCRM;

/**
 * The page "target and actual" (予実): by person and by organization, the target, the result
 * (won), the rate, the forecast weighted by probability and the gap, for a period; by month
 * within it; and the rows of its CSV. Plain PHP (the rows come from ActualsData), counted as the
 * home counts (Metrics): the result is the won deals by won_date, the forecast the open deals by
 * expected_date, a target is not counted twice.
 */
class Actuals
{
    /**
     * @param array<int, array<string, mixed>> $deals the deals of the scope (Metrics' shape)
     * @param array<int, array<string, mixed>> $targets the targets of the period ['month', 'owner', 'organization', 'amount']
     * @param array{kind: string, from: string, to: string} $period
     * @param string $scope mine, team or all (for the total: Metrics::target())
     * @param int|string|null $me
     * @param array<int, int|string> $team the people of the person's team
     * @param array<int, int|string> $organizations the person's organizations
     * @param array<int, int|string> $people the people to list
     * @param array<string, array<int, int|string>> $orgMembers organization id => its people (the organizations to list)
     * @return array{people: array<int, array<string, mixed>>, organizations: array<int, array<string, mixed>>, total: array<string, mixed>, months: array<int, array<string, mixed>>}
     */
    public static function build(array $deals, array $targets, array $period, string $scope, $me, array $team, array $organizations, array $people, array $orgMembers): array
    {
        $byOwner = [];
        foreach ($deals as $deal) {
            $byOwner[strval($deal['owner'] ?? '')][] = $deal;
        }
        $has = function ($row, string $key) {
            return trim(strval($row[$key] ?? '')) !== '';
        };
        $inPeriod = array_values(array_filter($targets, function ($row) use ($period) {
            return Metrics::inRange($row['month'] ?? null, $period['from'], $period['to']);
        }));
        $personTarget = function (array $ids) use ($inPeriod, $has): ?float {
            $ids = array_map('strval', $ids);
            $pick = array_filter($inPeriod, function ($row) use ($ids, $has) {
                return $has($row, 'owner') && in_array(strval($row['owner']), $ids, true);
            });

            return count($pick) === 0 ? null : static::sum($pick);
        };

        $peopleRows = [];
        foreach (array_values(array_unique(array_map('strval', $people))) as $person) {
            $peopleRows[] = ['id' => $person] + static::numbers($byOwner[$person] ?? [], $personTarget([$person]), $period);
        }
        usort($peopleRows, function ($a, $b) {
            return $b['won'] <=> $a['won'] ?: strcmp($a['id'], $b['id']);
        });

        $orgRows = [];
        foreach ($orgMembers as $org => $members) {
            $org = strval($org);
            $members = array_values(array_unique(array_map('strval', $members)));
            $own = array_filter($inPeriod, function ($row) use ($org, $has) {
                return !$has($row, 'owner') && $has($row, 'organization') && strval($row['organization']) === $org;
            });
            // the organization's own target; without one, the targets of its people
            $target = count($own) > 0 ? static::sum($own) : $personTarget($members);
            $rows = [];
            foreach ($members as $member) {
                $rows = array_merge($rows, $byOwner[$member] ?? []);
            }
            $orgRows[] = ['id' => $org, 'members' => count($members)] + static::numbers($rows, $target, $period);
        }
        usort($orgRows, function ($a, $b) {
            return $b['won'] <=> $a['won'] ?: strcmp($a['id'], $b['id']);
        });

        $months = [];
        foreach (static::months($period) as $month) {
            $months[] = ['month' => substr($month['from'], 0, 7)]
                + static::numbers($deals, Metrics::target($targets, $month, $scope, $me, $team, $organizations), $month);
        }

        return [
            'people' => $peopleRows,
            'organizations' => $orgRows,
            'total' => static::numbers($deals, Metrics::target($targets, $period, $scope, $me, $team, $organizations), $period),
            'months' => $months,
        ];
    }

    /**
     * The numbers of some deals for a period.
     *
     * @param array<int, array<string, mixed>> $deals
     * @param array{from: string, to: string} $period
     * @return array{target: float|null, won: float, won_count: int, forecast: float, weighted: float, rate: int|null, gap: float|null}
     */
    public static function numbers(array $deals, ?float $target, array $period): array
    {
        $won = 0.0;
        $count = 0;
        $forecast = 0.0;
        $weighted = 0.0;
        foreach ($deals as $deal) {
            $amount = Metrics::amount($deal['amount'] ?? null);
            if (strval($deal['stage'] ?? '') === Metrics::WON) {
                if (Metrics::inRange($deal['won_date'] ?? null, $period['from'], $period['to'])) {
                    $won += $amount;
                    $count++;
                }
            } elseif (Metrics::isOpen($deal) && Metrics::inRange($deal['expected_date'] ?? null, $period['from'], $period['to'])) {
                $forecast += $amount;
                $weighted += $amount * Metrics::weight($deal['probability'] ?? null);
            }
        }

        return [
            'target' => $target,
            'won' => $won,
            'won_count' => $count,
            'forecast' => $forecast,
            'weighted' => round($weighted),
            'rate' => $target !== null && $target > 0 ? intval(round($won / $target * 100)) : null,
            // what is left to the target (negative: beyond it)
            'gap' => $target !== null ? $target - $won : null,
        ];
    }

    /**
     * The months of a period, each as a period.
     *
     * @param array{from: string, to: string} $period
     * @return array<int, array{kind: string, from: string, to: string}>
     */
    public static function months(array $period): array
    {
        $out = [];
        $month = new \DateTimeImmutable(substr($period['from'], 0, 7) . '-01');
        $last = substr($period['to'], 0, 7);
        for ($i = 0; $i < 12 && $month->format('Y-m') <= $last; $i++) {
            $out[] = ['kind' => 'month', 'from' => $month->format('Y-m-01'), 'to' => $month->format('Y-m-t')];
            $month = $month->modify('+1 month');
        }

        return $out;
    }

    /**
     * The rows of the CSV: a header, the people, the organizations, the total.
     *
     * @param array<string, mixed> $actuals build()
     * @param array<string, string> $names person id => name
     * @param array<string, string> $orgNames organization id => name
     * @param array<string, string> $labels kind, name, person, organization, total, target, won, won_count, rate, weighted, gap
     * @return array<int, array<int, string|int|float>>
     */
    public static function csvRows(array $actuals, array $names, array $orgNames, array $labels): array
    {
        $rows = [[
            $labels['kind'], $labels['name'], $labels['target'], $labels['won'], $labels['won_count'],
            $labels['rate'], $labels['weighted'], $labels['gap'],
        ]];
        $line = function (string $kind, string $name, array $n) {
            return [
                static::cell($kind), static::cell($name),
                $n['target'] ?? '', $n['won'], $n['won_count'], $n['rate'] ?? '', $n['weighted'], $n['gap'] ?? '',
            ];
        };
        foreach ($actuals['people'] as $row) {
            $rows[] = $line($labels['person'], $names[$row['id']] ?? ('#' . $row['id']), $row);
        }
        foreach ($actuals['organizations'] as $row) {
            $rows[] = $line($labels['organization'], $orgNames[$row['id']] ?? ('#' . $row['id']), $row);
        }
        $rows[] = $line($labels['total'], '', $actuals['total']);

        return $rows;
    }

    /**
     * A text of the CSV that a spreadsheet would read as a formula ("=", "+", "-", "@", or a tab
     * or a line break first) gets a "'" before it. Numbers (the amounts) are left as numbers.
     */
    public static function cell($value)
    {
        if (is_int($value) || is_float($value)) {
            return $value;
        }
        $value = strval($value ?? '');
        if ($value !== '' && in_array($value[0], ['=', '+', '-', '@', "\t", "\r", "\n"], true)) {
            return "'" . $value;
        }

        return $value;
    }

    /**
     * The CSV text (UTF-8 with a BOM, so Excel reads Japanese; CRLF).
     *
     * @param array<int, array<int, string|int|float>> $rows
     */
    public static function csv(array $rows): string
    {
        $out = fopen('php://temp', 'r+');
        if ($out === false) {
            return '';
        }
        foreach ($rows as $row) {
            fputcsv($out, $row, ',', '"', '');
            // fputcsv ends a line with "\n"
            fseek($out, -1, SEEK_CUR);
            fwrite($out, "\r\n");
        }
        rewind($out);
        $text = strval(stream_get_contents($out));
        fclose($out);

        return "\xEF\xBB\xBF" . $text;
    }

    /** @param iterable<array<string, mixed>> $rows */
    protected static function sum(iterable $rows): float
    {
        $sum = 0.0;
        foreach ($rows as $row) {
            $sum += Metrics::amount($row['amount'] ?? null);
        }

        return $sum;
    }
}
