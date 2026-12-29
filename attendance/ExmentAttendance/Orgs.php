<?php

namespace App\Plugins\ExmentAttendance;

use Exceedone\Exment\Enums\SystemTableName;
use Exceedone\Exment\Model\CustomRelation;
use Exceedone\Exment\Model\CustomTable;

/**
 * The departments (organizations of Exment) as a tree, and who belongs to which: each read once
 * for a request, not once a person.
 */
class Orgs
{
    /** At most this many ids in one query (SQL Server takes 2,100 values). */
    const CHUNK = 1000;

    /** The levels of parents that are followed. */
    const DEPTH = 10;

    /** @var array<int, array{name: string, parent: int}>|null */
    protected static $tree;

    /** @var array<int, int[]> person => their departments, in id order */
    protected static $belong = [];

    /** @return array<int, array{name: string, parent: int}> id => name and parent (0: none), in id order */
    public static function tree(): array
    {
        if (!isset(static::$tree)) {
            static::$tree = [];
            $table = CustomTable::getEloquent(SystemTableName::ORGANIZATION);
            foreach (isset($table) ? $table->getValueModel()->query()->withoutGlobalScopes()->whereNull('deleted_at')->orderBy('id')->get() : [] as $row) {
                $v = (array) $row->value;
                static::$tree[intval($row->id)] = ['name' => Att::text($v['organization_name'] ?? ''), 'parent' => intval(Att::text($v['parent_organization'] ?? ''))];
            }
        }

        return static::$tree;
    }

    /** @return array<int, string> id => name */
    public static function names(): array
    {
        return array_map(function ($org) {
            return $org['name'];
        }, static::tree());
    }

    /** @return int[] a department followed by its parents */
    public static function withParents(int $org): array
    {
        $tree = static::tree();
        $list = [];
        while (isset($tree[$org]) && !in_array($org, $list, true) && count($list) < static::DEPTH) {
            $list[] = $org;
            $org = $tree[$org]['parent'];
        }

        return $list;
    }

    /** @return int[] a department and all below it */
    public static function withChildren(int $org): array
    {
        return array_values(array_filter(array_keys(static::tree()), function ($id) use ($org) {
            return in_array($org, static::withParents($id), true);
        }));
    }

    /**
     * Read the departments of these people in one go (belong() then asks nothing).
     *
     * @param int[] $users
     */
    public static function load(array $users): void
    {
        $users = array_values(array_diff(array_unique($users), array_keys(static::$belong)));
        if (count($users) === 0) {
            return;
        }
        foreach ($users as $user) {
            static::$belong[$user] = [];
        }
        $tree = static::tree();
        if (count($tree) === 0) {
            return;
        }
        $pivot = strval(CustomRelation::getRelationNameByTables(SystemTableName::ORGANIZATION, SystemTableName::USER));
        foreach (array_chunk($users, static::CHUNK) as $chunk) {
            foreach (\DB::table($pivot)->whereIn('child_id', $chunk)->orderBy('parent_id')->get(['parent_id', 'child_id']) as $row) {
                // a department in the trash is none
                if (isset($tree[intval($row->parent_id)])) {
                    static::$belong[intval($row->child_id)][intval($row->parent_id)] = intval($row->parent_id);
                }
            }
        }
    }

    /** @return int[] the departments of a person in id order, all of them */
    public static function belong(int $user): array
    {
        static::load([$user]);

        return array_values(static::$belong[$user]);
    }

    /** @return array<int, int[]> person => their departments, for those in two or more */
    public static function inSeveral(): array
    {
        $tree = static::tree();
        $several = [];
        if (count($tree) > 0) {
            $pivot = strval(CustomRelation::getRelationNameByTables(SystemTableName::ORGANIZATION, SystemTableName::USER));
            foreach (\DB::table($pivot)->orderBy('child_id')->orderBy('parent_id')->get(['parent_id', 'child_id']) as $row) {
                if (isset($tree[intval($row->parent_id)])) {
                    $several[intval($row->child_id)][intval($row->parent_id)] = intval($row->parent_id);
                }
            }
        }

        return array_map('array_values', array_filter($several, function ($orgs) {
            return count($orgs) > 1;
        }));
    }

    /**
     * The departments that count for a person: the main one when one is chosen (and they still
     * belong to it), else all; each followed by its parents.
     *
     * @return int[]
     */
    public static function effective(int $user): array
    {
        $orgs = static::belong($user);
        $main = CompanyHolidays::mainOrg($user);
        if (isset($main) && in_array($main, $orgs, true)) {
            $orgs = [$main];
        }
        $list = [];
        foreach ($orgs as $org) {
            $list = array_merge($list, static::withParents($org));
        }

        return array_values(array_unique($list));
    }

    public static function forget(): void
    {
        static::$tree = null;
        static::$belong = [];
    }
}
