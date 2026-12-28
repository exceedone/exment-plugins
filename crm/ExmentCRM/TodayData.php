<?php

namespace App\Plugins\ExmentCRM;

use Exceedone\Exment\Model\CustomColumn;

/**
 * Reads and changes the rows of the page "today's visits and follow-ups" through Exment, as the
 * person: the activities and the deals the person may see (Exment's own scope of the data), and a
 * change only where Exment lets the person edit the row (its permission, a workflow that locks it).
 */
class TodayData
{
    /** At most this many activities are read. */
    const LIMIT = 2000;

    /**
     * @return array<string, mixed> Today::plan() with 'scope'
     */
    public static function load(string $scope): array
    {
        $scope = in_array($scope, ['mine', 'team'], true) ? $scope : 'mine';
        $today = now()->format('Y-m-d');
        $user = \Exment::user();
        $me = isset($user) ? strval($user->getUserId()) : null;
        $owners = [];
        if (isset($me)) {
            $owners = $scope === 'team' ? HomeData::teamOf($me, HomeData::organizationsOf($me)) : [$me];
        }
        $activities = Metrics::ofOwners(static::activities($today), $owners);
        $deals = Metrics::ofOwners(HomeData::deals($today), $owners);
        $names = [];
        foreach ($deals as $deal) {
            $names[strval($deal['id'])] = $deal['name'];
        }
        $plan = Today::plan($activities, $deals, $today);

        return $plan + [
            'scope' => $scope,
            'deal_names' => $names,
            'owner_names' => $scope === 'team' ? ActualsData::names(\Exceedone\Exment\Enums\SystemTableName::USER, 'user_name', $owners) : [],
            'can_done' => static::hasColumn(Crm::T_ACTIVITY, 'status'),
            'can_postpone' => static::hasColumn(Crm::T_DEAL, 'next_action_date') && PipelineData::canEditTable(),
        ];
    }

    /**
     * The activities from today to Today::DAYS after.
     *
     * @return array<int, array<string, mixed>>
     */
    public static function activities(string $today): array
    {
        $table = Crm::table(Crm::T_ACTIVITY);
        $at = isset($table) ? CustomColumn::getEloquent('activity_at', $table) : null;
        if (!isset($table, $at)) {
            return [];
        }
        $until = (new \DateTimeImmutable($today))->modify('+' . Today::DAYS . ' days')->format('Y-m-d');
        $key = strval($at->getQueryKey());
        $rows = $table->getValueModel()->query()->where($key, '>=', $today . ' 00:00:00')->where($key, '<=', $until . ' 23:59:59')
            ->limit(static::LIMIT)->get()->all();

        return array_map(function ($row) {
            $v = EncryptedText::of($row);

            return [
                'id' => $row->id,
                'subject' => strval($v['subject'] ?? ''),
                'activity_at' => $v['activity_at'] ?? null,
                'status' => strval($v['status'] ?? ''),
                'type' => strval($v['activity_type'] ?? ''),
                'deal' => $v['deal'] ?? null,
                'owner' => $v['owner'] ?? null,
            ];
        }, $rows);
    }

    /**
     * Mark an activity done, as the person.
     *
     * @return array{ok: bool, error?: string}
     */
    public static function markDone($id): array
    {
        $table = Crm::table(Crm::T_ACTIVITY);
        if (!isset($table) || !ctype_digit(strval($id)) || !static::hasColumn(Crm::T_ACTIVITY, 'status')) {
            return ['ok' => false, 'error' => 'not_found'];
        }
        $row = $table->getValueModel()->query()->whereKey(intval($id))->first();
        if (!isset($row)) {
            return ['ok' => false, 'error' => 'not_found'];
        }
        if ($row->enableEdit(true) !== true) {
            return ['ok' => false, 'error' => $row->lockedWorkflow() ? 'workflow' : 'permission'];
        }
        $row->setValue('status', 'done');
        $row->save();

        return ['ok' => true];
    }

    /**
     * Move the next action date of a deal (Today::POSTPONES), as the person.
     *
     * @return array{ok: bool, error?: string, date?: string}
     */
    public static function postpone($id, string $choice): array
    {
        $date = Today::postpone($choice, now()->format('Y-m-d'));
        if ($date === null) {
            return ['ok' => false, 'error' => 'choice'];
        }
        $table = Crm::table(Crm::T_DEAL);
        if (!isset($table) || !ctype_digit(strval($id)) || !static::hasColumn(Crm::T_DEAL, 'next_action_date')) {
            return ['ok' => false, 'error' => 'not_found'];
        }
        $deal = $table->getValueModel()->query()->whereKey(intval($id))->first();
        if (!isset($deal)) {
            return ['ok' => false, 'error' => 'not_found'];
        }
        if ($deal->enableEdit(true) !== true) {
            return ['ok' => false, 'error' => $deal->lockedWorkflow() ? 'workflow' : 'permission'];
        }
        $deal->setValue('next_action_date', $date);
        $deal->save();

        return ['ok' => true, 'date' => $date];
    }

    protected static function hasColumn(string $tableName, string $column): bool
    {
        $table = Crm::table($tableName);

        return isset($table) && CustomColumn::getEloquent($column, $table) !== null;
    }
}
