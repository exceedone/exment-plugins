<?php

namespace App\Plugins\ExmentSns;

use App\Plugins\ExmentSns\Providers\Provider;
use App\Plugins\ExmentSns\Providers\Providers;

/**
 * The door an SNS knocks on: /exment-sns/webhook/{provider}/{key}, one per account. What the door
 * decides, before anything is done (WebhookController asks this with the raw request):
 *
 * - the body at most 1 MB (413), the signature of the raw body with the account's secret (401,
 *   the provider's check: LINE's X-Line-Signature), then the provider's JSON (400);
 * - no events: a check of the address (LINE's "Verify" button): 200, and the account notes it
 *   was reached;
 * - each event once: event_id is a unique key of sns_webhook_events, so a redelivery or a second
 *   request with the same event is not taken again;
 * - 200 at once: the events are handled after the answer (Events), and the batch takes those
 *   left behind.
 */
class Webhook
{
    /** The largest body taken (bytes). */
    const MAX_BODY = 1048576;

    /** The reasons a request is refused (not 2xx), as the log line and the account page name them. */
    const REFUSED = ['not_installed', 'too_large', 'feature_off', 'rate_limited', 'key_unknown', 'provider_unavailable', 'no_secret', 'secret_unreadable', 'no_signature', 'signature_mismatch', 'bad_json', 'error'];

    /**
     * The whole door, in order, without Laravel (WebhookController gives what it read and does
     * what this says: the counter of bad requests, the log line, the note on the account):
     *
     * 1. the plugin set up - else 404 not_installed
     * 2. the body at most 1 MB (by Content-Length) - else 413 too_large
     * 3. the account of the key is looked up (also to note on it why a request was refused)
     * 4. the feature "webhook" on - else 404 feature_off
     * 5. not too many bad requests from the address - else 429 rate_limited
     * 6. an account of the key, of the provider of the address - else 404 key_unknown (counted)
     * 7. its provider available - else 404 provider_unavailable
     * 8. its secret kept and readable - else 401 no_secret / secret_unreadable (not counted: the
     *    site's fault, not the sender's)
     * 9. intake(): the signature (401 no_signature / signature_mismatch, counted), JSON (400)
     *
     * @param \Closure(): bool $tooMany whether the address sent too many bad requests
     * @param array<string, string|string[]|null> $headers the headers of the request (names in lower case)
     * @return array{status: int, ids: int[], verify: bool, reason: string, account: ?array<string, mixed>, count: bool}
     */
    public static function receive(?Context $ctx, bool $installed, bool $featureOn, \Closure $tooMany, string $providerKey, string $key, int $length, string $body, array $headers, int $now): array
    {
        $out = function (int $status, string $reason, ?array $account = null, bool $count = false, array $more = []) {
            return $more + ['status' => $status, 'ids' => [], 'verify' => false, 'reason' => $reason, 'account' => $account, 'count' => $count];
        };
        if (!$installed || $ctx === null) {
            return $out(404, 'not_installed');
        }
        if ($length > static::MAX_BODY || strlen($body) > static::MAX_BODY) {
            return $out(413, 'too_large');
        }
        $store = $ctx->store;
        $account = $store->accountByKey($key);
        if (isset($account) && strval($account['provider'] ?? '') !== $providerKey) {
            // the key of an account of another SNS: as unknown (the address names the provider)
            $account = null;
        }
        if (!$featureOn) {
            return $out(404, 'feature_off', $account);
        }
        if ($tooMany()) {
            return $out(429, 'rate_limited', $account);
        }
        if (!isset($account)) {
            return $out(404, 'key_unknown', null, true);
        }
        $provider = $ctx->provider($providerKey);
        if (!$provider->available()) {
            return $out(404, 'provider_unavailable', $account);
        }
        $secrets = $store->secrets(intval($account['id']));
        $secret = $secrets['secret'] ?? null;
        if ($secret === null || $secret === '') {
            return $out(401, !empty($secrets['secret_stored']) ? 'secret_unreadable' : 'no_secret', $account);
        }
        $result = static::intake($store, $account, $body, $provider->signatureOf($headers), $secret, $now, $provider);

        return $out($result['status'], $result['reason'], $account, in_array($result['reason'], ['no_signature', 'signature_mismatch'], true), $result);
    }

    /**
     * The signature, the events kept. The provider is the account's (given, or by its key).
     *
     * @param array<string, mixed> $account
     * @return array{status: int, ids: int[], verify: bool, reason: string}
     */
    public static function intake(Store $store, array $account, string $body, ?string $signature, ?string $secret, int $now, ?Provider $provider = null): array
    {
        $provider = $provider ?? Providers::get(strval($account['provider'] ?? ''));
        if (strlen($body) > static::MAX_BODY) {
            return ['status' => 413, 'ids' => [], 'verify' => false, 'reason' => 'too_large'];
        }
        if ($secret === null || $secret === '') {
            return ['status' => 401, 'ids' => [], 'verify' => false, 'reason' => 'no_secret'];
        }
        if ($signature === null || trim($signature) === '') {
            return ['status' => 401, 'ids' => [], 'verify' => false, 'reason' => 'no_signature'];
        }
        if (!$provider->verify($body, $signature, $secret)) {
            return ['status' => 401, 'ids' => [], 'verify' => false, 'reason' => 'signature_mismatch'];
        }
        $events = $provider->parse($body);
        if ($events === null) {
            return ['status' => 400, 'ids' => [], 'verify' => false, 'reason' => 'bad_json'];
        }
        if (count($events) === 0) {
            return ['status' => 200, 'ids' => [], 'verify' => true, 'reason' => 'verify'];
        }
        if (($account['status'] ?? 'active') !== 'active') {
            // an account stopped: the SNS is answered, nothing is kept (it would only be sent again)
            return ['status' => 200, 'ids' => [], 'verify' => false, 'reason' => 'stopped'];
        }
        $ids = [];
        foreach ($events as $event) {
            $id = $store->addWebhookEvent([
                'event_id' => $event['event_id'],
                'provider' => $provider->key(),
                'account_id' => intval($account['id']),
                'type' => $event['type'],
                'event_ts' => $event['event_ts'],
                'redelivery' => $event['redelivery'],
                'body' => $event['body'],
                'state' => 'pending',
                'attempts' => 0,
                'created_at' => $now,
            ]);
            if ($id !== null) {
                $ids[] = $id;
            }
        }

        return ['status' => 200, 'ids' => $ids, 'verify' => false, 'reason' => 'ok'];
    }
}
