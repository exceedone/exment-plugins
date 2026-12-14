<?php

namespace App\Plugins\ExmentFreee;

/**
 * The API of freee 会計 as the connector uses it: OAuth 2.0 (accounts.secure.freee.co.jp), the
 * lists with offset / limit, and the calls that change freee. Every call goes through $send
 * (method, url, headers, body) → [status, headers, body], so the tests answer with a fake freee.
 * The token is in the header only, never in an address.
 */
class FreeeApi
{
    const BASE = 'https://api.freee.co.jp';
    const ACCOUNTS = 'https://accounts.secure.freee.co.jp';

    /** the calls that change freee: create or update a partner, an item, a deal. Nothing else (no payment, no delete). */
    const WRITES = [
        'POST' => '#^api/1/(partners|items|deals)$#',
        'PUT' => '#^api/1/(partners|items|deals)/\d+$#',
    ];

    const RETRIES = 3;

    /** @var callable */
    protected $send;
    /** @var callable */
    protected $sleep;
    protected string $base;
    protected string $accounts;

    public function __construct(callable $send, string $base = self::BASE, string $accounts = self::ACCOUNTS, ?callable $sleep = null)
    {
        $this->send = $send;
        $this->base = rtrim($base, '/');
        $this->accounts = rtrim($accounts, '/');
        $this->sleep = $sleep ?? function (int $seconds) {
            sleep($seconds);
        };
    }

    /** The page where a person allows the app, for the companies they choose (prompt=select_company). */
    public static function authorizeUrl(string $clientId, string $redirectUri, string $state, string $accounts = self::ACCOUNTS): string
    {
        return rtrim($accounts, '/') . '/public_api/authorize?' . http_build_query([
            'response_type' => 'code',
            'client_id' => $clientId,
            'redirect_uri' => $redirectUri,
            'state' => $state,
            'prompt' => 'select_company',
        ], '', '&', PHP_QUERY_RFC3986);
    }

    /**
     * @return array{access_token: string, refresh_token: string|null, expires_at: int|null, company_id: int|null}
     */
    public function tokenFromCode(string $clientId, string $clientSecret, string $code, string $redirectUri, ?int $now = null): array
    {
        return $this->token(['grant_type' => 'authorization_code', 'client_id' => $clientId, 'client_secret' => $clientSecret, 'code' => $code, 'redirect_uri' => $redirectUri], $now);
    }

    /**
     * A new access token; freee gives a new refresh token each time (the old one is used up).
     *
     * @return array{access_token: string, refresh_token: string|null, expires_at: int|null, company_id: int|null}
     */
    public function tokenFromRefresh(string $clientId, string $clientSecret, string $refreshToken, ?int $now = null): array
    {
        return $this->token(['grant_type' => 'refresh_token', 'client_id' => $clientId, 'client_secret' => $clientSecret, 'refresh_token' => $refreshToken], $now);
    }

    /**
     * @param array<string, string> $form
     * @return array{access_token: string, refresh_token: string|null, expires_at: int|null, company_id: int|null}
     */
    protected function token(array $form, ?int $now): array
    {
        [$status, , $body] = ($this->send)('POST', $this->accounts . '/public_api/token',
            ['Content-Type' => 'application/x-www-form-urlencoded', 'Accept' => 'application/json'], http_build_query($form));
        $json = json_decode(strval($body), true);
        if ($status !== 200 || !is_array($json) || !is_string($json['access_token'] ?? null) || $json['access_token'] === '') {
            // the code of the error only: the body may repeat what was sent
            throw new FreeeException('token', is_array($json) && is_string($json['error'] ?? null) ? $json['error'] : 'status ' . $status);
        }
        $expires = is_numeric($json['expires_in'] ?? null) ? (int) $json['expires_in'] : null;

        return [
            'access_token' => $json['access_token'],
            'refresh_token' => is_string($json['refresh_token'] ?? null) && $json['refresh_token'] !== '' ? $json['refresh_token'] : null,
            'expires_at' => $expires !== null ? ($now ?? time()) + $expires : null,
            'company_id' => is_numeric($json['company_id'] ?? null) ? (int) $json['company_id'] : null,
        ];
    }

    /**
     * @param array<string, mixed> $query
     * @return array<mixed>
     */
    public function get(string $token, string $path, array $query = []): array
    {
        return $this->json($this->call($token, 'GET', $path, $query, null), $path);
    }

    /**
     * Every row of a list: offset / limit until a page is not full.
     *
     * @param array<string, mixed> $query
     * @return array<int, array<string, mixed>>
     */
    public function all(string $token, string $path, string $key, array $query = [], int $limit = 100, int $max = 50000): array
    {
        $rows = [];
        for ($offset = 0; $offset < $max; $offset += $limit) {
            $json = $this->get($token, $path, $query + ['offset' => $offset, 'limit' => $limit]);
            $page = is_array($json[$key] ?? null) ? array_values($json[$key]) : [];
            foreach ($page as $row) {
                if (is_array($row)) {
                    $rows[] = $row;
                }
            }
            if (count($page) < $limit) {
                break;
            }
        }

        return $rows;
    }

    /** Whether a call that changes freee is one of WRITES; refused before it is sent otherwise. */
    public static function checkWrite(string $method, string $path): void
    {
        $pattern = self::WRITES[strtoupper($method)] ?? null;
        if ($pattern === null || preg_match($pattern, trim($path, '/')) !== 1) {
            throw new FreeeException('forbidden', strtoupper($method) . ' ' . $path);
        }
    }

    /**
     * @param array<string, mixed> $values
     * @return array<mixed>
     */
    public function post(string $token, string $path, array $values): array
    {
        static::checkWrite('POST', $path);
        return $this->json($this->call($token, 'POST', $path, [], strval(json_encode($values, JSON_UNESCAPED_UNICODE))), $path);
    }

    /**
     * @param array<string, mixed> $values
     * @return array<mixed>
     */
    public function put(string $token, string $path, array $values): array
    {
        static::checkWrite('PUT', $path);
        return $this->json($this->call($token, 'PUT', $path, [], strval(json_encode($values, JSON_UNESCAPED_UNICODE))), $path);
    }

    /**
     * @param array{0: int, 1: array<string, string>, 2: string} $answer
     * @return array<mixed>
     */
    protected function json(array $answer, string $path): array
    {
        $json = json_decode($answer[2], true);
        if (!is_array($json)) {
            throw new FreeeException('json', $path);
        }
        return $json;
    }

    /**
     * @param array<string, mixed> $query
     * @return array{0: int, 1: array<string, string>, 2: string}
     */
    protected function call(string $token, string $method, string $path, array $query, ?string $body): array
    {
        if ($method !== 'GET') {
            static::checkWrite($method, $path);
        }
        $url = $this->base . '/' . ltrim($path, '/') . ($query !== [] ? '?' . http_build_query($query, '', '&', PHP_QUERY_RFC3986) : '');
        $headers = ['Authorization' => 'Bearer ' . $token, 'Accept' => 'application/json'];
        if ($body !== null) {
            $headers['Content-Type'] = 'application/json';
        }
        for ($try = 0; ; $try++) {
            [$status, $answerHeaders, $answer] = ($this->send)($method, $url, $headers, $body);
            $answerHeaders = is_array($answerHeaders) ? $answerHeaders : [];
            if ($status === 429 && $try < self::RETRIES) {
                $reset = $answerHeaders['x-ratelimit-reset'] ?? $answerHeaders['retry-after'] ?? null;
                ($this->sleep)(min(60, max(1, is_numeric($reset) ? (int) $reset : 5 * ($try + 1))));
                continue;
            }
            if ($status === 401) {
                throw new FreeeException('unauthorized', $path);
            }
            if ($status === 403) {
                // the calls of the day are used up (freee: about 10 minutes later), or no right
                throw new FreeeException('forbidden_by_freee', $path);
            }
            if ($status < 200 || $status >= 300) {
                throw new FreeeException('status', $status . ' ' . $path . static::errorOf(strval($answer)));
            }
            return [$status, $answerHeaders, strval($answer)];
        }
    }

    /** The messages of an error of freee (its words, no value that was sent). */
    protected static function errorOf(string $body): string
    {
        $json = json_decode($body, true);
        $out = [];
        foreach ((array) ($json['errors'] ?? []) as $error) {
            foreach ((array) ($error['messages'] ?? []) as $message) {
                if (is_string($message)) {
                    $out[] = mb_substr($message, 0, 200);
                }
            }
        }
        return $out !== [] ? ': ' . implode(' / ', array_slice($out, 0, 3)) : '';
    }
}
