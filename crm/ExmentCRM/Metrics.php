<?php

namespace App\Plugins\ExmentCRM;

/**
 * The numbers of the home: plain PHP on rows already read (HomeData reads them through Exment,
 * with the permissions of the person), so that tools/test-metrics.php checks every rule.
 *
 * A deal row: ['id', 'name', 'stage', 'amount', 'expected_date', 'won_date', 'probability',
 * 'next_action_date', 'owner']. Dates are 'Y-m-d' (or null).
 *
 * - won (the result): the amounts of the deals in the stage "won" whose won_date is in the
 *   period. A won deal without won_date is not counted (the date it was won is not known).
 * - forecast: the amounts of the open deals (not won, not lost) whose expected_date is in the
 *   period; weighted: each amount times the weight of its probability (A 80%, B 50%, C 20%,
 *   none 0%).
 * - rate: won / target, in percent (null without a target).
 */
class Metrics
{
    const WON = 'won';
    const LOST = 'lost';

    /** The weight of each probability of the pack, for the weighted forecast. */
    const WEIGHTS = ['a' => 0.8, 'b' => 0.5, 'c' => 0.2];

    /** Days ahead for the quotes near their end and the contracts near their end. */
    const QUOTE_DAYS = 14;
    const CONTRACT_DAYS = 60;

    /** The months of the chart: before the current month, and after it. */
    const CHART_BEFORE = 5;
    const CHART_AFTER = 3;

    const PERIODS = ['month', 'quarter', 'year'];
    const SCOPES = ['mine', 'team', 'all'];

    /**
     * The period that has a day: this month, this quarter (calendar) or this year.
     *
     * @return array{kind: string, from: string, to: string}
     */
    public static function period(string $kind, string $today): array
    {
        $kind = in_array($kind, static::PERIODS, true) ? $kind : 'month';
        $t = new \DateTimeImmutable($today);
        $y = intval($t->format('Y'));
        $m = intval($t->format('n'));
        if ($kind === 'year') {
            $from = sprintf('%04d-01-01', $y);
            $to = sprintf('%04d-12-31', $y);
        } elseif ($kind === 'quarter') {
            $first = intdiv($m - 1, 3) * 3 + 1;
            $from = sprintf('%04d-%02d-01', $y, $first);
            $to = (new \DateTimeImmutable($from))->modify('+3 months -1 day')->format('Y-m-d');
        } else {
            $from = $t->format('Y-m-01');
            $to = $t->format('Y-m-t');
        }

        return ['kind' => $kind, 'from' => $from, 'to' => $to];
    }

    /** The first day of the chart (the deals won before it are not read). */
    public static function chartFrom(string $today): string
    {
        return (new \DateTimeImmutable($today))->modify('first day of this month')->modify('-' . static::CHART_BEFORE . ' months')->format('Y-m-d');
    }

    public static function isOpen(array $deal): bool
    {
        return !in_array(strval($deal['stage'] ?? ''), [static::WON, static::LOST], true);
    }

    public static function inRange(?string $date, string $from, string $to): bool
    {
        $date = static::day($date);

        return $date !== null && $date >= $from && $date <= $to;
    }

    /** 'Y-m-d' of a date or a date and time ('2026-04-01 10:00:00' → '2026-04-01'), null if none. */
    public static function day($value): ?string
    {
        $value = trim(strval($value ?? ''));
        if (preg_match('/^(\d{4}-\d{2}-\d{2})/', $value, $m) !== 1) {
            return null;
        }

        return $m[1];
    }

    public static function amount($value): float
    {
        $value = str_replace(',', '', trim(strval($value ?? '')));

        return is_numeric($value) ? floatval($value) : 0.0;
    }

    public static function weight($probability): float
    {
        return static::WEIGHTS[strtolower(strval($probability ?? ''))] ?? 0.0;
    }

    /**
     * Only the rows of these owners (null: every row).
     *
     * @param array<int, array<string, mixed>> $rows
     * @param array<int, int|string>|null $owners
     * @return array<int, array<string, mixed>>
     */
    public static function ofOwners(array $rows, ?array $owners): array
    {
        if ($owners === null) {
            return array_values($rows);
        }
        $owners = array_map('strval', $owners);

        return array_values(array_filter($rows, function ($row) use ($owners) {
            return in_array(strval($row['owner'] ?? ''), $owners, true);
        }));
    }

    /**
     * The owner of a quote or a contract: the owner of its deal; without a deal (or a deal
     * without an owner), the owner of its customer; else none (such a row counts in "all" only:
     * ofOwners() of a person or a team leaves it out).
     *
     * @param array<int, array<string, mixed>> $rows with 'deal' and 'customer' (ids)
     * @param array<string, string> $dealOwners deal id => owner
     * @param array<string, string> $customerOwners customer id => owner
     * @return array<int, array<string, mixed>>
     */
    public static function withOwners(array $rows, array $dealOwners, array $customerOwners): array
    {
        return array_map(function ($row) use ($dealOwners, $customerOwners) {
            $deal = strval($row['deal'] ?? '');
            $customer = strval($row['customer'] ?? '');
            $row['owner'] = ($deal !== '' ? ($dealOwners[$deal] ?? null) : null)
                ?? ($customer !== '' ? ($customerOwners[$customer] ?? null) : null);

            return $row;
        }, $rows);
    }

    /**
     * The target of the period for a scope. A target row: ['month', 'owner', 'organization', 'amount'].
     *
     * - mine: the targets of the person
     * - team: the targets of the person's organizations; if there are none, the targets of the
     *   people of the team
     * - all: the targets of the company (no owner, no organization); if there are none, the
     *   targets of the organizations; if there are none, the targets of the people
     *
     * So a target is not counted twice when a company sets both a total and its parts.
     *
     * The rule is applied month by month and the months are added up: a quarter or a year is the
     * sum of its months, even when a company or an organization set a target for some months only
     * (the months without one take the targets of the people).
     *
     * @param array<int, array<string, mixed>> $targets
     * @param array<int, int|string> $team the people of the team (the person included)
     * @param array<int, int|string> $organizations the person's organizations
     * @return float|null null: no target
     */
    public static function target(array $targets, array $period, string $scope, $me, array $team, array $organizations): ?float
    {
        $sum = null;
        $month = new \DateTimeImmutable(substr($period['from'], 0, 7) . '-01');
        for ($i = 0; $i < 120 && $month->format('Y-m-d') <= $period['to']; $i++) {
            $from = max($period['from'], $month->format('Y-m-01'));
            $to = min($period['to'], $month->format('Y-m-t'));
            $value = static::targetOfMonth($targets, ['from' => $from, 'to' => $to], $scope, $me, $team, $organizations);
            if ($value !== null) {
                $sum = ($sum ?? 0.0) + $value;
            }
            $month = $month->modify('+1 month');
        }

        return $sum;
    }

    /**
     * target() for a period within one month.
     *
     * @param array<int, array<string, mixed>> $targets
     * @param array{from: string, to: string} $period
     * @param array<int, int|string> $team
     * @param array<int, int|string> $organizations
     */
    protected static function targetOfMonth(array $targets, array $period, string $scope, $me, array $team, array $organizations): ?float
    {
        $rows = array_values(array_filter($targets, function ($row) use ($period) {
            return static::inRange($row['month'] ?? null, $period['from'], $period['to']);
        }));
        $has = function ($row, string $key) {
            return trim(strval($row[$key] ?? '')) !== '';
        };
        $people = function (array $ids) use ($rows, $has) {
            $ids = array_map('strval', $ids);

            return array_filter($rows, function ($row) use ($ids, $has) {
                return $has($row, 'owner') && in_array(strval($row['owner']), $ids, true);
            });
        };
        if ($scope === 'mine') {
            $pick = $people([$me]);
        } elseif ($scope === 'team') {
            $orgs = array_map('strval', $organizations);
            $pick = array_filter($rows, function ($row) use ($orgs, $has) {
                return !$has($row, 'owner') && $has($row, 'organization') && in_array(strval($row['organization']), $orgs, true);
            });
            if (count($pick) === 0) {
                $pick = $people($team);
            }
        } else {
            $pick = array_filter($rows, function ($row) use ($has) {
                return !$has($row, 'owner') && !$has($row, 'organization');
            });
            if (count($pick) === 0) {
                $pick = array_filter($rows, function ($row) use ($has) {
                    return !$has($row, 'owner') && $has($row, 'organization');
                });
            }
            if (count($pick) === 0) {
                $pick = array_filter($rows, function ($row) use ($has) {
                    return $has($row, 'owner');
                });
            }
        }
        if (count($pick) === 0) {
            return null;
        }

        return array_sum(array_map(function ($row) {
            return static::amount($row['amount'] ?? null);
        }, $pick));
    }

    /**
     * The tiles, the chart and the list of today.
     *
     * @param array<int, array<string, mixed>> $deals of the scope
     * @param array<int, array<string, mixed>> $activities of the scope: ['id', 'subject', 'activity_at', 'status', 'type', 'deal', 'owner']
     * @param array<int, array<string, mixed>> $quotes ['id', 'title', 'valid_until']
     * @param array<int, array<string, mixed>> $contracts ['id', 'name', 'end_date']
     * @param array{kind: string, from: string, to: string} $period
     * @return array<string, mixed>
     */
    public static function summarize(array $deals, array $activities, array $quotes, array $contracts, ?float $target, array $period, string $today): array
    {
        $won = 0.0;
        $wonCount = 0;
        $forecast = 0.0;
        $weighted = 0.0;
        $open = 0;
        $openAmount = 0.0;
        $overdue = [];
        foreach ($deals as $deal) {
            $amount = static::amount($deal['amount'] ?? null);
            if (strval($deal['stage'] ?? '') === static::WON) {
                if (static::inRange($deal['won_date'] ?? null, $period['from'], $period['to'])) {
                    $won += $amount;
                    $wonCount++;
                }
                continue;
            }
            if (!static::isOpen($deal)) {
                continue;
            }
            $open++;
            $openAmount += $amount;
            if (static::inRange($deal['expected_date'] ?? null, $period['from'], $period['to'])) {
                $forecast += $amount;
                $weighted += $amount * static::weight($deal['probability'] ?? null);
            }
            $next = static::day($deal['next_action_date'] ?? null);
            if ($next !== null && $next < $today) {
                $overdue[] = $deal + ['next_action_date' => $next];
            }
        }
        usort($overdue, function ($a, $b) {
            return strcmp(strval($a['next_action_date']), strval($b['next_action_date']));
        });

        $todayActivities = array_values(array_filter($activities, function ($row) use ($today) {
            return static::day($row['activity_at'] ?? null) === $today;
        }));
        usort($todayActivities, function ($a, $b) {
            return strcmp(strval($a['activity_at'] ?? ''), strval($b['activity_at'] ?? ''));
        });
        $planned = array_values(array_filter($todayActivities, function ($row) {
            return strval($row['status'] ?? '') !== 'done';
        }));

        $quoteTo = (new \DateTimeImmutable($today))->modify('+' . static::QUOTE_DAYS . ' days')->format('Y-m-d');
        $contractTo = (new \DateTimeImmutable($today))->modify('+' . static::CONTRACT_DAYS . ' days')->format('Y-m-d');

        return [
            'period' => $period,
            'won' => $won,
            'won_count' => $wonCount,
            'forecast' => $forecast,
            'weighted' => round($weighted),
            'target' => $target,
            'rate' => $target !== null && $target > 0 ? intval(round($won / $target * 100)) : null,
            'open_count' => $open,
            'open_amount' => $openAmount,
            'activities_today' => count($todayActivities),
            'planned_today' => $planned,
            'overdue' => $overdue,
            'quotes_ending' => count(array_filter($quotes, function ($row) use ($today, $quoteTo) {
                return static::inRange($row['valid_until'] ?? null, $today, $quoteTo);
            })),
            'contracts_ending' => count(array_filter($contracts, function ($row) use ($today, $contractTo) {
                return static::inRange($row['end_date'] ?? null, $today, $contractTo);
            })),
            'chart' => static::chart($deals, $today),
        ];
    }

    /**
     * By month, from CHART_BEFORE months before this month to CHART_AFTER after it: the won
     * amounts (by won_date) and the forecast of the open deals (by expected_date).
     *
     * @param array<int, array<string, mixed>> $deals
     * @return array<int, array{month: string, won: float, forecast: float}>
     */
    public static function chart(array $deals, string $today): array
    {
        $months = [];
        $start = new \DateTimeImmutable(static::chartFrom($today));
        for ($i = 0; $i <= static::CHART_BEFORE + static::CHART_AFTER; $i++) {
            $months[$start->modify("+$i months")->format('Y-m')] = ['won' => 0.0, 'forecast' => 0.0];
        }
        foreach ($deals as $deal) {
            $amount = static::amount($deal['amount'] ?? null);
            if (strval($deal['stage'] ?? '') === static::WON) {
                $month = substr(strval(static::day($deal['won_date'] ?? null)), 0, 7);
                if (isset($months[$month])) {
                    $months[$month]['won'] += $amount;
                }
            } elseif (static::isOpen($deal)) {
                $month = substr(strval(static::day($deal['expected_date'] ?? null)), 0, 7);
                if (isset($months[$month])) {
                    $months[$month]['forecast'] += $amount;
                }
            }
        }
        $out = [];
        foreach ($months as $month => $values) {
            $out[] = ['month' => $month] + $values;
        }

        return $out;
    }
}
