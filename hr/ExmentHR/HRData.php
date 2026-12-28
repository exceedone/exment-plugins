<?php

namespace App\Plugins\ExmentHR;

/**
 * The data of the screens that are read through Exment's scope of the data, as the person: the
 * numbers and the procedures for HR, and the person's tasks. (The staff list itself is read by
 * Roster, under its rules.)
 */
class HRData
{
    const LIMIT = 500;

    /**
     * The home.
     *
     * @return array<string, mixed>
     */
    public static function home(?array $search): array
    {
        $hrAdmin = HR::isHrAdmin();

        return [
            'me' => Roster::mine(),
            'reports' => Roster::reports(),
            'search' => $search,
            'found' => isset($search) ? Roster::search($search) : null,
            'limit' => Roster::LIMIT,
            'departments' => static::departments(),
            'tasks' => static::myTasks(),
            'hr_admin' => $hrAdmin,
            'admin' => $hrAdmin ? static::adminPanel() : null,
            'manager_column' => Manager::columnThere(),
        ];
    }

    /**
     * The departments for the search (the organizations; their names are shown to every user).
     *
     * @return array<int, string>
     */
    public static function departments(): array
    {
        $table = HR::table('organization');
        if (!isset($table)) {
            return [];
        }
        $out = [];
        foreach ($table->getValueModel()->query()->withoutGlobalScopes()->whereNull('deleted_at')->orderBy('id')->limit(300)->get() as $row) {
            $out[intval($row->id)] = strval(array_get(EncryptedText::of($row), 'organization_name', ''));
        }

        return $out;
    }

    /**
     * The person's tasks not done (late first), of the procedures the person may see.
     *
     * @return array<int, array<string, mixed>>
     */
    public static function myTasks(): array
    {
        $table = HR::table(HR::T_TASK);
        $me = HR::me();
        if (!isset($table) || $me <= 0 || !$table->hasPermission()) {
            return [];
        }
        $rows = [];
        foreach ($table->getValueModel()->query()->where(HR::key(HR::T_TASK, 'assignee'), $me)->orderBy('id')->limit(static::LIMIT)->get() as $row) {
            $v = EncryptedText::of($row);
            $rows[] = [
                'id' => intval($row->id),
                'task' => strval($v['task'] ?? ''),
                'due_date' => $v['due_date'] ?? null,
                'done' => $v['done'] ?? null,
                'procedure' => intval($row->parent_id),
                'url' => strval($row->getUrl()),
            ];
        }

        return Privacy::openTasks($rows, HR::today());
    }

    /**
     * For HR: the employees by status, the joins and leaves of this month, the procedures not
     * done with their progress.
     *
     * @return array<string, mixed>
     */
    public static function adminPanel(): array
    {
        $employees = HR::table(HR::T_EMPLOYEE);
        $byStatus = [];
        if (isset($employees)) {
            foreach (['active', 'leave', 'retired'] as $status) {
                $byStatus[$status] = intval($employees->getValueModel()->query()->where(HR::key(HR::T_EMPLOYEE, 'status'), $status)->count());
            }
        }
        $from = now()->startOfMonth()->format('Y-m-d');
        $to = now()->endOfMonth()->format('Y-m-d');
        $procedures = [];
        $joins = 0;
        $leaves = 0;
        $table = HR::table(HR::T_PROCEDURE);
        $tasks = HR::table(HR::T_TASK);
        if (isset($table)) {
            foreach ($table->getValueModel()->query()->orderBy('id')->limit(static::LIMIT)->get() as $row) {
                $v = EncryptedText::of($row);
                $date = substr(strval($v['scheduled_date'] ?? ''), 0, 10);
                $type = strval($v['procedure_type'] ?? '');
                if ($date >= $from && $date <= $to) {
                    $joins += $type === 'join' ? 1 : 0;
                    $leaves += $type === 'leave' ? 1 : 0;
                }
                if (strval($v['status'] ?? '') === 'done') {
                    continue;
                }
                $taskRows = isset($tasks) ? $tasks->getValueModel()->query()->where('parent_id', $row->id)->where('parent_type', HR::T_PROCEDURE)->get()->map(function ($t) {
                    return ['done' => array_get((array) $t->value, 'done')];
                })->all() : [];
                $procedures[] = [
                    'id' => intval($row->id),
                    'title' => strval($v['title'] ?? ''),
                    'type' => $type,
                    'person' => strval($v['person_name'] ?? ''),
                    'date' => $date,
                    'status' => strval($v['status'] ?? ''),
                    'progress' => Privacy::progress($taskRows),
                    'url' => strval($row->getUrl()),
                ];
            }
        }
        usort($procedures, function ($a, $b) {
            return strcmp($a['date'] ?: '9999', $b['date'] ?: '9999');
        });

        return [
            'by_status' => $byStatus,
            'joins' => $joins,
            'leaves' => $leaves,
            'procedures' => $procedures,
            'type_labels' => static::labels(HR::T_PROCEDURE, 'procedure_type'),
            'status_labels' => static::labels(HR::T_PROCEDURE, 'status'),
        ];
    }

    /**
     * The choices of a select column (value => label).
     *
     * @return array<string, string>
     */
    public static function labels(string $tableName, string $column): array
    {
        $table = HR::table($tableName);
        $model = isset($table) ? \Exceedone\Exment\Model\CustomColumn::getEloquent($column, $table) : null;
        $text = isset($model) ? $model->getOption('select_item_valtext') : null;
        $out = [];
        foreach (preg_split('/\r\n|\r|\n/', is_array($text) ? implode("\n", $text) : strval($text)) ?: [] as $line) {
            $parts = explode(',', $line, 2);
            if (trim($parts[0]) !== '') {
                $out[trim($parts[0])] = trim($parts[1] ?? $parts[0]);
            }
        }

        return $out;
    }

    /**
     * The procedures of an employee (only for those who see the personal fields; read through
     * Exment's scope, so HR sees them and the others what Exment lets them see).
     *
     * @return array<int, array<string, mixed>>
     */
    public static function proceduresOf(int $employeeId): array
    {
        $table = HR::table(HR::T_PROCEDURE);
        if (!isset($table) || !$table->hasPermission()) {
            return [];
        }
        $out = [];
        foreach ($table->getValueModel()->query()->where(HR::key(HR::T_PROCEDURE, 'employee'), $employeeId)->orderByDesc('id')->limit(50)->get() as $row) {
            $v = EncryptedText::of($row);
            $out[] = ['title' => strval($v['title'] ?? ''), 'type' => strval($v['procedure_type'] ?? ''), 'date' => $v['scheduled_date'] ?? null, 'status' => strval($v['status'] ?? ''), 'url' => strval($row->getUrl())];
        }

        return $out;
    }
}
