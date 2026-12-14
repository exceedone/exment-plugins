<?php

namespace App\Plugins\ExmentGA;

/**
 * The deadlines of the home, without Exment (tested by tools/test-deadlines.php): the state of a
 * date (late, soon, later, none) and the rows that are late or soon, the late ones first.
 */
class Deadlines
{
    /**
     * @param mixed $date
     */
    public static function date($date): ?string
    {
        $date = substr(trim(strval($date)), 0, 10);
        if (preg_match('/\A(\d{4})-(\d{2})-(\d{2})\z/', $date, $m) !== 1 || !checkdate(intval($m[2]), intval($m[3]), intval($m[1]))) {
            return null;
        }

        return $date;
    }

    public static function days(string $from, string $to): int
    {
        $a = \DateTimeImmutable::createFromFormat('!Y-m-d', $from);
        $b = \DateTimeImmutable::createFromFormat('!Y-m-d', $to);

        return ($a === false || $b === false) ? 0 : intval($a->diff($b)->format('%r%a'));
    }

    /**
     * @param mixed $date
     */
    public static function state($date, string $today, int $soonDays): string
    {
        $date = static::date($date);
        if ($date === null) {
            return 'none';
        }
        if ($date < $today) {
            return 'late';
        }

        return static::days($today, $date) <= $soonDays ? 'soon' : 'later';
    }

    /**
     * The rows whose date is late or soon, each with its state and days left, the late ones first.
     *
     * @param array<int, array<string, mixed>> $rows each with 'date'
     * @return array<int, array<string, mixed>>
     */
    public static function due(array $rows, string $today, int $soonDays): array
    {
        $out = [];
        foreach ($rows as $row) {
            $state = static::state($row['date'] ?? null, $today, $soonDays);
            if ($state === 'late' || $state === 'soon') {
                $out[] = $row + ['state' => $state, 'days' => static::days($today, strval(static::date($row['date'])))];
            }
        }
        usort($out, function ($a, $b) {
            return $a['days'] <=> $b['days'];
        });

        return $out;
    }
}
