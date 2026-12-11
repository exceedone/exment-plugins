<?php
// ExmentLine: the webhook (plain PHP, a store in memory, a fake LINE; nothing is sent to LINE):
//   php line/tools/test-line-webhook.php
// - the signature of the raw body: right, wrong, the body changed after signing, no secret
// - 413 for a body over 1 MB, 400 for a body that is not JSON, 200 for LINE's "Verify" (no events)
// - each event once (webhookEventId), also when LINE delivers it again
// - follow / unfollow out of order: the newer one wins
// - follow: the friend, the profile, the greeting (a reply while the token works, else a push)
// - opt-out and opt-in words; postbacks by their short code only, of the same channel

namespace LineTest;

require __DIR__ . '/line-test-lib.php';

use App\Plugins\ExmentLine\Events;
use App\Plugins\ExmentLine\Signature;
use App\Plugins\ExmentLine\Templates;
use App\Plugins\ExmentLine\Webhook;

$env = new Env();
$store = $env->store;
$channel = $env->channel;
$secret = $store->secrets($channel['id'])['secret'];

$event = function (string $type, string $id, int $ts, array $more = []) {
    return array_merge([
        'type' => $type,
        'webhookEventId' => $id,
        'timestamp' => $ts,
        'mode' => 'active',
        'source' => ['type' => 'user', 'userId' => 'U' . str_repeat('a', 32)],
        'deliveryContext' => ['isRedelivery' => false],
    ], $more);
};
$body = function (array $events) {
    return json_encode(['destination' => 'Uxxxxxxxx', 'events' => $events]);
};

// ---- the signature ----------------------------------------------------
$raw = $body([$event('follow', '01HFOLLOW', 1767225600000, ['replyToken' => 'r1'])]);
$sig = Signature::sign($raw, $secret);
check('a right signature is valid', Signature::valid($raw, $sig, $secret));
check('a signature with another secret is not', !Signature::valid($raw, Signature::sign($raw, str_repeat('0', 32)), $secret));
check('the body changed after signing is not', !Signature::valid(str_replace('follow', 'unfollow', $raw), $sig, $secret));
check('one byte more (a space) is not', !Signature::valid($raw . ' ', $sig, $secret));
check('no signature is not', !Signature::valid($raw, null, $secret) && !Signature::valid($raw, '', $secret));
check('no secret is never valid', !Signature::valid($raw, Signature::sign($raw, ''), '') && !Signature::valid($raw, $sig, null));
check('the same computation as LINE documents (HMAC-SHA256, base64)', $sig === base64_encode(hash_hmac('sha256', $raw, $secret, true)));

$r = Webhook::intake($store, $channel, $raw, 'bad', $secret, $env->now);
check('a bad signature: 401, nothing kept', $r['status'] === 401 && count($store->t['events']) === 0, $r);
$r = Webhook::intake($store, $channel, str_replace('follow', 'unfollow', $raw), $sig, $secret, $env->now);
check('a changed body: 401, nothing kept', $r['status'] === 401 && count($store->t['events']) === 0, $r);
$r = Webhook::intake($store, $channel, $raw, $sig, null, $env->now);
check('a channel without a secret: 401', $r['status'] === 401 && $r['reason'] === 'no_secret');
$big = str_repeat('x', Webhook::MAX_BODY + 1);
$r = Webhook::intake($store, $channel, $big, Signature::sign($big, $secret), $secret, $env->now);
check('a body over 1 MB: 413 (before the signature)', $r['status'] === 413);
$r = Webhook::intake($store, $channel, 'not json', Signature::sign('not json', $secret), $secret, $env->now);
check('a body that is not JSON: 400', $r['status'] === 400);
$verify = $body([]);
$r = Webhook::intake($store, $channel, $verify, Signature::sign($verify, $secret), $secret, $env->now);
check('LINE\'s Verify (no events): 200 and noted', $r['status'] === 200 && $r['verify'] === true && count($store->t['events']) === 0);

// ---- each event once ----------------------------------------------------
$r = Webhook::intake($store, $channel, $raw, $sig, $secret, $env->now);
check('a right request: 200, one event kept', $r['status'] === 200 && count($r['ids']) === 1 && count($store->t['events']) === 1, $r);
$r2 = Webhook::intake($store, $channel, $raw, $sig, $secret, $env->now);
check('the same request again: 200, nothing new', $r2['status'] === 200 && count($r2['ids']) === 0 && count($store->t['events']) === 1);
$again = $body([$event('follow', '01HFOLLOW', 1767225600000, ['replyToken' => 'r1', 'deliveryContext' => ['isRedelivery' => true]])]);
$r3 = Webhook::intake($store, $channel, $again, Signature::sign($again, $secret), $secret, $env->now);
check('a redelivery of the same event (isRedelivery): not taken again', count($r3['ids']) === 0 && count($store->t['events']) === 1);
$stopped = $channel;
$stopped['status'] = 'stopped';
$other = $body([$event('message', '01HSTOPPED', 1767225601000)]);
$r4 = Webhook::intake($store, $stopped, $other, Signature::sign($other, $secret), $secret, $env->now);
check('a stopped channel: 200, nothing kept', $r4['status'] === 200 && count($r4['ids']) === 0 && count($store->t['events']) === 1);

// ---- the events after the answer ------------------------------------------
$greeting = $store->putTemplate(['text' => 'ようこそ {name} さん']);
$store->t['channels'][$channel['id']]['greeting_template'] = $greeting['id'];
$followScenario = $store->putScenario(['channel_id' => $channel['id'], 'trigger' => 'follow']);
$store->putStep(['scenario_id' => $followScenario['id'], 'order' => 1, 'wait_minutes' => 60, 'templates' => [$greeting['id']]]);
$env->now = 1767225610; // 10 seconds after the follow
$done = Events::run($env->ctx, $r['ids'], $env->now + 50);
$friend = $store->friendByUser($channel['id'], 'U' . str_repeat('a', 32));
check('follow: the event is handled once', $done === 1 && $store->t['events'][$r['ids'][0]]['state'] === 'done');
check('follow: the friend is made, a friend', isset($friend) && $friend['state'] === 'friend' && $friend['state_ts'] === 1767225600000);
check('follow: the profile is read (display name)', ($friend['display_name'] ?? '') === 'Hanako');
check('follow: the greeting is a reply (free), with the name', count($env->line->sends('reply')) === 1 && strpos((string) $env->line->sends('reply')[0]['body'], 'ようこそ Hanako さん') !== false);
check('follow: no push for the greeting', count($env->line->sends('push')) === 0);
check('follow: the scenario of a follow is entered, its first step planned', count($store->enrollments($friend['id'])) === 1 && count($store->t['deliveries']) === 1);
check('a second run takes nothing', Events::run($env->ctx, $r['ids'], $env->now + 50) === 0);

// ---- out of order ------------------------------------------------------------
$late = $body([
    $event('unfollow', '01HUNFOLLOW', 1767225700000),
    $event('follow', '01HOLDFOLLOW', 1767225650000, ['replyToken' => 'r2']),
]);
$r = Webhook::intake($store, $channel, $late, Signature::sign($late, $secret), $secret, $env->now);
$env->now = 1767225710;
Events::run($env->ctx, $r['ids'], $env->now + 50);
$friend = $store->friend($friend['id']);
check('an unfollow newer than an older follow that came after it: blocked stays', $friend['state'] === 'blocked' && $friend['state_ts'] === 1767225700000, $friend);
check('unfollow: the scenarios stop, the planned step is canceled', $store->enrollments($friend['id'])[0]['state'] === 'stopped' && array_values($store->t['deliveries'])[0]['state'] === 'canceled');
check('the old follow sent no greeting', count($env->line->sends('reply')) === 1 && count($env->line->sends('push')) === 0);

// a follow again, newer, after the token of the reply ended: a push
$refollow = $body([$event('follow', '01HREFOLLOW', 1767225800000, ['replyToken' => 'r3', 'follow' => ['isUnblocked' => true]])]);
$r = Webhook::intake($store, $channel, $refollow, Signature::sign($refollow, $secret), $secret, $env->now);
$env->now = 1767225800 + 120;
Events::run($env->ctx, $r['ids'], $env->now + 50);
$friend = $store->friend($friend['id']);
check('a newer follow: a friend again', $friend['state'] === 'friend' && $friend['blocked_at'] === null);
check('the reply token ended (2 minutes): the greeting is a push', count($env->line->sends('push')) === 1 && count($env->line->sends('reply')) === 1);
check('a block lifted is counted as such', ($store->t['stats'][$channel['id'] . '|2026-01-01']['unblocks'] ?? 0) === 1);

// ---- messages: opt-out and opt-in ------------------------------------------
$msg = function (string $id, string $text) use ($event) {
    return $event('message', $id, 1767225900000, ['replyToken' => 'rm' . $id, 'message' => ['type' => 'text', 'id' => '1', 'text' => $text]]);
};
$in = $body([$msg('M1', 'こんにちは'), $msg('M2', ' 配信停止 ')]);
$r = Webhook::intake($store, $channel, $in, Signature::sign($in, $secret), $secret, $env->now);
Events::run($env->ctx, $r['ids'], $env->now + 50);
$friend = $store->friend($friend['id']);
$received = array_values(array_filter($store->t['messages'], function ($m) {
    return $m['direction'] === 'in';
}));
check('messages are kept as received', count($received) === 2 && $received[0]['summary'] === 'こんにちは');
check('the opt-out word (spaces around it) opts the friend out', $friend['opted_out'] === true);
check('the opt-out is answered with a reply (free)', count($env->line->sends('reply')) === 2);
$in = $body([$msg('M3', 'ＳＴＡＲＴ')]);
$r = Webhook::intake($store, $channel, $in, Signature::sign($in, $secret), $secret, $env->now);
Events::run($env->ctx, $r['ids'], $env->now + 50);
check('the opt-in word (full-width, upper case) opts the friend in again', $store->friend($friend['id'])['opted_out'] === false);

// ---- postbacks -----------------------------------------------------------------
$tagScenario = $store->putScenario(['channel_id' => $channel['id'], 'trigger' => 'tag', 'start_tag' => 77]);
$store->putStep(['scenario_id' => $tagScenario['id'], 'order' => 1, 'wait_minutes' => 5, 'templates' => [$greeting['id']]]);
$buttons = $store->putTemplate(['kind' => 'buttons', 'text' => '興味は？', 'buttons' => "あり|tag_add|77\nやめる|optout|"]);
$built = Templates::build($store, $channel['id'], [$buttons['id']], null);
$data = $built['messages'][0]['template']['actions'][0]['data'] ?? '';
check('a postback button carries a short code only', preg_match('/\Alp=[0-9a-f]{20}\z/', $data) === 1, $data);
$pb = $body([$event('postback', 'P1', 1767226000000, ['replyToken' => 'rp', 'postback' => ['data' => $data]])]);
$r = Webhook::intake($store, $channel, $pb, Signature::sign($pb, $secret), $secret, $env->now);
Events::run($env->ctx, $r['ids'], $env->now + 50);
$friend = $store->friend($friend['id']);
check('postback tag_add: the tag is added', in_array(77, $friend['tags'], true));
check('postback tag_add: the scenario of the tag starts', count($store->enrollments($friend['id'], $tagScenario['id'])) === 1);
check('postback: counted', $store->postback(substr($data, 3))['count'] === 1);
$forged = $body([$event('postback', 'P2', 1767226001000, ['postback' => ['data' => '{"action":"tag_add","value":1}']])]);
$r = Webhook::intake($store, $channel, $forged, Signature::sign($forged, $secret), $secret, $env->now);
Events::run($env->ctx, $r['ids'], $env->now + 50);
check('a postback that is not a known code does nothing', $store->friend($friend['id'])['tags'] === $friend['tags']);
$otherChannel = $store->putChannel(['webhook_key' => str_repeat('b', 24)]);
$built2 = Templates::build($store, $otherChannel['id'], [$buttons['id']], null);
$foreign = $built2['messages'][0]['template']['actions'][1]['data'];
$pb = $body([$event('postback', 'P3', 1767226002000, ['postback' => ['data' => $foreign]])]);
$r = Webhook::intake($store, $channel, $pb, Signature::sign($pb, $secret), $secret, $env->now);
Events::run($env->ctx, $r['ids'], $env->now + 50);
check('a code of another channel does nothing (no opt-out)', $store->friend($friend['id'])['opted_out'] === false);

// ---- the batch takes what was left behind --------------------------------------
$left = $body([$event('message', 'LEFT1', 1767226100000, ['message' => ['type' => 'sticker', 'id' => '2']])]);
$r = Webhook::intake($store, $channel, $left, Signature::sign($left, $secret), $secret, $env->now);
check('an event just in is not taken by the batch yet (one minute)', Events::run($env->ctx, null, $env->now + 50) === 0);
$env->now += 61;
check('after a minute the batch takes it', Events::run($env->ctx, null, $env->now + 50) === 1 && $store->t['events'][$r['ids'][0]]['state'] === 'done');

done();
