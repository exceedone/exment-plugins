<?php

namespace App\Plugins\ExmentRequests;

use Exceedone\Exment\Enums\Permission;
use Exceedone\Exment\Model\Workflow;

/**
 * The data of the screens, through Exment as the person: the person's own requests, the
 * approval inbox and the totals of the expense claims. Every row is read through Exment's scope
 * of the data (the permissions of the tables). The inbox is Exment's own list of workflow tasks
 * (WorkflowTaskService: the records whose current step the person works on and can act on now,
 * as the task icon of the header shows them), kept to the tables of the request pack. Approving
 * and sending back are done on Exment's page of the record, with Exment's workflow.
 */
class RequestData
{
    /** The most rows of a kind read for the numbers. */
    const LIMIT = 1000;

    /** The most tasks the inbox page shows. */
    const INBOX_LIMIT = 200;

    /**
     * The home.
     *
     * @return array<string, mixed>
     */
    public static function home(): array
    {
        $start = static::startStatus();
        $mine = static::mine();
        $inbox = static::inbox();

        return [
            'mine' => Summary::byStatus(array_map(function ($r) {
                return ['kind' => $r['kind'], 'status' => $r['status']];
            }, $mine), $start),
            'recent' => array_slice($mine, 0, 10),
            'inbox' => array_slice($inbox, 0, 10),
            'inbox_count' => count($inbox),
            'kinds' => static::kinds(),
            'expenses' => static::expenses(),
            'start_status' => $start,
        ];
    }

    /**
     * The approval inbox: every task of the request pack the person can act on now.
     *
     * @return array<string, mixed>
     */
    public static function inboxPage(): array
    {
        return ['inbox' => static::inbox(), 'kinds' => static::kinds(), 'limit' => static::INBOX_LIMIT];
    }

    /**
     * The kinds of requests the person may see: name => label, icon, whether the person may add
     * one, the address of Exment's page to add one, and of its list.
     *
     * @return array<string, array<string, mixed>>
     */
    public static function kinds(): array
    {
        $out = [];
        foreach (Requests::KINDS as $name => $icon) {
            $table = Requests::table($name);
            if (!isset($table) || !$table->hasPermission()) {
                continue;
            }
            $out[$name] = [
                'label' => strval($table->table_view_name),
                'icon' => strval($table->getOption('icon') ?: $icon),
                'can_add' => boolval($table->hasPermission(Permission::AVAILABLE_EDIT_CUSTOM_VALUE)),
                'create_url' => admin_url('data/' . $name . '/create'),
                'list_url' => admin_url('data/' . $name),
            ];
        }

        return $out;
    }

    /**
     * The person's own requests (made by the person), newest first.
     *
     * @return array<int, array<string, mixed>>
     */
    public static function mine(): array
    {
        $user = \Exment::user();
        if (!isset($user)) {
            return [];
        }
        $me = intval($user->getUserId());
        $rows = [];
        foreach (array_keys(static::kinds()) as $name) {
            $table = Requests::table($name);
            if (!isset($table)) {
                continue;
            }
            foreach ($table->getValueModel()->query()->where('created_user_id', $me)->orderByDesc('id')->limit(static::LIMIT)->get() as $value) {
                $rows[] = static::row($name, $value);
            }
        }
        usort($rows, function ($a, $b) {
            return strcmp($b['updated_at'], $a['updated_at']) ?: ($b['id'] <=> $a['id']);
        });

        return $rows;
    }

    /**
     * Exment's workflow tasks of the person on the tables of the request pack, newest first.
     *
     * @return array<int, array<string, mixed>>
     */
    public static function inbox(): array
    {
        $ids = [];
        foreach (array_keys(Requests::KINDS) as $name) {
            $table = Requests::table($name);
            if (isset($table)) {
                $ids[intval($table->id)] = $name;
            }
        }
        if (count($ids) === 0 || !class_exists('\\Exceedone\\Exment\\Services\\Workflow\\WorkflowTaskService')) {
            return [];
        }
        $tasks = [];
        try {
            foreach ((new \Exceedone\Exment\Services\Workflow\WorkflowTaskService())->getTasks() as $task) {
                $tableId = intval($task['custom_table_id'] ?? 0);
                if (!isset($ids[$tableId])) {
                    continue;
                }
                $tasks[] = [
                    'kind' => $ids[$tableId],
                    'kind_label' => strval($task['table_view_name'] ?? ''),
                    'id' => intval($task['morph_id'] ?? 0),
                    'label' => strval($task['label'] ?? ''),
                    'url' => strval($task['url'] ?? ''),
                    'status' => strval($task['status_name'] ?? ''),
                    'updated_at' => isset($task['updated_at']) ? $task['updated_at']->format('Y-m-d H:i') : '',
                ];
                if (count($tasks) >= static::INBOX_LIMIT) {
                    break;
                }
            }
        } catch (\Throwable $e) {
            \Log::warning('ExmentRequests could not read the workflow tasks: ' . $e->getMessage());
        }

        return $tasks;
    }

    /**
     * The totals of the expense claims, this month and the last: the person's own, and all the
     * person may see (the permissions of the table) when that is more than the person's own.
     *
     * @return array<string, mixed>|null null: no expense claims to see
     */
    public static function expenses(): ?array
    {
        $table = Requests::table(Requests::T_EXPENSE);
        $user = \Exment::user();
        if (!isset($table, $user) || !$table->hasPermission()) {
            return null;
        }
        $me = intval($user->getUserId());
        $today = Requests::today();
        [$from] = Summary::month($today, -1);
        $date = \Exceedone\Exment\Model\CustomColumn::getEloquent('apply_date', $table);
        $query = $table->getValueModel()->query();
        if (isset($date)) {
            $query->where($date->getQueryKey(), '>=', $from);
        }
        $all = [];
        $mine = [];
        foreach ($query->limit(static::LIMIT * 5)->get() as $value) {
            $v = (array) $value->value;
            $row = ['apply_date' => $v['apply_date'] ?? null, 'total' => $v['total'] ?? null, 'status' => static::statusOf($value)];
            $all[] = $row;
            if (intval($value->created_user_id) === $me) {
                $mine[] = $row;
            }
        }

        return [
            'mine' => Summary::expenses($mine, $today, Requests::APPROVED),
            'all' => count($all) > count($mine) ? Summary::expenses($all, $today, Requests::APPROVED) : null,
            'months' => [Summary::month($today, 0), Summary::month($today, -1)],
            'list_url' => admin_url('data/' . Requests::T_EXPENSE),
        ];
    }

    /** The name of the start status of the workflow of the pack ("下書き"). */
    public static function startStatus(): string
    {
        $table = Requests::table(Requests::T_EXPENSE);
        $workflow = isset($table) ? Workflow::getWorkflowByTable($table) : null;

        return isset($workflow) ? strval($workflow->start_status_name) : '';
    }

    /**
     * @param mixed $value (CustomValue)
     * @return array<string, mixed>
     */
    protected static function row(string $kind, $value): array
    {
        return [
            'kind' => $kind,
            'id' => intval($value->id),
            'label' => strval($value->getLabel()),
            'url' => strval($value->getUrl()),
            'status' => static::statusOf($value),
            'updated_at' => isset($value->updated_at) ? $value->updated_at->format('Y-m-d H:i') : '',
        ];
    }

    /**
     * The name of the workflow status of a record (null: it has not moved yet).
     *
     * @param mixed $value (CustomValue)
     */
    protected static function statusOf($value): ?string
    {
        try {
            $name = $value->workflow_status_name;
        } catch (\Throwable $e) {
            return null;
        }

        return is_nullorempty($name) ? null : strval($name);
    }
}
