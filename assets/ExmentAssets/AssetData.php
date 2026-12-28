<?php

namespace App\Plugins\ExmentAssets;

use Exceedone\Exment\Enums\Permission;
use Exceedone\Exment\Enums\SystemTableName;

/**
 * The data of the screens, through Exment as the person: what the tables of the asset pack let
 * the person see (Exment's scope of the data), and lendings and returns written only when the
 * person may change both the lending and the asset. The rules are Lending's.
 */
class AssetData
{
    /** The most rows a list of the screens reads. */
    const LIMIT = 500;

    /** The most assets the search of the lending screen shows. */
    const SEARCH_LIMIT = 50;

    /**
     * The home: the numbers, the open lendings (late first), the lendings of the person.
     *
     * @return array<string, mixed>
     */
    public static function home(): array
    {
        $today = Assets::today();
        $items = Assets::table(Assets::T_ITEM);
        $status = Assets::column(Assets::T_ITEM, 'status');
        $byStatus = [];
        $all = 0;
        if (isset($items)) {
            $all = intval($items->getValueModel()->query()->count());
            if (isset($status)) {
                foreach (array_keys(Assets::labels(Assets::T_ITEM, 'status')) as $value) {
                    $byStatus[$value] = intval($items->getValueModel()->query()->where($status->getQueryKey(), $value)->count());
                }
            }
        }
        $open = Lending::open(static::openLendings(), $today);
        $user = \Exment::user();
        $me = isset($user) ? intval($user->getUserId()) : 0;

        return [
            'total' => $all - ($byStatus[Lending::STATUS_DISPOSED] ?? 0),
            'by_status' => $byStatus,
            'status_labels' => Assets::labels(Assets::T_ITEM, 'status'),
            'open' => $open,
            'late' => count(array_filter($open, function ($l) {
                return $l['state'] === 'late';
            })),
            'soon' => count(array_filter($open, function ($l) {
                return $l['state'] === 'soon';
            })),
            'mine' => array_values(array_filter($open, function ($l) use ($me) {
                return $me > 0 && intval($l['borrower']) === $me;
            })),
            'today' => $today,
            'maintenance' => StocktakeData::maintenanceDue(),
        ];
    }

    /**
     * The lending screen: the assets that can be lent (searched by number or name) and the open
     * lendings.
     *
     * @return array<string, mixed>
     */
    public static function lendPage(string $q): array
    {
        $items = Assets::table(Assets::T_ITEM);
        $status = Assets::column(Assets::T_ITEM, 'status');
        $found = [];
        if (isset($items, $status)) {
            $query = $items->getValueModel()->query()->whereIn($status->getQueryKey(), Lending::LENDABLE);
            $q = mb_substr(trim($q), 0, 100);
            static::whereSearch($query, $q);
            foreach ($query->orderBy('id')->limit(static::SEARCH_LIMIT)->get() as $row) {
                $found[] = static::assetRow($row);
            }
        }

        return [
            'q' => $q,
            'found' => $found,
            'open' => Lending::open(static::openLendings(), Assets::today()),
            'users' => static::users(),
            'can_change' => static::canChange(),
            'status_labels' => Assets::labels(Assets::T_ITEM, 'status'),
            'today' => Assets::today(),
            'default_due' => now()->addDays(Lending::SOON_DAYS)->format('Y-m-d'),
        ];
    }

    /**
     * Narrow a query of the assets to those whose number or name has the text.
     *
     * @param mixed $query
     */
    public static function whereSearch($query, string $q): void
    {
        if ($q === '') {
            return;
        }
        $like = '%' . addcslashes($q, '%_\\') . '%';
        $no = Assets::column(Assets::T_ITEM, 'asset_no');
        $name = Assets::column(Assets::T_ITEM, 'asset_name');
        $query->where(function ($w) use ($like, $no, $name) {
            if (isset($no)) {
                $w->orWhere($no->getQueryKey(), 'like', $like);
            }
            if (isset($name)) {
                $w->orWhere($name->getQueryKey(), 'like', $like);
            }
        });
    }

    /** The asset the person may see, or null. */
    public static function findAsset($id)
    {
        return static::find(Assets::T_ITEM, $id);
    }

    /** The lending the person may see, or null. */
    public static function findLending($id)
    {
        return static::find(Assets::T_LENDING, $id);
    }

    /**
     * The page of an asset: its values, its lendings (newest first) and its requests.
     *
     * @param mixed $asset the asset (CustomValue)
     * @return array<string, mixed>
     */
    public static function assetPage($asset): array
    {
        $id = intval($asset->id);
        $lendings = static::rowsOf(Assets::T_LENDING, $id, function ($v) {
            return [
                'borrower' => $v['borrower'] ?? null,
                'lend_date' => $v['lend_date'] ?? null,
                'due_date' => $v['due_date'] ?? null,
                'return_date' => $v['return_date'] ?? null,
                'note' => strval($v['note'] ?? ''),
            ];
        });
        usort($lendings, function ($a, $b) {
            return strcmp(strval($b['lend_date'] ?? ''), strval($a['lend_date'] ?? '')) ?: ($b['id'] <=> $a['id']);
        });
        $today = Assets::today();
        foreach ($lendings as $i => $lending) {
            $lendings[$i]['state'] = Lending::state($lending, $today);
        }
        $requests = static::rowsOf(Assets::T_REQUEST, $id, function ($v) {
            return [
                'title' => strval($v['title'] ?? ''),
                'request_type' => strval($v['request_type'] ?? ''),
                'desired_date' => $v['desired_date'] ?? null,
                'amount' => $v['amount'] ?? null,
            ];
        });
        $names = static::userNames(array_merge(array_column($lendings, 'borrower'), [array_get((array) $asset->value, 'user')]));
        foreach ($lendings as $i => $lending) {
            $lendings[$i]['borrower_name'] = $names[intval($lending['borrower'])] ?? '';
        }
        $row = static::assetRow($asset);

        return [
            'asset' => $row + ['user_name' => $names[intval($row['user'])] ?? ''],
            'lendings' => $lendings,
            'requests' => $requests,
            'status_labels' => Assets::labels(Assets::T_ITEM, 'status'),
            'category_labels' => Assets::labels(Assets::T_ITEM, 'category'),
            'request_labels' => Assets::labels(Assets::T_REQUEST, 'request_type'),
            'can_change' => static::canChange(),
            'users' => static::users(),
            'today' => $today,
            'maintenance' => Maintenance::columnThere() ? [
                'date' => substr(strval(array_get((array) $asset->value, Maintenance::COLUMN, '')), 0, 10),
                'state' => Stocktake::maintenance(array_get((array) $asset->value, Maintenance::COLUMN), $today),
            ] : null,
            'stocktakes' => StocktakeData::recentFor($id),
            'result_labels' => Assets::labels(Assets::T_STOCKTAKE_DETAIL, 'result'),
            'default_due' => now()->addDays(Lending::SOON_DAYS)->format('Y-m-d'),
        ];
    }

    /**
     * Lend an asset: a lending written, the asset set to "lending" and to the borrower.
     *
     * @param mixed $asset the asset (CustomValue)
     * @param array<string, mixed> $input borrower, due_date, note
     * @return array{ok: bool, error?: string}
     */
    public static function lend($asset, array $input): array
    {
        $lendings = Assets::table(Assets::T_LENDING);
        if (!isset($lendings) || !static::canChange() || $asset->enableEdit(true) !== true) {
            return ['ok' => false, 'error' => 'permission'];
        }
        $result = Lending::lend(['status' => array_get((array) $asset->value, 'status')], $input, Assets::today());
        if (!$result['ok']) {
            return $result;
        }
        // the borrower: a user the person can see
        if (!array_key_exists(intval($result['lending']['borrower']), static::users())) {
            return ['ok' => false, 'error' => 'borrower'];
        }
        \DB::transaction(function () use ($lendings, $asset, $result) {
            $lending = $lendings->getValueModel();
            $lending->setValue(['asset' => intval($asset->id)] + $result['lending']);
            $lending->save();
            $asset->setValue($result['asset']);
            $asset->save();
        });

        return ['ok' => true];
    }

    /**
     * Return a lending: the date written, the asset back in stock with no user.
     *
     * @param mixed $lending the lending (CustomValue)
     * @return array{ok: bool, error?: string}
     */
    public static function giveBack($lending): array
    {
        if (!static::canChange() || $lending->enableEdit(true) !== true) {
            return ['ok' => false, 'error' => 'permission'];
        }
        $result = Lending::giveBack(['return_date' => array_get((array) $lending->value, 'return_date')], Assets::today());
        if (!$result['ok']) {
            return $result;
        }
        $asset = static::findAsset(array_get((array) $lending->value, 'asset'));
        if (isset($asset) && $asset->enableEdit(true) !== true) {
            return ['ok' => false, 'error' => 'permission'];
        }
        \DB::transaction(function () use ($lending, $asset, $result) {
            $lending->setValue($result['lending']);
            $lending->save();
            // the asset: only when it is still lent (an administrator may have changed it)
            if (isset($asset) && strval(array_get((array) $asset->value, 'status')) === Lending::STATUS_LENDING) {
                $asset->setValue($result['asset']);
                $asset->save();
            }
        });

        return ['ok' => true];
    }

    /** Whether the person may write lendings and change assets (the permissions of the tables). */
    public static function canChange(): bool
    {
        foreach ([Assets::T_ITEM, Assets::T_LENDING] as $name) {
            $table = Assets::table($name);
            if (!isset($table) || !boolval($table->hasPermission(Permission::AVAILABLE_EDIT_CUSTOM_VALUE))) {
                return false;
            }
        }

        return true;
    }

    /**
     * The open lendings the person may see, with the name of the asset and of the borrower.
     *
     * @return array<int, array<string, mixed>>
     */
    protected static function openLendings(): array
    {
        $table = Assets::table(Assets::T_LENDING);
        $return = Assets::column(Assets::T_LENDING, 'return_date');
        if (!isset($table, $return)) {
            return [];
        }
        $rows = [];
        foreach ($table->getValueModel()->query()->whereNull($return->getQueryKey())->limit(static::LIMIT)->get() as $row) {
            $v = EncryptedText::of($row);
            $rows[] = [
                'id' => intval($row->id),
                'asset' => intval($v['asset'] ?? 0),
                'borrower' => intval($v['borrower'] ?? 0),
                'lend_date' => $v['lend_date'] ?? null,
                'due_date' => $v['due_date'] ?? null,
                'return_date' => $v['return_date'] ?? null,
            ];
        }
        $assets = static::assetNames(array_column($rows, 'asset'));
        $users = static::userNames(array_column($rows, 'borrower'));
        foreach ($rows as $i => $row) {
            $rows[$i]['asset_name'] = $assets[$row['asset']] ?? '';
            $rows[$i]['borrower_name'] = $users[$row['borrower']] ?? '';
        }

        return $rows;
    }

    /**
     * @param mixed $row an asset (CustomValue)
     * @return array<string, mixed>
     */
    protected static function assetRow($row): array
    {
        $v = EncryptedText::of($row);

        return [
            'id' => intval($row->id),
            'asset_no' => strval($v['asset_no'] ?? ''),
            'asset_name' => strval($v['asset_name'] ?? ''),
            'category' => strval($v['category'] ?? ''),
            'location' => strval($v['location'] ?? ''),
            'status' => strval($v['status'] ?? ''),
            'user' => intval($v['user'] ?? 0),
            'purchase_date' => $v['purchase_date'] ?? null,
            'note' => strval($v['note'] ?? ''),
            'lendable' => Lending::lendable(strval($v['status'] ?? '')),
        ];
    }

    /** A row of a table the person may see, or null. */
    protected static function find(string $tableName, $id)
    {
        $table = Assets::table($tableName);
        if (!isset($table) || !ctype_digit(strval($id))) {
            return null;
        }

        return $table->getValueModel()->query()->whereKey(intval($id))->first();
    }

    /**
     * The rows of a table that link to the asset (its column "asset"), that the person may see.
     *
     * @return array<int, array<string, mixed>>
     */
    protected static function rowsOf(string $tableName, int $assetId, callable $map): array
    {
        $table = Assets::table($tableName);
        $column = Assets::column($tableName, 'asset');
        if (!isset($table, $column)) {
            return [];
        }

        return array_map(function ($row) use ($map) {
            return ['id' => intval($row->id)] + $map(EncryptedText::of($row));
        }, $table->getValueModel()->query()->where($column->getQueryKey(), $assetId)->limit(static::LIMIT)->get()->all());
    }

    /**
     * The users the person may see: id => name (for the borrower).
     *
     * @return array<int, string>
     */
    protected static function users(): array
    {
        $table = Assets::table(SystemTableName::USER);
        if (!isset($table)) {
            return [];
        }
        $out = [];
        foreach ($table->getValueModel()->query()->orderBy('id')->limit(static::LIMIT)->get() as $row) {
            $out[intval($row->id)] = strval(array_get((array) $row->value, 'user_name', ''));
        }

        return $out;
    }

    /**
     * @param array<int, mixed> $ids
     * @return array<int, string>
     */
    protected static function userNames(array $ids): array
    {
        return static::namesOf(SystemTableName::USER, $ids, 'user_name');
    }

    /**
     * @param array<int, mixed> $ids
     * @return array<int, string>
     */
    protected static function assetNames(array $ids): array
    {
        return static::namesOf(Assets::T_ITEM, $ids, 'asset_name');
    }

    /**
     * The names of rows the person may see.
     *
     * @param array<int, mixed> $ids
     * @return array<int, string>
     */
    protected static function namesOf(string $tableName, array $ids, string $column): array
    {
        $ids = array_values(array_unique(array_filter(array_map('intval', array_filter($ids, 'is_numeric')))));
        $table = Assets::table($tableName);
        if (!isset($table) || count($ids) === 0) {
            return [];
        }
        $out = [];
        foreach ($table->getValueModel()->query()->whereIn('id', $ids)->get() as $row) {
            $out[intval($row->id)] = strval(array_get(EncryptedText::of($row), $column, ''));
        }

        return $out;
    }
}
