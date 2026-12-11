<?php

namespace App\Plugins\ExmentLine;

/**
 * A broadcast (the table line_broadcast): the staff write it as a draft, a sender sends it.
 *
 * - who: "tags" - the friends with one of its tags, without its excluded tags; "all" - every
 *   friend. "All" uses LINE's broadcast (one call) only when no friend of the channel opted out and
 *   no tag is excluded; else it is a multicast to the friends the plugin knows, 500 a call, so an
 *   opt-out is kept.
 * - a test first: the broadcast is sent to the channel's testers (friends marked "tester", the
 *   staff's own LINE) and the content is noted (a hash); it can be sent only while its content
 *   is still the one tested.
 * - room: the month's messages must be enough for all its friends (Quota), else nothing is sent.
 * - a time in the future: scheduled; the batch sends it then. It can be canceled until 5 minutes
 *   before.
 */
class Broadcasts
{
    /** Seconds before the time of a scheduled broadcast after which it cannot be canceled. */
    const CANCEL_BEFORE = 300;

    /** @param array<string, mixed> $b */
    public static function hash(array $b): string
    {
        $ids = function ($v) {
            $v = array_map('intval', (array) $v);
            sort($v);

            return $v;
        };

        return substr(hash('sha256', json_encode([
            intval($b['channel_id'] ?? 0), strval($b['target'] ?? ''), $ids($b['tags'] ?? []), $ids($b['exclude_tags'] ?? []), array_map('intval', (array) ($b['templates'] ?? [])),
        ]) ?: ''), 0, 32);
    }

    /**
     * The friends it goes to (friends, not opted out, by its tags).
     *
     * @param array<string, mixed> $b
     * @return array{friends: array<int, array<string, mixed>>, opted_out: int}
     */
    public static function recipients(Context $ctx, array $b): array
    {
        $out = [];
        $optedOut = 0;
        $after = 0;
        $tags = array_map('intval', (array) ($b['tags'] ?? []));
        $exclude = array_map('intval', (array) ($b['exclude_tags'] ?? []));
        do {
            $page = $ctx->store->friendsAfter(intval($b['channel_id']), $after, 500);
            foreach ($page as $friend) {
                $after = max($after, intval($friend['id']));
                if (($friend['state'] ?? '') !== 'friend') {
                    continue;
                }
                if (!empty($friend['opted_out'])) {
                    $optedOut++;
                    continue;
                }
                if (Steps::hasAny($friend, $exclude)) {
                    continue;
                }
                if (($b['target'] ?? 'tags') !== 'all' && !Steps::hasAny($friend, $tags)) {
                    continue;
                }
                $out[] = $friend;
            }
        } while (count($page) === 500);

        return ['friends' => $out, 'opted_out' => $optedOut];
    }

    /**
     * Whether LINE's broadcast (every friend of the account) may be used.
     *
     * @param array<string, mixed> $b
     */
    public static function usesBroadcastApi(array $b, int $optedOut): bool
    {
        return ($b['target'] ?? '') === 'all' && count((array) ($b['exclude_tags'] ?? [])) === 0 && $optedOut === 0;
    }

    /**
     * The test: to the channel's testers.
     *
     * @param array<string, mixed> $b
     * @return array{ok: bool, error: ?string, count: int}
     */
    public static function test(Context $ctx, array $b, string $by): array
    {
        if (!in_array($b['state'] ?? '', ['draft', 'failed'], true)) {
            return ['ok' => false, 'error' => 'state', 'count' => 0];
        }
        $testers = [];
        $after = 0;
        do {
            $page = $ctx->store->friendsAfter(intval($b['channel_id']), $after, 500);
            foreach ($page as $friend) {
                $after = max($after, intval($friend['id']));
                if (!empty($friend['is_tester']) && ($friend['state'] ?? '') === 'friend') {
                    $testers[] = $friend;
                }
            }
        } while (count($page) === 500 && count($testers) < 10);
        if (count($testers) === 0) {
            return ['ok' => false, 'error' => 'no_tester', 'count' => 0];
        }
        $sent = 0;
        $error = null;
        foreach (array_slice($testers, 0, 10) as $friend) {
            $built = Templates::build($ctx->store, intval($b['channel_id']), (array) ($b['templates'] ?? []), $friend);
            if (count($built['errors']) > 0 || count($built['messages']) === 0) {
                return ['ok' => false, 'error' => implode('; ', $built['errors']) ?: 'no_message', 'count' => 0];
            }
            $result = Sender::push($ctx, $friend, $built['messages'], 'test', intval($b['id']));
            if ($result['ok']) {
                $sent++;
            } else {
                $error = $result['error'];
            }
        }
        if ($sent === 0) {
            return ['ok' => false, 'error' => $error ?? 'failed', 'count' => 0];
        }
        $ctx->store->updateBroadcast(intval($b['id']), ['tested_at' => $ctx->now(), 'tested_by' => mb_substr($by, 0, 100), 'tested_hash' => static::hash($b)]);

        return ['ok' => true, 'error' => null, 'count' => $sent];
    }

    /**
     * Why it cannot be sent now, or null.
     *
     * @param array<string, mixed> $b
     */
    public static function refusal(array $b): ?string
    {
        if (!in_array($b['state'] ?? '', ['draft', 'failed'], true)) {
            return 'state';
        }
        if (count((array) ($b['templates'] ?? [])) === 0) {
            return 'no_message';
        }
        if (($b['target'] ?? 'tags') !== 'all' && count((array) ($b['tags'] ?? [])) === 0) {
            return 'no_tags';
        }
        if (empty($b['tested_at']) || strval($b['tested_hash'] ?? '') !== static::hash($b)) {
            return 'not_tested';
        }

        return null;
    }

    /**
     * Send (or schedule) it, after the checks.
     *
     * @param array<string, mixed> $b
     * @return array{ok: bool, error: ?string, scheduled: bool, recipients: int}
     */
    public static function send(Context $ctx, array $b, int $deadline): array
    {
        $refused = static::refusal($b) ?? $ctx->sendBlocked();
        if ($refused !== null) {
            return ['ok' => false, 'error' => $refused, 'scheduled' => false, 'recipients' => 0];
        }
        $who = static::recipients($ctx, $b);
        $count = count($who['friends']);
        if ($count === 0) {
            return ['ok' => false, 'error' => 'no_recipient', 'scheduled' => false, 'recipients' => 0];
        }
        $room = Quota::room($ctx, intval($b['channel_id']), $count, true);
        if (!$room['ok']) {
            return ['ok' => false, 'error' => strval($room['error']), 'scheduled' => false, 'recipients' => $count];
        }
        if (!empty($b['send_at']) && intval($b['send_at']) > $ctx->now() + 60) {
            $ctx->store->updateBroadcast(intval($b['id']), ['state' => 'scheduled', 'recipients' => $count, 'error' => null]);

            return ['ok' => true, 'error' => null, 'scheduled' => true, 'recipients' => $count];
        }

        return static::start($ctx, $b, $deadline);
    }

    /**
     * The sends of it now (from the screen, or the batch at its time).
     *
     * @param array<string, mixed> $b
     * @return array{ok: bool, error: ?string, scheduled: bool, recipients: int}
     */
    public static function start(Context $ctx, array $b, int $deadline): array
    {
        $id = intval($b['id']);
        $who = static::recipients($ctx, $b);
        $built = Templates::build($ctx->store, intval($b['channel_id']), (array) ($b['templates'] ?? []), null);
        if (count($built['errors']) > 0 || count($built['messages']) === 0) {
            $error = implode('; ', $built['errors']) ?: 'no_message';
            $ctx->store->updateBroadcast($id, ['state' => 'failed', 'error' => $error]);

            return ['ok' => false, 'error' => $error, 'scheduled' => false, 'recipients' => 0];
        }
        // taken before the sends: a second click or the batch at the same moment finds it sending
        $ctx->store->updateBroadcast($id, ['state' => 'sending', 'error' => null]);
        if (static::usesBroadcastApi($b, $who['opted_out'])) {
            $result = Sender::broadcast($ctx, intval($b['channel_id']), $built['messages'], 'broadcast', $id, count($who['friends']));
        } else {
            $result = Sender::multicast($ctx, intval($b['channel_id']), $who['friends'], $built['messages'], 'broadcast', $id, $deadline);
        }
        if (!$result['ok']) {
            $ctx->store->updateBroadcast($id, ['state' => 'failed', 'error' => $result['error'], 'recipients' => $result['recipients']]);

            return ['ok' => false, 'error' => $result['error'], 'scheduled' => false, 'recipients' => $result['recipients']];
        }
        $ctx->store->updateBroadcast($id, ['recipients' => $result['recipients']]);
        static::refresh($ctx, $id);

        return ['ok' => true, 'error' => null, 'scheduled' => false, 'recipients' => $result['recipients']];
    }

    /**
     * Cancel a scheduled broadcast; why not, or null.
     *
     * @param array<string, mixed> $b
     */
    public static function cancel(Context $ctx, array $b): ?string
    {
        if (($b['state'] ?? '') !== 'scheduled') {
            return 'state';
        }
        if (intval($b['send_at'] ?? 0) - $ctx->now() < static::CANCEL_BEFORE) {
            return 'too_late';
        }
        $ctx->store->updateBroadcast(intval($b['id']), ['state' => 'canceled']);

        return null;
    }

    /** The batch: the scheduled ones whose time came, and the numbers of those sending. */
    public static function runDue(Context $ctx, int $deadline): int
    {
        $n = 0;
        foreach ($ctx->store->dueBroadcasts($ctx->now()) as $b) {
            if ($ctx->now() >= $deadline) {
                break;
            }
            if (($b['state'] ?? '') === 'scheduled') {
                if ($ctx->sendBlocked() !== null) {
                    continue;
                }
                // the content changed after the test: not sent
                if (strval($b['tested_hash'] ?? '') !== static::hash($b)) {
                    $ctx->store->updateBroadcast(intval($b['id']), ['state' => 'failed', 'error' => 'not_tested']);
                    continue;
                }
                static::start($ctx, $b, $deadline);
            } else {
                static::refresh($ctx, intval($b['id']));
            }
            $n++;
        }

        return $n;
    }

    /** The numbers of a broadcast from its sends; sent or failed once none waits. */
    public static function refresh(Context $ctx, int $id): void
    {
        $sent = 0;
        $failed = 0;
        $waiting = 0;
        $request = '';
        foreach ($ctx->store->messagesOf('broadcast', $id) as $m) {
            $state = strval($m['state'] ?? '');
            if ($state === 'sent') {
                $sent += intval($m['recipients'] ?? 0);
                $request = $request !== '' ? $request : strval($m['request_id'] ?? '');
            } elseif ($state === 'failed' || $state === 'canceled') {
                $failed += intval($m['recipients'] ?? 0);
            } else {
                $waiting++;
            }
        }
        $fields = ['sent_count' => $sent, 'failed_count' => $failed, 'used' => $sent, 'request_id' => $request];
        if ($waiting === 0) {
            $fields['state'] = $sent > 0 ? 'sent' : 'failed';
        }
        $ctx->store->updateBroadcast($id, $fields);
    }
}
