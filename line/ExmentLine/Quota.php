<?php

namespace App\Plugins\ExmentLine;

/**
 * The month's messages of a channel. LINE counts every message to a person except replies; the
 * plan says how many a month (200 on the free plan). Before a send the plugin asks: is there room
 * for this many?
 *
 * LINE's numbers (quota, consumption) are read at most every ten minutes and kept in lin_quota;
 * what the plugin sent since is added to them (used_local). When LINE's numbers were never read,
 * nothing is sent (the reason is "quota_unknown"; the steps wait and try again).
 */
class Quota
{
    /** Seconds LINE's numbers are trusted. */
    const FRESH = 600;

    /**
     * @return array{ok: bool, unlimited: bool, limit: ?int, used: int, remaining: ?int, error: ?string}
     */
    public static function room(Context $ctx, int $channelId, int $needed, bool $refresh = false): array
    {
        $channel = $ctx->store->channel($channelId) ?? [];
        $month = static::month($ctx->now(), strval($channel['timezone'] ?? ''));
        $row = $ctx->store->quota($channelId, $month);
        if ($refresh || !isset($row) || intval($row['checked_at'] ?? 0) < $ctx->now() - static::FRESH) {
            $row = static::refresh($ctx, $channelId, $month) ?? $row;
        }
        if (!isset($row)) {
            return ['ok' => false, 'unlimited' => false, 'limit' => null, 'used' => 0, 'remaining' => null, 'error' => 'quota_unknown'];
        }
        $used = intval($row['used_line'] ?? 0) + intval($row['used_local'] ?? 0);
        if (($row['limit_type'] ?? '') !== 'limited') {
            return ['ok' => true, 'unlimited' => true, 'limit' => null, 'used' => $used, 'remaining' => null, 'error' => null];
        }
        $limit = intval($row['limit_value'] ?? 0);
        $remaining = max(0, $limit - $used);
        $ok = $needed <= $remaining;

        return ['ok' => $ok, 'unlimited' => false, 'limit' => $limit, 'used' => $used, 'remaining' => $remaining, 'error' => $ok ? null : 'quota_exceeded'];
    }

    /**
     * LINE's numbers now, kept; null when they cannot be read.
     *
     * @return array<string, mixed>|null
     */
    public static function refresh(Context $ctx, int $channelId, string $month): ?array
    {
        $token = $ctx->token($channelId);
        if ($token === null) {
            return null;
        }
        $quota = $ctx->api->quota($token);
        $usage = $ctx->api->consumption($token);
        if ($quota['outcome'] !== 'sent' || $usage['outcome'] !== 'sent') {
            if ($quota['status'] === 401 || $usage['status'] === 401) {
                $ctx->forgetToken($channelId);
            }

            return null;
        }
        $fields = [
            'limit_type' => strval($quota['body']['type'] ?? 'none') === 'limited' ? 'limited' : 'none',
            'limit_value' => intval($quota['body']['value'] ?? 0),
            'used_line' => intval($usage['body']['totalUsage'] ?? 0),
            'used_local' => 0,
            'checked_at' => $ctx->now(),
        ];
        $ctx->store->saveQuota($channelId, $month, $fields);

        return $fields;
    }

    /** Counts messages sent (until LINE's numbers are read again). */
    public static function count(Context $ctx, int $channelId, int $sent): void
    {
        if ($sent <= 0) {
            return;
        }
        $channel = $ctx->store->channel($channelId) ?? [];
        $month = static::month($ctx->now(), strval($channel['timezone'] ?? ''));
        $row = $ctx->store->quota($channelId, $month) ?? ['limit_type' => 'none', 'limit_value' => 0, 'used_line' => 0, 'used_local' => 0, 'checked_at' => 0];
        $ctx->store->saveQuota($channelId, $month, ['used_local' => intval($row['used_local'] ?? 0) + $sent] + $row);
    }

    public static function month(int $time, string $timezone): string
    {
        return substr(Schedule::localDate($time, $timezone), 0, 7);
    }
}
