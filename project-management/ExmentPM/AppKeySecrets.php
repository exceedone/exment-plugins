<?php

namespace App\Plugins\ExmentPM;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * The secrets ExmentPM keeps encrypted with APP_KEY in its own tables, told to Exment's
 * "php artisan exment:app-key" (Exment 7.3.1 and later): counted by "status", written again with
 * the APP_KEY of now by "migrate", so that the keys APP_KEY had before can be forgotten.
 *
 * Exment gives each value to $convert, which says what it is ("current", "move", "unreadable",
 * "failed") and
 * the value to keep instead, in the same form ("app:" or the keys of the encrypted columns, read by PortalChannels::decrypt). A value is saved only when it is still the
 * one read (a lock of its row): an edit made meanwhile is not overwritten.
 *
 * No interface is implemented, so that the plugin also loads on an Exment before 7.3.1 (which has
 * none, and does not call this class).
 */
class AppKeySecrets
{
    /** The tables and their columns of secrets. */
    public const COLUMNS = [
        ['pm_portal_channels', 'secret'], // the webhook URLs of the notification channels
        ['pm_portal_channels', 'sign_secret'], // their signing secrets
        ['pm_portal_git_hooks', 'secret_enc'], // the secrets of the Git webhooks
        ['pm_portal_push_keys', 'private_enc'], // the private key of the Web Push
        ['pm_portal_push_subs', 'endpoint'], // the addresses of the Web Push subscriptions
        ['pm_portal_push_subs', 'p256dh_enc'], // the keys of the Web Push subscriptions
        ['pm_portal_push_subs', 'auth_enc'], // their auth secrets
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
