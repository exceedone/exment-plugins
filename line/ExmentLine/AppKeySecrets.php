<?php

namespace App\Plugins\ExmentLine;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * The secrets ExmentLine keeps in its own table (the channel secret, a long-lived token), told
 * to Exment's "php artisan exment:app-key" (status / migrate). They are written with Exment's
 * Secrets: with the keys of the encrypted columns when the site has them (DATA_ENCRYPTION_KEYS),
 * else with APP_KEY ("app:..."); those with APP_KEY are the ones this moves.
 *
 * A value is saved only when it is still the one read (a lock of its row).
 */
class AppKeySecrets
{
    public const COLUMNS = [
        ['lin_channel_secrets', 'secret_enc'],
        ['lin_channel_secrets', 'token_enc'],
    ];

    /**
     * @param \Closure(string): array{state: string, new: ?string} $convert
     * @return array{current: int, move: int, unreadable: int, failed: int}
     */
    public static function appKeySecrets(\Closure $convert, bool $dryRun): array
    {
        $counts = ['current' => 0, 'move' => 0, 'unreadable' => 0, 'failed' => 0];
        foreach (static::COLUMNS as [$table, $column]) {
            if (!Schema::hasTable($table) || !Schema::hasColumn($table, $column)) {
                continue;
            }
            $last = 0;
            do {
                $rows = DB::table($table)->where('id', '>', $last)->whereNotNull($column)->orderBy('id')->limit(200)->get(['id', $column]);
                foreach ($rows as $row) {
                    $last = (int) $row->id;
                    $stored = (string) $row->{$column};
                    if ($stored === '') {
                        continue;
                    }
                    $result = $convert($stored);
                    $state = in_array($result['state'] ?? null, ['current', 'move', 'unreadable', 'failed'], true) ? $result['state'] : 'failed';
                    $counts[$state]++;
                    if ($dryRun || $state !== 'move' || !is_string($result['new'] ?? null)) {
                        continue;
                    }
                    DB::transaction(function () use ($table, $column, $row, $stored, $result) {
                        $now = DB::table($table)->where('id', $row->id)->lockForUpdate()->value($column);
                        if ((string) $now === $stored) {
                            DB::table($table)->where('id', $row->id)->update([$column => $result['new']]);
                        }
                    });
                }
            } while ($rows->count() === 200);
        }

        return $counts;
    }
}
