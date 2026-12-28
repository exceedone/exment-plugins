<?php

namespace App\Plugins\ExmentCRM;

use Exceedone\Exment\Enums\SystemTableName;
use Exceedone\Exment\Model\CustomColumn;
use Exceedone\Exment\Model\CustomRelation;
use Exceedone\Exment\Model\CustomTable;

/**
 * Reads the rows of the home through Exment, as the person: Exment's own scope of the data
 * (CustomValueModelScope) keeps out what the person may not see, so the numbers are those of
 * the rows the person could open. The numbers themselves are Metrics'.
 */
class HomeData
{
    /** At most this many rows of a table are read for the home. */
    const LIMIT = 5000;

    /**
     * @return array<string, mixed> Metrics::summarize() with 'scope', 'today' and the links
     */
    public static function home(string $scope, string $periodKind): array
    {
        $scope = in_array($scope, Metrics::SCOPES, true) ? $scope : 'mine';
        $today = now()->format('Y-m-d');
        $period = Metrics::period($periodKind, $today);
        $user = \Exment::user();
        $me = isset($user) ? $user->getUserId() : null;
        $organizations = isset($me) ? static::organizationsOf($me) : [];
        $team = isset($me) ? static::teamOf($me, $organizations) : [];
        $owners = $scope === 'all' ? null : ($scope === 'team' ? $team : (isset($me) ? [$me] : []));

        $deals = Metrics::ofOwners(static::deals(min($period['from'], Metrics::chartFrom($today))), $owners);
        $activities = Metrics::ofOwners(static::activities($today), $owners);
        // the quotes and the contracts have no owner: the owner of their deal (else of their
        // customer). Those linked to neither count in "all" only.
        $quotes = static::quotes($today);
        $contracts = static::contracts($today);
        if ($owners !== null) {
            $linked = array_merge($quotes, $contracts);
            $dealOwners = static::ownersOf(Crm::T_DEAL, array_column($linked, 'deal'));
            $customerOwners = static::ownersOf(Crm::T_CUSTOMER, array_column($linked, 'customer'));
            $quotes = Metrics::ofOwners(Metrics::withOwners($quotes, $dealOwners, $customerOwners), $owners);
            $contracts = Metrics::ofOwners(Metrics::withOwners($contracts, $dealOwners, $customerOwners), $owners);
        }
        $target = Metrics::target(static::targets($period), $period, $scope, $me, $team, $organizations);

        return Metrics::summarize($deals, $activities, $quotes, $contracts, $target, $period, $today) + [
            'scope' => $scope,
            'today' => $today,
        ];
    }

    /** The organizations the person belongs to (directly). */
    public static function organizationsOf($userId): array
    {
        try {
            $pivot = CustomRelation::getRelationNameByTables(SystemTableName::ORGANIZATION, SystemTableName::USER);
            if (!is_string($pivot) || !hasTable($pivot)) {
                return [];
            }

            return array_map('strval', \DB::table($pivot)->where('child_id', $userId)->pluck('parent_id')->all());
        } catch (\Throwable $e) {
            return [];
        }
    }

    /** The people of the person's organizations, the person included. */
    public static function teamOf($userId, array $organizations): array
    {
        $team = [strval($userId)];
        if (count($organizations) === 0) {
            return $team;
        }
        try {
            $pivot = CustomRelation::getRelationNameByTables(SystemTableName::ORGANIZATION, SystemTableName::USER);
            $team = array_merge($team, array_map('strval', \DB::table($pivot)->whereIn('parent_id', $organizations)->pluck('child_id')->all()));
        } catch (\Throwable $e) {
        }

        return array_values(array_unique($team));
    }

    /**
     * The open deals, and the deals won since a day.
     *
     * @return array<int, array<string, mixed>>
     */
    public static function deals(string $wonFrom): array
    {
        $table = Crm::table(Crm::T_DEAL);
        $stage = static::key($table, 'stage');
        if (!isset($table, $stage)) {
            return [];
        }
        $rows = $table->getValueModel()->query()->whereNotIn($stage, [Metrics::WON, Metrics::LOST])->limit(static::LIMIT)->get()->all();
        $won = static::key($table, 'won_date');
        if (isset($won)) {
            $rows = array_merge($rows, $table->getValueModel()->query()->where($stage, Metrics::WON)->where($won, '>=', $wonFrom)->limit(static::LIMIT)->get()->all());
        }

        return array_map(function ($row) {
            $v = EncryptedText::of($row);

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
            ];
        }, $rows);
    }

    /** @return array<int, array<string, mixed>> the activities of a day */
    public static function activities(string $today): array
    {
        $table = Crm::table(Crm::T_ACTIVITY);
        $at = static::key($table, 'activity_at');
        if (!isset($table, $at)) {
            return [];
        }
        $rows = $table->getValueModel()->query()->where($at, '>=', $today . ' 00:00:00')->where($at, '<=', $today . ' 23:59:59')->limit(static::LIMIT)->get()->all();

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

    /** @return array<int, array<string, mixed>> the quotes valid until a day in the next days */
    public static function quotes(string $today): array
    {
        return static::ending(Crm::T_QUOTE, 'valid_until', $today, Metrics::QUOTE_DAYS);
    }

    /** @return array<int, array<string, mixed>> the contracts that end in the next days */
    public static function contracts(string $today): array
    {
        return static::ending(Crm::T_CONTRACT, 'end_date', $today, Metrics::CONTRACT_DAYS);
    }

    /** @return array<int, array<string, mixed>> */
    protected static function ending(string $tableName, string $column, string $today, int $days): array
    {
        $table = Crm::table($tableName);
        $key = static::key($table, $column);
        if (!isset($table, $key)) {
            return [];
        }
        $to = (new \DateTimeImmutable($today))->modify("+$days days")->format('Y-m-d');

        return array_map(function ($row) use ($column) {
            $v = EncryptedText::of($row);

            return ['id' => $row->id, $column => $v[$column] ?? null, 'deal' => $v['deal'] ?? null, 'customer' => $v['customer'] ?? null];
        }, $table->getValueModel()->query()->where($key, '>=', $today)->where($key, '<=', $to)->limit(static::LIMIT)->get()->all());
    }

    /**
     * The owners of rows of a table (deals or customers), by id. Only to know whose a quote or a
     * contract is: the rows are read without the person's scope of the data, and only their
     * owner leaves this method.
     *
     * @param array<int, mixed> $ids
     * @return array<string, string> id => owner
     */
    public static function ownersOf(string $tableName, array $ids): array
    {
        $table = Crm::table($tableName);
        $ids = array_values(array_unique(array_filter(array_map('strval', $ids), 'ctype_digit')));
        if (!isset($table) || count($ids) === 0) {
            return [];
        }
        $owners = [];
        foreach (array_chunk($ids, 500) as $chunk) {
            $rows = $table->getValueModel()->query()->withoutGlobalScope(\Exceedone\Exment\Model\CustomValueModelScope::class)
                ->whereIn('id', $chunk)->get();
            foreach ($rows as $row) {
                $owner = array_get((array) $row->value, 'owner');
                if (trim(strval($owner ?? '')) !== '') {
                    $owners[strval($row->id)] = strval($owner);
                }
            }
        }

        return $owners;
    }

    /** @return array<int, array<string, mixed>> the targets of the period */
    public static function targets(array $period): array
    {
        $table = Crm::table(Crm::T_TARGET);
        $key = static::key($table, 'target_month');
        if (!isset($table, $key)) {
            return [];
        }

        return array_map(function ($row) {
            $v = EncryptedText::of($row);

            return ['month' => $v['target_month'] ?? null, 'owner' => $v['owner'] ?? null, 'organization' => $v['organization'] ?? null, 'amount' => $v['amount'] ?? null];
        }, $table->getValueModel()->query()->where($key, '>=', $period['from'])->where($key, '<=', $period['to'])->limit(static::LIMIT)->get()->all());
    }

    /** The key to filter a column by (its index, or value->name); null when the table lacks it. */
    protected static function key(?CustomTable $table, string $column): ?string
    {
        if (!isset($table)) {
            return null;
        }
        $model = CustomColumn::getEloquent($column, $table);

        return isset($model) ? strval($model->getQueryKey()) : null;
    }
}
