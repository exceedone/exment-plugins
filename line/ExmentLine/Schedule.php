<?php

namespace App\Plugins\ExmentLine;

/**
 * When a step is sent: its wait from a base time (N minutes after, or N days after at a time of
 * day), in the time zone of the channel, moved out of the channel's quiet hours.
 *
 * Quiet hours "21:00"-"09:00" go over midnight: 22:30 moves to 09:00 of the next day, 03:00 to
 * 09:00 of the same day. An empty start or end: no quiet hours.
 */
class Schedule
{
    /**
     * @param array<string, mixed> $step wait_kind, wait_minutes, wait_days, at_time
     * @param array<string, mixed> $channel timezone, quiet_from, quiet_to
     */
    public static function sendAt(int $base, array $step, array $channel): int
    {
        $tz = static::zone(strval($channel['timezone'] ?? ''));
        $local = (new \DateTimeImmutable('@' . $base))->setTimezone($tz);
        if (($step['wait_kind'] ?? 'minutes') === 'days_at') {
            [$h, $m] = static::hm(strval($step['at_time'] ?? '')) ?? [10, 0];
            $days = max(0, intval($step['wait_days'] ?? 0));
            $at = $local->setTime($h, $m)->modify('+' . $days . ' days');
            if ($at->getTimestamp() <= $base) {
                $at = $at->modify('+1 day');
            }
            $time = $at->getTimestamp();
        } else {
            $time = $base + max(0, intval($step['wait_minutes'] ?? 0)) * 60;
        }

        return static::outOfQuiet($time, $channel);
    }

    /**
     * The time itself, or the end of the quiet hours when it falls in them.
     *
     * @param array<string, mixed> $channel
     */
    public static function outOfQuiet(int $time, array $channel): int
    {
        $from = static::hm(strval($channel['quiet_from'] ?? ''));
        $to = static::hm(strval($channel['quiet_to'] ?? ''));
        if ($from === null || $to === null || $from === $to) {
            return $time;
        }
        $tz = static::zone(strval($channel['timezone'] ?? ''));
        $local = (new \DateTimeImmutable('@' . $time))->setTimezone($tz);
        $minute = intval($local->format('G')) * 60 + intval($local->format('i'));
        $f = $from[0] * 60 + $from[1];
        $t = $to[0] * 60 + $to[1];
        if ($f < $t) {
            // the same day (e.g. 12:00-13:00)
            if ($minute >= $f && $minute < $t) {
                return $local->setTime($to[0], $to[1])->getTimestamp();
            }

            return $time;
        }
        // over midnight (e.g. 21:00-09:00)
        if ($minute >= $f) {
            return $local->modify('+1 day')->setTime($to[0], $to[1])->getTimestamp();
        }
        if ($minute < $t) {
            return $local->setTime($to[0], $to[1])->getTimestamp();
        }

        return $time;
    }

    /** @param array<string, mixed> $channel */
    public static function isQuiet(int $time, array $channel): bool
    {
        return static::outOfQuiet($time, $channel) !== $time;
    }

    /** The date (Y-m-d) of a time in the channel's time zone. */
    public static function localDate(int $time, string $timezone): string
    {
        return (new \DateTimeImmutable('@' . $time))->setTimezone(static::zone($timezone))->format('Y-m-d');
    }

    public static function zone(string $name): \DateTimeZone
    {
        try {
            return new \DateTimeZone($name !== '' ? $name : 'Asia/Tokyo');
        } catch (\Throwable $e) {
            return new \DateTimeZone('Asia/Tokyo');
        }
    }

    /** @return array{0: int, 1: int}|null "9:00", "21:30" */
    public static function hm(string $value): ?array
    {
        if (preg_match('/\A\s*([01]?\d|2[0-3]):([0-5]\d)(?::\d\d)?\s*\z/', $value, $m) !== 1) {
            return null;
        }

        return [intval($m[1]), intval($m[2])];
    }
}
