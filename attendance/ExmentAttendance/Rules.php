<?php

namespace App\Plugins\ExmentAttendance;

/**
 * What a company decides for itself (the page 設定): the closing unit, how the hours of a day off
 * and of a shift past midnight are counted, whether a break is taken off by itself, who approves.
 * A change never works out again a day that is applied for or approved.
 */
class Rules
{
    const UNIT = 'close_unit';
    const AUTO_BREAK = 'auto_break';
    const LEGAL_OFF = 'legal_off';
    const MIDNIGHT = 'midnight';
    const SELF_APPROVE = 'self_approve';
    const SHIFT_HOURS = 'shift_hours';

    /** The approvers of a department: approver:org:12 = "3,8"; of the whole company: approver:org:0. */
    const APPROVER = 'approver:org:';

    /** Hours after the start of a shift until which a punch of the next day still belongs to it. */
    const SHIFT_HOURS_DEFAULT = 16;

    /**
     * How the timesheets of a month are closed and approved: 'half' (1st–15th, 16th–end) or
     * 'month'. A change counts from a month on, so the months before keep their periods:
     * "half,2027-02:month,2027-09:half". A value without a month counts from the beginning.
     */
    public static function closeUnit(?string $month = null): string
    {
        $month = $month ?? now()->format('Y-m');
        $unit = 'half';
        foreach (static::units() as $from => $u) {
            if ($from <= $month) {
                $unit = $u;
            }
        }

        return $unit;
    }

    /** @return array<string, string> the month from which on ("" the beginning) => unit, in order */
    public static function units(): array
    {
        $units = [];
        foreach (explode(',', strval(Settings::get(static::UNIT))) as $part) {
            if (preg_match('/^(?:(\d{4}-\d{2}):)?(half|month)$/', trim($part), $m)) {
                $units[$m[1]] = $m[2];
            }
        }
        ksort($units);

        return $units;
    }

    public static function saveCloseUnit(string $unit, string $from): void
    {
        $units = array_filter(static::units(), function ($month) use ($from) {
            return $month < $from;
        }, ARRAY_FILTER_USE_KEY);
        if (!isset($units[''])) {
            $units = ['' => 'half'] + $units;
        }
        if (end($units) !== $unit) {
            $units[$from] = $unit;
        }
        $parts = [];
        foreach ($units as $month => $u) {
            $parts[] = ($month === '' ? '' : $month . ':') . $u;
        }
        Settings::set(static::UNIT, implode(',', $parts));
    }

    /** Whether the break the law asks for is taken off when none is entered. */
    public static function autoBreak(): bool
    {
        return Settings::get(static::AUTO_BREAK) !== '0';
    }

    /**
     * The weekdays that are the statutory days off (法定の休日); null when none is chosen: the
     * hours of every day off then count as holiday hours. With some chosen, the work of the other
     * days off counts as that of a working day (over 8 hours: overtime).
     *
     * @return int[]|null
     */
    public static function legalOff(): ?array
    {
        $value = strval(Settings::get(static::LEGAL_OFF));

        return $value === '' ? null : array_map('intval', explode(',', $value));
    }

    /** Whether a shift past midnight is split at 0:00 into its two days; else it counts to its end as the day it began. */
    public static function splitsAtMidnight(): bool
    {
        return Settings::get(static::MIDNIGHT) !== 'start';
    }

    public static function selfApprove(): bool
    {
        return Settings::get(static::SELF_APPROVE) === '1';
    }

    /**
     * Only a system administrator: an approver could otherwise allow it, approve their own and take
     * it back. Written only when it changes, and kept when it is turned off: the row says who
     * changed it last and when, and its history the times before.
     */
    public static function saveSelfApprove(bool $allow): void
    {
        if (Att::isAdmin() && $allow !== static::selfApprove()) {
            Settings::set(static::SELF_APPROVE, $allow ? '1' : '0');
        }
    }

    public static function shiftHours(): int
    {
        $hours = intval(Settings::get(static::SHIFT_HOURS));

        return $hours >= 8 && $hours <= 36 ? $hours : static::SHIFT_HOURS_DEFAULT;
    }

    // ---- who approves ------------------------------------------------------

    /** @return array<int, int[]> department (0: the whole company) => the people who approve it */
    public static function approvers(): array
    {
        return array_map(function ($value) {
            return array_values(array_filter(array_map('intval', explode(',', $value))));
        }, Settings::numbered(static::APPROVER));
    }

    public static function addApprover(int $org, int $user): void
    {
        $users = static::approvers()[$org] ?? [];
        if (!in_array($user, $users, true)) {
            Settings::set(static::APPROVER . $org, implode(',', array_merge($users, [$user])));
        }
    }

    public static function removeApprover(int $org, int $user): void
    {
        $users = array_diff(static::approvers()[$org] ?? [], [$user]);
        Settings::set(static::APPROVER . $org, count($users) > 0 ? implode(',', $users) : null);
    }

    /** @return int[] the departments a person approves (0: the whole company) */
    public static function approves(int $user): array
    {
        return array_keys(array_filter(static::approvers(), function ($users) use ($user) {
            return $user > 0 && in_array($user, $users, true);
        }));
    }
}
