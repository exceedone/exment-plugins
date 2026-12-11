<?php

namespace App\Plugins\ExmentLine;

/**
 * The calls of the LINE Messaging API this plugin makes.
 *
 * Exment 7.4 has LineMessagingClient (push and reply, for the notices of the system's channel);
 * the plugin needs multicast, broadcast, the retry key, the quota and a token per channel, so it
 * has its own client. It could move into Exment later.
 *
 * What a send gives back (outcome):
 * - sent:     LINE took it (200)
 * - accepted: 409 with X-Line-Retry-Key: LINE had already taken this request (an earlier try whose
 *             answer was lost) - it counts as sent, with the id of the request LINE kept
 * - retry:    429, 5xx, or no answer (timeout): to be tried again later with the same retry key
 * - failed:   anything else (400, 401, 403 ...): not tried again; the reason is LINE's message
 *
 * The token is given to each call and never put in an error, a log or a result. The base address
 * is a parameter so that the tests send to a fake LINE.
 */
class LineApi
{
    const BASE = 'https://api.line.me';

    /** Messages in one push, multicast or broadcast (LINE's limit). */
    const MAX_MESSAGES = 5;

    /** Recipients of one multicast (LINE's limit). */
    const MULTICAST_MAX = 500;

    /** @var Transport */
    protected $http;

    /** @var string */
    protected $base;

    /** @var float */
    protected $timeout;

    public function __construct(Transport $http, string $base = self::BASE, float $timeout = 10.0)
    {
        $this->http = $http;
        $this->base = rtrim($base, '/');
        $this->timeout = $timeout;
    }

    /**
     * A stateless channel access token (15 minutes) from the channel ID and secret.
     *
     * @return array{ok: bool, token: ?string, expires_in: int, status: int, error: string}
     */
    public function issueStatelessToken(string $channelId, string $channelSecret): array
    {
        $res = $this->http->request('POST', $this->base . '/oauth2/v3/token', [
            'Content-Type' => 'application/x-www-form-urlencoded',
        ], http_build_query([
            'grant_type' => 'client_credentials',
            'client_id' => $channelId,
            'client_secret' => $channelSecret,
        ]), $this->timeout);
        $body = static::json($res['body']);
        $token = is_string($body['access_token'] ?? null) ? $body['access_token'] : null;
        if ($res['status'] === 200 && $token !== null && $token !== '') {
            return ['ok' => true, 'token' => $token, 'expires_in' => intval($body['expires_in'] ?? 900), 'status' => 200, 'error' => ''];
        }

        return ['ok' => false, 'token' => null, 'expires_in' => 0, 'status' => $res['status'], 'error' => static::errorOf($res['status'], $body, [$channelSecret])];
    }

    /**
     * @param array<int, array<string, mixed>> $messages
     * @return array{outcome: string, status: int, request_id: ?string, error: string, body: array<mixed>}
     */
    public function push(string $token, string $to, array $messages, string $retryKey): array
    {
        return $this->send($token, '/v2/bot/message/push', ['to' => $to, 'messages' => array_slice($messages, 0, static::MAX_MESSAGES)], $retryKey);
    }

    /**
     * @param string[] $to at most 500 user IDs
     * @param array<int, array<string, mixed>> $messages
     * @return array{outcome: string, status: int, request_id: ?string, error: string, body: array<mixed>}
     */
    public function multicast(string $token, array $to, array $messages, string $retryKey): array
    {
        if (count($to) === 0 || count($to) > static::MULTICAST_MAX) {
            return ['outcome' => 'failed', 'status' => 0, 'request_id' => null, 'error' => 'recipients: ' . count($to), 'body' => []];
        }

        return $this->send($token, '/v2/bot/message/multicast', ['to' => array_values($to), 'messages' => array_slice($messages, 0, static::MAX_MESSAGES)], $retryKey);
    }

    /**
     * @param array<int, array<string, mixed>> $messages
     * @return array{outcome: string, status: int, request_id: ?string, error: string, body: array<mixed>}
     */
    public function broadcast(string $token, array $messages, string $retryKey): array
    {
        return $this->send($token, '/v2/bot/message/broadcast', ['messages' => array_slice($messages, 0, static::MAX_MESSAGES)], $retryKey);
    }

    /**
     * A reply (free: not counted in the month's messages). The token of the reply can be used once,
     * within about a minute; no retry key.
     *
     * @param array<int, array<string, mixed>> $messages
     * @return array{outcome: string, status: int, request_id: ?string, error: string, body: array<mixed>}
     */
    public function reply(string $token, string $replyToken, array $messages): array
    {
        return $this->send($token, '/v2/bot/message/reply', ['replyToken' => $replyToken, 'messages' => array_slice($messages, 0, static::MAX_MESSAGES)], null);
    }

    /**
     * The profile of a friend (display name, picture, language), null when LINE does not give it.
     *
     * @return array<string, mixed>|null
     */
    public function profile(string $token, string $userId): ?array
    {
        if (preg_match('/\AU[0-9a-f]{32}\z/', $userId) !== 1) {
            return null;
        }
        $res = $this->get($token, '/v2/bot/profile/' . $userId);

        return $res['outcome'] === 'sent' ? $res['body'] : null;
    }

    /**
     * The month's limit: ['type' => 'none'] (no limit) or ['type' => 'limited', 'value' => n].
     *
     * @return array{outcome: string, status: int, request_id: ?string, error: string, body: array<mixed>}
     */
    public function quota(string $token): array
    {
        return $this->get($token, '/v2/bot/message/quota');
    }

    /**
     * The messages counted this month: ['totalUsage' => n].
     *
     * @return array{outcome: string, status: int, request_id: ?string, error: string, body: array<mixed>}
     */
    public function consumption(string $token): array
    {
        return $this->get($token, '/v2/bot/message/quota/consumption');
    }

    /**
     * The bot of the channel (the connection test of the settings).
     *
     * @return array{outcome: string, status: int, request_id: ?string, error: string, body: array<mixed>}
     */
    public function botInfo(string $token): array
    {
        return $this->get($token, '/v2/bot/info');
    }

    /**
     * @return array{outcome: string, status: int, request_id: ?string, error: string, body: array<mixed>}
     */
    protected function get(string $token, string $path): array
    {
        $res = $this->http->request('GET', $this->base . $path, ['Authorization' => 'Bearer ' . $token], null, $this->timeout);

        return static::result($res, [$token]);
    }

    /**
     * @param array<string, mixed> $payload
     * @return array{outcome: string, status: int, request_id: ?string, error: string, body: array<mixed>}
     */
    protected function send(string $token, string $path, array $payload, ?string $retryKey): array
    {
        $headers = ['Authorization' => 'Bearer ' . $token, 'Content-Type' => 'application/json'];
        if ($retryKey !== null && $retryKey !== '') {
            $headers['X-Line-Retry-Key'] = $retryKey;
        }
        $body = json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        $res = $this->http->request('POST', $this->base . $path, $headers, $body === false ? '{}' : $body, $this->timeout);

        return static::result($res, [$token]);
    }

    /**
     * @param array{status: int, headers: array<string, string>, body: string} $res
     * @param string[] $secrets words never to give back in the error
     * @return array{outcome: string, status: int, request_id: ?string, error: string, body: array<mixed>}
     */
    public static function result(array $res, array $secrets = []): array
    {
        $status = intval($res['status']);
        $headers = array_change_key_case((array) ($res['headers'] ?? []), CASE_LOWER);
        $body = static::json(strval($res['body'] ?? ''));
        $outcome = static::classify($status);
        $requestId = $headers['x-line-request-id'] ?? null;
        if ($outcome === 'accepted') {
            $requestId = $headers['x-line-accepted-request-id'] ?? $requestId;
        }

        return [
            'outcome' => $outcome,
            'status' => $status,
            'request_id' => is_string($requestId) && $requestId !== '' ? mb_substr($requestId, 0, 64) : null,
            'error' => $outcome === 'sent' || $outcome === 'accepted' ? '' : static::errorOf($status, $body, $secrets),
            'body' => $outcome === 'sent' ? $body : [],
        ];
    }

    public static function classify(int $status): string
    {
        if ($status >= 200 && $status < 300) {
            return 'sent';
        }
        if ($status === 409) {
            return 'accepted';
        }
        if ($status === 0 || $status === 429 || $status >= 500) {
            return 'retry';
        }

        return 'failed';
    }

    /**
     * The reason of a failure to keep: the HTTP status and LINE's message, nothing else (no
     * header, no token), at most 300 characters.
     *
     * @param array<mixed> $body
     * @param string[] $secrets
     */
    public static function errorOf(int $status, array $body, array $secrets = []): string
    {
        $message = $status === 0 ? 'no answer (timeout or network)' : 'HTTP ' . $status;
        if (is_string($body['message'] ?? null) && $body['message'] !== '') {
            $message .= ': ' . $body['message'];
        }
        foreach ((array) ($body['details'] ?? []) as $detail) {
            if (is_array($detail) && is_string($detail['message'] ?? null)) {
                $message .= ' / ' . (is_string($detail['property'] ?? null) ? $detail['property'] . ' ' : '') . $detail['message'];
            }
        }
        foreach ($secrets as $secret) {
            if (is_string($secret) && strlen($secret) >= 4) {
                $message = str_replace($secret, '***', $message);
            }
        }

        return mb_substr($message, 0, 300);
    }

    /**
     * @return array<mixed>
     */
    public static function json(string $body): array
    {
        $data = $body === '' ? null : json_decode($body, true);

        return is_array($data) ? $data : [];
    }

    /** A new retry key (a UUID v4, as LINE asks). */
    public static function retryKey(): string
    {
        $b = random_bytes(16);
        $b[6] = chr((ord($b[6]) & 0x0f) | 0x40);
        $b[8] = chr((ord($b[8]) & 0x3f) | 0x80);
        $h = bin2hex($b);

        return substr($h, 0, 8) . '-' . substr($h, 8, 4) . '-' . substr($h, 12, 4) . '-' . substr($h, 16, 4) . '-' . substr($h, 20);
    }
}
