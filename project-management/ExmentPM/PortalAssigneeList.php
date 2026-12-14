<?php

namespace App\Plugins\ExmentPM;

/**
 * The list of open issues by assignee, across the projects (PortalAssigneeTrait): the parts
 * that need no database - who is listed, the order and the groups of the rows, the file.
 */
class PortalAssigneeList
{
    /** People listed at once, at most. */
    const MAX_PEOPLE = 20;

    /** In the address (as=none): nobody chosen, on purpose. */
    const NOBODY = 'none';

    /** Rows read at most; the screen says when there are more. */
    const MAX_ROWS = 500;

    /**
     * The people to list: the ones asked for ("me" is the viewer), only the ones the viewer may
     * choose, each once, in the order asked; the viewer when nobody was asked for. "none" alone
     * is nobody, on purpose (「全員を外す」): an empty list, and the page asks to choose.
     *
     * @param array<int, mixed> $asked
     * @param array<int, int> $allowed user ids the viewer may choose
     * @return array<int, int>
     */
    public static function chosen(array $asked, int $me, array $allowed): array
    {
        if (array_values(array_map('strval', $asked)) === [static::NOBODY]) {
            return [];
        }
        $allowed = array_flip(array_map('intval', $allowed));
        $out = [];
        foreach ($asked as $one) {
            $id = strval($one) === 'me' ? $me : intval($one);
            if ($id > 0 && ($id === $me || isset($allowed[$id])) && !in_array($id, $out, true)) {
                $out[] = $id;
            }
            if (count($out) >= static::MAX_PEOPLE) {
                break;
            }
        }

        return empty($out) && $me > 0 ? [$me] : $out;
    }

    /**
     * The due filter as dates: [from, to], either null for no bound. "week" is today and the six
     * days after; "overdue" is before today.
     *
     * @return array{0: ?string, 1: ?string}|null null: no filter
     */
    public static function dueRange(string $due, string $today): ?array
    {
        if ($due === 'overdue') {
            return [null, date('Y-m-d', strtotime($today . ' -1 day'))];
        }
        if ($due === 'week') {
            return [$today, date('Y-m-d', strtotime($today . ' +6 days'))];
        }

        return null;
    }

    /**
     * The days from today to a due date: 0 today, 1 tomorrow, negative when it has passed;
     * null for no date (or one that is not a date).
     */
    public static function daysLeft(?string $due, string $today): ?int
    {
        $from = strtotime($today . ' 00:00:00 UTC');
        $to = is_string($due) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $due) ? strtotime($due . ' 00:00:00 UTC') : false;
        if ($from === false || $to === false) {
            return null;
        }

        return intval(round(($to - $from) / 86400));
    }

    /**
     * The rows in groups. By project: one group per project, in the order of $projects. By
     * assignee: one group per chosen person (an issue of two of them is under both; a person
     * with no open issue has a group too, with no rows - a meeting sees that as well), the rows
     * by project. Inside a group: the due date first, none last, then the newest issue.
     *
     * @param array<int, array<string, mixed>> $rows each with id, project_id, due, as (user ids)
     * @param array<int, string> $projects project ids in their order
     * @param array<int, string> $people chosen user id => name, in the order chosen
     * @return array<int, array{key: string, name: string, count: int, late: int, rows: array<int, array<string, mixed>>}>
     */
    public static function arrange(array $rows, array $projects, array $people, string $by): array
    {
        $rank = array_flip(array_map('strval', $projects));
        $byDue = function (array $a, array $b) {
            $da = strval($a['due'] ?? '');
            $db = strval($b['due'] ?? '');
            if (($da === '') !== ($db === '')) {
                return $da === '' ? 1 : -1;
            }

            return ($da <=> $db) ?: (intval($b['id'] ?? 0) <=> intval($a['id'] ?? 0));
        };
        $byProject = function (array $a, array $b) use ($rank, $byDue) {
            $pa = $rank[strval($a['project_id'] ?? '')] ?? PHP_INT_MAX;
            $pb = $rank[strval($b['project_id'] ?? '')] ?? PHP_INT_MAX;

            return ($pa <=> $pb) ?: $byDue($a, $b);
        };
        $group = function (string $key, string $name, array $list) {
            return [
                'key' => $key,
                'name' => $name,
                'count' => count($list),
                'late' => count(array_filter($list, function ($r) {
                    return !empty($r['late']);
                })),
                'rows' => array_values($list),
            ];
        };

        $out = [];
        if ($by === 'as') {
            foreach ($people as $id => $name) {
                $list = array_values(array_filter($rows, function ($r) use ($id) {
                    return in_array(intval($id), array_map('intval', (array) ($r['as'] ?? [])), true);
                }));
                usort($list, $byProject);
                $out[] = $group('u' . intval($id), strval($name), $list);
            }

            return $out;
        }
        usort($rows, $byProject);
        $lists = [];
        foreach ($rows as $row) {
            $lists[strval($row['project_id'] ?? '')][] = $row;
        }
        foreach ($lists as $projectId => $list) {
            $out[] = $group('p' . $projectId, strval($list[0]['project'] ?? ''), $list);
        }

        return $out;
    }

    /**
     * The same rows as lines of a file: one per row of the screen, the columns of the screen.
     *
     * @param array<int, array<string, mixed>> $groups arrange()
     * @param array<int, string> $names user id => name (of every assignee on the rows)
     * @return array<int, array<int, string>>
     */
    public static function lines(array $groups, array $names): array
    {
        $lines = [];
        foreach ($groups as $group) {
            foreach ($group['rows'] as $row) {
                $lines[] = [
                    implode(', ', array_values(array_filter(array_map(function ($id) use ($names) {
                        return strval($names[intval($id)] ?? '');
                    }, (array) ($row['as'] ?? [])), 'strlen'))),
                    strval($row['project'] ?? ''),
                    strval($row['key'] ?? ''),
                    strval($row['subject'] ?? ''),
                    strval(($row['status']['l'] ?? '')),
                    strval($row['due'] ?? ''),
                    strval(($row['priority']['l'] ?? '')),
                    strval($row['up'] ?? ''),
                ];
            }
        }

        return $lines;
    }
}
