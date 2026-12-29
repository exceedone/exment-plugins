<?php

namespace App\Plugins\ExmentPM;

/**
 * What each person finished, by work type, and who to ask next: the arithmetic, without a database
 * (tested on its own: tools/test-pm-strengths.php). No AI anywhere: counts, shares and a middle
 * value. PortalWorkDone reads and keeps the rows, PortalStrengthsTrait shows them.
 *
 * For sharing out work, not for judging people: the screen says so, and nothing here ranks them.
 */
class PortalStrengths
{
    /** Fewer than this many to count from: not known yet, no share is shown. */
    const MIN_SAMPLE = 5;

    /** The periods offered, in days. */
    const PERIODS = [90, 180, 365];
    const PERIOD = 180;

    /** Put back to not done within this many seconds: a slip of the finger, not counted. */
    const SLIP_SECONDS = 3600;

    /** The reasons offered with a No. */
    const REASONS = ['busy', 'other_person', 'training', 'other'];

    /** After "busy": how many days the person's load counts BUSY_LOAD more in that project. */
    const BUSY_DAYS = 7;
    const BUSY_LOAD = 3;

    /**
     * The score of a work type is the share in time (0.7) and the share not put back (0.3), out of
     * 100. As if everybody had finished PRIOR more, at PRIOR_SHARE of the others' share: one lucky
     * issue does not beat twenty, and who has not done the work before starts a little below.
     */
    const PRIOR = 5;
    const PRIOR_SHARE = 0.8;
    const WEIGHT_ON_TIME = 70;
    const WEIGHT_NOT_BACK = 30;

    /**
     * The completions of one issue, from its history in order (oldest first).
     *
     * A completion is a change from not done to done, for who was the assignee then. When the same
     * save also changed the assignee (handed back to whoever asked), it is for the one before. An
     * issue filed as done (an import) is none: when it was finished is not known.
     *
     * @param array<int, array{id: int, at: string, old: array<string, mixed>, new: array<string, mixed>}> $revisions
     * @param array<int|string, bool> $done the statuses that mean done, as keys
     * @param array{status: string, assignees: string, due: string} $columns
     * @param array<int, int> $assigneesNow used when the history names nobody
     * @return array<int, array{rev: int, at: string, due: string|null, back: string|null, users: array<int, bool|null>}>
     *         users: id => in time (null: no due date, or it was over when they got the issue)
     */
    public static function completions(array $revisions, array $done, array $columns, array $assigneesNow = []): array
    {
        $isDone = function (array $value) use ($done, $columns) {
            $status = $value[$columns['status']] ?? null;

            return is_scalar($status) && isset($done[strval($status)]);
        };
        $out = [];
        $since = [];   // assignee => the day they got the issue
        foreach ($revisions as $r) {
            $at = substr(strval($r['at']), 0, 19);
            $day = substr($at, 0, 10);
            $before = static::ids($r['old'][$columns['assignees']] ?? null);
            $after = static::ids($r['new'][$columns['assignees']] ?? null);
            $filed = empty($r['old']);
            if (!$filed && !$isDone($r['old']) && $isDone($r['new'])) {
                $who = $before !== [] ? $before : $after;
                if ($who === []) {
                    $who = $assigneesNow;
                }
                $due = static::day($r['new'][$columns['due']] ?? null);
                $users = [];
                foreach ($who as $id) {
                    $late = $due !== null && isset($since[$id]) && strcmp($since[$id], $due) > 0;
                    $users[$id] = $due === null || $late ? null : strcmp($day, $due) <= 0;
                }
                $out[] = ['rev' => intval($r['id']), 'at' => $at, 'due' => $due, 'back' => null, 'users' => $users];
            } elseif (!$filed && $isDone($r['old']) && !$isDone($r['new']) && $out !== []) {
                $n = count($out) - 1;
                if ($out[$n]['back'] === null) {
                    if (strtotime($at) - strtotime($out[$n]['at']) <= static::SLIP_SECONDS) {
                        array_pop($out);
                    } else {
                        $out[$n]['back'] = $at;
                    }
                }
            }
            $left = array_diff_key($since, array_flip($after));
            $since = array_diff_key($since, $left);
            foreach ($after as $id) {
                $since[$id] = $since[$id] ?? $day;
            }
        }

        return $out;
    }

    /**
     * The numbers of each person and work type.
     *
     * @param array<int, array<string, mixed>> $rows user_id, issue_id, on_time, reopened_at, is_last, people, estimate_h, actual_h
     * @param callable(array<string, mixed>): array<int, string> $kindsOf the work types of a row
     * @return array<int, array<string, array<string, mixed>>> user => work type ('' for all of them) => numbers()
     */
    public static function table(array $rows, callable $kindsOf): array
    {
        $sums = [];
        foreach ($rows as $row) {
            $user = intval($row['user_id']);
            foreach (array_unique(array_merge([''], $kindsOf($row))) as $kind) {
                $s = $sums[$user][$kind] ?? static::nothing();
                $s['ends']++;
                if (!empty($row['reopened_at'])) {
                    $s['back']++;
                }
                if (!empty($row['is_last'])) {
                    $s['n']++;
                    if ($row['on_time'] !== null) {
                        $s['due_n']++;
                        $s['due_ok'] += $row['on_time'] ? 1 : 0;
                    }
                    $est = floatval($row['estimate_h'] ?? 0);
                    $act = floatval($row['actual_h'] ?? 0);
                    if (intval($row['people'] ?? 1) === 1 && $est > 0 && $act > 0) {
                        $s['gaps'][] = ($act - $est) / $est * 100;
                    }
                }
                $sums[$user][$kind] = $s;
            }
        }
        $out = [];
        foreach ($sums as $user => $kinds) {
            foreach ($kinds as $kind => $s) {
                $out[$user][$kind] = static::numbers($s);
            }
        }

        return $out;
    }

    /** @return array{n: int, due_n: int, due_ok: int, ends: int, back: int, gaps: array<int, float>} */
    protected static function nothing(): array
    {
        return ['n' => 0, 'due_n' => 0, 'due_ok' => 0, 'ends' => 0, 'back' => 0, 'gaps' => []];
    }

    /**
     * The shares, each null below MIN_SAMPLE: not known yet.
     *
     * @param array{n: int, due_n: int, due_ok: int, ends: int, back: int, gaps: array<int, float>} $s
     * @return array{n: int, due_n: int, due_ok: int, ends: int, back: int, gap_n: int, on_time: int|null, gap: int|null, reopened: int|null}
     */
    public static function numbers(array $s): array
    {
        $gapN = count($s['gaps']);

        return [
            'n' => $s['n'],
            'due_n' => $s['due_n'],
            'due_ok' => $s['due_ok'],
            'ends' => $s['ends'],
            'back' => $s['back'],
            'gap_n' => $gapN,
            'on_time' => $s['due_n'] >= static::MIN_SAMPLE ? intval(round($s['due_ok'] * 100 / $s['due_n'])) : null,
            'gap' => $gapN >= static::MIN_SAMPLE ? intval(round(static::middle($s['gaps']))) : null,
            'reopened' => $s['ends'] >= static::MIN_SAMPLE ? intval(round($s['back'] * 100 / $s['ends'])) : null,
        ];
    }

    /** @param non-empty-array<int, float> $values */
    protected static function middle(array $values): float
    {
        sort($values);
        $n = count($values);
        $half = intdiv($n, 2);

        return $n % 2 === 1 ? $values[$half] : ($values[$half - 1] + $values[$half]) / 2;
    }

    /**
     * The score of each candidate for one work type, 0 to 100.
     *
     * @param array<int, array<string, mixed>|null> $cells user => numbers() of the work type, null: nothing
     * @return array<int, float>
     */
    public static function scores(array $cells): array
    {
        $dueN = $dueOk = $ends = $back = 0;
        foreach ($cells as $c) {
            $dueN += intval($c['due_n'] ?? 0);
            $dueOk += intval($c['due_ok'] ?? 0);
            $ends += intval($c['ends'] ?? 0);
            $back += intval($c['back'] ?? 0);
        }
        $average = $dueN > 0 ? $dueOk / $dueN : 1;
        $kept = ($ends > 0 ? 1 - $back / $ends : 1) * static::PRIOR_SHARE;
        $out = [];
        foreach ($cells as $user => $c) {
            // finished without a due date: experience, taken as the average share
            $n = max(intval($c['n'] ?? 0), intval($c['due_n'] ?? 0));
            $a = (intval($c['due_ok'] ?? 0) + ($n - intval($c['due_n'] ?? 0)) * $average + $average * static::PRIOR_SHARE * static::PRIOR) / ($n + static::PRIOR);
            $b = (intval($c['ends'] ?? 0) - intval($c['back'] ?? 0) + $kept * static::PRIOR) / (intval($c['ends'] ?? 0) + static::PRIOR);
            $out[$user] = $a * static::WEIGHT_ON_TIME + $b * static::WEIGHT_NOT_BACK;
        }

        return $out;
    }

    /**
     * The one person to propose, or null when nobody is left.
     *
     * The category's default assignee first, as in IssueAutofill. Then who has done the work before
     * (MIN_SAMPLE or more) and has less than half of the cap to do; then everybody else below the
     * cap, so that the work also goes to who has not done it yet. Among them the best score times
     * the room: 1 with nothing open, down to a half just before the cap.
     * After a No "for training": who did the least of this work, then who has the least open.
     *
     * @param array<int, array{cell: array<string, mixed>|null, open: int, late: int, busy: bool, latest: int}> $candidates
     *        latest: the newest issue they have open (its id), so that ties go around
     * @param array<int, int> $refused who was answered No for this issue
     */
    public static function pick(array $candidates, array $refused, int $cap, ?int $default = null, bool $training = false): ?int
    {
        $cap = max(1, $cap);
        $cells = [];
        foreach ($candidates as $user => $c) {
            $cells[$user] = $c['cell'];
        }
        $scores = static::scores($cells);
        $list = [];
        foreach ($candidates as $user => $c) {
            $load = static::load($c);
            if (in_array($user, $refused, true) || $load >= $cap) {
                continue;
            }
            if ($user === $default && !$training) {
                return $user;
            }
            $n = intval($c['cell']['n'] ?? 0);
            $first = !$training && $n >= static::MIN_SAMPLE && $load * 2 < $cap ? 1 : 0;
            $points = $training ? -$n : round($scores[$user] * (1 - $load / ($cap * 2)), 6);
            $list[] = [$first, $points, -$load, -$c['latest'], -$user, $user];
        }
        if ($list === []) {
            return null;
        }
        rsort($list);

        return $list[0][5];
    }

    /**
     * What a person has to do now: an overdue issue counts twice.
     *
     * @param array{open: int, late: int, busy: bool} $c
     */
    public static function load(array $c): int
    {
        return $c['open'] + $c['late'] + ($c['busy'] ? static::BUSY_LOAD : 0);
    }

    /** The same name in two projects is the same work type. */
    public static function nameKey(string $name): string
    {
        $name = function_exists('mb_convert_kana') ? mb_convert_kana($name, 'KVas', 'UTF-8') : $name;

        return mb_strtolower(trim(strval(preg_replace('/\s+/u', ' ', $name))), 'UTF-8');
    }

    /** @param mixed $days */
    public static function period($days): int
    {
        return is_scalar($days) && in_array(intval($days), static::PERIODS, true) ? intval($days) : static::PERIOD;
    }

    /** @param mixed $reason */
    public static function reason($reason): ?string
    {
        return is_string($reason) && in_array($reason, static::REASONS, true) ? $reason : null;
    }

    /**
     * User ids of a stored value ("3", 3, ["3", 4]).
     *
     * @param mixed $raw
     * @return array<int, int>
     */
    public static function ids($raw): array
    {
        $out = [];
        foreach (is_array($raw) ? $raw : [$raw] as $id) {
            if (is_scalar($id) && intval($id) > 0) {
                $out[] = intval($id);
            }
        }

        return array_values(array_unique($out));
    }

    /** @param mixed $raw */
    public static function day($raw): ?string
    {
        return is_string($raw) && preg_match('/\A\d{4}-\d{2}-\d{2}/', $raw) === 1 ? substr($raw, 0, 10) : null;
    }
}
