<?php

namespace App\Plugins\ExmentSns;

/**
 * The month's messages of an account. An SNS may limit what an account sends in a month (LINE
 * counts every message to a person except replies; the plan says how many a month, 200 on the
 * free plan). Before a send the plugin asks: is there room for this many?
 *
 * The SNS's numbers (Provider::quota; LINE: quota and consumption) are read at most every ten
 * minutes and kept in sns_quota; what the plugin sent since is added to them (used_local). When
 * they were never read, nothing is sent (the reason is "quota_unknown"; the steps wait and try
 * again).
 */
class Quota
{
    /** Seconds the SNS's numbers are trusted. */
    const FRESH = 600;

    /**
     * @return array{ok: bool, unlimited: bool, limit: ?int, used: int, remaining: ?int, error: ?string}
     */
    public static function room(Context $ctx, int $accountId, int $needed, bool $refresh = false): array
    {
        $account = $ctx->store->account($accountId) ?? [];
        $month = static::month($ctx->now(), strval($account['timezone'] ?? ''));
        $row = $ctx->store->quota($accountId, $month);
        if ($refresh || !isset($row) || intval($row['checked_at'] ?? 0) < $ctx->now() - static::FRESH) {
            $row = static::refresh($ctx, $accountId, $month) ?? $row;
        }
        if (!isset($row)) {
            return ['ok' => false, 'unlimited' => false, 'limit' => null, 'used' => 0, 'remaining' => null, 'error' => 'quota_unknown'];
        }
        $used = intval($row['used_provider'] ?? 0) + intval($row['used_local'] ?? 0);
        if (($row['limit_type'] ?? '') !== 'limited') {
            return ['ok' => true, 'unlimited' => true, 'limit' => null, 'used' => $used, 'remaining' => null, 'error' => null];
        }
        $limit = intval($row['limit_value'] ?? 0);
        $remaining = max(0, $limit - $used);
        $ok = $needed <= $remaining;

        return ['ok' => $ok, 'unlimited' => false, 'limit' => $limit, 'used' => $used, 'remaining' => $remaining, 'error' => $ok ? null : 'quota_exceeded'];
    }

    /**
     * The SNS's numbers now (the provider of the account), kept; null when they cannot be read.
     *
     * @return array<string, mixed>|null
     */
    public static function refresh(Context $ctx, int $accountId, string $month): ?array
    {
        $read = $ctx->providerOf($accountId)->quota($ctx, $accountId);
        if ($read === null) {
            return null;
        }
        $fields = [
            'limit_type' => $read['limit_type'] === 'limited' ? 'limited' : 'none',
            'limit_value' => intval($read['limit_value']),
            'used_provider' => intval($read['used']),
            'used_local' => 0,
            'checked_at' => $ctx->now(),
        ];
        $ctx->store->saveQuota($accountId, $month, $fields);

        return $fields;
    }

    /** Counts messages sent (until the SNS's numbers are read again). */
    public static function count(Context $ctx, int $accountId, int $sent): void
    {
        if ($sent <= 0) {
            return;
        }
        $account = $ctx->store->account($accountId) ?? [];
        $month = static::month($ctx->now(), strval($account['timezone'] ?? ''));
        $row = $ctx->store->quota($accountId, $month) ?? ['limit_type' => 'none', 'limit_value' => 0, 'used_provider' => 0, 'used_local' => 0, 'checked_at' => 0];
        $ctx->store->saveQuota($accountId, $month, ['used_local' => intval($row['used_local'] ?? 0) + $sent] + $row);
    }

    public static function month(int $time, string $timezone): string
    {
        return substr(Schedule::localDate($time, $timezone), 0, 7);
    }
}
