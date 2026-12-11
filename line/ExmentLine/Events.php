<?php

namespace App\Plugins\ExmentLine;

/**
 * What the events of the webhook do, after the answer to LINE (or in the batch for those left
 * behind). Each row of lin_webhook_events is taken by one worker only.
 *
 * - follow:   the friend is made or updated (a friend again), the profile read, the scenarios that
 *             start on a follow entered, the greeting of the channel sent - as a reply (free) while
 *             the reply token works, else as a push
 * - unfollow: blocked; the scenarios stop and nothing planned is sent
 * - message:  kept in the log (text, or the kind only); the channel's opt-out words stop the
 *             messages to the friend, its opt-in words start them again
 * - postback: the short code is read from lin_postbacks (only a code of the same channel): add or
 *             take away a tag, start a scenario, opt out
 * - others (join, leave, accountLink ...): kept, nothing more in this stage
 *
 * Events can come out of order: a follow or an unfollow changes the friend only when it is newer
 * than the last one applied (the event's timestamp).
 */
class Events
{
    /** Tries of an event before it is left as failed. */
    const MAX_ATTEMPTS = 3;

    /** A reply token is taken as working for this many seconds after the event (LINE: about a minute). */
    const REPLY_WINDOW = 50;

    /**
     * The events of the ids given (after the answer), or those waiting for a minute (the batch).
     *
     * @param int[]|null $ids
     */
    public static function run(Context $ctx, ?array $ids, int $deadline): int
    {
        $done = 0;
        while ($ctx->now() < $deadline) {
            $rows = $ctx->store->claimWebhookEvents($ctx->now(), $ids === null ? $ctx->now() - 60 : $ctx->now() + 1, 20, $ids);
            if (count($rows) === 0) {
                break;
            }
            foreach ($rows as $row) {
                try {
                    static::handle($ctx, $row);
                    $ctx->store->finishWebhookEvent(intval($row['id']), 'done', null, $ctx->now());
                } catch (\Throwable $e) {
                    $again = intval($row['attempts'] ?? 1) < static::MAX_ATTEMPTS;
                    $ctx->store->finishWebhookEvent(intval($row['id']), $again ? 'pending' : 'failed', mb_substr(get_class($e) . ': ' . $e->getMessage(), 0, 300), $ctx->now());
                    $ctx->log('warning', 'ExmentLine: event ' . intval($row['id']) . ' (' . strval($row['type'] ?? '') . ') failed: ' . get_class($e));
                }
                $done++;
            }
            if ($ids !== null) {
                break;
            }
        }

        return $done;
    }

    /** @param array<string, mixed> $row a row of lin_webhook_events */
    public static function handle(Context $ctx, array $row): void
    {
        $event = is_array($row['body'] ?? null) ? $row['body'] : [];
        $channel = $ctx->store->channel(intval($row['channel_id']));
        $userId = strval($event['source']['userId'] ?? '');
        if (!isset($channel) || $userId === '' || ($event['source']['type'] ?? 'user') !== 'user') {
            return;
        }
        $type = strval($event['type'] ?? '');
        if ($type === 'follow') {
            static::follow($ctx, $channel, $userId, $event);
        } elseif ($type === 'unfollow') {
            static::unfollow($ctx, $channel, $userId, $event);
        } elseif ($type === 'message') {
            static::message($ctx, $channel, $userId, $event);
        } elseif ($type === 'postback') {
            static::postback($ctx, $channel, $userId, $event);
        }
    }

    /**
     * @param array<string, mixed> $channel
     * @param array<string, mixed> $event
     */
    protected static function follow(Context $ctx, array $channel, string $userId, array $event): void
    {
        $ts = intval($event['timestamp'] ?? 0);
        $friend = static::friendOf($ctx, $channel, $userId);
        $newer = $ts > intval($friend['state_ts'] ?? 0);
        if ($newer) {
            $at = intdiv($ts, 1000);
            $friend['state'] = 'friend';
            $friend['state_ts'] = $ts;
            $friend['followed_at'] = $at;
            $friend['first_followed_at'] = $friend['first_followed_at'] ?? $at;
            $friend['blocked_at'] = null;
        }
        // the profile (display name, picture, language): not fatal when LINE does not give it
        $token = $ctx->token(intval($channel['id']));
        if ($token !== null) {
            $profile = $ctx->api->profile($token, $userId);
            if (is_array($profile)) {
                $friend['display_name'] = mb_substr(strval($profile['displayName'] ?? ($friend['display_name'] ?? '')), 0, 100);
                $friend['picture_url'] = mb_substr(strval($profile['pictureUrl'] ?? ''), 0, 500);
                $friend['language'] = mb_substr(strval($profile['language'] ?? ''), 0, 16);
            }
        }
        $friend = $ctx->store->saveFriend($friend);
        if (!$newer) {
            return;
        }
        $date = Schedule::localDate($ctx->now(), strval($channel['timezone'] ?? ''));
        $ctx->store->bump(intval($channel['id']), $date, !empty($event['follow']['isUnblocked']) ? 'unblocks' : 'follows');
        Steps::onFollow($ctx, $friend);

        $greeting = intval($channel['greeting_template'] ?? 0);
        if ($greeting > 0 && $ctx->sendBlocked() === null) {
            $built = Templates::build($ctx->store, intval($channel['id']), [$greeting], $friend);
            $replyToken = strval($event['replyToken'] ?? '');
            if (count($built['messages']) > 0) {
                if ($replyToken !== '' && $ctx->now() - intdiv($ts, 1000) <= static::REPLY_WINDOW) {
                    Sender::reply($ctx, intval($channel['id']), intval($friend['id']), $replyToken, $built['messages'], 'greeting');
                } else {
                    Sender::push($ctx, $friend, $built['messages'], 'greeting');
                }
            }
        }
    }

    /**
     * @param array<string, mixed> $channel
     * @param array<string, mixed> $event
     */
    protected static function unfollow(Context $ctx, array $channel, string $userId, array $event): void
    {
        $ts = intval($event['timestamp'] ?? 0);
        $friend = static::friendOf($ctx, $channel, $userId);
        if ($ts <= intval($friend['state_ts'] ?? 0)) {
            // an older event than the last one applied
            if (empty($friend['id'])) {
                $ctx->store->saveFriend($friend);
            }

            return;
        }
        $friend['state'] = 'blocked';
        $friend['state_ts'] = $ts;
        $friend['blocked_at'] = intdiv($ts, 1000);
        $friend = $ctx->store->saveFriend($friend);
        Steps::stopFriend($ctx, $friend);
        $ctx->store->bump(intval($channel['id']), Schedule::localDate($ctx->now(), strval($channel['timezone'] ?? '')), 'blocks');
    }

    /**
     * @param array<string, mixed> $channel
     * @param array<string, mixed> $event
     */
    protected static function message(Context $ctx, array $channel, string $userId, array $event): void
    {
        $friend = static::friendOf($ctx, $channel, $userId);
        if (empty($friend['id'])) {
            // a message from someone the plugin did not know: a friend (only friends can write)
            $friend['state'] = 'friend';
            $friend = $ctx->store->saveFriend($friend);
        }
        $kind = strval($event['message']['type'] ?? '');
        $text = $kind === 'text' ? strval($event['message']['text'] ?? '') : '';
        $ctx->store->addMessage([
            'channel_id' => intval($channel['id']),
            'friend_id' => intval($friend['id']),
            'direction' => 'in',
            'kind' => 'message',
            'source' => 'webhook',
            'summary' => $kind === 'text' ? mb_substr($text, 0, 200) : '[' . $kind . ']',
            'recipients' => 0,
            'state' => 'received',
            'attempts' => 0,
            'created_at' => $ctx->now(),
        ]);
        $ctx->store->bump(intval($channel['id']), Schedule::localDate($ctx->now(), strval($channel['timezone'] ?? '')), 'messages_in');
        if ($text === '') {
            return;
        }
        $word = static::normalize($text);
        $replyToken = strval($event['replyToken'] ?? '');
        if (in_array($word, array_map([static::class, 'normalize'], (array) ($channel['optout_words'] ?? [])), true)) {
            if (empty($friend['opted_out'])) {
                $friend['opted_out'] = true;
                $friend = $ctx->store->saveFriend($friend);
                Steps::stopFriend($ctx, $friend);
            }
            static::replyText($ctx, $channel, $friend, $replyToken, Lang::t('reply.opted_out'));
        } elseif (in_array($word, array_map([static::class, 'normalize'], (array) ($channel['optin_words'] ?? [])), true)) {
            if (!empty($friend['opted_out'])) {
                $friend['opted_out'] = false;
                $friend = $ctx->store->saveFriend($friend);
            }
            static::replyText($ctx, $channel, $friend, $replyToken, Lang::t('reply.opted_in'));
        }
    }

    /**
     * @param array<string, mixed> $channel
     * @param array<string, mixed> $event
     */
    protected static function postback(Context $ctx, array $channel, string $userId, array $event): void
    {
        $code = Templates::codeOf(strval($event['postback']['data'] ?? ''));
        $postback = $code !== null ? $ctx->store->postback($code) : null;
        if (!isset($postback) || intval($postback['channel_id'] ?? 0) !== intval($channel['id'])) {
            return;
        }
        $friend = static::friendOf($ctx, $channel, $userId);
        if (empty($friend['id'])) {
            $friend['state'] = 'friend';
            $friend = $ctx->store->saveFriend($friend);
        }
        $ctx->store->countPostback(strval($code));
        $ctx->store->bump(intval($channel['id']), Schedule::localDate($ctx->now(), strval($channel['timezone'] ?? '')), 'postbacks');
        $value = intval($postback['value'] ?? 0);
        switch ($postback['action'] ?? '') {
            case 'tag_add':
                Steps::addTags($ctx, $friend, [$value]);
                break;
            case 'tag_remove':
                Steps::removeTags($ctx, $friend, [$value]);
                break;
            case 'scenario':
                $scenario = $ctx->store->scenario($value);
                if (isset($scenario)) {
                    Steps::enroll($ctx, $friend, $scenario);
                }
                break;
            case 'optout':
                if (empty($friend['opted_out'])) {
                    $friend['opted_out'] = true;
                    $friend = $ctx->store->saveFriend($friend);
                    Steps::stopFriend($ctx, $friend);
                }
                static::replyText($ctx, $channel, $friend, strval($event['replyToken'] ?? ''), Lang::t('reply.opted_out'));
                break;
        }
    }

    /**
     * The friend of the user in the channel, or a new one (not saved yet).
     *
     * @param array<string, mixed> $channel
     * @return array<string, mixed>
     */
    protected static function friendOf(Context $ctx, array $channel, string $userId): array
    {
        return $ctx->store->friendByUser(intval($channel['id']), $userId) ?? [
            'channel_id' => intval($channel['id']),
            'user_id' => $userId,
            'display_name' => '',
            'picture_url' => '',
            'language' => '',
            'state' => 'blocked',
            'state_ts' => 0,
            'first_followed_at' => null,
            'followed_at' => null,
            'blocked_at' => null,
            'tags' => [],
            'opted_out' => false,
            'is_tester' => false,
        ];
    }

    /**
     * @param array<string, mixed> $channel
     * @param array<string, mixed> $friend
     */
    protected static function replyText(Context $ctx, array $channel, array $friend, string $replyToken, string $text): void
    {
        if ($replyToken !== '' && $text !== '') {
            Sender::reply($ctx, intval($channel['id']), intval($friend['id'] ?? 0) ?: null, $replyToken, [['type' => 'text', 'text' => $text]], 'reply');
        }
    }

    /** A word as it is compared: no spaces, lower case, full-width letters and digits as half-width. */
    public static function normalize(string $text): string
    {
        $text = function_exists('mb_convert_kana') ? mb_convert_kana($text, 'asKV', 'UTF-8') : $text;

        return mb_strtolower(preg_replace('/\s+/u', '', $text) ?? $text);
    }
}
