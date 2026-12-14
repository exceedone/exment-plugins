<?php

namespace App\Plugins\ExmentSns\Providers;

use App\Plugins\ExmentSns\Context;
use App\Plugins\ExmentSns\Lang;

/**
 * An SNS that is planned (Meta, X, Google): listed as "coming soon", nothing else. It sends
 * nothing, takes no webhook and has no network code; an account that says it is one of these is
 * refused everywhere with the reason provider_unavailable.
 *
 * When one of them is made, it gets a class of its own under Providers/<Name>/ (as LINE has) and
 * its entry in Providers::CLASSES; this class stays for the ones still planned.
 */
class ComingSoon implements Provider
{
    /** @var string */
    protected $key;

    /** @var string */
    protected $icon;

    public function __construct(string $key, string $icon = 'fa-comment-o')
    {
        $this->key = $key;
        $this->icon = $icon;
    }

    public function key(): string
    {
        return $this->key;
    }

    public function label(): string
    {
        return Lang::t('provider.' . $this->key);
    }

    public function icon(): string
    {
        return $this->icon;
    }

    public function available(): bool
    {
        return false;
    }

    public function maxMessages(): int
    {
        return 0;
    }

    public function maxRecipients(): int
    {
        return 0;
    }

    /** @return array{outcome: string, status: int, request_id: ?string, error: string, final: bool} */
    protected function refused(): array
    {
        return ['outcome' => 'failed', 'status' => 0, 'request_id' => null, 'error' => 'provider_unavailable', 'final' => true];
    }

    public function push(Context $ctx, int $accountId, string $to, array $messages, string $retryKey): array
    {
        return $this->refused();
    }

    public function multicast(Context $ctx, int $accountId, array $to, array $messages, string $retryKey): array
    {
        return $this->refused();
    }

    public function broadcast(Context $ctx, int $accountId, array $messages, string $retryKey): array
    {
        return $this->refused();
    }

    public function reply(Context $ctx, int $accountId, string $replyToken, array $messages): array
    {
        return $this->refused();
    }

    public function signatureOf(array $headers): ?string
    {
        return null;
    }

    public function verify(string $body, ?string $signature, ?string $secret): bool
    {
        return false;
    }

    public function parse(string $body): ?array
    {
        return null;
    }

    public function handleEvent(Context $ctx, array $account, array $row): void
    {
    }

    public function quota(Context $ctx, int $accountId): ?array
    {
        return null;
    }

    public function test(Context $ctx, int $accountId): array
    {
        return ['ok' => false, 'bot' => null, 'error' => 'provider_unavailable'];
    }

    public function forgetToken(Context $ctx, int $accountId): void
    {
    }

    public function secretFields(): array
    {
        return [];
    }

    public function planSecrets(array $input, array $now): array
    {
        return ['set' => [], 'errors' => ['reason.provider_unavailable']];
    }

    public function secretsView(): ?string
    {
        return null;
    }
}
