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
        if (!Signature::valid($body, $signature, $secret)) {
            return ['status' => 401, 'ids' => [], 'verify' => false, 'reason' => 'signature'];
        }
        $data = json_decode($body, true);
        if (!is_array($data) || !is_array($data['events'] ?? null)) {
            return ['status' => 400, 'ids' => [], 'verify' => false, 'reason' => 'json'];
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
