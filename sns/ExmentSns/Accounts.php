<?php

namespace App\Plugins\ExmentSns;

use Illuminate\Support\Facades\DB;

/**
 * The accounts (one LINE Official Account, later a Facebook page, an X account ...): the list of
 * the top screen, and the secrets of one, set from its screen (SNS admins only).
 *
 * - kept in sns_account_secrets, encrypted (Sns::encrypt: Exment's Secrets); never in a custom
 *   table, never shown again: the screen says only "set" or "not set"
 * - the fields of the form, their checks and the connection test are the provider's (LINE: the
 *   channel ID, the channel secret, a long-lived token); a field left empty keeps what is there
 * - the names of the secret fields are ones Exment's operation log always hides
 *   (system_line_channel_secret, access_token), so a save never writes them in the log
 */
class Accounts
{
    /**
     * The rows of the account list: the account, its provider (key, label, icon, available), the
     * friends now, the messages sent this month (the account's time zone), the last event received.
     *
     * @return array<int, array{account: array<string, mixed>, provider: array{key: string, label: string, icon: string, available: bool}, friends: int, sent_month: int, last_received: ?int}>
     */
    public static function listing(Context $ctx): array
    {
        $rows = [];
        foreach ($ctx->store->accounts() as $account) {
            $provider = $ctx->provider(strval($account['provider'] ?? ''));
            $month = Quota::month($ctx->now(), strval($account['timezone'] ?? ''));
            $summary = $ctx->store->accountSummary(intval($account['id']), $month);
            $rows[] = [
                'account' => $account,
                'provider' => ['key' => $provider->key(), 'label' => $provider->label(), 'icon' => $provider->icon(), 'available' => $provider->available()],
                'friends' => intval($summary['friends'] ?? 0),
                'sent_month' => intval($summary['sent_month'] ?? 0),
                'last_received' => isset($summary['last_received']) ? intval($summary['last_received']) : null,
            ];
        }

        return $rows;
    }

    /**
     * The numbers of all the accounts together (the dashboard): friends, sent this month.
     *
     * @param array<int, array{friends: int, sent_month: int, last_received: ?int}> $rows listing()
     * @return array{accounts: int, friends: int, sent_month: int, last_received: ?int}
     */
    public static function totals(array $rows): array
    {
        $last = null;
        foreach ($rows as $row) {
            if ($row['last_received'] !== null && ($last === null || $row['last_received'] > $last)) {
                $last = $row['last_received'];
            }
        }

        return [
            'accounts' => count($rows),
            'friends' => array_sum(array_column($rows, 'friends')),
            'sent_month' => array_sum(array_column($rows, 'sent_month')),
            'last_received' => $last,
        ];
    }

    /**
     * What the screen may show: set or not, never the values.
     *
     * The webhook: when a request of the SNS was last taken (webhook_ok_at), and the last one
     * refused, why and when (webhook_error, webhook_error_at; noteWebhook).
     *
     * @return array{client_id: ?string, secret_set: bool, token_set: bool, token_mode: string, webhook_ok_at: ?int, webhook_error: ?string, webhook_error_at: ?int}
     */
    public static function status(int $accountId): array
    {
        $row = DB::table('sns_account_secrets')->where('account_id', $accountId)->first();
        $reason = isset($row) ? strval($row->webhook_error ?? '') : '';

        return [
            'client_id' => isset($row) && $row->client_id !== null ? strval($row->client_id) : null,
            'secret_set' => isset($row) && strval($row->secret_enc ?? '') !== '',
            'token_set' => isset($row) && strval($row->token_enc ?? '') !== '',
            'token_mode' => isset($row) && strval($row->token_mode) === 'long' ? 'long' : 'stateless',
            'webhook_ok_at' => isset($row) ? DbStore::ts($row->webhook_ok_at ?? null) : null,
            'webhook_error' => in_array($reason, Webhook::REFUSED, true) ? $reason : null,
            'webhook_error_at' => isset($row) ? DbStore::ts($row->webhook_error_at ?? null) : null,
        ];
    }

    /**
     * Notes on the account a request of its SNS taken (reason null) or refused (a reason of
     * Webhook::REFUSED), with the time: its page shows them. A failure here is only a note lost.
     */
    public static function noteWebhook(int $accountId, string $provider, ?string $reason, int $now): void
    {
        $values = $reason === null
            ? ['webhook_ok_at' => DbStore::dt($now)]
            : ['webhook_error' => mb_substr($reason, 0, 32), 'webhook_error_at' => DbStore::dt($now)];
        try {
            $updated = DB::table('sns_account_secrets')->where('account_id', $accountId)->update($values);
            if ($updated === 0 && !DB::table('sns_account_secrets')->where('account_id', $accountId)->exists()) {
                // no secret set yet (no_secret): a row for the note
                DB::table('sns_account_secrets')->insert($values + ['account_id' => $accountId, 'provider' => $provider, 'token_mode' => 'stateless', 'created_at' => now(), 'updated_at' => now()]);
            }
        } catch (\Throwable $e) {
            // the table is not there yet (the migration not run), or the database refused
        }
    }


    /**
     * @param array<string, mixed> $input
     * @return array{ok: bool, errors: string[]}
     */
    public static function save(Context $ctx, int $accountId, array $input, ?int $userId): array
    {
        $provider = $ctx->providerOf($accountId);
        if (!$provider->available()) {
            return ['ok' => false, 'errors' => ['reason.provider_unavailable']];
        }
        $plan = $provider->planSecrets($input, static::status($accountId));
        if (count($plan['errors']) > 0) {
            return ['ok' => false, 'errors' => $plan['errors']];
        }
        $set = $plan['set'];
        $row = ['provider' => $provider->key(), 'token_mode' => strval($set['token_mode'] ?? 'stateless'), 'updated_user_id' => $userId, 'updated_at' => now()];
        if (isset($set['client_id'])) {
            $row['client_id'] = $set['client_id'];
        }
        try {
            if (isset($set['secret'])) {
                $row['secret_enc'] = Sns::encrypt($set['secret']);
            }
            if (array_key_exists('token', $set)) {
                $row['token_enc'] = $set['token'] === '' ? null : Sns::encrypt($set['token']);
            }
        } catch (\Throwable $e) {
            // the keys of the site cannot be read now: nothing is saved
            return ['ok' => false, 'errors' => ['account.error_keys']];
        }
        if (!DB::table('sns_account_secrets')->where('account_id', $accountId)->exists()) {
            $row += ['account_id' => $accountId, 'created_at' => now()];
            DB::table('sns_account_secrets')->insert($row);
        } else {
            DB::table('sns_account_secrets')->where('account_id', $accountId)->update($row);
        }
        $provider->forgetToken($ctx, $accountId);

        return ['ok' => true, 'errors' => []];
    }

    /**
     * The connection test (the provider's), then the month's messages read again. Never a secret
     * in the answer.
     *
     * @return array{ok: bool, bot: ?string, quota: ?array<string, mixed>, error: ?string}
     */
    public static function test(Context $ctx, int $accountId): array
    {
        $result = $ctx->providerOf($accountId)->test($ctx, $accountId);
        if (!$result['ok']) {
            return ['ok' => false, 'bot' => null, 'quota' => null, 'error' => $result['error']];
        }

        return ['ok' => true, 'bot' => $result['bot'], 'quota' => Quota::room($ctx, $accountId, 0, true), 'error' => null];
    }
}
