<?php

namespace App\Plugins\ExmentAssets;

use Exceedone\Exment\Enums\Permission;

/**
 * Stocktakes, QR labels and maintenance dates through Exment, as the person: what the tables of
 * the asset pack let the person see, and lines written only when the person may change the
 * stocktake and its lines. The rules are Stocktake's.
 */
class StocktakeData
{
    /** The most assets a stocktake counts. */
    const ASSET_LIMIT = 5000;

    /** The most assets left that a stocktake page lists. */
    const LEFT_LIMIT = 200;

    /** The most labels a page prints. */
    const LABEL_LIMIT = 200;

    /** Stocktakes this many days old or newer are offered on the page of an asset. */
    const RECENT_DAYS = 60;

    /**
     * The stocktakes the person may see, newest first, with how far each went.
     *
     * @return array<string, mixed>
     */
    public static function listPage(): array
    {
        $table = Assets::table(Assets::T_STOCKTAKE);
        $rows = [];
        if (isset($table)) {
            $total = static::countableAssets();
            foreach ($table->getValueModel()->query()->orderByDesc('id')->limit(50)->get() as $row) {
                $v = EncryptedText::of($row);
                $p = Stocktake::progress($total, static::lines(intval($row->id)));
                $rows[] = [
                    'id' => intval($row->id),
                    'name' => strval($v['stocktake_name'] ?? ''),
                    'date' => $v['stocktake_date'] ?? null,
                    'progress' => $p,
                ];
            }
        }

        return [
            'stocktakes' => $rows,
            'can_create' => static::canWrite(),
            'today' => Assets::today(),
        ];
    }

    /**
     * A new stocktake (its person is the one who made it).
     *
     * @param array<string, mixed> $input stocktake_name, stocktake_date
     * @return array{ok: bool, error?: string, id?: int}
     */
    public static function create(array $input): array
    {
        $table = Assets::table(Assets::T_STOCKTAKE);
        if (!isset($table) || !static::canWrite()) {
            return ['ok' => false, 'error' => 'permission'];
        }
        $result = Stocktake::create($input, Assets::today());
        if (!$result['ok']) {
            return $result;
        }
        $user = \Exment::user();
        $stocktake = $table->getValueModel();
        $stocktake->setValue($result['values'] + ['staff' => isset($user) ? intval($user->getUserId()) : null]);
        $stocktake->save();

        return ['ok' => true, 'id' => intval($stocktake->id)];
    }

    /** The stocktake the person may see, or null. */
    public static function find($id)
    {
        $table = Assets::table(Assets::T_STOCKTAKE);
        if (!isset($table) || !ctype_digit(strval($id))) {
            return null;
        }

        return $table->getValueModel()->query()->whereKey(intval($id))->first();
    }

    /**
     * The page of a stocktake: how far it went, the lines (newest first), the assets left.
     *
     * @param mixed $stocktake (CustomValue)
     * @return array<string, mixed>
     */
    public static function page($stocktake): array
    {
        $assets = static::countableAssets();
        $lines = static::lines(intval($stocktake->id));
        $progress = Stocktake::progress($assets, $lines);
        $byId = [];
        foreach ($assets as $asset) {
            $byId[$asset['id']] = $asset;
        }
        $left = [];
        foreach (array_slice($progress['left'], 0, static::LEFT_LIMIT) as $id) {
            $left[] = $byId[$id];
        }
        usort($lines, function ($a, $b) {
            return $b['id'] <=> $a['id'];
        });
        foreach ($lines as $i => $line) {
            $lines[$i]['asset_no'] = $byId[$line['asset']]['asset_no'] ?? '';
            $lines[$i]['asset_name'] = $byId[$line['asset']]['asset_name'] ?? ('#' . $line['asset']);
        }
        $v = EncryptedText::of($stocktake);

        return [
            'stocktake' => ['id' => intval($stocktake->id), 'name' => strval($v['stocktake_name'] ?? ''), 'date' => $v['stocktake_date'] ?? null],
            'progress' => $progress,
            'lines' => array_slice($lines, 0, 100),
            'left' => $left,
            'result_labels' => Assets::labels(Assets::T_STOCKTAKE_DETAIL, 'result'),
            'can_write' => static::canWrite() && $stocktake->enableEdit(true) === true,
        ];
    }

    /**
     * Record an asset in a stocktake: its line made, or changed when it is there.
     *
     * @param mixed $stocktake (CustomValue)
     * @param array<string, mixed> $input code (a number or an address) or asset (an id), result, location_found, note
     * @return array{ok: bool, error?: string, asset_name?: string, result?: string}
     */
    public static function record($stocktake, array $input): array
    {
        $details = Assets::table(Assets::T_STOCKTAKE_DETAIL);
        if (!isset($details) || !static::canWrite() || $stocktake->enableEdit(true) !== true) {
            return ['ok' => false, 'error' => 'permission'];
        }
        $asset = isset($input['asset']) && strval($input['asset']) !== ''
            ? AssetData::findAsset($input['asset'])
            : static::assetOf($input['code'] ?? '');
        if (!isset($asset)) {
            return ['ok' => false, 'error' => 'asset_unknown'];
        }
        $result = Stocktake::line($input);
        if (!$result['ok']) {
            return $result;
        }
        $line = static::lineOf(intval($stocktake->id), intval($asset->id));
        if (isset($line) && $line->enableEdit(true) !== true) {
            return ['ok' => false, 'error' => 'permission'];
        }
        if (!isset($line)) {
            $line = $details->getValueModel();
            $line->parent_id = intval($stocktake->id);
            $line->parent_type = Assets::T_STOCKTAKE;
        }
        $values = EncryptedText::changed($line, ['asset' => intval($asset->id)] + $result['values']);
        if (count(EncryptedText::refused()) > 0) {
            return ['ok' => false, 'error' => 'enter_whole'];
        }
        $line->setValue($values);
        $line->save();

        return ['ok' => true, 'asset_name' => strval(array_get(EncryptedText::of($asset), 'asset_name', '')), 'result' => $result['values']['result']];
    }

    /**
     * The assets not counted yet, recorded as missing.
     *
     * @param mixed $stocktake (CustomValue)
     * @return array{ok: bool, error?: string, count?: int}
     */
    public static function markRestMissing($stocktake): array
    {
        $details = Assets::table(Assets::T_STOCKTAKE_DETAIL);
        if (!isset($details) || !static::canWrite() || $stocktake->enableEdit(true) !== true) {
            return ['ok' => false, 'error' => 'permission'];
        }
        $progress = Stocktake::progress(static::countableAssets(), static::lines(intval($stocktake->id)));
        \DB::transaction(function () use ($details, $stocktake, $progress) {
            foreach ($progress['left'] as $assetId) {
                $line = $details->getValueModel();
                $line->parent_id = intval($stocktake->id);
                $line->parent_type = Assets::T_STOCKTAKE;
                $line->setValue(['asset' => $assetId, 'result' => Stocktake::MISSING]);
                $line->save();
            }
        });

        return ['ok' => true, 'count' => count($progress['left'])];
    }

    /**
     * The recent stocktakes the person may record in (for the page of an asset), newest first,
     * each with the line of the asset if there is one.
     *
     * @return array<int, array<string, mixed>>
     */
    public static function recentFor(int $assetId): array
    {
        $table = Assets::table(Assets::T_STOCKTAKE);
        $date = Assets::column(Assets::T_STOCKTAKE, 'stocktake_date');
        if (!isset($table, $date) || !static::canWrite()) {
            return [];
        }
        $from = now()->subDays(static::RECENT_DAYS)->format('Y-m-d');
        $out = [];
        foreach ($table->getValueModel()->query()->where($date->getQueryKey(), '>=', $from)->orderByDesc('id')->limit(3)->get() as $row) {
            if ($row->enableEdit(true) !== true) {
                continue;
            }
            $line = static::lineOf(intval($row->id), $assetId);
            $out[] = [
                'id' => intval($row->id),
                'name' => strval(array_get(EncryptedText::of($row), 'stocktake_name', '')),
                'result' => isset($line) ? strval(array_get((array) $line->value, 'result', '')) : null,
            ];
        }

        return $out;
    }

    /**
     * The labels page: the assets (not disposed) matching the search, each with the QR code of
     * the address of its page in the app (an SVG made by Exment's QR code, 7.3.0 and later).
     *
     * @return array<string, mixed>
     */
    public static function labelsPage(string $q): array
    {
        $items = Assets::table(Assets::T_ITEM);
        $status = Assets::column(Assets::T_ITEM, 'status');
        $labels = [];
        $q = mb_substr(trim($q), 0, 100);
        if (isset($items)) {
            $query = $items->getValueModel()->query();
            if (isset($status)) {
                $query->where(function ($w) use ($status) {
                    $w->whereNull($status->getQueryKey())->orWhere($status->getQueryKey(), '<>', Lending::STATUS_DISPOSED);
                });
            }
            AssetData::whereSearch($query, $q);
            foreach ($query->orderBy('id')->limit(static::LABEL_LIMIT)->get() as $row) {
                $v = EncryptedText::of($row);
                $url = Assets::url('asset', strval($row->id));
                $labels[] = [
                    'id' => intval($row->id),
                    'asset_no' => strval($v['asset_no'] ?? ''),
                    'asset_name' => strval($v['asset_name'] ?? ''),
                    'qr' => static::qr($url),
                ];
            }
        }

        return ['q' => $q, 'labels' => $labels, 'limit' => static::LABEL_LIMIT];
    }

    /**
     * The assets whose maintenance date is past or within 30 days (when the column is there),
     * soonest first.
     *
     * @return array<int, array<string, mixed>>|null null: the column is not there
     */
    public static function maintenanceDue(): ?array
    {
        $items = Assets::table(Assets::T_ITEM);
        $column = Assets::column(Assets::T_ITEM, Maintenance::COLUMN);
        if (!isset($items, $column)) {
            return null;
        }
        $status = Assets::column(Assets::T_ITEM, 'status');
        $until = now()->addDays(Stocktake::MAINTENANCE_SOON_DAYS)->format('Y-m-d');
        $query = $items->getValueModel()->query()->whereNotNull($column->getQueryKey())->where($column->getQueryKey(), '<=', $until);
        if (isset($status)) {
            $query->where(function ($w) use ($status) {
                $w->whereNull($status->getQueryKey())->orWhere($status->getQueryKey(), '<>', Lending::STATUS_DISPOSED);
            });
        }
        $today = Assets::today();
        $out = [];
        foreach ($query->limit(AssetData::LIMIT)->get() as $row) {
            $v = EncryptedText::of($row);
            $date = substr(strval($v[Maintenance::COLUMN] ?? ''), 0, 10);
            $out[] = [
                'id' => intval($row->id),
                'asset_no' => strval($v['asset_no'] ?? ''),
                'asset_name' => strval($v['asset_name'] ?? ''),
                'date' => $date,
                'state' => Stocktake::maintenance($date, $today),
            ];
        }
        usort($out, function ($a, $b) {
            return strcmp($a['date'], $b['date']);
        });

        return $out;
    }

    /** Whether the person may write stocktakes and their lines (the permissions of the tables). */
    public static function canWrite(): bool
    {
        foreach ([Assets::T_STOCKTAKE, Assets::T_STOCKTAKE_DETAIL] as $name) {
            $table = Assets::table($name);
            if (!isset($table) || !boolval($table->hasPermission(Permission::AVAILABLE_EDIT_CUSTOM_VALUE))) {
                return false;
            }
        }

        return true;
    }

    /** The QR code of a text as an SVG (empty when Exment cannot make one). */
    public static function qr(string $text): string
    {
        try {
            $facade = '\\Exceedone\\Exment\\Facades\\QrCodeFacade';
            if (!class_exists($facade)) {
                return '';
            }

            $svg = strval($facade::format('svg')->size(120)->margin(1)->errorCorrection('M')->generate($text));
            // inlined in the page: no XML declaration; only an <svg> element is used
            $svg = trim(preg_replace('/\A\s*<\?xml[^>]*\?>/', '', $svg) ?? '');

            return str_starts_with($svg, '<svg') ? $svg : '';
        } catch (\Throwable $e) {
            \Log::warning('ExmentAssets could not make a QR code: ' . $e->getMessage());

            return '';
        }
    }

    /**
     * The asset read from a label or typed: by the address of its page or by its number.
     *
     * @param mixed $code
     */
    protected static function assetOf($code)
    {
        $parsed = Stocktake::parseCode($code);
        if ($parsed === null) {
            return null;
        }
        if (isset($parsed['id'])) {
            return AssetData::findAsset($parsed['id']);
        }
        $items = Assets::table(Assets::T_ITEM);
        $no = Assets::column(Assets::T_ITEM, 'asset_no');
        if (!isset($items, $no)) {
            return null;
        }

        return $items->getValueModel()->query()->where($no->getQueryKey(), $parsed['no'])->orderBy('id')->first();
    }

    /**
     * The assets a stocktake counts (that the person may see).
     *
     * @return array<int, array<string, mixed>>
     */
    protected static function countableAssets(): array
    {
        $items = Assets::table(Assets::T_ITEM);
        if (!isset($items)) {
            return [];
        }
        $out = [];
        foreach ($items->getValueModel()->query()->orderBy('id')->limit(static::ASSET_LIMIT)->get() as $row) {
            $v = EncryptedText::of($row);
            $out[] = [
                'id' => intval($row->id),
                'status' => strval($v['status'] ?? ''),
                'asset_no' => strval($v['asset_no'] ?? ''),
                'asset_name' => strval($v['asset_name'] ?? ''),
                'location' => strval($v['location'] ?? ''),
            ];
        }

        return $out;
    }

    /**
     * The lines of a stocktake the person may see.
     *
     * @return array<int, array<string, mixed>>
     */
    protected static function lines(int $stocktakeId): array
    {
        $details = Assets::table(Assets::T_STOCKTAKE_DETAIL);
        if (!isset($details)) {
            return [];
        }
        $out = [];
        foreach ($details->getValueModel()->query()->where('parent_id', $stocktakeId)->where('parent_type', Assets::T_STOCKTAKE)
            ->orderBy('id')->limit(static::ASSET_LIMIT)->get() as $row) {
            $v = EncryptedText::of($row);
            $out[] = [
                'id' => intval($row->id),
                'asset' => intval($v['asset'] ?? 0),
                'result' => strval($v['result'] ?? ''),
                'location_found' => strval($v['location_found'] ?? ''),
                'note' => strval($v['note'] ?? ''),
            ];
        }

        return $out;
    }

    /** The line of an asset in a stocktake, or null. */
    protected static function lineOf(int $stocktakeId, int $assetId)
    {
        $details = Assets::table(Assets::T_STOCKTAKE_DETAIL);
        $column = Assets::column(Assets::T_STOCKTAKE_DETAIL, 'asset');
        if (!isset($details, $column)) {
            return null;
        }

        return $details->getValueModel()->query()->where('parent_id', $stocktakeId)->where('parent_type', Assets::T_STOCKTAKE)
            ->where($column->getQueryKey(), $assetId)->orderByDesc('id')->first();
    }
}
