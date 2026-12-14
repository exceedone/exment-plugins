<?php

namespace App\Plugins\ExmentSns;

/**
 * The events of the webhooks, after the answer to the SNS (or in the batch for those left
 * behind). Each row of sns_webhook_events is taken by one worker only and handed to the provider
 * of its account (LINE: Providers\Line\LineEvents), which knows what the SNS's events mean.
 *
 * A failure is tried again (MAX_ATTEMPTS), then left as failed: the log page lists them.
 */
class Events
{
    /** Tries of an event before it is left as failed. */
    const MAX_ATTEMPTS = 3;

    /**
     * The events of the ids given (after the answer), or those waiting for a minute (the batch).
     *
     * @param int[]|null $ids
     */
    public static function run(Context $ctx, ?array $ids, int $deadline): int
    {
        $done = 0;
        while ($ctx->now() < $deadline) {
            $rows = $ctx->store->claimWebhookEvents($ctx->now(), $ids === null ? $ctx->now() - 60 : $ctx->now() + 1, 20, $ids);
            if (count($rows) === 0) {
                break;
            }
            foreach ($rows as $row) {
                try {
                    static::handle($ctx, $row);
                    $ctx->store->finishWebhookEvent(intval($row['id']), 'done', null, $ctx->now());
                } catch (\Throwable $e) {
                    $again = intval($row['attempts'] ?? 1) < static::MAX_ATTEMPTS;
                    $ctx->store->finishWebhookEvent(intval($row['id']), $again ? 'pending' : 'failed', mb_substr(get_class($e) . ': ' . $e->getMessage(), 0, 300), $ctx->now());
                    $ctx->log('warning', 'ExmentSns: event ' . intval($row['id']) . ' (' . strval($row['type'] ?? '') . ') failed: ' . get_class($e));
                }
                $done++;
            }
            if ($ids !== null) {
                break;
            }
        }

        return $done;
    }

    /** @param array<string, mixed> $row a row of sns_webhook_events */
    public static function handle(Context $ctx, array $row): void
    {
        $account = $ctx->store->account(intval($row['account_id']));
        if (!isset($account)) {
            return;
        }
        $provider = $ctx->provider(strval($account['provider'] ?? ''));
        if (!$provider->available()) {
            return;
        }
        $provider->handleEvent($ctx, $account, $row);
    }

    /** A word as it is compared: no spaces, lower case, full-width letters and digits as half-width. */
    public static function normalize(string $text): string
    {
        $text = function_exists('mb_convert_kana') ? mb_convert_kana($text, 'asKV', 'UTF-8') : $text;

        return mb_strtolower(preg_replace('/\s+/u', '', $text) ?? $text);
    }
}
