<?php

namespace App\Plugins\ExmentLine;

use Illuminate\Support\Facades\DB;

/**
 * The secrets of a channel, set from the screen of the channel (LINE admins only).
 *
 * - kept in lin_channel_secrets, encrypted (Line::encrypt: Exment's Secrets); never in a custom
 *   table, never shown again: the screen says only "set" or "not set"
 * - a field left empty keeps what is there; "remove the long-lived token" takes it away
 * - the names of the fields are ones Exment's operation log always hides
 *   (system_line_channel_secret, access_token), so a save never writes them in the log
 * - stateless tokens (from the channel ID and secret, 15 minutes) are the default; a long-lived
 *   token may be pasted instead, with a warning on the screen
 */
class Channels
{
    /** The names of the fields of the form. */
    const F_CHANNEL_ID = 'line_channel_id';
    const F_SECRET = 'system_line_channel_secret';
    const F_TOKEN = 'access_token';
    const F_MODE = 'token_mode';
    const F_CLEAR_TOKEN = 'clear_access_token';

    /**
     * What a post of the form changes: the values to set (null: keep) and the errors (lang keys).
     *
     * @param array<string, mixed> $input
     * @param array{line_channel_id: ?string, secret_set: bool, token_set: bool, token_mode: string} $now
     * @return array{set: array<string, mixed>, errors: string[]}
     */
    public static function plan(array $input, array $now): array
    {
        $set = [];
        $errors = [];
        $id = trim(strval($input[static::F_CHANNEL_ID] ?? ''));
        if ($id !== '') {
            if (preg_match('/\A\d{6,20}\z/', $id) !== 1) {
                $errors[] = 'channel.error_channel_id';
            } else {
                $set['line_channel_id'] = $id;
            }
        }
        $secret = trim(strval($input[static::F_SECRET] ?? ''));
        if ($secret !== '') {
            if (preg_match('/\A[0-9a-f]{32}\z/i', $secret) !== 1) {
                $errors[] = 'channel.error_secret';
            } else {
                $set['secret'] = $secret;
            }
        }
        $token = trim(strval($input[static::F_TOKEN] ?? ''));
        if ($token !== '') {
            if (preg_match('/\A[A-Za-z0-9+\/=._\-]{20,1000}\z/', $token) !== 1) {
                $errors[] = 'channel.error_token';
            } else {
                $set['token'] = $token;
            }
        }
        $clear = !empty($input[static::F_CLEAR_TOKEN]);
        if ($clear) {
            $set['token'] = '';
        }
        $mode = strval($input[static::F_MODE] ?? $now['token_mode']);
        $mode = $mode === 'long' ? 'long' : 'stateless';
        $set['token_mode'] = $mode;
        $hasToken = isset($set['token']) ? $set['token'] !== '' : $now['token_set'];
        if ($mode === 'long' && !$hasToken) {
            $errors[] = 'channel.error_no_token';
        }
        $hasId = isset($set['line_channel_id']) || strval($now['line_channel_id'] ?? '') !== '';
        $hasSecret = isset($set['secret']) || $now['secret_set'];
        if ($mode === 'stateless' && (!$hasId || !$hasSecret) && (isset($set['line_channel_id']) || isset($set['secret']))) {
            // half of it given: say what is still missing (the form keeps what was given)
            if (!$hasId) {
                $errors[] = 'channel.error_need_id';
            }
            if (!$hasSecret) {
                $errors[] = 'channel.error_need_secret';
            }
        }

        return ['set' => $set, 'errors' => array_values(array_unique($errors))];
    }

    /**
     * What the screen may show: set or not, never the values.
     *
     * The webhook: when a request of LINE was last taken (webhook_ok_at), and the last one refused,
     * why and when (webhook_error, webhook_error_at; noteWebhook). Null before the columns are
     * there (the plugin updated by hand, its migrations not run yet).
     *
     * @return array{line_channel_id: ?string, secret_set: bool, token_set: bool, token_mode: string, webhook_ok_at: ?int, webhook_error: ?string, webhook_error_at: ?int}
     */
    public static function status(int $channelId): array
    {
        $row = DB::table('lin_channel_secrets')->where('channel_id', $channelId)->first();
        $reason = isset($row) ? strval($row->webhook_error ?? '') : '';

        return [
            'line_channel_id' => isset($row) && $row->line_channel_id !== null ? strval($row->line_channel_id) : null,
            'secret_set' => isset($row) && strval($row->secret_enc ?? '') !== '',
            'token_set' => isset($row) && strval($row->token_enc ?? '') !== '',
            'token_mode' => isset($row) && strval($row->token_mode) === 'long' ? 'long' : 'stateless',
            'webhook_ok_at' => isset($row) ? DbStore::ts($row->webhook_ok_at ?? null) : null,
            'webhook_error' => in_array($reason, Webhook::REFUSED, true) ? $reason : null,
            'webhook_error_at' => isset($row) ? DbStore::ts($row->webhook_error_at ?? null) : null,
        ];
    }

    /**
     * Notes on the channel a request of LINE taken (reason null) or refused (a reason of
     * Webhook::REFUSED), with the time: its page shows them. A failure here is only a note lost.
     */
    public static function noteWebhook(int $channelId, ?string $reason, int $now): void
    {
        $values = $reason === null
            ? ['webhook_ok_at' => DbStore::dt($now)]
            : ['webhook_error' => mb_substr($reason, 0, 32), 'webhook_error_at' => DbStore::dt($now)];
        try {
            $updated = DB::table('lin_channel_secrets')->where('channel_id', $channelId)->update($values);
            if ($updated === 0 && !DB::table('lin_channel_secrets')->where('channel_id', $channelId)->exists()) {
                // no secret set yet (no_secret): a row for the note
                DB::table('lin_channel_secrets')->insert($values + ['channel_id' => $channelId, 'token_mode' => 'stateless', 'created_at' => now(), 'updated_at' => now()]);
            }
        } catch (\Throwable $e) {
            // the columns are not there yet (2026_12_12 migration), or the database refused
        }
    }

    /**
     * @param array<string, mixed> $input
     * @return array{ok: bool, errors: string[]}
     */
    public static function save(int $channelId, array $input, ?int $userId): array
    {
        $plan = static::plan($input, static::status($channelId));
        if (count($plan['errors']) > 0) {
            return ['ok' => false, 'errors' => $plan['errors']];
        }
        $set = $plan['set'];
        $row = ['token_mode' => $set['token_mode'], 'updated_user_id' => $userId, 'updated_at' => now()];
        if (isset($set['line_channel_id'])) {
            $row['line_channel_id'] = $set['line_channel_id'];
        }
        try {
            if (isset($set['secret'])) {
                $row['secret_enc'] = Line::encrypt($set['secret']);
            }
            if (array_key_exists('token', $set)) {
                $row['token_enc'] = $set['token'] === '' ? null : Line::encrypt($set['token']);
            }
        } catch (\Throwable $e) {
            // the keys of the site cannot be read now: nothing is saved
            return ['ok' => false, 'errors' => ['channel.error_keys']];
        }
        if (!DB::table('lin_channel_secrets')->where('channel_id', $channelId)->exists()) {
            $row += ['channel_id' => $channelId, 'created_at' => now()];
            DB::table('lin_channel_secrets')->insert($row);
        } else {
            DB::table('lin_channel_secrets')->where('channel_id', $channelId)->update($row);
        }
        Line::context()->forgetToken($channelId);

        return ['ok' => true, 'errors' => []];
    }

    /**
     * The connection test: a token, the bot, the month's messages. Never a secret in the answer.
     *
     * @return array{ok: bool, bot: ?string, quota: ?array<string, mixed>, error: ?string}
     */
    public static function test(Context $ctx, int $channelId): array
    {
        $ctx->forgetToken($channelId);
        $token = $ctx->token($channelId);
        if ($token === null) {
            return ['ok' => false, 'bot' => null, 'quota' => null, 'error' => 'token: ' . $ctx->tokenError];
        }
        $bot = $ctx->api->botInfo($token);
        if ($bot['outcome'] !== 'sent') {
            return ['ok' => false, 'bot' => null, 'quota' => null, 'error' => $bot['error']];
        }
        $room = Quota::room($ctx, $channelId, 0, true);
        $name = strval($bot['body']['displayName'] ?? '');
        $basic = strval($bot['body']['basicId'] ?? '');

        return ['ok' => true, 'bot' => trim($name . ' ' . $basic), 'quota' => $room, 'error' => null];
    }
}
