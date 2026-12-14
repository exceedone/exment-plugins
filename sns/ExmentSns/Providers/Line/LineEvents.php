<?php

namespace App\Plugins\ExmentSns\Providers\Line;

use App\Plugins\ExmentSns\Context;
use App\Plugins\ExmentSns\Events;
use App\Plugins\ExmentSns\Lang;
use App\Plugins\ExmentSns\Schedule;
use App\Plugins\ExmentSns\Sender;
use App\Plugins\ExmentSns\Steps;
use App\Plugins\ExmentSns\Templates;

/**
 * What the events of LINE's webhook do (Events::run takes each row of sns_webhook_events once and
 * hands it to the account's provider, which is this for LINE):
 *
 * - follow:   the friend is made or updated (a friend again), the profile read, the scenarios that
 *             start on a follow entered, the greeting of the account sent - as a reply (free) while
 *             the reply token works, else as a push
 * - unfollow: blocked; the scenarios stop and nothing planned is sent
 * - message:  kept in the log (text, or the kind only); the account's opt-out words stop the
 *             messages to the friend, its opt-in words start them again
 * - postback: the short code is read from sns_postbacks (only a code of the same account): add or
 *             take away a tag, start a scenario, opt out
 * - others (join, leave, accountLink ...): kept, nothing more in this stage
 *
 * Events can come out of order: a follow or an unfollow changes the friend only when it is newer
 * than the last one applied (the event's timestamp).
 */
class LineEvents
{
    /** A reply token is taken as working for this many seconds after the event (LINE: about a minute). */
    const REPLY_WINDOW = 50;

    /**
     * @param array<string, mixed> $account
     * @param array<string, mixed> $row a row of sns_webhook_events
     */
    public static function handle(Context $ctx, LineProvider $line, array $account, array $row): void
    {
        $event = is_array($row['body'] ?? null) ? $row['body'] : [];
        $userId = strval($event['source']['userId'] ?? '');
        if ($userId === '' || ($event['source']['type'] ?? 'user') !== 'user') {
            return;
        }
        $type = strval($event['type'] ?? '');
        if ($type === 'follow') {
            static::follow($ctx, $line, $account, $userId, $event);
        } elseif ($type === 'unfollow') {
            static::unfollow($ctx, $account, $userId, $event);
        } elseif ($type === 'message') {
            static::message($ctx, $account, $userId, $event);
        } elseif ($type === 'postback') {
            static::postback($ctx, $account, $userId, $event);
        }
    }

    /**
     * @param array<string, mixed> $account
     * @param array<string, mixed> $event
     */
    protected static function follow(Context $ctx, LineProvider $line, array $account, string $userId, array $event): void
    {
        $ts = intval($event['timestamp'] ?? 0);
        $friend = static::friendOf($ctx, $account, $userId);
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
        $profile = $line->profile($ctx, intval($account['id']), $userId);
        if (is_array($profile)) {
            $friend['display_name'] = mb_substr(strval($profile['displayName'] ?? ($friend['display_name'] ?? '')), 0, 100);
            $friend['picture_url'] = mb_substr(strval($profile['pictureUrl'] ?? ''), 0, 500);
            $friend['language'] = mb_substr(strval($profile['language'] ?? ''), 0, 16);
        }
        $friend = $ctx->store->saveFriend($friend);
        if (!$newer) {
            return;
        }
        $date = Schedule::localDate($ctx->now(), strval($account['timezone'] ?? ''));
        $ctx->store->bump(intval($account['id']), $date, !empty($event['follow']['isUnblocked']) ? 'unblocks' : 'follows');
        Steps::onFollow($ctx, $friend);

        $greeting = intval($account['greeting_template'] ?? 0);
        if ($greeting > 0 && $ctx->sendBlocked() === null) {
            $built = Templates::build($ctx->store, intval($account['id']), [$greeting], $friend);
            $replyToken = strval($event['replyToken'] ?? '');
            if (count($built['messages']) > 0) {
                if ($replyToken !== '' && $ctx->now() - intdiv($ts, 1000) <= static::REPLY_WINDOW) {
                    Sender::reply($ctx, intval($account['id']), intval($friend['id']), $replyToken, $built['messages'], 'greeting');
                } else {
                    Sender::push($ctx, $friend, $built['messages'], 'greeting');
                }
            }
        }
    }

    /**
     * @param array<string, mixed> $account
     * @param array<string, mixed> $event
     */
    protected static function unfollow(Context $ctx, array $account, string $userId, array $event): void
    {
        $ts = intval($event['timestamp'] ?? 0);
        $friend = static::friendOf($ctx, $account, $userId);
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
        $ctx->store->bump(intval($account['id']), Schedule::localDate($ctx->now(), strval($account['timezone'] ?? '')), 'blocks');
    }

    /**
     * @param array<string, mixed> $account
     * @param array<string, mixed> $event
     */
    protected static function message(Context $ctx, array $account, string $userId, array $event): void
    {
        $friend = static::friendOf($ctx, $account, $userId);
        if (empty($friend['id'])) {
            // a message from someone the plugin did not know: a friend (only friends can write)
            $friend['state'] = 'friend';
            $friend = $ctx->store->saveFriend($friend);
        }
        $kind = strval($event['message']['type'] ?? '');
        $text = $kind === 'text' ? strval($event['message']['text'] ?? '') : '';
        $ctx->store->addMessage([
            'account_id' => intval($account['id']),
            'provider' => 'line',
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
        $ctx->store->bump(intval($account['id']), Schedule::localDate($ctx->now(), strval($account['timezone'] ?? '')), 'messages_in');
        if ($text === '') {
            return;
        }
        $word = Events::normalize($text);
        $replyToken = strval($event['replyToken'] ?? '');
        if (in_array($word, array_map([Events::class, 'normalize'], (array) ($account['optout_words'] ?? [])), true)) {
            if (empty($friend['opted_out'])) {
                $friend['opted_out'] = true;
                $friend = $ctx->store->saveFriend($friend);
                Steps::stopFriend($ctx, $friend);
            }
            static::replyText($ctx, $account, $friend, $replyToken, Lang::t('reply.opted_out'));
        } elseif (in_array($word, array_map([Events::class, 'normalize'], (array) ($account['optin_words'] ?? [])), true)) {
            if (!empty($friend['opted_out'])) {
                $friend['opted_out'] = false;
                $friend = $ctx->store->saveFriend($friend);
            }
            static::replyText($ctx, $account, $friend, $replyToken, Lang::t('reply.opted_in'));
        }
    }

    /**
     * @param array<string, mixed> $account
     * @param array<string, mixed> $event
     */
    protected static function postback(Context $ctx, array $account, string $userId, array $event): void
    {
        $code = Templates::codeOf(strval($event['postback']['data'] ?? ''));
        $postback = $code !== null ? $ctx->store->postback($code) : null;
        if (!isset($postback) || intval($postback['account_id'] ?? 0) !== intval($account['id'])) {
            return;
        }
        $friend = static::friendOf($ctx, $account, $userId);
        if (empty($friend['id'])) {
            $friend['state'] = 'friend';
            $friend = $ctx->store->saveFriend($friend);
        }
        $ctx->store->countPostback(strval($code));
        $ctx->store->bump(intval($account['id']), Schedule::localDate($ctx->now(), strval($account['timezone'] ?? '')), 'postbacks');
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
                static::replyText($ctx, $account, $friend, strval($event['replyToken'] ?? ''), Lang::t('reply.opted_out'));
                break;
        }
    }

    /**
     * The friend of the user in the account, or a new one (not saved yet).
     *
     * @param array<string, mixed> $account
     * @return array<string, mixed>
     */
    protected static function friendOf(Context $ctx, array $account, string $userId): array
    {
        return $ctx->store->friendByUser(intval($account['id']), $userId) ?? [
            'account_id' => intval($account['id']),
            'provider' => 'line',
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
     * @param array<string, mixed> $account
     * @param array<string, mixed> $friend
     */
    protected static function replyText(Context $ctx, array $account, array $friend, string $replyToken, string $text): void
    {
        if ($replyToken !== '' && $text !== '') {
            Sender::reply($ctx, intval($account['id']), intval($friend['id'] ?? 0) ?: null, $replyToken, [['type' => 'text', 'text' => $text]], 'reply');
        }
    }
}
