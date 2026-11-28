<?php

namespace App\Plugins\ExmentCRM;

/**
 * The page of a deal: its timeline, and what an activity added there writes. Plain PHP on rows
 * already read (DealData reads them through Exment, as the person), so that tools/test-deal.php
 * checks every rule.
 *
 * The timeline puts in one list, newest first:
 * - the activities of the deal (visit, call, mail, next), at their date and time
 * - the comments on the deal; a comment the event plugin wrote on a change of stage
 *   (「段階: 提案 → 受注」, in any language of the plugin) is shown as a change of stage
 * - the quotes of the deal, at their date; the contracts of the deal, at their contract date
 *   (else their start)
 */
class Deal
{
    const KINDS = ['activity', 'stage', 'comment', 'quote', 'contract'];

    /** What an activity added on the page answers when it cannot (the words deal.error_<key>). */
    const ERRORS = ['permission', 'type', 'subject', 'activity_at', 'note', 'status'];

    /** The statuses of an activity (the sales pack's status). */
    const STATUSES = ['planned', 'done'];

    const SUBJECT_MAX = 200;
    const NOTE_MAX = 5000;

    /**
     * @param array<int, array<string, mixed>> $activities ['id', 'type', 'subject', 'activity_at', 'status', 'note', 'owner_name']
     * @param array<int, array<string, mixed>> $comments ['id', 'text', 'at', 'user_name']
     * @param array<int, array<string, mixed>> $quotes ['id', 'title', 'quote_date', 'valid_until', 'total']
     * @param array<int, array<string, mixed>> $contracts ['id', 'name', 'contract_date', 'start_date', 'end_date', 'amount']
     * @param string[] $changeTemplates the words of a change of stage (':from → :to'), one per language
     * @return array<int, array<string, mixed>> items with kind, at, and the row; newest first
     */
    public static function timeline(array $activities, array $comments, array $quotes, array $contracts, array $changeTemplates): array
    {
        $items = [];
        foreach ($activities as $row) {
            $items[] = ['kind' => 'activity', 'at' => static::moment($row['activity_at'] ?? null), 'row' => $row];
        }
        foreach ($comments as $row) {
            $change = static::stageChange(strval($row['text'] ?? ''), $changeTemplates);
            $items[] = ['kind' => $change === null ? 'comment' : 'stage', 'at' => static::moment($row['at'] ?? null), 'row' => $row + ['change' => $change]];
        }
        foreach ($quotes as $row) {
            $items[] = ['kind' => 'quote', 'at' => static::moment($row['quote_date'] ?? null), 'row' => $row];
        }
        foreach ($contracts as $row) {
            $items[] = ['kind' => 'contract', 'at' => static::moment($row['contract_date'] ?? null) ?? static::moment($row['start_date'] ?? null), 'row' => $row];
        }
        usort($items, function ($a, $b) {
            // newest first; those without a date last; the same moment: by kind, then id
            $byAt = strcmp(strval($b['at'] ?? ''), strval($a['at'] ?? ''));
            if ($byAt !== 0) {
                return $byAt;
            }
            $byKind = array_search($a['kind'], static::KINDS, true) <=> array_search($b['kind'], static::KINDS, true);

            return $byKind ?: (intval($b['row']['id'] ?? 0) <=> intval($a['row']['id'] ?? 0));
        });

        return $items;
    }

    /** 'Y-m-d H:i:s' of a date or a date and time (a date: its start), null if none. */
    public static function moment($value): ?string
    {
        $value = trim(strval($value ?? ''));
        if (preg_match('/^(\d{4}-\d{2}-\d{2})(?:[ T](\d{2}:\d{2})(?::(\d{2}))?)?/', $value, $m) !== 1) {
            return null;
        }

        return $m[1] . ' ' . ($m[2] ?? '00:00') . ':' . ($m[3] ?? '00');
    }

    /**
     * The stages of a comment the event plugin wrote on a change of stage, or null.
     *
     * @param string[] $templates ':from → :to' in each language
     * @return array{from: string, to: string}|null
     */
    public static function stageChange(string $text, array $templates): ?array
    {
        $text = trim(strip_tags($text));
        foreach ($templates as $template) {
            if (strpos($template, ':from') === false || strpos($template, ':to') === false) {
                continue;
            }
            $pattern = '/^' . str_replace(['\:from', '\:to'], ['(?<from>.+?)', '(?<to>.+)'], preg_quote($template, '/')) . '$/u';
            if (preg_match($pattern, $text, $m) === 1) {
                return ['from' => trim($m['from']), 'to' => trim($m['to'])];
            }
        }

        return null;
    }

    /**
     * The values of an activity added on the page of a deal, or the first thing wrong.
     *
     * @param array<string, mixed> $input type, subject, activity_at ('Y-m-d H:i' or 'Y-m-dTH:i'), status, note
     * @param string[] $types the keys of the kinds of activity (the sales pack's activity_type)
     * @param array<string, mixed> $deal the deal: id, customer, owner
     * @param bool $hasStatus whether the table has the column status
     * @return array{ok: bool, error?: string, values?: array<string, mixed>}
     */
    public static function activityValues(array $input, array $types, array $deal, $owner, bool $hasStatus, string $now): array
    {
        $type = trim(strval($input['type'] ?? ''));
        if (!in_array($type, $types, true)) {
            return ['ok' => false, 'error' => 'type'];
        }
        $subject = trim(strval($input['subject'] ?? ''));
        if ($subject === '' || mb_strlen($subject) > static::SUBJECT_MAX) {
            return ['ok' => false, 'error' => 'subject'];
        }
        $at = trim(strval($input['activity_at'] ?? ''));
        $at = $at === '' ? $now : str_replace('T', ' ', $at);
        $moment = static::moment($at);
        if ($moment === null || !Pipeline::validDate(substr($moment, 0, 10)) || substr($moment, 11, 2) > '23' || substr($moment, 14, 2) > '59') {
            return ['ok' => false, 'error' => 'activity_at'];
        }
        $note = strval($input['note'] ?? '');
        if (mb_strlen($note) > static::NOTE_MAX) {
            return ['ok' => false, 'error' => 'note'];
        }
        $values = [
            'activity_type' => $type,
            'subject' => $subject,
            'activity_at' => $moment,
            'deal' => $deal['id'],
            'customer' => $deal['customer'] ?? null,
            'owner' => $owner,
            'note' => $note,
        ];
        if ($hasStatus) {
            $status = trim(strval($input['status'] ?? ''));
            if ($status === '') {
                // a moment to come is planned, else done
                $status = $moment > $now ? 'planned' : 'done';
            }
            if (!in_array($status, static::STATUSES, true)) {
                return ['ok' => false, 'error' => 'status'];
            }
            $values['status'] = $status;
        }

        return ['ok' => true, 'values' => array_filter($values, function ($v) {
            return $v !== null && $v !== '';
        })];
    }
}
