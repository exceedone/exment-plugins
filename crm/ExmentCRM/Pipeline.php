<?php

namespace App\Plugins\ExmentCRM;

/**
 * The pipeline: the deals by stage, and what a move of a card to another stage writes. Plain PHP
 * on rows already read (PipelineData reads them through Exment, as the person), so that
 * tools/test-pipeline.php checks every rule.
 *
 * A deal row as Metrics' (id, name, stage, amount, expected_date, won_date, probability,
 * next_action_date, owner), with customer_name, owner_name and lost_on (the day a lost deal was
 * last changed).
 *
 * - The open stages show every open deal (a deal is work until it is won or lost); the stages
 *   won and lost show only those of the period (won by won_date, lost by lost_on), so the board
 *   does not grow without end.
 * - A move to "won" writes the date it was won (today unless given) and may correct the amount;
 *   a move to "lost" may write why. A move does not clear what an earlier stage wrote.
 */
class Pipeline
{
    /** The stages of the sales pack, in their order on the board. */
    const STAGES = ['lead', 'proposal', 'quote', 'won', 'lost'];

    /** The keys of the reasons a deal was lost (the sales pack's lost_reason). */
    const LOST_REASONS = ['price', 'feature', 'timing', 'competitor', 'other'];

    const PROBABILITIES = ['a', 'b', 'c'];

    /** What a move answers when it cannot (the words pipeline.error_<key>). */
    const ERRORS = ['not_found', 'permission', 'workflow', 'stage', 'same', 'won_date', 'amount', 'lost_reason', 'network'];

    /** The periods of the closed stages ('all': every closed deal read). */
    const PERIODS = ['month', 'quarter', 'year', 'all'];

    /**
     * The columns of the board.
     *
     * @param array<int, array<string, mixed>> $deals of the scope
     * @param array{kind: string, from: string, to: string}|null $period null: every closed deal
     * @return array<int, array{stage: string, count: int, sum: float, cards: array<int, array<string, mixed>>}>
     */
    public static function board(array $deals, ?array $period, string $probability = ''): array
    {
        $columns = [];
        foreach (static::STAGES as $stage) {
            $columns[$stage] = ['stage' => $stage, 'count' => 0, 'sum' => 0.0, 'cards' => []];
        }
        $probability = strtolower($probability);
        foreach ($deals as $deal) {
            $stage = strval($deal['stage'] ?? '');
            if (!isset($columns[$stage])) {
                // a stage the site added: with the first one (it is not lost)
                $stage = static::STAGES[0];
            }
            if ($probability !== '' && strtolower(strval($deal['probability'] ?? '')) !== $probability) {
                continue;
            }
            if ($period !== null && $stage === 'won' && !Metrics::inRange($deal['won_date'] ?? null, $period['from'], $period['to'])) {
                continue;
            }
            if ($period !== null && $stage === 'lost' && !Metrics::inRange($deal['lost_on'] ?? null, $period['from'], $period['to'])) {
                continue;
            }
            $columns[$stage]['count']++;
            $columns[$stage]['sum'] += Metrics::amount($deal['amount'] ?? null);
            $columns[$stage]['cards'][] = $deal;
        }
        foreach ($columns as $stage => $column) {
            // the nearest date first: the next action of an open deal, else its expected date
            usort($columns[$stage]['cards'], function ($a, $b) use ($stage) {
                $key = function ($d) use ($stage) {
                    if ($stage === 'won') {
                        return strval(Metrics::day($d['won_date'] ?? null) ?? '9999');
                    }
                    return strval(Metrics::day($d['next_action_date'] ?? null) ?? Metrics::day($d['expected_date'] ?? null) ?? '9999');
                };
                return strcmp($key($a), $key($b)) ?: intval($a['id'] ?? 0) <=> intval($b['id'] ?? 0);
            });
        }

        return array_values($columns);
    }

    /**
     * What a move of a deal to a stage writes, or why it cannot.
     *
     * @param array<string, mixed> $deal the row as it is
     * @param array<string, mixed> $input won_date, amount, lost_reason (as sent)
     * @return array{ok: bool, error?: string, values?: array<string, mixed>}
     */
    public static function move(array $deal, string $stage, array $input, string $today): array
    {
        if (!in_array($stage, static::STAGES, true)) {
            return ['ok' => false, 'error' => 'stage'];
        }
        if (strval($deal['stage'] ?? '') === $stage) {
            return ['ok' => false, 'error' => 'same'];
        }
        $values = ['stage' => $stage];
        if ($stage === 'won') {
            $date = trim(strval($input['won_date'] ?? ''));
            if ($date === '') {
                $date = $today;
            }
            if (!static::validDate($date)) {
                return ['ok' => false, 'error' => 'won_date'];
            }
            $values['won_date'] = $date;
            $amount = str_replace(',', '', trim(strval($input['amount'] ?? '')));
            if ($amount !== '') {
                if (!is_numeric($amount) || floatval($amount) < 0) {
                    return ['ok' => false, 'error' => 'amount'];
                }
                $values['expected_amount'] = $amount + 0;
            }
        } elseif ($stage === 'lost') {
            $reason = trim(strval($input['lost_reason'] ?? ''));
            if ($reason !== '' && !in_array($reason, static::LOST_REASONS, true)) {
                return ['ok' => false, 'error' => 'lost_reason'];
            }
            if ($reason !== '') {
                $values['lost_reason'] = $reason;
            }
        }

        return ['ok' => true, 'values' => $values];
    }

    /**
     * What a save of a deal adds, whoever saves (PluginEvent): the won date of a deal that becomes
     * won without one (today).
     *
     * @param array<string, mixed> $value the values to be saved
     * @param array<string, mixed> $original the values before
     * @param string[] $columns the columns the table has
     * @return array<string, mixed>
     */
    public static function onSaving(array $value, array $original, bool $exists, string $today, array $columns): array
    {
        $stage = strval($value['stage'] ?? '');
        $before = $exists ? strval($original['stage'] ?? '') : '';
        if ($stage !== Metrics::WON || $stage === $before || !in_array('won_date', $columns, true)) {
            return [];
        }
        if (Metrics::day($value['won_date'] ?? null) !== null) {
            return [];
        }

        return ['won_date' => $today];
    }

    public static function validDate(string $date): bool
    {
        if (preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $date, $m) !== 1) {
            return false;
        }

        return checkdate(intval($m[2]), intval($m[3]), intval($m[1]));
    }

    /**
     * The note of a change of stage (a comment on the deal): "段階: 提案 → 受注".
     *
     * @param array<string, string> $labels stage => label
     */
    public static function changeText(string $from, string $to, array $labels, string $template): string
    {
        $label = function (string $stage) use ($labels) {
            return $stage === '' ? '—' : ($labels[$stage] ?? $stage);
        };

        return strtr($template, [':from' => $label($from), ':to' => $label($to)]);
    }

    /**
     * The labels of a select_valtext column ("key,label" lines).
     *
     * @return array<string, string>
     */
    public static function labelsOf(?string $valtext): array
    {
        $labels = [];
        foreach (preg_split('/\r\n|\r|\n/', strval($valtext ?? '')) ?: [] as $line) {
            $parts = explode(',', $line, 2);
            if (trim($parts[0]) !== '') {
                $labels[trim($parts[0])] = trim($parts[1] ?? $parts[0]);
            }
        }

        return $labels;
    }
}
