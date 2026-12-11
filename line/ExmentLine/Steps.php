<?php

namespace App\Plugins\ExmentLine;

/**
 * Step messages: a friend enters a scenario (on follow, when a tag is added, by a button, by
 * hand) and gets its steps one after another, each after its wait.
 *
 * 1. enter: a row of lin_enrollments (friend, scenario, round). A scenario that does not let a
 *    friend in twice keeps round 1, so the unique key stops a second entry.
 * 2. plan: the next step's time, a row of lin_deliveries; (friend, step, round) is unique, so
 *    planning the same step again does nothing (idempotent).
 * 3. send (the batch, every minute): the due rows are taken by one batch only (claimed), and just
 *    before the send everything is looked at again: still a friend, not opted out, no stop tag,
 *    the step's tags, not in the quiet hours (then it moves to their end).
 * 4. after: the step's tags are added / taken away, and the next step is planned from now; after
 *    the last one the friend is done. A block or an opt-out stops the scenarios.
 *
 * The send itself is Sender::push with the delivery's retry key: a send whose answer was lost is
 * not sent twice (LINE answers 409).
 */
class Steps
{
    /** How deep tags may start scenarios that add tags that start scenarios... */
    const MAX_DEPTH = 3;

    /** @var int */
    protected static $depth = 0;

    /**
     * The scenarios that start on a follow.
     *
     * @param array<string, mixed> $friend
     * @return int how many were entered
     */
    public static function onFollow(Context $ctx, array $friend): int
    {
        $n = 0;
        foreach ($ctx->store->scenarios(intval($friend['channel_id'])) as $scenario) {
            if (($scenario['trigger'] ?? '') === 'follow' && static::enroll($ctx, $friend, $scenario) !== null) {
                $n++;
            }
        }

        return $n;
    }

    /**
     * The scenarios that start when this tag is added.
     *
     * @param array<string, mixed> $friend
     */
    public static function onTagAdded(Context $ctx, array $friend, int $tagId): int
    {
        if (static::$depth >= static::MAX_DEPTH) {
            return 0;
        }
        static::$depth++;
        try {
            $n = 0;
            foreach ($ctx->store->scenarios(intval($friend['channel_id'])) as $scenario) {
                if (($scenario['trigger'] ?? '') === 'tag' && intval($scenario['start_tag'] ?? 0) === $tagId) {
                    $friend = $ctx->store->friend(intval($friend['id'])) ?? $friend;
                    if (static::enroll($ctx, $friend, $scenario) !== null) {
                        $n++;
                    }
                }
            }

            return $n;
        } finally {
            static::$depth--;
        }
    }

    /**
     * The friend enters the scenario; the id of the entry, or null (not active, not a friend,
     * opted out, already in it, or in it before and not allowed twice).
     *
     * @param array<string, mixed> $friend
     * @param array<string, mixed> $scenario
     */
    public static function enroll(Context $ctx, array $friend, array $scenario): ?int
    {
        if (($scenario['status'] ?? '') !== 'active' || intval($scenario['channel_id'] ?? 0) !== intval($friend['channel_id'] ?? -1)) {
            return null;
        }
        if (($friend['state'] ?? '') !== 'friend' || !empty($friend['opted_out']) || static::hasAny($friend, (array) ($scenario['stop_tags'] ?? []))) {
            return null;
        }
        $before = $ctx->store->enrollments(intval($friend['id']), intval($scenario['id']));
        $round = 0;
        foreach ($before as $e) {
            if (($e['state'] ?? '') === 'active') {
                return null;
            }
            $round = max($round, intval($e['round'] ?? 0));
        }
        if ($round > 0 && empty($scenario['allow_reentry'])) {
            return null;
        }
        $id = $ctx->store->addEnrollment([
            'friend_id' => intval($friend['id']),
            'scenario_id' => intval($scenario['id']),
            'channel_id' => intval($friend['channel_id']),
            'round' => $round + 1,
            'state' => 'active',
            'step_order' => 0,
            'started_at' => $ctx->now(),
        ]);
        if ($id === null) {
            return null;
        }
        static::planNext($ctx, $id, $ctx->now());

        return $id;
    }

    /**
     * The next step of an entry after its last planned one, from $base; the entry is done when
     * there is none. The id of the delivery, or null.
     */
    public static function planNext(Context $ctx, int $enrollmentId, int $base): ?int
    {
        $enrollment = static::enrollment($ctx, $enrollmentId);
        if (!isset($enrollment) || ($enrollment['state'] ?? '') !== 'active') {
            return null;
        }
        $friend = $ctx->store->friend(intval($enrollment['friend_id']));
        $channel = isset($friend) ? $ctx->store->channel(intval($friend['channel_id'])) : null;
        if (!isset($friend) || !isset($channel)) {
            $ctx->store->updateEnrollment($enrollmentId, ['state' => 'stopped', 'updated_at' => $ctx->now()]);

            return null;
        }
        $next = null;
        foreach ($ctx->store->steps(intval($enrollment['scenario_id'])) as $step) {
            if (intval($step['order']) > intval($enrollment['step_order'])) {
                $next = $step;
                break;
            }
        }
        if ($next === null) {
            $ctx->store->updateEnrollment($enrollmentId, ['state' => 'done', 'updated_at' => $ctx->now()]);

            return null;
        }
        $id = $ctx->store->addDelivery([
            'friend_id' => intval($friend['id']),
            'enrollment_id' => $enrollmentId,
            'step_id' => intval($next['id']),
            'round' => intval($enrollment['round']),
            'channel_id' => intval($friend['channel_id']),
            'send_at' => Schedule::sendAt($base, $next, $channel),
            'state' => 'scheduled',
            'attempts' => 0,
            'retry_key' => LineApi::retryKey(),
        ]);
        $ctx->store->updateEnrollment($enrollmentId, ['step_order' => intval($next['order']), 'updated_at' => $ctx->now()]);

        return $id;
    }

    /** The due steps (the batch), until $deadline; how many were looked at. */
    public static function runDue(Context $ctx, int $deadline): int
    {
        $done = 0;
        while ($ctx->now() < $deadline && $ctx->sendBlocked() === null) {
            $rows = $ctx->store->claimDeliveries($ctx->now(), 20);
            if (count($rows) === 0) {
                break;
            }
            foreach ($rows as $delivery) {
                static::sendOne($ctx, $delivery);
                $done++;
                if ($ctx->now() >= $deadline) {
                    break 2;
                }
            }
        }

        return $done;
    }

    /** @param array<string, mixed> $delivery a claimed row */
    public static function sendOne(Context $ctx, array $delivery): void
    {
        $id = intval($delivery['id']);
        $now = $ctx->now();
        $enrollment = static::enrollment($ctx, intval($delivery['enrollment_id']));
        if (!isset($enrollment) || ($enrollment['state'] ?? '') !== 'active') {
            $ctx->store->updateDelivery($id, ['state' => 'canceled', 'error' => 'enrollment']);

            return;
        }
        $scenario = $ctx->store->scenario(intval($enrollment['scenario_id']));
        $friend = $ctx->store->friend(intval($delivery['friend_id']));
        $channel = isset($friend) ? $ctx->store->channel(intval($friend['channel_id'])) : null;
        if (!isset($scenario) || ($scenario['status'] ?? '') !== 'active' || !isset($friend) || !isset($channel)) {
            $ctx->store->updateDelivery($id, ['state' => 'canceled', 'error' => 'scenario']);
            $ctx->store->updateEnrollment(intval($enrollment['id']), ['state' => 'stopped', 'updated_at' => $now]);

            return;
        }
        if (($channel['status'] ?? '') !== 'active') {
            // a channel stopped: wait (the steps go on when it is used again)
            $ctx->store->updateDelivery($id, ['state' => 'scheduled', 'send_at' => $now + 3600, 'error' => 'channel_stopped']);

            return;
        }
        if (($friend['state'] ?? '') !== 'friend' || !empty($friend['opted_out']) || static::hasAny($friend, (array) ($scenario['stop_tags'] ?? []))) {
            $ctx->store->updateDelivery($id, ['state' => 'canceled', 'error' => ($friend['state'] ?? '') !== 'friend' ? 'blocked' : (!empty($friend['opted_out']) ? 'opted_out' : 'stop_tag')]);
            $ctx->store->updateEnrollment(intval($enrollment['id']), ['state' => 'stopped', 'updated_at' => $now]);

            return;
        }
        $step = null;
        foreach ($ctx->store->steps(intval($scenario['id'])) as $s) {
            if (intval($s['id']) === intval($delivery['step_id'])) {
                $step = $s;
            }
        }
        if ($step === null) {
            // the step was taken out of the scenario
            $ctx->store->updateDelivery($id, ['state' => 'canceled', 'error' => 'step']);
            static::planNext($ctx, intval($enrollment['id']), $now);

            return;
        }
        if (Schedule::isQuiet($now, $channel)) {
            $ctx->store->updateDelivery($id, ['state' => 'scheduled', 'send_at' => Schedule::outOfQuiet($now, $channel), 'error' => null]);

            return;
        }
        $has = array_map('intval', (array) ($friend['tags'] ?? []));
        $require = array_map('intval', (array) ($step['require_tags'] ?? []));
        if (count(array_diff($require, $has)) > 0 || static::hasAny($friend, (array) ($step['exclude_tags'] ?? []))) {
            $ctx->store->updateDelivery($id, ['state' => 'skipped', 'error' => null]);
            static::planNext($ctx, intval($enrollment['id']), $now);

            return;
        }
        $built = Templates::build($ctx->store, intval($friend['channel_id']), (array) ($step['templates'] ?? []), $friend);
        if (count($built['messages']) === 0) {
            $ctx->store->updateDelivery($id, ['state' => 'failed', 'error' => mb_substr(implode('; ', $built['errors']) ?: 'no_message', 0, 300)]);
            static::planNext($ctx, intval($enrollment['id']), $now);

            return;
        }
        $result = Sender::push($ctx, $friend, $built['messages'], 'step', $id, strval($delivery['retry_key'] ?? '') ?: null);
        if ($result['message_id'] === null) {
            $error = strval($result['error']);
            if ($error === 'blocked' || $error === 'opted_out') {
                $ctx->store->updateDelivery($id, ['state' => 'canceled', 'error' => $error]);
                $ctx->store->updateEnrollment(intval($enrollment['id']), ['state' => 'stopped', 'updated_at' => $now]);
            } else {
                // no room in the month's messages, sending off: try again later
                $ctx->store->updateDelivery($id, ['state' => 'scheduled', 'send_at' => $now + (str_starts_with($error, 'quota') ? 3600 : 300), 'error' => $error]);
            }

            return;
        }
        $delivery = $ctx->store->delivery($id) ?? $delivery;
        if (in_array($delivery['state'] ?? '', ['sending', 'scheduled'], true)) {
            // waiting for a retry of the send (Sender): the delivery follows the message
            $ctx->store->updateDelivery($id, ['state' => 'waiting', 'message_id' => $result['message_id'], 'attempts' => intval($delivery['attempts'] ?? 0) + 1]);
        }
    }

    /**
     * A send of a step is over (Sender): the delivery says so, the step's tags, then the next step.
     * A second call for the same delivery does nothing.
     *
     * @param array<string, mixed> $message
     */
    public static function afterMessage(Context $ctx, int $deliveryId, array $message): void
    {
        $delivery = $ctx->store->delivery($deliveryId);
        if (!isset($delivery) || in_array($delivery['state'] ?? '', ['sent', 'failed', 'canceled', 'skipped'], true)) {
            return;
        }
        $state = strval($message['state'] ?? 'failed');
        $state = in_array($state, ['sent', 'failed', 'canceled'], true) ? $state : 'failed';
        $ctx->store->updateDelivery($deliveryId, ['state' => $state, 'message_id' => intval($message['id'] ?? 0) ?: null, 'sent_at' => $state === 'sent' ? $ctx->now() : null, 'error' => $message['error'] ?? null]);
        $enrollment = static::enrollment($ctx, intval($delivery['enrollment_id']));
        if (!isset($enrollment)) {
            return;
        }
        if ($state === 'canceled') {
            $ctx->store->updateEnrollment(intval($enrollment['id']), ['state' => 'stopped', 'updated_at' => $ctx->now()]);

            return;
        }
        if ($state === 'sent') {
            $friend = $ctx->store->friend(intval($delivery['friend_id']));
            $step = null;
            foreach ($ctx->store->steps(intval($enrollment['scenario_id'])) as $s) {
                if (intval($s['id']) === intval($delivery['step_id'])) {
                    $step = $s;
                }
            }
            if (isset($friend) && isset($step)) {
                $friend = static::removeTags($ctx, $friend, (array) ($step['remove_tags'] ?? []));
                static::addTags($ctx, $friend, (array) ($step['add_tags'] ?? []));
            }
        }
        static::planNext($ctx, intval($enrollment['id']), $ctx->now());
    }

    /**
     * Tags added (a button, a step, the screen): saved, and the scenarios of the new ones start.
     *
     * @param array<string, mixed> $friend
     * @param array<int, int|string> $tagIds
     * @return array<string, mixed> the friend after
     */
    public static function addTags(Context $ctx, array $friend, array $tagIds): array
    {
        $has = array_map('intval', (array) ($friend['tags'] ?? []));
        $new = array_values(array_diff(array_unique(array_filter(array_map('intval', $tagIds))), $has));
        if (count($new) === 0) {
            return $friend;
        }
        $friend['tags'] = array_values(array_merge($has, $new));
        $friend = $ctx->store->saveFriend($friend);
        foreach ($new as $tagId) {
            static::onTagAdded($ctx, $friend, $tagId);
        }

        return $ctx->store->friend(intval($friend['id'])) ?? $friend;
    }

    /**
     * @param array<string, mixed> $friend
     * @param array<int, int|string> $tagIds
     * @return array<string, mixed>
     */
    public static function removeTags(Context $ctx, array $friend, array $tagIds): array
    {
        $has = array_map('intval', (array) ($friend['tags'] ?? []));
        $left = array_values(array_diff($has, array_map('intval', $tagIds)));
        if (count($left) === count($has)) {
            return $friend;
        }
        $friend['tags'] = $left;

        return $ctx->store->saveFriend($friend);
    }

    /**
     * A block or an opt-out: every scenario of the friend stops, nothing planned is sent.
     *
     * @param array<string, mixed> $friend
     */
    public static function stopFriend(Context $ctx, array $friend): void
    {
        foreach ($ctx->store->enrollments(intval($friend['id'])) as $e) {
            if (($e['state'] ?? '') === 'active') {
                $ctx->store->updateEnrollment(intval($e['id']), ['state' => 'stopped', 'updated_at' => $ctx->now()]);
            }
        }
        $ctx->store->cancelDeliveries(intval($friend['id']));
    }

    /**
     * @param array<string, mixed> $friend
     * @param array<int, int|string> $tags
     */
    public static function hasAny(array $friend, array $tags): bool
    {
        return count(array_intersect(array_map('intval', (array) ($friend['tags'] ?? [])), array_map('intval', $tags))) > 0;
    }

    /** @return array<string, mixed>|null */
    protected static function enrollment(Context $ctx, int $id): ?array
    {
        return $ctx->store->enrollment($id);
    }
}
