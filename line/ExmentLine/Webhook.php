<?php

namespace App\Plugins\ExmentLine;

/**
 * The door LINE knocks on: /exment-line/webhook/{key}. What the door decides, before anything is
 * done (WebhookController asks this with the raw request):
 *
 * - the body at most 1 MB (413), the signature of the raw body with the channel secret (401), then
 *   JSON (400);
 * - no events: LINE's "Verify" button: 200, and the channel notes it was reached;
 * - each event once: webhookEventId is a unique key of lin_webhook_events, so a redelivery or a
 *   second request with the same event is not taken again;
 * - 200 at once: the events are handled after the answer (Events), and the batch takes those
 *   left behind.
 */
class Webhook
{
    /** The largest body taken (bytes). */
    const MAX_BODY = 1048576;

    /** The reasons a request is refused (not 2xx), as the log line and the channel page name them. */
    const REFUSED = ['not_installed', 'too_large', 'feature_off', 'rate_limited', 'key_unknown', 'no_secret', 'secret_unreadable', 'no_signature', 'signature_mismatch', 'bad_json', 'error'];

    /**
     * The whole door, in order, without Laravel (WebhookController gives what it read and does
     * what this says: the counter of bad requests, the log line, the note on the channel):
     *
     * 1. the plugin set up - else 404 not_installed
     * 2. the body at most 1 MB (by Content-Length) - else 413 too_large
     * 3. the channel of the key is looked up (also to note on it why a request was refused)
     * 4. the feature "webhook" on - else 404 feature_off
     * 5. not too many bad requests from the address - else 429 rate_limited
     * 6. a channel of the key - else 404 key_unknown (counted)
     * 7. its secret kept and readable - else 401 no_secret / secret_unreadable (not counted: the
     *    site's fault, not the sender's)
     * 8. intake(): the signature (401 no_signature / signature_mismatch, counted), JSON (400)
     *
     * @param \Closure(): bool $tooMany whether the address sent too many bad requests
     * @return array{status: int, ids: int[], verify: bool, reason: string, channel: ?array<string, mixed>, count: bool}
     */
    public static function receive(?Store $store, bool $installed, bool $featureOn, \Closure $tooMany, string $key, int $length, string $body, ?string $signature, int $now): array
    {
        $out = function (int $status, string $reason, ?array $channel = null, bool $count = false, array $more = []) {
            return $more + ['status' => $status, 'ids' => [], 'verify' => false, 'reason' => $reason, 'channel' => $channel, 'count' => $count];
        };
        if (!$installed || $store === null) {
            return $out(404, 'not_installed');
        }
        if ($length > static::MAX_BODY || strlen($body) > static::MAX_BODY) {
            return $out(413, 'too_large');
        }
        $channel = $store->channelByKey($key);
        if (!$featureOn) {
            return $out(404, 'feature_off', $channel);
        }
        if ($tooMany()) {
            return $out(429, 'rate_limited', $channel);
        }
        if (!isset($channel)) {
            return $out(404, 'key_unknown', null, true);
        }
        $secrets = $store->secrets(intval($channel['id']));
        $secret = $secrets['secret'] ?? null;
        if ($secret === null || $secret === '') {
            return $out(401, !empty($secrets['secret_stored']) ? 'secret_unreadable' : 'no_secret', $channel);
        }
        $result = static::intake($store, $channel, $body, $signature, $secret, $now);

        return $out($result['status'], $result['reason'], $channel, in_array($result['reason'], ['no_signature', 'signature_mismatch'], true), $result);
    }

    /**
     * @param array<string, mixed> $channel
     * @return array{status: int, ids: int[], verify: bool, reason: string}
     */
    public static function intake(Store $store, array $channel, string $body, ?string $signature, ?string $secret, int $now): array
    {
        if (strlen($body) > static::MAX_BODY) {
            return ['status' => 413, 'ids' => [], 'verify' => false, 'reason' => 'too_large'];
        }
        if ($secret === null || $secret === '') {
            return ['status' => 401, 'ids' => [], 'verify' => false, 'reason' => 'no_secret'];
        }
        if ($signature === null || trim($signature) === '') {
            return ['status' => 401, 'ids' => [], 'verify' => false, 'reason' => 'no_signature'];
        }
        if (!Signature::valid($body, $signature, $secret)) {
            return ['status' => 401, 'ids' => [], 'verify' => false, 'reason' => 'signature_mismatch'];
        }
        $data = json_decode($body, true);
        if (!is_array($data) || !is_array($data['events'] ?? null)) {
            return ['status' => 400, 'ids' => [], 'verify' => false, 'reason' => 'bad_json'];
        }
        if (count($data['events']) === 0) {
            return ['status' => 200, 'ids' => [], 'verify' => true, 'reason' => 'verify'];
        }
        if (($channel['status'] ?? 'active') !== 'active') {
            // a channel stopped: LINE is answered, nothing is kept (it would only be sent again)
            return ['status' => 200, 'ids' => [], 'verify' => false, 'reason' => 'stopped'];
        }
        $ids = [];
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
            $id = $store->addWebhookEvent([
                'event_id' => mb_substr($eventId, 0, 64),
                'channel_id' => intval($channel['id']),
                'type' => mb_substr(strval($event['type'] ?? ''), 0, 32),
                'event_ts' => intval($event['timestamp'] ?? 0),
                'redelivery' => !empty($event['deliveryContext']['isRedelivery']),
                'body' => $event,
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
