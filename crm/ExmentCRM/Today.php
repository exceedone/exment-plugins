<?php

namespace App\Plugins\ExmentCRM;

/**
 * The page "today's visits and follow-ups": the activities of today (still to do first, then
 * done), those of the next days, and the open deals to follow (their next action date is today
 * or past, or they have none). Plain PHP: the rows come from TodayData.
 */
class Today
{
    /** The next days listed after today. */
    const DAYS = 7;

    /** The open deals without a next action date listed at most. */
    const NO_NEXT_MAX = 20;

    /** How a next action date can be moved from the page. */
    const POSTPONES = ['tomorrow', 'next_week', 'next_monday'];

    /**
     * @param array<int, array<string, mixed>> $activities ['id', 'subject', 'activity_at', 'status', 'type', 'deal', 'owner'] from today to DAYS after
     * @param array<int, array<string, mixed>> $deals Metrics' shape (the open ones are used)
     * @return array{today: string, planned: array<int, array<string, mixed>>, done: array<int, array<string, mixed>>, upcoming: array<int, array<string, mixed>>, overdue: array<int, array<string, mixed>>, due_today: array<int, array<string, mixed>>, no_next: array<int, array<string, mixed>>, no_next_more: int}
     */
    public static function plan(array $activities, array $deals, string $today): array
    {
        $until = (new \DateTimeImmutable($today))->modify('+' . static::DAYS . ' days')->format('Y-m-d');
        $planned = [];
        $done = [];
        $upcoming = [];
        foreach ($activities as $row) {
            $day = Metrics::day($row['activity_at'] ?? null);
            if ($day === null) {
                continue;
            }
            $isDone = strval($row['status'] ?? '') === 'done';
            if ($day === $today) {
                if ($isDone) {
                    $done[] = $row;
                } else {
                    $planned[] = $row;
                }
            } elseif ($day > $today && $day <= $until && !$isDone) {
                $upcoming[] = $row;
            }
        }
        $byTime = function ($a, $b) {
            return strcmp(strval($a['activity_at'] ?? ''), strval($b['activity_at'] ?? '')) ?: (intval($a['id'] ?? 0) <=> intval($b['id'] ?? 0));
        };
        usort($planned, $byTime);
        usort($done, $byTime);
        usort($upcoming, $byTime);

        $overdue = [];
        $dueToday = [];
        $noNext = [];
        foreach ($deals as $deal) {
            if (!Metrics::isOpen($deal)) {
                continue;
            }
            $next = Metrics::day($deal['next_action_date'] ?? null);
            if ($next === null) {
                $noNext[] = $deal;
            } elseif ($next < $today) {
                $overdue[] = ['next_action_date' => $next] + $deal;
            } elseif ($next === $today) {
                $dueToday[] = ['next_action_date' => $next] + $deal;
            }
        }
        usort($overdue, function ($a, $b) {
            return strcmp($a['next_action_date'], $b['next_action_date']) ?: (intval($a['id'] ?? 0) <=> intval($b['id'] ?? 0));
        });
        usort($dueToday, function ($a, $b) {
            return intval($a['id'] ?? 0) <=> intval($b['id'] ?? 0);
        });
        // the deals without a next step: the nearest expected date first, those without one last
        usort($noNext, function ($a, $b) {
            $da = Metrics::day($a['expected_date'] ?? null) ?? '9999-99-99';
            $db = Metrics::day($b['expected_date'] ?? null) ?? '9999-99-99';

            return strcmp($da, $db) ?: (intval($a['id'] ?? 0) <=> intval($b['id'] ?? 0));
        });

        return [
            'today' => $today,
            'planned' => $planned,
            'done' => $done,
            'upcoming' => $upcoming,
            'overdue' => $overdue,
            'due_today' => $dueToday,
            'no_next' => array_slice($noNext, 0, static::NO_NEXT_MAX),
            'no_next_more' => max(0, count($noNext) - static::NO_NEXT_MAX),
        ];
    }

    /**
     * The new next action date of a deal moved from the page, or null for a choice not known.
     * tomorrow: the day after today; next_week: 7 days after today; next_monday: the Monday after
     * today (a week later when today is Monday).
     */
    public static function postpone(string $choice, string $today): ?string
    {
        $t = new \DateTimeImmutable($today);
        switch ($choice) {
            case 'tomorrow':
                return $t->modify('+1 day')->format('Y-m-d');
            case 'next_week':
                return $t->modify('+7 days')->format('Y-m-d');
            case 'next_monday':
                return $t->modify('next monday')->format('Y-m-d');
        }

        return null;
    }
}
