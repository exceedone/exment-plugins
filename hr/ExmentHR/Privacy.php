<?php

namespace App\Plugins\ExmentHR;

/**
 * Who sees what of an employee, without Exment (tested by tools/test-privacy.php).
 *
 * - directory: the fields any person who may see the roster sees (name, department, position,
 *   extension, place of work);
 * - full: also the personal fields (employee number, employment type, join date, status, note,
 *   manager) and the procedures. Only the employee, their manager (the column "manager" of the
 *   roster, when an administrator added it) and those who may edit every employee (the role group
 *   of the pack 人事・総務, or a system administrator).
 *
 * The app never shows more than this, whatever Exment's permissions of the table allow.
 */
class Privacy
{
    const DIRECTORY_FIELDS = ['name', 'department', 'department_name', 'position', 'extension', 'work_location'];

    const PERSONAL_FIELDS = ['employee_no', 'employment_type', 'join_date', 'status', 'note', 'manager', 'manager_name'];

    /**
     * The level of a person for an employee.
     *
     * @param array<string, mixed> $employee user (the employee's user id), manager (their manager's user id)
     */
    public static function level(int $viewer, array $employee, bool $hrAdmin): string
    {
        if ($hrAdmin) {
            return 'full';
        }
        if ($viewer <= 0) {
            return 'directory';
        }
        if (intval($employee['user'] ?? 0) === $viewer || intval($employee['manager'] ?? 0) === $viewer) {
            return 'full';
        }

        return 'directory';
    }

    /**
     * The fields of an employee a level may see (the others are left out, not emptied).
     *
     * @param array<string, mixed> $employee
     * @return array<string, mixed>
     */
    public static function fields(array $employee, string $level): array
    {
        $allowed = $level === 'full' ? array_merge(static::DIRECTORY_FIELDS, static::PERSONAL_FIELDS) : static::DIRECTORY_FIELDS;
        $out = ['id' => $employee['id'] ?? null];
        foreach ($allowed as $field) {
            if (array_key_exists($field, $employee)) {
                $out[$field] = $employee[$field];
            }
        }

        return $out + ['level' => $level];
    }

    /**
     * A search typed in the directory: null when nothing may be listed (no text and no department).
     *
     * @param mixed $q
     * @param mixed $department
     * @return array{q: string, department: int|null}|null
     */
    public static function search($q, $department): ?array
    {
        $q = mb_substr(trim(strval($q)), 0, 50);
        $department = ctype_digit(strval($department)) && intval($department) > 0 ? intval($department) : null;
        if ($q === '' && $department === null) {
            return null;
        }
        if ($q !== '' && preg_match('/[\x00-\x1F\x7F]/', $q) === 1) {
            return null;
        }

        return ['q' => $q, 'department' => $department];
    }

    /**
     * The progress of a procedure: its tasks done and in all.
     *
     * @param array<int, array<string, mixed>> $tasks each with done
     * @return array{done: int, total: int, rate: int}
     */
    public static function progress(array $tasks): array
    {
        $done = count(array_filter($tasks, function ($t) {
            return in_array(strval($t['done'] ?? ''), ['1', 'true'], true) || ($t['done'] ?? null) === true;
        }));
        $total = count($tasks);

        return ['done' => $done, 'total' => $total, 'rate' => $total > 0 ? intval(floor($done * 100 / $total)) : 0];
    }

    /**
     * Tasks not done, the late ones first, then by due date (none last).
     *
     * @param array<int, array<string, mixed>> $tasks each with due_date, done
     * @return array<int, array<string, mixed>> each with late (bool)
     */
    public static function openTasks(array $tasks, string $today): array
    {
        $out = [];
        foreach ($tasks as $task) {
            if (static::progress([$task])['done'] === 1) {
                continue;
            }
            $due = substr(strval($task['due_date'] ?? ''), 0, 10);
            $out[] = $task + ['late' => $due !== '' && $due < $today];
        }
        usort($out, function ($a, $b) {
            $c = ($b['late'] <=> $a['late']);
            if ($c !== 0) {
                return $c;
            }
            $da = strval($a['due_date'] ?? '') ?: '9999';
            $db = strval($b['due_date'] ?? '') ?: '9999';

            return strcmp($da, $db);
        });

        return $out;
    }
}
