<?php

namespace App\Plugins\ExmentLine;

/**
 * What the webhook, the steps and the sends work with: the store, the LINE client, the tokens, the
 * clock and whether sending is allowed now. Context::make() builds the one of the site (Runtime);
 * the tests build one with a store in memory, a fake LINE and a fixed clock.
 */
class Context
{
    /** Seconds a stateless token is kept (LINE gives 15 minutes). */
    const TOKEN_SECONDS = 840;

    /** @var Store */
    public $store;

    /** @var LineApi */
    public $api;

    /** @var TokenCache */
    public $cache;

    /** @var callable(): int */
    protected $clock;

    /** @var callable(): ?string the reason sending is not allowed now (null: allowed) */
    protected $sendGate;

    /** @var callable(string, string): void level, message */
    protected $logger;

    /** @var string the reason of the last token not had (no secret in it) */
    public $tokenError = '';

    public function __construct(Store $store, LineApi $api, TokenCache $cache, callable $clock, callable $sendGate, ?callable $logger = null)
    {
        $this->store = $store;
        $this->api = $api;
        $this->cache = $cache;
        $this->clock = $clock;
        $this->sendGate = $sendGate;
        $this->logger = $logger ?? function (string $level, string $message) {
        };
    }

    public function now(): int
    {
        return intval(($this->clock)());
    }

    /** Why nothing may be sent now (the feature "send" is off, a demo site), or null. */
    public function sendBlocked(): ?string
    {
        $reason = ($this->sendGate)();

        return is_string($reason) && $reason !== '' ? $reason : null;
    }

    public function log(string $level, string $message): void
    {
        ($this->logger)($level, $message);
    }

    /**
     * The access token of a channel: the long-lived one when it is chosen, else a stateless one
     * (from the channel ID and secret, kept 14 minutes). Null when there is none; tokenError
     * says why.
     */
    public function token(int $channelId): ?string
    {
        $this->tokenError = '';
        $secrets = $this->store->secrets($channelId);
        if (($secrets['token_mode'] ?? '') === 'long') {
            if (is_string($secrets['token'] ?? null) && $secrets['token'] !== '') {
                return $secrets['token'];
            }
            $this->tokenError = 'no_token';

            return null;
        }
        $id = strval($secrets['line_channel_id'] ?? '');
        $secret = strval($secrets['secret'] ?? '');
        if ($id === '' || $secret === '') {
            $this->tokenError = 'no_secret';

            return null;
        }
        $key = static::cacheKey($channelId);
        $kept = $this->cache->get($key);
        if (is_string($kept) && $kept !== '') {
            return $kept;
        }
        $issued = $this->api->issueStatelessToken($id, $secret);
        if (!$issued['ok'] || !is_string($issued['token'])) {
            $this->tokenError = $issued['error'];

            return null;
        }
        $this->cache->put($key, $issued['token'], max(60, min(static::TOKEN_SECONDS, $issued['expires_in'] - 60)));

        return $issued['token'];
    }

    /** A token LINE refused (401): the next call asks for a new one. */
    public function forgetToken(int $channelId): void
    {
        $this->cache->forget(static::cacheKey($channelId));
    }

    public static function cacheKey(int $channelId): string
    {
        return 'exment_line_token_' . $channelId;
    }
}
