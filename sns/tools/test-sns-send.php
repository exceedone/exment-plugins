<?php
// ExmentSns: the sends (plain PHP, a fake LINE: nothing is sent to LINE):
//   php sns/tools/test-sns-send.php
// - the client: X-Line-Retry-Key (a UUID), 409 = sent before (with its request id), 429 / 5xx /
//   no answer = retry, 400 = failed with LINE's message, no token in an error
// - a send waiting for a retry keeps its retry key; after the last retry it fails
// - stateless tokens: issued once and kept; a 401 asks for a new one; a long-lived token is used as is
// - the month's messages: not enough room, nothing is sent (multicast and push)
// - multicast: 500 a call; blocked and opted-out friends are left out
// - broadcasts: a test first, the content tested, "all" with an opt-out becomes a multicast,
//   a schedule, a cancel until 5 minutes before
// - sending off (the feature, a demo site): nothing goes out, nothing is lost

namespace SnsTest;

require __DIR__ . '/sns-test-lib.php';

use App\Plugins\ExmentSns\Broadcasts;
use App\Plugins\ExmentSns\Providers\Line\LineApi;
use App\Plugins\ExmentSns\Sender;

$uuid = '/\A[0-9a-f]{8}-[0-9a-f]{4}-4[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}\z/';

// ---- the client --------------------------------------------------------------
$line = new FakeLine();
$api = new LineApi($line, 'https://api.line.test');
$key = Sender::retryKey();
check('a retry key is a UUID v4', preg_match($uuid, $key) === 1, $key);
check('two retry keys differ', Sender::retryKey() !== $key);
$line->script['/v2/bot/message/push'] = [['status' => 200, 'headers' => ['X-Line-Request-Id' => 'abc']]];
$res = $api->push('TOKEN-XYZ-0001', 'U' . str_repeat('1', 32), [['type' => 'text', 'text' => 'hi']], $key);
$sent = $line->requests[0];
check('push: sent, with the request id', $res['outcome'] === 'sent' && $res['request_id'] === 'abc');
check('push: the retry key is sent as X-Line-Retry-Key', ($sent['headers']['X-Line-Retry-Key'] ?? '') === $key);
check('push: the token goes in Authorization only', ($sent['headers']['Authorization'] ?? '') === 'Bearer TOKEN-XYZ-0001' && strpos((string) $sent['body'], 'TOKEN') === false);
$line->script['/v2/bot/message/push'] = [['status' => 409, 'headers' => ['x-line-accepted-request-id' => 'first-req'], 'body' => ['message' => 'The retry key is already accepted']]];
$res = $api->push('TOKEN-XYZ-0001', 'U' . str_repeat('1', 32), [['type' => 'text', 'text' => 'hi']], $key);
check('409: accepted before (counts as sent), the first request id kept', $res['outcome'] === 'accepted' && $res['request_id'] === 'first-req' && $res['error'] === '');
foreach ([429 => 'retry', 500 => 'retry', 503 => 'retry', 0 => 'retry', 400 => 'failed', 401 => 'failed', 403 => 'failed', 404 => 'failed'] as $status => $outcome) {
    check("HTTP $status: $outcome", LineApi::classify($status) === $outcome);
}
$line->script['/v2/bot/message/push'] = [['status' => 400, 'body' => ['message' => 'The request body has 1 error(s)', 'details' => [['message' => 'Bearer TOKEN-XYZ-0001 is wrong', 'property' => 'messages[0].text']]]]];
$res = $api->push('TOKEN-XYZ-0001', 'U' . str_repeat('1', 32), [['type' => 'text', 'text' => '']], $key);
check('400: failed with LINE\'s message', $res['outcome'] === 'failed' && strpos($res['error'], 'HTTP 400: The request body has 1 error(s)') === 0, $res['error']);
check('an error never carries the token, even when LINE repeats it', strpos($res['error'], 'TOKEN-XYZ-0001') === false, $res['error']);
$line->requests = [];
$api->reply('TOKEN-XYZ-0001', 'rt', [['type' => 'text', 'text' => 'x']]);
check('reply: no X-Line-Retry-Key header', !isset($line->requests[0]['headers']['X-Line-Retry-Key']));
$res = $api->multicast('T', array_fill(0, 501, 'U' . str_repeat('2', 32)), [['type' => 'text', 'text' => 'x']], $key);
check('multicast: more than 500 is refused before LINE', $res['outcome'] === 'failed' && count($line->requests) === 1);

// ---- a send and its retries ----------------------------------------------------
$env = new Env();
$store = $env->store;
$friend = $store->putFriend(['account_id' => $env->account['id']]);
$text = [['type' => 'text', 'text' => 'お知らせ']];
$env->line->script['/v2/bot/message/push'] = [['status' => 429, 'body' => ['message' => 'Too many requests']], ['status' => 500], ['status' => 409, 'headers' => ['x-line-accepted-request-id' => 'r-ok']]];
$r = Sender::push($env->ctx, $friend, $text, 'manual');
$m = $store->message($r['message_id']);
check('429: the send waits for a retry (10 seconds), not failed', $m['state'] === 'retry' && $m['next_at'] === $env->now + 10 && $m['attempts'] === 1, $m);
check('the batch does not take it before its time', Sender::runRetries($env->ctx, $env->now + 50) === 0);
$env->now += 10;
Sender::runRetries($env->ctx, $env->now + 1);
$m = $store->message($r['message_id']);
check('500: waits again (30 seconds)', $m['state'] === 'retry' && $m['next_at'] === $env->now + 30 && $m['attempts'] === 2);
$env->now += 30;
Sender::runRetries($env->ctx, $env->now + 1);
$m = $store->message($r['message_id']);
$pushes = $env->line->sends('push');
check('409 on the third try: sent (it had reached LINE), accepted_before', $m['state'] === 'sent' && $m['accepted_before'] === true && $m['request_id'] === 'r-ok', $m);
check('every try used the same retry key', count($pushes) === 3 && count(array_unique(array_map(function ($p) {
    return $p['headers']['X-Line-Retry-Key'];
}, $pushes))) === 1 && $pushes[0]['headers']['X-Line-Retry-Key'] === $m['retry_key']);
check('one stateless token for all the tries', $env->line->tokens === 1);
check('the token request carries the account ID and secret as a form, not in the address', strpos($env->line->requests[0]['path'], 'secret') === false && strpos((string) $env->line->requests[0]['body'], 'grant_type=client_credentials') === 0);

$env->line->script['/v2/bot/message/push'] = [['status' => 503]];
$r = Sender::push($env->ctx, $friend, $text, 'manual');
foreach (Sender::RETRY_DELAYS as $delay) {
    $env->now += $delay;
    Sender::runRetries($env->ctx, $env->now + 1);
}
$m = $store->message($r['message_id']);
check('5xx after every retry (1 + 4 tries): failed', $m['state'] === 'failed' && $m['attempts'] === 5, $m);

$env->line->script['/v2/bot/message/push'] = [['status' => 401, 'body' => ['message' => 'Authentication failed']], ['status' => 200]];
$before = $env->line->tokens;
$r = Sender::push($env->ctx, $friend, $text, 'manual');
$env->now += 10;
Sender::runRetries($env->ctx, $env->now + 1);
check('401: a new token is asked for and the send tried once more', $store->message($r['message_id'])['state'] === 'sent' && $env->line->tokens === $before + 1);

$env->line->script['/v2/bot/message/push'] = [['status' => 400, 'body' => ['message' => 'Invalid reply token']]];
$r = Sender::push($env->ctx, $friend, $text, 'manual');
check('400: failed at once, not tried again', $store->message($r['message_id'])['state'] === 'failed' && count($env->line->sends('push')) === 3 + 5 + 2 + 1);
unset($env->line->script['/v2/bot/message/push']);

// a long-lived token
$env2 = new Env();
$env2->store->putSecrets($env2->account['id'], ['token' => 'LONG-LIVED-TOKEN-ABCDEFGHIJ', 'token_mode' => 'long']);
$f2 = $env2->store->putFriend(['account_id' => $env2->account['id']]);
Sender::push($env2->ctx, $f2, $text, 'manual');
$push = $env2->line->sends('push')[0] ?? null;
check('a long-lived token: used as it is, no token request', isset($push) && $push['headers']['Authorization'] === 'Bearer LONG-LIVED-TOKEN-ABCDEFGHIJ' && $env2->line->tokens === 0);
$env3 = new Env();
$env3->store->putSecrets($env3->account['id'], []);
$f3 = $env3->store->putFriend(['account_id' => $env3->account['id']]);
$r = Sender::push($env3->ctx, $f3, $text, 'manual');
check('no secret: nothing is sent (the month\'s room cannot be read)', $r['ok'] === false && $r['error'] === 'quota_unknown' && count($env3->line->requests) === 0);

// ---- who gets nothing ------------------------------------------------------------
$blocked = $store->putFriend(['account_id' => $env->account['id'], 'state' => 'blocked']);
$optedOut = $store->putFriend(['account_id' => $env->account['id'], 'opted_out' => true]);
$n = count($env->line->sends('push'));
check('a blocked friend: refused, nothing sent', Sender::push($env->ctx, $blocked, $text, 'manual')['error'] === 'blocked');
check('an opted-out friend: refused, nothing sent', Sender::push($env->ctx, $optedOut, $text, 'manual')['error'] === 'opted_out' && count($env->line->sends('push')) === $n);
check('a test to an opted-out tester is still sent (their own LINE)', Sender::push($env->ctx, $optedOut, $text, 'test')['ok'] === true);
$r = Sender::push($env->ctx, $friend, $text, 'manual');
$env->line->script['/v2/bot/message/push'] = [['status' => 429]];
$r = Sender::push($env->ctx, $friend, $text, 'step');
$store->saveFriend(['state' => 'blocked'] + $store->friend($friend['id']));
$env->now += 10;
Sender::runRetries($env->ctx, $env->now + 1);
check('blocked while waiting for a retry: canceled before the send', $store->message($r['message_id'])['state'] === 'canceled');
$store->saveFriend(['state' => 'friend'] + $store->friend($friend['id']));
unset($env->line->script['/v2/bot/message/push']);

// ---- sending off -----------------------------------------------------------------------
$env->gate = 'send_off';
$n = count($env->line->requests);
$r = Sender::push($env->ctx, $friend, $text, 'manual');
check('sending off: refused with the reason, no request to LINE', $r['ok'] === false && $r['error'] === 'send_off' && count($env->line->requests) === $n);
check('sending off: a reply is not sent either', Sender::reply($env->ctx, $env->account['id'], $friend['id'], 'rt', $text, 'reply')['ok'] === false && count($env->line->requests) === $n);
$env->gate = null;

// ---- the month's messages ------------------------------------------------------------------
$env4 = new Env();
$s4 = $env4->store;
$env4->line->script['/v2/bot/message/quota'] = [['status' => 200, 'body' => ['type' => 'limited', 'value' => 200]]];
$env4->line->script['/v2/bot/message/quota/consumption'] = [['status' => 200, 'body' => ['totalUsage' => 195]]];
$friends = [];
for ($i = 0; $i < 10; $i++) {
    $friends[] = $s4->putFriend(['account_id' => $env4->account['id']]);
}
$r = Sender::multicast($env4->ctx, $env4->account['id'], $friends, $text, 'broadcast', 1, $env4->now + 50);
check('room for 5, 10 friends: refused, nothing sent', $r['ok'] === false && $r['error'] === 'quota_exceeded' && count($env4->line->sends('multicast')) === 0, $r);
$r = Sender::multicast($env4->ctx, $env4->account['id'], array_slice($friends, 0, 5), $text, 'broadcast', 1, $env4->now + 50);
check('room for 5, 5 friends: sent', $r['ok'] === true && count($env4->line->sends('multicast')) === 1);
$r = Sender::push($env4->ctx, $friends[0], $text, 'manual');
check('then the month is full: a push is refused too (counted locally until LINE is read again)', $r['ok'] === false && $r['error'] === 'quota_exceeded');
check('a reply is free: still sent', Sender::reply($env4->ctx, $env4->account['id'], $friends[0]['id'], 'rt', $text, 'reply')['ok'] === true);

// ---- multicast: 500 a call --------------------------------------------------------------------
$env5 = new Env();
$many = [];
for ($i = 0; $i < 1203; $i++) {
    $many[] = ['id' => $i + 1, 'account_id' => $env5->account['id'], 'user_id' => 'U' . str_pad(dechex($i + 1), 32, '0', STR_PAD_LEFT), 'state' => $i === 0 ? 'blocked' : 'friend', 'opted_out' => $i === 1, 'tags' => []];
}
$many[] = $many[5];
$r = Sender::multicast($env5->ctx, $env5->account['id'], $many, $text, 'broadcast', 1, $env5->now + 50);
$calls = $env5->line->sends('multicast');
$sizes = array_map(function ($c) {
    return count(json_decode((string) $c['body'], true)['to']);
}, $calls);
check('1203 friends, one blocked, one opted out, one twice: 1201 in calls of 500, 500, 201', $r['recipients'] === 1201 && $sizes === [500, 500, 201], $sizes);
check('each call has its own retry key', count(array_unique(array_map(function ($c) {
    return $c['headers']['X-Line-Retry-Key'];
}, $calls))) === 3);

// ---- broadcasts ---------------------------------------------------------------------------------
$env6 = new Env();
$s6 = $env6->store;
$ch = $env6->account['id'];
$tpl = $s6->putTemplate(['text' => 'セールのお知らせ']);
$tester = $s6->putFriend(['account_id' => $ch, 'is_tester' => true, 'tags' => []]);
$a = $s6->putFriend(['account_id' => $ch, 'tags' => [5]]);
$b = $s6->putFriend(['account_id' => $ch, 'tags' => [5, 6]]);
$c = $s6->putFriend(['account_id' => $ch, 'tags' => [7]]);
$bc = $s6->putBroadcast(['account_id' => $ch, 'target' => 'tags', 'tags' => [5], 'exclude_tags' => [6], 'templates' => [$tpl['id']]]);
check('not tested: cannot be sent', Broadcasts::refusal($bc) === 'not_tested');
$r = Broadcasts::send($env6->ctx, $bc, $env6->now + 50);
check('send without a test: refused, nothing sent', $r['ok'] === false && $r['error'] === 'not_tested' && count($env6->line->sends('multicast')) === 0);
$t = Broadcasts::test($env6->ctx, $bc, 'Suzuki');
$bc = $s6->broadcast($bc['id']);
check('the test goes to the testers only', $t['ok'] === true && $t['count'] === 1 && count($env6->line->sends('push')) === 1 && strpos((string) $env6->line->sends('push')[0]['body'], $tester['user_id']) !== false);
check('the test is noted (when, who, the content)', $bc['tested_by'] === 'Suzuki' && $bc['tested_hash'] === Broadcasts::hash($bc));
$changed = ['tags' => [5, 7]] + $bc;
check('the content changed after the test: not tested any more', Broadcasts::refusal($changed) === 'not_tested');
$who = Broadcasts::recipients($env6->ctx, $bc);
check('recipients: tag 5 without tag 6', array_column($who['friends'], 'id') === [$a['id']]);
$r = Broadcasts::send($env6->ctx, $bc, $env6->now + 50);
$bc = $s6->broadcast($bc['id']);
check('sent: one multicast, the broadcast says sent with its numbers', $r['ok'] && count($env6->line->sends('multicast')) === 1 && $bc['state'] === 'sent' && $bc['sent_count'] === 1, $bc);
check('a second send of the same broadcast is refused', Broadcasts::send($env6->ctx, $bc, $env6->now + 50)['error'] === 'state' && count($env6->line->sends('multicast')) === 1);

$all = $s6->putBroadcast(['account_id' => $ch, 'target' => 'all', 'templates' => [$tpl['id']]]);
Broadcasts::test($env6->ctx, $all, 'Suzuki');
$all = $s6->broadcast($all['id']);
check('"all" with nobody opted out uses LINE\'s broadcast', Broadcasts::usesBroadcastApi($all, Broadcasts::recipients($env6->ctx, $all)['opted_out']));
$s6->putFriend(['account_id' => $ch, 'opted_out' => true]);
check('"all" with an opt-out does not (a multicast keeps the opt-out)', !Broadcasts::usesBroadcastApi($all, Broadcasts::recipients($env6->ctx, $all)['opted_out']));
Broadcasts::send($env6->ctx, $all, $env6->now + 50);
check('so it was sent as a multicast to the 4 friends', count($env6->line->sends('broadcast')) === 0 && count(json_decode((string) $env6->line->sends('multicast')[1]['body'], true)['to']) === 4);

$later = $s6->putBroadcast(['account_id' => $ch, 'target' => 'tags', 'tags' => [7], 'templates' => [$tpl['id']], 'send_at' => $env6->now + 3600]);
Broadcasts::test($env6->ctx, $later, 'Suzuki');
$r = Broadcasts::send($env6->ctx, $s6->broadcast($later['id']), $env6->now + 50);
check('a time in the future: scheduled, nothing sent yet', $r['scheduled'] === true && $s6->broadcast($later['id'])['state'] === 'scheduled' && count($env6->line->sends('multicast')) === 2);
$env6->now += 3600 - 200;
check('cancel 200 seconds before: too late', Broadcasts::cancel($env6->ctx, $s6->broadcast($later['id'])) === 'too_late');
$env6->now += 200;
Broadcasts::runDue($env6->ctx, $env6->now + 50);
check('at its time the batch sends it', $s6->broadcast($later['id'])['state'] === 'sent' && count($env6->line->sends('multicast')) === 3);
$cancel = $s6->putBroadcast(['account_id' => $ch, 'target' => 'tags', 'tags' => [7], 'templates' => [$tpl['id']], 'send_at' => $env6->now + 3600]);
Broadcasts::test($env6->ctx, $cancel, 'Suzuki');
Broadcasts::send($env6->ctx, $s6->broadcast($cancel['id']), $env6->now + 50);
check('cancel an hour before: canceled', Broadcasts::cancel($env6->ctx, $s6->broadcast($cancel['id'])) === null && $s6->broadcast($cancel['id'])['state'] === 'canceled');
$env6->now += 7200;
Broadcasts::runDue($env6->ctx, $env6->now + 50);
check('a canceled one is not sent at its time', count($env6->line->sends('multicast')) === 3);

// the room of the month is asked before a broadcast
$env7 = new Env();
$env7->line->script['/v2/bot/message/quota'] = [['status' => 200, 'body' => ['type' => 'limited', 'value' => 200]]];
$env7->line->script['/v2/bot/message/quota/consumption'] = [['status' => 200, 'body' => ['totalUsage' => 200]]];
$tpl7 = $env7->store->putTemplate([]);
$env7->store->putFriend(['account_id' => $env7->account['id'], 'is_tester' => true, 'tags' => [1]]);
$b7 = $env7->store->putBroadcast(['account_id' => $env7->account['id'], 'tags' => [1], 'templates' => [$tpl7['id']], 'tested_at' => $env7->now]);
$b7['tested_hash'] = Broadcasts::hash($b7);
$env7->store->updateBroadcast($b7['id'], ['tested_hash' => $b7['tested_hash']]);
$r = Broadcasts::send($env7->ctx, $env7->store->broadcast($b7['id']), $env7->now + 50);
check('a full month: the broadcast is refused, nothing sent', $r['ok'] === false && $r['error'] === 'quota_exceeded' && count($env7->line->sends('multicast')) === 0);

// ---- no secret in the log, the stored rows or the errors ---------------------------------------
foreach ([$env, $env2, $env3, $env4, $env5, $env6, $env7] as $e) {
    $secrets = $e->store->secrets($e->account['id']);
    $words = array_filter([$secrets['secret'], $secrets['token'], 'STATELESS-TOKEN', 'SECRETVALUE', 'LONG-LIVED-TOKEN']);
    $kept = json_encode([$e->log, $e->store->t['messages'], $e->store->t['deliveries'], $e->store->t['events'], $e->store->t['broadcasts']], JSON_UNESCAPED_UNICODE);
    $found = array_values(array_filter($words, function ($w) use ($kept) {
        return strpos((string) $kept, (string) $w) !== false;
    }));
    check('no secret or token in the log, the messages or the other rows (' . $e->account['id'] . ')', count($found) === 0, $found);
}

done();
