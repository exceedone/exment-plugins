<?php

namespace App\Plugins\ExmentSns\Providers\Line;

use App\Plugins\ExmentSns\Context;
use App\Plugins\ExmentSns\GuzzleTransport;
use App\Plugins\ExmentSns\Lang;
use App\Plugins\ExmentSns\Providers\Provider;

/**
 * LINE Official Account (the Messaging API). One account of the plugin is one Messaging API
 * channel: its channel ID, channel secret and (when chosen) a long-lived channel access token are
 * the account's secrets.
 *
 * - the token: a stateless channel access token (15 minutes) from the channel ID and secret, kept
 *   14 minutes in Exment's cache (encrypted), or the long-lived one when it is chosen
 * - sending: push, multicast (500 a call), broadcast and reply, with X-Line-Retry-Key (LineApi)
 * - the webhook: X-Line-Signature (the HMAC-SHA256 of the raw body with the channel secret), the
 *   events by webhookEventId, then LineEvents
 * - the month's messages: LINE's quota and consumption
 */
class LineProvider implements Provider
{
    /** Seconds a stateless token is kept (LINE gives 15 minutes). */
    const TOKEN_SECONDS = 840;

    /**
     * The names of the fields of the form. The secret and the token have names Exment's operation
     * log always hides (system_line_channel_secret, access_token): a save never writes them there.
     */
    const F_CLIENT_ID = 'client_id';
    const F_SECRET = 'system_line_channel_secret';
    const F_TOKEN = 'access_token';
    const F_MODE = 'token_mode';
    const F_CLEAR_TOKEN = 'clear_access_token';

    /** @var LineApi|null null: the site's, made when first needed */
    protected $api;

    /** @var string the reason of the last token not had (no secret in it) */
    public $tokenError = '';

    public function __construct(?LineApi $api = null)
    {
        $this->api = $api;
    }

    public function api(): LineApi
    {
        if (!isset($this->api)) {
            $base = strval(config('exment.sns_plugin.line.api_base') ?: LineApi::BASE);
            $this->api = new LineApi(new GuzzleTransport(), $base, floatval(config('exment.sns_plugin.line.timeout', 10)));
        }

        return $this->api;
    }

    public function key(): string
    {
        return 'line';
    }

    public function label(): string
    {
        return Lang::t('provider.line');
    }

    public function icon(): string
    {
        return 'fa-comment';
    }

    public function available(): bool
    {
        return true;
    }

    public function maxMessages(): int
    {
        return LineApi::MAX_MESSAGES;
    }

    public function maxRecipients(): int
    {
        return LineApi::MULTICAST_MAX;
    }

    // ---- the token -------------------------------------------------------

    /**
     * The access token of an account: the long-lived one when it is chosen, else a stateless one
     * (from the channel ID and secret, kept 14 minutes). Null when there is none; tokenError
     * says why.
     */
    public function token(Context $ctx, int $accountId): ?string
    {
        $this->tokenError = '';
        $secrets = $ctx->store->secrets($accountId);
        if (($secrets['token_mode'] ?? '') === 'long') {
            if (is_string($secrets['token'] ?? null) && $secrets['token'] !== '') {
                return $secrets['token'];
            }
            $this->tokenError = 'no_token';

            return null;
        }
        $id = strval($secrets['client_id'] ?? '');
        $secret = strval($secrets['secret'] ?? '');
        if ($id === '' || $secret === '') {
            $this->tokenError = 'no_secret';

            return null;
        }
        $key = static::cacheKey($accountId);
        $kept = $ctx->cache->get($key);
        if (is_string($kept) && $kept !== '') {
            return $kept;
        }
        $issued = $this->api()->issueStatelessToken($id, $secret);
        if (!$issued['ok'] || !is_string($issued['token'])) {
            $this->tokenError = $issued['error'];

            return null;
        }
        $ctx->cache->put($key, $issued['token'], max(60, min(static::TOKEN_SECONDS, $issued['expires_in'] - 60)));

        return $issued['token'];
    }

    public function forgetToken(Context $ctx, int $accountId): void
    {
        $ctx->cache->forget(static::cacheKey($accountId));
    }

    public static function cacheKey(int $accountId): string
    {
        return 'exment_sns_token_line_' . $accountId;
    }

    /**
     * A call with the token of the account; no token: outcome no_token (final when only a person
     * can fix it: no secret, no long-lived token). A 401 forgets the token.
     *
     * @param \Closure(string): array{outcome: string, status: int, request_id: ?string, error: string} $call
     * @return array{outcome: string, status: int, request_id: ?string, error: string, final?: bool}
     */
    protected function withToken(Context $ctx, int $accountId, \Closure $call): array
    {
        $token = $this->token($ctx, $accountId);
        if ($token === null) {
            return [
                'outcome' => 'no_token',
                'status' => 0,
                'request_id' => null,
                'error' => 'token: ' . $this->tokenError,
                'final' => $this->tokenError === 'no_secret' || $this->tokenError === 'no_token',
            ];
        }
        $res = $call($token);
        if ($res['status'] === 401) {
            // the token may have ended: a new one on the next try
            $this->forgetToken($ctx, $accountId);
        }

        return $res;
    }

    // ---- sending ---------------------------------------------------------

    public function push(Context $ctx, int $accountId, string $to, array $messages, string $retryKey): array
    {
        return $this->withToken($ctx, $accountId, function (string $token) use ($to, $messages, $retryKey) {
            return $this->api()->push($token, $to, $messages, $retryKey);
        });
    }

    public function multicast(Context $ctx, int $accountId, array $to, array $messages, string $retryKey): array
    {
        return $this->withToken($ctx, $accountId, function (string $token) use ($to, $messages, $retryKey) {
            return $this->api()->multicast($token, $to, $messages, $retryKey);
        });
    }

    public function broadcast(Context $ctx, int $accountId, array $messages, string $retryKey): array
    {
        return $this->withToken($ctx, $accountId, function (string $token) use ($messages, $retryKey) {
            return $this->api()->broadcast($token, $messages, $retryKey);
        });
    }

    public function reply(Context $ctx, int $accountId, string $replyToken, array $messages): array
    {
        return $this->withToken($ctx, $accountId, function (string $token) use ($replyToken, $messages) {
            return $this->api()->reply($token, $replyToken, $messages);
        });
    }

    /**
     * The profile of a friend (display name, picture, language), null when LINE does not give it.
     *
     * @return array<string, mixed>|null
     */
    public function profile(Context $ctx, int $accountId, string $userId): ?array
    {
        $token = $this->token($ctx, $accountId);

        return $token !== null ? $this->api()->profile($token, $userId) : null;
    }

    // ---- receiving ---------------------------------------------------------

    public function signatureOf(array $headers): ?string
    {
        $value = $headers['x-line-signature'] ?? null;
        if (is_array($value)) {
            $value = reset($value);
        }

        return is_string($value) ? $value : null;
    }

    public function verify(string $body, ?string $signature, ?string $secret): bool
    {
        return Signature::valid($body, $signature, $secret);
    }

    public function parse(string $body): ?array
    {
        $data = json_decode($body, true);
        if (!is_array($data) || !is_array($data['events'] ?? null)) {
            return null;
        }
        $events = [];
        foreach ($data['events'] as $event) {
            if (!is_array($event)) {
                continue;
            }
            $eventId = strval($event['webhookEventId'] ?? '');
            if ($eventId === '') {
                // an event without an id (LINE always gives one): made from its content, so a
                // second delivery of it is still the same
                $eventId = 'x' . substr(hash('sha256', json_encode($event) ?: ''), 0, 40);
            }
            $events[] = [
                'event_id' => mb_substr($eventId, 0, 64),
                'type' => mb_substr(strval($event['type'] ?? ''), 0, 32),
                'event_ts' => intval($event['timestamp'] ?? 0),
                'redelivery' => !empty($event['deliveryContext']['isRedelivery']),
                'body' => $event,
            ];
        }

        return $events;
    }

    public function handleEvent(Context $ctx, array $account, array $row): void
    {
        LineEvents::handle($ctx, $this, $account, $row);
    }

    // ---- the month's messages, the connection ----------------------------------

    public function quota(Context $ctx, int $accountId): ?array
    {
        $token = $this->token($ctx, $accountId);
        if ($token === null) {
            return null;
        }
        $quota = $this->api()->quota($token);
        $usage = $this->api()->consumption($token);
        if ($quota['outcome'] !== 'sent' || $usage['outcome'] !== 'sent') {
            if ($quota['status'] === 401 || $usage['status'] === 401) {
                $this->forgetToken($ctx, $accountId);
            }

            return null;
        }

        return [
            'limit_type' => strval($quota['body']['type'] ?? 'none') === 'limited' ? 'limited' : 'none',
            'limit_value' => intval($quota['body']['value'] ?? 0),
            'used' => intval($usage['body']['totalUsage'] ?? 0),
        ];
    }

    public function test(Context $ctx, int $accountId): array
    {
        $this->forgetToken($ctx, $accountId);
        $token = $this->token($ctx, $accountId);
        if ($token === null) {
            return ['ok' => false, 'bot' => null, 'error' => 'token: ' . $this->tokenError];
        }
        $bot = $this->api()->botInfo($token);
        if ($bot['outcome'] !== 'sent') {
            return ['ok' => false, 'bot' => null, 'error' => $bot['error']];
        }
        $name = strval($bot['body']['displayName'] ?? '');
        $basic = strval($bot['body']['basicId'] ?? '');

        return ['ok' => true, 'bot' => trim($name . ' ' . $basic), 'error' => null];
    }

    // ---- the connection settings -------------------------------------------------

    public function secretFields(): array
    {
        return [static::F_CLIENT_ID, static::F_SECRET, static::F_TOKEN, static::F_MODE, static::F_CLEAR_TOKEN];
    }

    public function planSecrets(array $input, array $now): array
    {
        return static::plan($input, $now);
    }

    /**
     * What a post of the form changes: the values to set (absent: keep) and the errors (lang keys).
     * A field left empty keeps what is there; "remove the long-lived token" takes it away.
     *
     * @param array<string, mixed> $input
     * @param array<string, mixed> $now client_id, secret_set, token_set, token_mode
     * @return array{set: array<string, mixed>, errors: string[]}
     */
    public static function plan(array $input, array $now): array
    {
        $set = [];
        $errors = [];
        $id = trim(strval($input[static::F_CLIENT_ID] ?? ''));
        if ($id !== '') {
            if (preg_match('/\A\d{6,20}\z/', $id) !== 1) {
                $errors[] = 'account.error_channel_id';
            } else {
                $set['client_id'] = $id;
            }
        }
        $secret = trim(strval($input[static::F_SECRET] ?? ''));
        if ($secret !== '') {
            if (preg_match('/\A[0-9a-f]{32}\z/i', $secret) !== 1) {
                $errors[] = 'account.error_secret';
            } else {
                $set['secret'] = $secret;
            }
        }
        $token = trim(strval($input[static::F_TOKEN] ?? ''));
        if ($token !== '') {
            if (preg_match('/\A[A-Za-z0-9+\/=._\-]{20,1000}\z/', $token) !== 1) {
                $errors[] = 'account.error_token';
            } else {
                $set['token'] = $token;
            }
        }
        if (!empty($input[static::F_CLEAR_TOKEN])) {
            $set['token'] = '';
        }
        $mode = strval($input[static::F_MODE] ?? ($now['token_mode'] ?? 'stateless'));
        $mode = $mode === 'long' ? 'long' : 'stateless';
        $set['token_mode'] = $mode;
        $hasToken = isset($set['token']) ? $set['token'] !== '' : !empty($now['token_set']);
        if ($mode === 'long' && !$hasToken) {
            $errors[] = 'account.error_no_token';
        }
        $hasId = isset($set['client_id']) || strval($now['client_id'] ?? '') !== '';
        $hasSecret = isset($set['secret']) || !empty($now['secret_set']);
        if ($mode === 'stateless' && (!$hasId || !$hasSecret) && (isset($set['client_id']) || isset($set['secret']))) {
            // half of it given: say what is still missing (the form keeps what was given)
            if (!$hasId) {
                $errors[] = 'account.error_need_id';
            }
            if (!$hasSecret) {
                $errors[] = 'account.error_need_secret';
            }
        }

        return ['set' => $set, 'errors' => array_values(array_unique($errors))];
    }

    public function secretsView(): ?string
    {
        return 'providers.line_secrets';
    }
}
