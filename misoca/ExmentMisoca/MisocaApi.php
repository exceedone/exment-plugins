<?php

namespace App\Plugins\ExmentMisoca;

/**
 * The API of Misoca (v3) as the import reads it: the OAuth 2.0 of the app (scope "read"), the
 * lists page by page, one document, its PDF. Plain PHP (no Exment, no Laravel): the HTTP call is
 * given to it ($send), so the tests give a fake Misoca and never reach the real one.
 *
 * No secret (the client secret, a token) is ever written in a message of an exception.
 */
class MisocaApi
{
    const BASE = 'https://app.misoca.jp';
    const SCOPE = 'read';

    /** the most items of a page Misoca gives */
    const PER_PAGE = 100;

    /** the most pages read of one list (100 × 200 = 20,000 documents) */
    const MAX_PAGES = 200;

    /** the times a call is tried again after 429 (too many calls) */
    const RETRIES = 3;

    /** @var callable(string, string, array<string, string>, ?string): array{0: int, 1: array<string, string>, 2: string} */
    protected $send;

    /** @var callable(int): void */
    protected $sleep;

    /** the seconds waited after 429 at most, for all the calls of this object (short on a page) */
    protected int $waitLimit = PHP_INT_MAX;

    protected int $waited = 0;

    protected string $base;

    /**
     * @param callable(string, string, array<string, string>, ?string): array{0: int, 1: array<string, string>, 2: string} $send
     *   the HTTP call: method, URL, headers, body → status, headers (names in small letters), body
     * @param callable(int): void|null $sleep waits so many seconds (the tests give one that does not wait)
     */
    public function __construct(callable $send, string $base = self::BASE, ?callable $sleep = null)
    {
        $this->send = $send;
        $this->base = rtrim($base, '/');
        $this->sleep = $sleep ?? function (int $seconds): void {
            sleep($seconds);
        };
    }

    /**
     * Waits after 429 at most so many seconds in all; beyond, the call stops with the reason
     * "busy" (try again later). A page gives a short one, so that a request does not hang.
     */
    public function waitUpTo(int $seconds): self
    {
        $this->waitLimit = max(0, $seconds);

        return $this;
    }

    /**
     * The page of Misoca where the user allows the app.
     */
    public static function authorizeUrl(string $clientId, string $redirectUri, string $state, string $base = self::BASE, string $scope = self::SCOPE): string
    {
        return rtrim($base, '/') . '/oauth2/authorize?' . http_build_query([
            'response_type' => 'code',
            'client_id' => $clientId,
            'redirect_uri' => $redirectUri,
            'scope' => $scope,
            'state' => $state,
        ], '', '&', PHP_QUERY_RFC3986);
    }

    /**
     * The tokens for the code Misoca gave back to the callback.
     *
     * @return array{access_token: string, refresh_token: string|null, expires_at: int|null}
     */
    public function tokenFromCode(string $clientId, string $clientSecret, string $code, string $redirectUri, ?int $now = null): array
    {
        return $this->token([
            'grant_type' => 'authorization_code',
            'code' => $code,
            'redirect_uri' => $redirectUri,
            'client_id' => $clientId,
            'client_secret' => $clientSecret,
        ], $now);
    }

    /**
     * New tokens for the refresh token (the access token lasts one day).
     *
     * @return array{access_token: string, refresh_token: string|null, expires_at: int|null}
     */
    public function tokenFromRefresh(string $clientId, string $clientSecret, string $refreshToken, ?int $now = null): array
    {
        return $this->token([
            'grant_type' => 'refresh_token',
            'refresh_token' => $refreshToken,
            'client_id' => $clientId,
            'client_secret' => $clientSecret,
        ], $now);
    }

    /**
     * @param array<string, string> $form
     * @return array{access_token: string, refresh_token: string|null, expires_at: int|null}
     */
    protected function token(array $form, ?int $now): array
    {
        [$status, , $body] = ($this->send)('POST', $this->base . '/oauth2/token',
            ['Content-Type' => 'application/x-www-form-urlencoded', 'Accept' => 'application/json'], http_build_query($form));
        $json = json_decode($body, true);
        if ($status !== 200 || !is_array($json) || !is_string($json['access_token'] ?? null) || $json['access_token'] === '') {
            // the error of Misoca (its code only: the body may repeat what was sent)
            $error = is_array($json) && is_string($json['error'] ?? null) ? $json['error'] : 'status ' . $status;
            throw new MisocaException('token', $error);
        }
        $expires = is_numeric($json['expires_in'] ?? null) ? (int) $json['expires_in'] : null;

        return [
            'access_token' => $json['access_token'],
            'refresh_token' => is_string($json['refresh_token'] ?? null) && $json['refresh_token'] !== '' ? $json['refresh_token'] : null,
            'expires_at' => $expires !== null ? ($now ?? time()) + $expires : null,
        ];
    }

    /**
     * One call of the API: the JSON it answers.
     *
     * @param array<string, mixed> $query
     * @return array<mixed>
     */
    public function get(string $token, string $path, array $query = []): array
    {
        [, $headers, $body] = $this->call($token, $path, $query);
        $json = json_decode($body, true);
        if (!is_array($json)) {
            throw new MisocaException('json', $path);
        }

        return $json;
    }

    /**
     * The only calls that change Misoca: creating a contact, a contact group, a dealing item, an
     * estimate, an invoice or a delivery slip, and the states of an invoice (paid, submitted).
     * Never sending by post (POST invoice/{id}/send_by_postal_mail: it costs money) nor by mail
     * (POST estimate/{id}/distribute): Exment never sends a document to a customer through Misoca.
     */
    const WRITES = [
        'POST' => '#^(contact|contact_group|dealing_item|estimate|invoice|delivery_slip)$#',
        'PUT' => '#^invoice/\d+/(paid|submitted)$#',
        'DELETE' => '#^invoice/\d+/(paid|submitted)$#',
    ];

    /** A call that changes Misoca is one of WRITES, otherwise it is refused before it is sent. */
    public static function checkWrite(string $method, string $path): void
    {
        $pattern = self::WRITES[strtoupper($method)] ?? null;
        if ($pattern === null || preg_match($pattern, trim($path, '/')) !== 1) {
            throw new MisocaException('forbidden', strtoupper($method) . ' ' . $path);
        }
    }

    /**
     * Create one in Misoca (POST, the scope "write"): the JSON it answers (with the "id" of it).
     * Misoca has no update of contacts, items or documents: what was sent is changed there.
     *
     * @param array<string, mixed> $values
     * @return array<mixed>
     */
    public function post(string $token, string $path, array $values): array
    {
        static::checkWrite('POST', $path);
        [, , $body] = $this->call($token, $path, [], 'application/json', 'POST', strval(json_encode($values, JSON_UNESCAPED_UNICODE)));
        $json = json_decode($body, true);
        if (!is_array($json)) {
            throw new MisocaException('json', $path);
        }

        return $json;
    }

    /**
     * Set or unset a state of an invoice: PUT (on) or DELETE (off) of invoice/{id}/paid or
     * invoice/{id}/submitted. PUT paid takes a body (paid_on; empty: Misoca takes the due date).
     */
    public function state(string $token, string $method, string $path): void
    {
        $body = strtoupper($method) === 'PUT' && substr($path, -5) === '/paid' ? '{}' : null;
        $this->call($token, $path, [], 'application/json', strtoupper($method), $body);
    }

    /**
     * Every item of a list, page by page (per_page 100, the next page while there is one).
     *
     * @param array<string, mixed> $query
     * @return array<int, array<string, mixed>>
     */
    public function all(string $token, string $path, array $query = []): array
    {
        $items = [];
        for ($page = 1; $page <= self::MAX_PAGES; $page++) {
            [, $headers, $body] = $this->call($token, $path, $query + ['page' => $page, 'per_page' => self::PER_PAGE]);
            $json = json_decode($body, true);
            if (!is_array($json)) {
                throw new MisocaException('json', $path);
            }
            $list = static::listOf($json);
            foreach ($list as $item) {
                if (is_array($item)) {
                    $items[] = $item;
                }
            }
            // the next page: as the Link header says; without one, while the pages are full
            $link = strval($headers['link'] ?? '');
            if (count($list) === 0 || ($link !== '' ? !static::hasNext($link) : count($list) < self::PER_PAGE)) {
                break;
            }
        }

        return $items;
    }

    /**
     * The PDF of a document (its bytes).
     */
    public function pdf(string $token, string $path): string
    {
        [, , $body] = $this->call($token, $path, [], 'application/pdf');
        if (strncmp($body, '%PDF', 4) !== 0) {
            throw new MisocaException('pdf', $path);
        }

        return $body;
    }

    /**
     * @param array<string, mixed> $query
     * @return array{0: int, 1: array<string, string>, 2: string}
     */
    protected function call(string $token, string $path, array $query, string $accept = 'application/json', string $method = 'GET', ?string $send = null): array
    {
        $url = $this->base . '/api/v3/' . ltrim($path, '/') . ($query !== [] ? '?' . http_build_query($query, '', '&', PHP_QUERY_RFC3986) : '');
        if (strtoupper($method) !== 'GET') {
            static::checkWrite($method, $path);
        }
        $headers = ['Authorization' => 'Bearer ' . $token, 'Accept' => $accept];
        if ($send !== null) {
            $headers['Content-Type'] = 'application/json';
        }
        for ($try = 0; ; $try++) {
            [$status, $headers2, $body] = ($this->send)($method, $url, $headers, $send);
            $headers2 = is_array($headers2) ? $headers2 : [];
            if ($status === 429 && $try < self::RETRIES) {
                // too many calls: wait as Misoca says (Retry-After), else a little more each time
                $wait = isset($headers2['retry-after']) && ctype_digit(trim($headers2['retry-after'])) ? (int) trim($headers2['retry-after']) : 5 * ($try + 1);
                $wait = min(60, max(1, $wait));
                if ($this->waited + $wait > $this->waitLimit) {
                    // not on this request: the person tries again later
                    throw new MisocaException('busy', strval($wait));
                }
                $this->waited += $wait;
                ($this->sleep)($wait);
                continue;
            }
            if ($status === 401) {
                throw new MisocaException('unauthorized', $path);
            }
            if ($status < 200 || $status >= 300) {
                throw new MisocaException('status', $status . ' ' . $path);
            }

            return [$status, $headers2, $body];
        }
    }

    /**
     * The items of a list: an array of items, or an object with one list in it.
     *
     * @param array<mixed> $json
     * @return array<int, mixed>
     */
    public static function listOf(array $json): array
    {
        if (array_is_list($json)) {
            return $json;
        }
        foreach ($json as $value) {
            if (is_array($value) && array_is_list($value)) {
                return $value;
            }
        }

        return [];
    }

    /** Whether a Link header has a next page. */
    public static function hasNext(string $link): bool
    {
        return preg_match('/<[^>]+>\s*;\s*rel="?next"?/i', $link) === 1;
    }
}
