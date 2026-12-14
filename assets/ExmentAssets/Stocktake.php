<?php

namespace App\Plugins\ExmentAssets;

/**
 * The rules of stocktakes and of maintenance dates, without Exment (tested by
 * tools/test-stocktake.php).
 *
 * A stocktake (asset_stocktake) has its lines (asset_stocktake_detail, its children): an asset
 * and what was found (found, missing, damaged). An asset is counted once a stocktake: recording
 * it again changes its line. What is read from a QR label or a barcode is the number of the
 * asset, or the address of its page in the app (the QR labels of the app).
 */
class Stocktake
{
    const FOUND = 'found';
    const MISSING = 'missing';
    const DAMAGED = 'damaged';

    const RESULTS = [self::FOUND, self::MISSING, self::DAMAGED];

    /** Days before a maintenance date that count as "soon". */
    const MAINTENANCE_SOON_DAYS = 30;

    /**
     * What was read: ['id' => asset id] for the address of an asset page of the app, else
     * ['no' => asset number]; null when nothing usable was read.
     *
     * @param mixed $code
     * @return array{id: int}|array{no: string}|null
     */
    public static function parseCode($code): ?array
    {
        $code = trim(strval($code));
        if ($code === '' || mb_strlen($code) > 500) {
            return null;
        }
        if (preg_match('#/plugins/exment_assets/asset/(\d{1,18})(?:[/?\#].*)?\z#', $code, $m) === 1) {
            return ['id' => intval($m[1])];
        }
        if (preg_match('#\A[a-z][a-z0-9+.-]*://#i', $code) === 1) {
            // another address: not an asset
            return null;
        }
        if (mb_strlen($code) > 100 || preg_match('/[\x00-\x1F\x7F]/', $code) === 1) {
            return null;
        }

        return ['no' => $code];
    }

    /**
     * What a line writes, or the error.
     *
     * @param array<string, mixed> $input result, location_found, note
     * @return array{ok: bool, error?: string, values?: array<string, mixed>}
     */
    public static function line(array $input): array
    {
        $result = strval($input['result'] ?? self::FOUND);
        if (!in_array($result, static::RESULTS, true)) {
            return ['ok' => false, 'error' => 'result'];
        }
        $location = mb_substr(trim(strval($input['location_found'] ?? '')), 0, 200);
        $note = mb_substr(trim(strval($input['note'] ?? '')), 0, 200);

        return ['ok' => true, 'values' => [
            'result' => $result,
            'location_found' => $location === '' ? null : $location,
            'note' => $note === '' ? null : $note,
        ]];
    }

    /**
     * The progress of a stocktake: the assets to count (not disposed), those counted by result,
     * and those not counted yet.
     *
     * @param array<int, array<string, mixed>> $assets each with id, status
     * @param array<int, array<string, mixed>> $lines  each with asset, result
     * @return array{total: int, done: int, by_result: array<string, int>, left: array<int, int>, rate: int}
     */
    public static function progress(array $assets, array $lines): array
    {
        $counted = [];
        foreach ($lines as $line) {
            $counted[intval($line['asset'] ?? 0)] = strval($line['result'] ?? '');
        }
        $by = array_fill_keys(static::RESULTS, 0);
        $left = [];
        $total = 0;
        foreach ($assets as $asset) {
            if (strval($asset['status'] ?? '') === Lending::STATUS_DISPOSED) {
                continue;
            }
            $total++;
            $id = intval($asset['id']);
            if (isset($counted[$id]) && isset($by[$counted[$id]])) {
                $by[$counted[$id]]++;
            } else {
                $left[] = $id;
            }
        }
        $done = $total - count($left);

        return ['total' => $total, 'done' => $done, 'by_result' => $by, 'left' => $left, 'rate' => $total > 0 ? intval(floor($done * 100 / $total)) : 0];
    }

    /**
     * A new stocktake typed on the screen, or the error.
     *
     * @param array<string, mixed> $input stocktake_name, stocktake_date
     * @return array{ok: bool, error?: string, values?: array<string, mixed>}
     */
    public static function create(array $input, string $today): array
    {
        $name = mb_substr(trim(strval($input['stocktake_name'] ?? '')), 0, 100);
        if ($name === '') {
            return ['ok' => false, 'error' => 'stocktake_name'];
        }
        $date = Lending::date($input['stocktake_date'] ?? $today);
        if ($date === null || abs(Lending::days($today, $date)) > Lending::MAX_DAYS) {
            return ['ok' => false, 'error' => 'stocktake_date'];
        }

        return ['ok' => true, 'values' => ['stocktake_name' => $name, 'stocktake_date' => $date]];
    }

    /**
     * The state of a maintenance date: late, soon (within 30 days), later, or none.
     *
     * @param mixed $date
     */
    public static function maintenance($date, string $today): string
    {
        $date = Lending::date(substr(strval($date), 0, 10));
        if ($date === null) {
            return 'none';
        }
        if ($date < $today) {
            return 'late';
        }

        return Lending::days($today, $date) <= static::MAINTENANCE_SOON_DAYS ? 'soon' : 'later';
    }
}
