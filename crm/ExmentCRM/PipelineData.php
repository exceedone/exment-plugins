<?php

namespace App\Plugins\ExmentCRM;

use Exceedone\Exment\Enums\SystemTableName;
use Exceedone\Exment\Model\CustomColumn;
use Exceedone\Exment\Model\CustomTable;

/**
 * The pipeline through Exment, as the person: the deals the person may see (Exment's scope of
 * the data), and a move of one deal that the person may edit (Exment's own check, which also
 * says no while a workflow locks the deal). The rules are Pipeline's.
 */
class PipelineData
{
    const LIMIT = 3000;

    /**
     * @return array<string, mixed> columns, filters, labels
     */
    public static function board(string $scope, string $periodKind, string $probability): array
    {
        $scope = in_array($scope, Metrics::SCOPES, true) ? $scope : 'mine';
        $periodKind = in_array($periodKind, Pipeline::PERIODS, true) ? $periodKind : 'month';
        $probability = in_array($probability, Pipeline::PROBABILITIES, true) ? $probability : '';
        $today = now()->format('Y-m-d');
        $period = $periodKind === 'all' ? null : Metrics::period($periodKind, $today);
        $user = \Exment::user();
        $me = isset($user) ? $user->getUserId() : null;
        $organizations = isset($me) ? HomeData::organizationsOf($me) : [];
        $owners = $scope === 'all' ? null : ($scope === 'team' ? HomeData::teamOf($me, $organizations) : (isset($me) ? [$me] : []));

        $deals = Metrics::ofOwners(static::deals($period['from'] ?? null), $owners);
        $customers = static::namesOf(Crm::T_CUSTOMER, array_column($deals, 'customer'), 'customer_name');
        $users = static::namesOf(SystemTableName::USER, array_column($deals, 'owner'), 'user_name');
        foreach ($deals as $i => $deal) {
            $deals[$i]['customer_name'] = $customers[strval($deal['customer'] ?? '')] ?? '';
            $deals[$i]['owner_name'] = $users[strval($deal['owner'] ?? '')] ?? '';
        }

        return [
            'columns' => Pipeline::board($deals, $period, $probability),
            'scope' => $scope,
            'period' => $periodKind,
            'range' => $period,
            'probability' => $probability,
            'stageLabels' => static::labels('stage'),
            'probabilityLabels' => static::labels('probability'),
            'lostLabels' => static::labels('lost_reason'),
            'canEdit' => static::canEditTable(),
            'workflow' => static::hasWorkflow(),
            'today' => $today,
        ];
    }

    /**
     * The open deals, and the deals won or lost since a day (null: all of them).
     *
     * @return array<int, array<string, mixed>>
     */
    public static function deals(?string $since): array
    {
        $table = Crm::table(Crm::T_DEAL);
        $stage = static::key($table, 'stage');
        if (!isset($table, $stage)) {
            return [];
        }
        $rows = $table->getValueModel()->query()->whereNotIn($stage, [Metrics::WON, Metrics::LOST])->limit(static::LIMIT)->get()->all();
        $won = $table->getValueModel()->query()->where($stage, Metrics::WON);
        $wonDate = static::key($table, 'won_date');
        if (isset($since, $wonDate)) {
            $won->where($wonDate, '>=', $since);
        }
        $lost = $table->getValueModel()->query()->where($stage, Metrics::LOST);
        if (isset($since)) {
            $lost->where('updated_at', '>=', $since . ' 00:00:00');
        }
        $rows = array_merge($rows, $won->limit(static::LIMIT)->get()->all(), $lost->limit(static::LIMIT)->get()->all());

        return array_map(function ($row) {
            return static::row($row);
        }, $rows);
    }

    /**
     * @param mixed $row a deal (CustomValue)
     * @return array<string, mixed>
     */
    public static function row($row): array
    {
        $v = (array) $row->value;

        return [
            'id' => $row->id,
            'name' => strval($v['deal_name'] ?? ''),
            'stage' => strval($v['stage'] ?? ''),
            'amount' => $v['expected_amount'] ?? null,
            'expected_date' => $v['expected_date'] ?? null,
            'won_date' => $v['won_date'] ?? null,
            'probability' => $v['probability'] ?? null,
            'next_action_date' => $v['next_action_date'] ?? null,
            'owner' => $v['owner'] ?? null,
            'customer' => $v['customer'] ?? null,
            'lost_on' => Metrics::day($row->updated_at),
        ];
    }

    /**
     * Move a deal to a stage, as the person.
     *
     * @param array<string, mixed> $input
     * @return array{ok: bool, error?: string, deal?: array<string, mixed>}
     */
    public static function move($id, string $stage, array $input): array
    {
        $table = Crm::table(Crm::T_DEAL);
        if (!isset($table) || !ctype_digit(strval($id))) {
            return ['ok' => false, 'error' => 'not_found'];
        }
        // through the person's scope of the data: a deal the person may not see is not found
        $deal = $table->getValueModel()->query()->whereKey(intval($id))->first();
        if (!isset($deal)) {
            return ['ok' => false, 'error' => 'not_found'];
        }
        if ($deal->enableEdit(true) !== true) {
            return ['ok' => false, 'error' => $deal->lockedWorkflow() ? 'workflow' : 'permission'];
        }
        $result = Pipeline::move(static::row($deal), $stage, $input, now()->format('Y-m-d'));
        if (!$result['ok']) {
            return $result;
        }
        $values = $result['values'];
        // a column the site does not have (a pack of 7.3.0 before the setup) is not written
        foreach (array_keys($values) as $column) {
            if (!isset($table) || CustomColumn::getEloquent($column, $table) === null) {
                unset($values[$column]);
            }
        }
        $deal->setValue($values);
        $deal->save();

        return ['ok' => true, 'deal' => static::row($deal)];
    }

    /** Whether the person may edit deals at all (the cards can be dragged). */
    public static function canEditTable(): bool
    {
        $table = Crm::table(Crm::T_DEAL);

        return isset($table) && boolval($table->hasPermission(\Exceedone\Exment\Enums\Permission::AVAILABLE_EDIT_CUSTOM_VALUE));
    }

    /** Whether a workflow runs on the deals (a deal it locks cannot be moved). */
    public static function hasWorkflow(): bool
    {
        $table = Crm::table(Crm::T_DEAL);
        if (!isset($table) || !class_exists(\Exceedone\Exment\Model\Workflow::class)) {
            return false;
        }
        try {
            return \Exceedone\Exment\Model\Workflow::getWorkflowByTable($table) !== null;
        } catch (\Throwable $e) {
            return false;
        }
    }

    /**
     * The labels of a select column of the deals, in the language of the site.
     *
     * @return array<string, string>
     */
    public static function labels(string $column): array
    {
        $table = Crm::table(Crm::T_DEAL);
        $model = isset($table) ? CustomColumn::getEloquent($column, $table) : null;

        return isset($model) ? Pipeline::labelsOf($model->getOption('select_item_valtext')) : [];
    }

    /**
     * The names of rows (customers, users) the person may see, by id.
     *
     * @param array<int, mixed> $ids
     * @return array<string, string>
     */
    public static function namesOf(string $tableName, array $ids, string $column): array
    {
        $table = CustomTable::getEloquent($tableName);
        $ids = array_values(array_unique(array_filter(array_map('strval', $ids), 'ctype_digit')));
        if (!isset($table) || count($ids) === 0) {
            return [];
        }
        $names = [];
        foreach (array_chunk($ids, 500) as $chunk) {
            foreach ($table->getValueModel()->query()->whereIn('id', $chunk)->get(['id', 'value']) as $row) {
                $names[strval($row->id)] = strval(array_get((array) $row->value, $column) ?? '');
            }
        }

        return $names;
    }

    protected static function key(?CustomTable $table, string $column): ?string
    {
        if (!isset($table)) {
            return null;
        }
        $model = CustomColumn::getEloquent($column, $table);

        return isset($model) ? strval($model->getQueryKey()) : null;
    }
}
