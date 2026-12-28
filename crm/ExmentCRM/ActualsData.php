<?php

namespace App\Plugins\ExmentCRM;

use Exceedone\Exment\Enums\SystemTableName;
use Exceedone\Exment\Model\CustomRelation;
use Exceedone\Exment\Model\CustomTable;

/**
 * Reads the rows of the page "target and actual" through Exment, as the person (HomeData): the
 * deals and the targets the person may see. Who is listed:
 * - mine: the person;
 * - team: the people of the person's organizations, and those organizations;
 * - all: the owners of the deals and the targets the person sees, and their organizations.
 */
class ActualsData
{
    /**
     * @return array<string, mixed> Actuals::build() with 'scope', 'period', 'names', 'orgNames'
     */
    public static function load(string $scope, string $periodKind): array
    {
        $scope = in_array($scope, Metrics::SCOPES, true) ? $scope : 'mine';
        $today = now()->format('Y-m-d');
        $period = Metrics::period($periodKind, $today);
        $user = \Exment::user();
        $me = isset($user) ? strval($user->getUserId()) : null;
        $organizations = isset($me) ? HomeData::organizationsOf($me) : [];
        $team = isset($me) ? HomeData::teamOf($me, $organizations) : [];
        $owners = $scope === 'all' ? null : ($scope === 'team' ? $team : (isset($me) ? [$me] : []));

        $deals = Metrics::ofOwners(HomeData::deals($period['from']), $owners);
        $targets = HomeData::targets($period);

        if ($scope === 'mine') {
            $people = isset($me) ? [$me] : [];
            $orgMembers = [];
        } elseif ($scope === 'team') {
            $people = $team;
            $orgMembers = static::membersOf($organizations);
        } else {
            $people = array_values(array_filter(array_unique(array_merge(
                array_map('strval', array_column($deals, 'owner')),
                array_map('strval', array_column($targets, 'owner'))
            )), function ($id) {
                return $id !== '';
            }));
            $orgIds = array_merge(static::organizationsOfPeople($people), array_map('strval', array_column($targets, 'organization')));
            $orgMembers = static::membersOf(array_values(array_filter(array_unique($orgIds), function ($id) {
                return $id !== '';
            })));
        }

        $actuals = Actuals::build($deals, $targets, $period, $scope, $me, $team, $organizations, $people, $orgMembers);

        return $actuals + [
            'scope' => $scope,
            'period' => $period,
            'names' => static::names(SystemTableName::USER, 'user_name', $people),
            'orgNames' => static::names(SystemTableName::ORGANIZATION, 'organization_name', array_keys($orgMembers)),
        ];
    }

    /**
     * The people of some organizations (directly).
     *
     * @param array<int, int|string> $organizations
     * @return array<string, array<int, string>>
     */
    public static function membersOf(array $organizations): array
    {
        $out = [];
        foreach ($organizations as $org) {
            $out[strval($org)] = [];
        }
        if (count($out) === 0) {
            return [];
        }
        try {
            $pivot = static::pivot();
            if ($pivot === null) {
                return $out;
            }
            foreach (\DB::table($pivot)->whereIn('parent_id', array_keys($out))->get(['parent_id', 'child_id']) as $row) {
                $out[strval($row->parent_id)][] = strval($row->child_id);
            }
        } catch (\Throwable $e) {
        }

        return $out;
    }

    /**
     * @param array<int, string> $people
     * @return array<int, string> the organizations of these people
     */
    public static function organizationsOfPeople(array $people): array
    {
        if (count($people) === 0) {
            return [];
        }
        try {
            $pivot = static::pivot();
            if ($pivot === null) {
                return [];
            }

            return array_map('strval', \DB::table($pivot)->whereIn('child_id', $people)->distinct()->pluck('parent_id')->all());
        } catch (\Throwable $e) {
            return [];
        }
    }

    /**
     * The names of people or organizations (only the name: the page and the CSV show no other
     * column of them).
     *
     * @param array<int, int|string> $ids
     * @return array<string, string>
     */
    public static function names(string $tableName, string $column, array $ids): array
    {
        $ids = array_values(array_filter(array_map('intval', $ids)));
        $table = CustomTable::getEloquent($tableName);
        if (count($ids) === 0 || !isset($table)) {
            return [];
        }
        $out = [];
        try {
            foreach ($table->getValueModel()->query()->withoutGlobalScopes()->whereIn('id', $ids)->get() as $row) {
                $out[strval($row->id)] = strval(array_get(EncryptedText::of($row), $column) ?? ('#' . $row->id));
            }
        } catch (\Throwable $e) {
        }

        return $out;
    }

    protected static function pivot(): ?string
    {
        $pivot = CustomRelation::getRelationNameByTables(SystemTableName::ORGANIZATION, SystemTableName::USER);

        return is_string($pivot) && hasTable($pivot) ? $pivot : null;
    }
}
