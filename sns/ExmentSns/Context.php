<?php

namespace App\Plugins\ExmentSns;

use App\Plugins\ExmentSns\Providers\ComingSoon;
use App\Plugins\ExmentSns\Providers\Provider;

/**
 * What the webhook, the steps and the sends work with: the store, the providers (the SNS), the
 * cache of their tokens, the clock and whether sending is allowed now. Sns::context() builds the
 * one of the site; the tests build one with a store in memory, a fake LINE and a fixed clock.
 */
class Context
{
    /** @var Store */
    public $store;

    /** @var array<string, Provider> key => provider */
    protected $providers;

    /** @var TokenCache */
    public $cache;

    /** @var callable(): int */
    protected $clock;

    /** @var callable(): ?string the reason sending is not allowed now (null: allowed) */
    protected $sendGate;

    /** @var callable(string, string): void level, message */
    protected $logger;

    /**
     * @param array<string, Provider> $providers key => provider (Providers::make())
     */
    public function __construct(Store $store, array $providers, TokenCache $cache, callable $clock, callable $sendGate, ?callable $logger = null)
    {
        $this->store = $store;
        $this->providers = $providers;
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

    /** The provider of a key; an unknown one never sends (coming soon). */
    public function provider(string $key): Provider
    {
        return $this->providers[$key] ?? new ComingSoon($key);
    }

    /** The provider of an account (an account not found: one that never sends). */
    public function providerOf(int $accountId): Provider
    {
        $account = $this->store->account($accountId);

        return $this->provider(isset($account) ? strval($account['provider'] ?? '') : '');
    }
}
