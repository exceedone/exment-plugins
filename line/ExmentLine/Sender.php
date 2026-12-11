<?php

namespace App\Plugins\ExmentLine;

/**
 * Every message the plugin sends goes through here, and is a row of lin_messages first (the log,
 * and what a retry sends again):
 *
 * 1. before: sending allowed (the feature "send" on, not a demo site), the friend still a friend
 *    and not opted out, room in the month's messages (Quota) - else nothing is sent, and why is
 *    said;
 * 2. the row is written with a retry key (X-Line-Retry-Key), then sent;
 * 3. LINE's answer: sent (or 409: sent before) / retry later with the same key (429, 5xx, no
 *    answer: after 10 s, 30 s, 2 min, 10 min, then failed) / failed (400, 403 ...).
 *
 * Replies are free and have no retry key (a reply token works once, within about a minute).
 */
class Sender
{
    /** Seconds before each retry. */
    const RETRY_DELAYS = [10, 30, 120, 600];

    /** Sources a friend's opt-out does not stop: a test the staff send to themselves. */
    const IGNORE_OPTOUT = ['test'];

    /**
     * A queued send is tried at once by the one who queued it; the batch takes it only after this
     * many seconds (when that try never ended), so that the two never send it at the same time.
     */
    const PICKUP_AFTER = 120;

    /**
     * One friend (a step, a message from the screen, a test).
     *
     * @param array<string, mixed> $friend
     * @param array<int, array<string, mixed>> $messages
     * @return array{ok: bool, state: string, error: ?string, message_id: ?int}
     */
    public static function push(Context $ctx, array $friend, array $messages, string $source, ?int $sourceId = null, ?string $retryKey = null): array
    {
        $channelId = intval($friend['channel_id'] ?? 0);
        $refused = static::refusal($ctx, $friend, $source) ?? (count($messages) === 0 ? 'no_message' : null);
        if ($refused !== null) {
            return ['ok' => false, 'state' => 'refused', 'error' => $refused, 'message_id' => null];
        }
        $room = Quota::room($ctx, $channelId, 1);
        if (!$room['ok']) {
            return ['ok' => false, 'state' => 'refused', 'error' => strval($room['error']), 'message_id' => null];
        }
        $id = $ctx->store->addMessage([
            'channel_id' => $channelId,
            'friend_id' => intval($friend['id']),
            'direction' => 'out',
            'kind' => 'push',
            'source' => $source,
            'source_id' => $sourceId,
            'summary' => Templates::summary($messages),
            'payload' => ['to' => strval($friend['user_id']), 'messages' => array_slice($messages, 0, LineApi::MAX_MESSAGES)],
            'recipients' => 1,
            'state' => 'queued',
            'attempts' => 0,
            'next_at' => $ctx->now() + static::PICKUP_AFTER,
            'retry_key' => $retryKey ?? LineApi::retryKey(),
            'created_at' => $ctx->now(),
        ]);
        $row = static::attempt($ctx, $ctx->store->message($id) ?? []);

        return ['ok' => in_array($row['state'] ?? '', ['sent', 'queued', 'retry'], true), 'state' => strval($row['state'] ?? ''), 'error' => $row['error'] ?? null, 'message_id' => $id];
    }

    /**
     * Many friends, 500 a call. The month's room is asked for all of them first: not enough, and
     * nothing is sent. The calls not made before $deadline wait for the batch.
     *
     * @param array<int, array<string, mixed>> $friends
     * @param array<int, array<string, mixed>> $messages
     * @return array{ok: bool, error: ?string, recipients: int, message_ids: int[]}
     */
    public static function multicast(Context $ctx, int $channelId, array $friends, array $messages, string $source, ?int $sourceId, int $deadline): array
    {
        if (($blocked = $ctx->sendBlocked()) !== null) {
            return ['ok' => false, 'error' => $blocked, 'recipients' => 0, 'message_ids' => []];
        }
        $to = [];
        foreach ($friends as $friend) {
            if (static::refusal($ctx, $friend, $source) === null) {
                $to[strval($friend['user_id'])] = true;
            }
        }
        $to = array_keys($to);
        if (count($to) === 0 || count($messages) === 0) {
            return ['ok' => false, 'error' => count($to) === 0 ? 'no_recipient' : 'no_message', 'recipients' => 0, 'message_ids' => []];
        }
        $room = Quota::room($ctx, $channelId, count($to));
        if (!$room['ok']) {
            return ['ok' => false, 'error' => strval($room['error']), 'recipients' => count($to), 'message_ids' => []];
        }
        $ids = [];
        foreach (array_chunk($to, LineApi::MULTICAST_MAX) as $chunk) {
            $ids[] = $ctx->store->addMessage([
                'channel_id' => $channelId,
                'friend_id' => null,
                'direction' => 'out',
                'kind' => 'multicast',
                'source' => $source,
                'source_id' => $sourceId,
                'summary' => Templates::summary($messages),
                'payload' => ['to' => $chunk, 'messages' => array_slice($messages, 0, LineApi::MAX_MESSAGES)],
                'recipients' => count($chunk),
                'state' => 'queued',
                'attempts' => 0,
                'next_at' => $ctx->now() + static::PICKUP_AFTER,
                'retry_key' => LineApi::retryKey(),
                'created_at' => $ctx->now(),
            ]);
        }
        foreach ($ids as $id) {
            if ($ctx->now() >= $deadline) {
                break;
            }
            static::attempt($ctx, $ctx->store->message($id) ?? []);
        }

        return ['ok' => true, 'error' => null, 'recipients' => count($to), 'message_ids' => $ids];
    }

    /**
     * Every friend of the account (LINE's broadcast). $estimate is the number counted against the
     * month's room (the friends the plugin knows).
     *
     * @param array<int, array<string, mixed>> $messages
     * @return array{ok: bool, error: ?string, recipients: int, message_ids: int[]}
     */
    public static function broadcast(Context $ctx, int $channelId, array $messages, string $source, ?int $sourceId, int $estimate): array
    {
        if (($blocked = $ctx->sendBlocked()) !== null) {
            return ['ok' => false, 'error' => $blocked, 'recipients' => 0, 'message_ids' => []];
        }
        if (count($messages) === 0) {
            return ['ok' => false, 'error' => 'no_message', 'recipients' => 0, 'message_ids' => []];
        }
        $room = Quota::room($ctx, $channelId, max(1, $estimate));
        if (!$room['ok']) {
            return ['ok' => false, 'error' => strval($room['error']), 'recipients' => $estimate, 'message_ids' => []];
        }
        $id = $ctx->store->addMessage([
            'channel_id' => $channelId,
            'friend_id' => null,
            'direction' => 'out',
            'kind' => 'broadcast',
            'source' => $source,
            'source_id' => $sourceId,
            'summary' => Templates::summary($messages),
            'payload' => ['messages' => array_slice($messages, 0, LineApi::MAX_MESSAGES)],
            'recipients' => $estimate,
            'state' => 'queued',
            'attempts' => 0,
            'next_at' => $ctx->now() + static::PICKUP_AFTER,
            'retry_key' => LineApi::retryKey(),
            'created_at' => $ctx->now(),
        ]);
        static::attempt($ctx, $ctx->store->message($id) ?? []);

        return ['ok' => true, 'error' => null, 'recipients' => $estimate, 'message_ids' => [$id]];
    }

    /**
     * A reply (free). Not tried again: the reply token works once.
     *
     * @param array<int, array<string, mixed>> $messages
     * @return array{ok: bool, error: ?string}
     */
    public static function reply(Context $ctx, int $channelId, ?int $friendId, string $replyToken, array $messages, string $source): array
    {
        if (($blocked = $ctx->sendBlocked()) !== null) {
            return ['ok' => false, 'error' => $blocked];
        }
        if (count($messages) === 0 || $replyToken === '') {
            return ['ok' => false, 'error' => 'no_message'];
        }
        $token = $ctx->token($channelId);
        $row = [
            'channel_id' => $channelId,
            'friend_id' => $friendId,
            'direction' => 'out',
            'kind' => 'reply',
            'source' => $source,
            'summary' => Templates::summary($messages),
            'recipients' => 1,
            'attempts' => 1,
            'created_at' => $ctx->now(),
        ];
        if ($token === null) {
            $ctx->store->addMessage($row + ['state' => 'failed', 'error' => 'token: ' . $ctx->tokenError]);

            return ['ok' => false, 'error' => 'token'];
        }
        $res = $ctx->api->reply($token, $replyToken, $messages);
        $ok = $res['outcome'] === 'sent';
        $ctx->store->addMessage($row + [
            'state' => $ok ? 'sent' : 'failed',
            'http_status' => $res['status'],
            'error' => $ok ? null : $res['error'],
            'request_id' => $res['request_id'],
            'sent_at' => $ok ? $ctx->now() : null,
        ]);
        if ($res['status'] === 401) {
            $ctx->forgetToken($channelId);
        }

        return ['ok' => $ok, 'error' => $ok ? null : $res['error']];
    }

    /**
     * Sends a row of lin_messages (queued, or waiting for a retry) and writes what came of it.
     *
     * @param array<string, mixed> $message
     * @return array<string, mixed> the row after
     */
    public static function attempt(Context $ctx, array $message): array
    {
        $id = intval($message['id'] ?? 0);
        if ($id === 0 || !in_array($message['state'] ?? '', ['queued', 'retry', 'sending'], true)) {
            return $message;
        }
        $channelId = intval($message['channel_id']);
        $now = $ctx->now();
        if (($blocked = $ctx->sendBlocked()) !== null) {
            // kept for later: a feature turned off pauses, it does not lose the messages
            $ctx->store->updateMessage($id, ['state' => $message['state'] === 'sending' ? 'queued' : $message['state'], 'next_at' => $now + 60, 'error' => $blocked]);

            return $ctx->store->message($id) ?? $message;
        }
        $payload = is_array($message['payload'] ?? null) ? $message['payload'] : [];
        $messages = (array) ($payload['messages'] ?? []);
        // the friend, just before: blocked or opted out since it was queued
        if (!empty($message['friend_id'])) {
            $friend = $ctx->store->friend(intval($message['friend_id']));
            $refused = isset($friend) ? static::refusal($ctx, $friend, strval($message['source'] ?? '')) : 'no_friend';
            if ($refused !== null) {
                $ctx->store->updateMessage($id, ['state' => 'canceled', 'error' => $refused, 'next_at' => null]);
                $row = $ctx->store->message($id) ?? $message;
                static::finished($ctx, $row);

                return $row;
            }
        }
        $attempts = intval($message['attempts'] ?? 0) + 1;
        $token = $ctx->token($channelId);
        if ($token === null) {
            $final = $ctx->tokenError === 'no_secret' || $ctx->tokenError === 'no_token' || $attempts > count(static::RETRY_DELAYS);
            $ctx->store->updateMessage($id, [
                'state' => $final ? 'failed' : 'retry',
                'attempts' => $attempts,
                'next_at' => $final ? null : $now + static::RETRY_DELAYS[$attempts - 1],
                'error' => 'token: ' . $ctx->tokenError,
            ]);
            $row = $ctx->store->message($id) ?? $message;
            if ($final) {
                static::finished($ctx, $row);
            }

            return $row;
        }
        $key = strval($message['retry_key'] ?? '');
        $kind = strval($message['kind'] ?? 'push');
        if ($kind === 'multicast') {
            $res = $ctx->api->multicast($token, array_map('strval', (array) ($payload['to'] ?? [])), $messages, $key);
        } elseif ($kind === 'broadcast') {
            $res = $ctx->api->broadcast($token, $messages, $key);
        } else {
            $res = $ctx->api->push($token, strval($payload['to'] ?? ''), $messages, $key);
        }
        $outcome = $res['outcome'];
        if ($res['status'] === 401) {
            // the token may have ended: a new one on the next try
            $ctx->forgetToken($channelId);
            if ($attempts < 2) {
                $outcome = 'retry';
            }
        }
        if ($outcome === 'retry' && $attempts > count(static::RETRY_DELAYS)) {
            $outcome = 'failed';
        }
        $fields = ['attempts' => $attempts, 'http_status' => $res['status'], 'request_id' => $res['request_id'] ?? ($message['request_id'] ?? null)];
        if ($outcome === 'sent' || $outcome === 'accepted') {
            $fields += ['state' => 'sent', 'sent_at' => $now, 'next_at' => null, 'error' => null, 'accepted_before' => $outcome === 'accepted'];
            Quota::count($ctx, $channelId, intval($message['recipients'] ?? 1));
            $channel = $ctx->store->channel($channelId) ?? [];
            $ctx->store->bump($channelId, Schedule::localDate($now, strval($channel['timezone'] ?? '')), 'sent', intval($message['recipients'] ?? 1));
        } elseif ($outcome === 'retry') {
            $fields += ['state' => 'retry', 'next_at' => $now + static::RETRY_DELAYS[$attempts - 1], 'error' => $res['error']];
        } else {
            $fields += ['state' => 'failed', 'next_at' => null, 'error' => $res['error']];
            $channel = $ctx->store->channel($channelId) ?? [];
            $ctx->store->bump($channelId, Schedule::localDate($now, strval($channel['timezone'] ?? '')), 'failed', intval($message['recipients'] ?? 1));
        }
        $ctx->store->updateMessage($id, $fields);
        $row = $ctx->store->message($id) ?? ($fields + $message);
        if ($fields['state'] !== 'retry') {
            static::finished($ctx, $row);
        }

        return $row;
    }

    /** The sends waiting for a retry (the batch, every minute), until $deadline. */
    public static function runRetries(Context $ctx, int $deadline): int
    {
        $done = 0;
        while ($ctx->now() < $deadline) {
            $rows = $ctx->store->claimMessages($ctx->now(), 20);
            if (count($rows) === 0) {
                break;
            }
            foreach ($rows as $row) {
                static::attempt($ctx, $row);
                $done++;
                if ($ctx->now() >= $deadline) {
                    break 2;
                }
            }
        }

        return $done;
    }

    /**
     * Why this friend gets nothing now, or null.
     *
     * @param array<string, mixed> $friend
     */
    public static function refusal(Context $ctx, array $friend, string $source): ?string
    {
        if (($blocked = $ctx->sendBlocked()) !== null) {
            return $blocked;
        }
        if (($friend['state'] ?? '') !== 'friend') {
            return 'blocked';
        }
        if (!empty($friend['opted_out']) && !in_array($source, static::IGNORE_OPTOUT, true)) {
            return 'opted_out';
        }
        if (strval($friend['user_id'] ?? '') === '') {
            return 'no_user';
        }

        return null;
    }

    /**
     * A send is over (sent, failed or canceled): the step it was goes on.
     *
     * @param array<string, mixed> $message
     */
    protected static function finished(Context $ctx, array $message): void
    {
        if (($message['source'] ?? '') === 'step' && !empty($message['source_id'])) {
            Steps::afterMessage($ctx, intval($message['source_id']), $message);
        }
    }
}
