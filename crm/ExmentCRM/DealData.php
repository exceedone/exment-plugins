<?php

namespace App\Plugins\ExmentCRM;

use Exceedone\Exment\Enums\Permission;
use Exceedone\Exment\Enums\SystemTableName;
use Exceedone\Exment\Model\CustomColumn;
use Exceedone\Exment\Model\CustomTable;

/**
 * The page of a deal through Exment, as the person: the deal and what hangs on it (activities,
 * comments, quotes, contracts) the person may see (Exment's scope of the data), and an activity
 * added when the person may add activities. The rules are Deal's.
 */
class DealData
{
    const LIMIT = 500;

    /** The deal the person may see, or null. */
    public static function find($id)
    {
        $table = Crm::table(Crm::T_DEAL);
        if (!isset($table) || !ctype_digit(strval($id))) {
            return null;
        }

        return $table->getValueModel()->query()->whereKey(intval($id))->first();
    }

    /**
     * @param mixed $deal the deal (CustomValue)
     * @return array<string, mixed> for the view
     */
    public static function page($deal): array
    {
        $row = PipelineData::row($deal);
        $id = intval($deal->id);
        $activities = static::rowsOf(Crm::T_ACTIVITY, 'deal', $id, function ($v) {
            return [
                'type' => strval($v['activity_type'] ?? ''),
                'subject' => strval($v['subject'] ?? ''),
                'activity_at' => $v['activity_at'] ?? null,
                'status' => strval($v['status'] ?? ''),
                'note' => strval($v['note'] ?? ''),
                'owner' => $v['owner'] ?? null,
            ];
        });
        $quotes = static::rowsOf(Crm::T_QUOTE, 'deal', $id, function ($v) {
            return ['title' => strval($v['quote_title'] ?? ''), 'quote_date' => $v['quote_date'] ?? null, 'valid_until' => $v['valid_until'] ?? null, 'total' => $v['total'] ?? null];
        });
        $contracts = static::rowsOf(Crm::T_CONTRACT, 'deal', $id, function ($v) {
            return [
                'name' => strval($v['contract_name'] ?? ''), 'contract_date' => $v['contract_date'] ?? null, 'start_date' => $v['start_date'] ?? null,
                'end_date' => $v['end_date'] ?? null, 'auto_renewal' => boolval($v['auto_renewal'] ?? false), 'amount' => $v['amount'] ?? null,
            ];
        });
        $comments = static::comments($id);

        $users = PipelineData::namesOf(SystemTableName::USER, array_merge([$row['owner']], array_column($activities, 'owner'), array_column($comments, 'user')), 'user_name');
        foreach ($activities as $i => $activity) {
            $activities[$i]['owner_name'] = $users[strval($activity['owner'] ?? '')] ?? '';
        }
        foreach ($comments as $i => $comment) {
            $comments[$i]['user_name'] = $users[strval($comment['user'] ?? '')] ?? '';
        }
        $customers = PipelineData::namesOf(Crm::T_CUSTOMER, [$row['customer']], 'customer_name');

        $templates = [];
        // the comment is in the language of the person who changed the stage: every language of the plugin
        foreach (glob(__DIR__ . '/resources/lang/*/crm.php') ?: [] as $file) {
            $templates[] = strval(trans(Crm::LANG . 'pipeline.changed', [], basename(dirname($file))));
        }

        return [
            'deal' => $row + [
                'customer_name' => $customers[strval($row['customer'] ?? '')] ?? '',
                'owner_name' => $users[strval($row['owner'] ?? '')] ?? '',
                'lost_reason' => strval(array_get(EncryptedText::of($deal), 'lost_reason') ?? ''),
                'detail' => strval(array_get(EncryptedText::of($deal), 'detail') ?? ''),
            ],
            'timeline' => Deal::timeline($activities, $comments, $quotes, $contracts, array_values(array_unique($templates))),
            'quotes' => $quotes,
            'contracts' => $contracts,
            'stageLabels' => PipelineData::labels('stage'),
            'probabilityLabels' => PipelineData::labels('probability'),
            'lostLabels' => PipelineData::labels('lost_reason'),
            'typeLabels' => static::labels(Crm::T_ACTIVITY, 'activity_type'),
            'statusLabels' => static::labels(Crm::T_ACTIVITY, 'status'),
            'canEdit' => $deal->enableEdit(true) === true,
            'canAddActivity' => static::canAdd(Crm::T_ACTIVITY),
            'canAddQuote' => static::canAdd(Crm::T_QUOTE),
            'canAddContract' => static::canAdd(Crm::T_CONTRACT),
            'quoteUrl' => CopiesData::url('quote', $deal->id),
            'contractUrl' => CopiesData::url('contract', $deal->id),
            'today' => now()->format('Y-m-d'),
            'now' => now()->format('Y-m-d\TH:i'),
        ];
    }

    /**
     * Add an activity to a deal, as the person.
     *
     * @param mixed $deal
     * @param array<string, mixed> $input
     * @return array{ok: bool, error?: string}
     */
    public static function addActivity($deal, array $input): array
    {
        $table = Crm::table(Crm::T_ACTIVITY);
        if (!isset($table) || !static::canAdd(Crm::T_ACTIVITY)) {
            return ['ok' => false, 'error' => 'permission'];
        }
        $user = \Exment::user();
        $result = Deal::activityValues(
            $input,
            array_keys(static::labels(Crm::T_ACTIVITY, 'activity_type')),
            PipelineData::row($deal),
            isset($user) ? $user->getUserId() : null,
            CustomColumn::getEloquent('status', $table) !== null,
            now()->format('Y-m-d H:i:s')
        );
        if (!$result['ok']) {
            return $result;
        }
        $activity = $table->getValueModel();
        $activity->setValue($result['values']);
        $activity->save();

        return ['ok' => true];
    }

    /**
     * The rows of a table that link to the deal, that the person may see.
     *
     * @return array<int, array<string, mixed>>
     */
    protected static function rowsOf(string $tableName, string $column, int $dealId, callable $map): array
    {
        $table = Crm::table($tableName);
        $model = isset($table) ? CustomColumn::getEloquent($column, $table) : null;
        if (!isset($table, $model)) {
            return [];
        }

        return array_map(function ($row) use ($map) {
            return ['id' => $row->id] + $map(EncryptedText::of($row));
        }, $table->getValueModel()->query()->where($model->getQueryKey(), $dealId)->limit(static::LIMIT)->get()->all());
    }

    /** @return array<int, array<string, mixed>> the comments on the deal */
    protected static function comments(int $dealId): array
    {
        $table = CustomTable::getEloquent(SystemTableName::COMMENT);
        if (!isset($table)) {
            return [];
        }

        return array_map(function ($row) {
            return ['id' => $row->id, 'text' => strval(array_get(EncryptedText::of($row), 'comment_detail') ?? ''), 'at' => strval($row->created_at), 'user' => $row->created_user_id];
        }, $table->getValueModel()->query()->where('parent_type', Crm::T_DEAL)->where('parent_id', $dealId)->limit(static::LIMIT)->get()->all());
    }

    /** @return array<string, string> */
    protected static function labels(string $tableName, string $column): array
    {
        $table = Crm::table($tableName);
        $model = isset($table) ? CustomColumn::getEloquent($column, $table) : null;

        return isset($model) ? Pipeline::labelsOf($model->getOption('select_item_valtext')) : [];
    }

    protected static function canAdd(string $tableName): bool
    {
        $table = Crm::table($tableName);

        return isset($table) && boolval($table->hasPermission(Permission::AVAILABLE_EDIT_CUSTOM_VALUE));
    }
}
