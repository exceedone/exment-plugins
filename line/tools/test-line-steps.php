<?php
// ExmentLine: step messages (plain PHP, a store in memory, a fake LINE; nothing is sent to LINE):
//   php line/tools/test-line-steps.php
// - the time of a step: N minutes after; N days after at a time, in the channel's time zone;
//   moved out of the quiet hours (over midnight too)
// - a friend gets a step once: entering twice, planning twice and two batches at once send it once
// - a send whose answer was lost: taken again later with the same retry key (LINE: 409 = sent)
// - just before the send: blocked, opted out, a stop tag -> nothing sent, the scenario stops
// - the step's tags: required tags (else skipped), tags added after the send start their scenarios
// - a scenario that does not let a friend in twice

namespace LineTest;

require __DIR__ . '/line-test-lib.php';

use App\Plugins\ExmentLine\Schedule;
use App\Plugins\ExmentLine\Steps;

// ---- the time of a step ------------------------------------------------------
$tokyo = ['timezone' => 'Asia/Tokyo', 'quiet_from' => '21:00', 'quiet_to' => '09:00'];
$at = function (string $local, string $tz = 'Asia/Tokyo') {
    return (new \DateTimeImmutable($local, new \DateTimeZone($tz)))->getTimestamp();
};
$fmt = function (int $t, string $tz = 'Asia/Tokyo') {
    return (new \DateTimeImmutable('@' . $t))->setTimezone(new \DateTimeZone($tz))->format('Y-m-d H:i');
};
check('30 minutes after 12:00 is 12:30', $fmt(Schedule::sendAt($at('2026-03-02 12:00'), ['wait_kind' => 'minutes', 'wait_minutes' => 30], $tokyo)) === '2026-03-02 12:30');
check('30 minutes after 20:45 falls in the quiet hours: 09:00 the next day', $fmt(Schedule::sendAt($at('2026-03-02 20:45'), ['wait_kind' => 'minutes', 'wait_minutes' => 30], $tokyo)) === '2026-03-03 09:00');
check('at 03:00 (after midnight): 09:00 the same day', $fmt(Schedule::outOfQuiet($at('2026-03-03 03:00'), $tokyo)) === '2026-03-03 09:00');
check('at 09:00 exactly: not quiet', !Schedule::isQuiet($at('2026-03-03 09:00'), $tokyo));
check('at 20:59: not quiet', !Schedule::isQuiet($at('2026-03-03 20:59'), $tokyo));
check('quiet hours in one day (12:00-13:00): 12:30 moves to 13:00', $fmt(Schedule::outOfQuiet($at('2026-03-03 12:30'), ['quiet_from' => '12:00', 'quiet_to' => '13:00'] + $tokyo)) === '2026-03-03 13:00');
check('no quiet hours: as it is', Schedule::outOfQuiet($at('2026-03-03 23:30'), ['timezone' => 'Asia/Tokyo', 'quiet_from' => '', 'quiet_to' => '']) === $at('2026-03-03 23:30'));
check('2 days after at 10:00', $fmt(Schedule::sendAt($at('2026-03-02 15:00'), ['wait_kind' => 'days_at', 'wait_days' => 2, 'at_time' => '10:00'], $tokyo)) === '2026-03-04 10:00');
check('0 days after at 10:00, at 15:00: the next day', $fmt(Schedule::sendAt($at('2026-03-02 15:00'), ['wait_kind' => 'days_at', 'wait_days' => 0, 'at_time' => '10:00'], $tokyo)) === '2026-03-03 10:00');
check('the time of day is the channel\'s (New York), across the end of the month', $fmt(Schedule::sendAt($at('2026-03-31 20:00', 'America/New_York'), ['wait_kind' => 'days_at', 'wait_days' => 1, 'at_time' => '10:00:00'], ['timezone' => 'America/New_York']), 'America/New_York') === '2026-04-01 10:00');
check('across the change to summer time (New York, 8 March 2026)', $fmt(Schedule::sendAt($at('2026-03-07 10:00', 'America/New_York'), ['wait_kind' => 'days_at', 'wait_days' => 1, 'at_time' => '10:00'], ['timezone' => 'America/New_York']), 'America/New_York') === '2026-03-08 10:00');
check('a time zone that does not exist: Asia/Tokyo', Schedule::zone('Mars/Base')->getName() === 'Asia/Tokyo');

// ---- a scenario ---------------------------------------------------------------
$env = new Env($at('2026-03-02 10:00'));
$store = $env->store;
$ch = $env->channel['id'];
$t1 = $store->putTemplate(['text' => '1 通目 {name}']);
$t2 = $store->putTemplate(['text' => '2 通目']);
$t3 = $store->putTemplate(['text' => '3 通目']);
$sc = $store->putScenario(['channel_id' => $ch, 'trigger' => 'follow', 'stop_tags' => [99]]);
$s1 = $store->putStep(['scenario_id' => $sc['id'], 'order' => 1, 'wait_minutes' => 10, 'templates' => [$t1['id']], 'add_tags' => [50]]);
$s2 = $store->putStep(['scenario_id' => $sc['id'], 'order' => 2, 'wait_minutes' => 60, 'templates' => [$t2['id']], 'require_tags' => [51]]);
$s3 = $store->putStep(['scenario_id' => $sc['id'], 'order' => 3, 'wait_minutes' => 60, 'templates' => [$t3['id']]]);
$tagScenario = $store->putScenario(['channel_id' => $ch, 'trigger' => 'tag', 'start_tag' => 50]);
$store->putStep(['scenario_id' => $tagScenario['id'], 'order' => 1, 'wait_minutes' => 1440, 'templates' => [$t3['id']]]);

$friend = $store->putFriend(['channel_id' => $ch, 'display_name' => 'Jiro']);
$id = Steps::enroll($env->ctx, $friend, $sc);
check('a friend enters a scenario', $id !== null && count($store->t['deliveries']) === 1);
check('entering again while in it: no', Steps::enroll($env->ctx, $friend, $sc) === null && count($store->t['enrollments']) === 1);
$store->updateEnrollment($id, ['step_order' => 0]);
check('a second plan of step 1 (as after a crash): no new row (friend, step, round is unique)',Steps::planNext($env->ctx, $id, $env->now) === null && count($store->t['deliveries']) === 1);
$d1 = array_values($store->t['deliveries'])[0];
check('step 1 is planned 10 minutes later', $d1['send_at'] === $env->now + 600 && $d1['step_id'] === $s1['id']);

check('before its time nothing is sent', Steps::runDue($env->ctx, $env->now + 50) === 0 && count($env->line->sends('push')) === 0);
$env->now += 600;
// two batches at the same moment: the rows are taken by one only
$first = $store->claimDeliveries($env->now, 20);
$second = $store->claimDeliveries($env->now, 20);
check('two batches at once: the second takes nothing', count($first) === 1 && count($second) === 0);
foreach ($first as $d) {
    Steps::sendOne($env->ctx, $d);
}
check('step 1 sent once, with the name', count($env->line->sends('push')) === 1 && strpos((string) $env->line->sends('push')[0]['body'], '1 通目 Jiro') !== false);
check('the push used the retry key of the delivery', $env->line->sends('push')[0]['headers']['X-Line-Retry-Key'] === $d1['retry_key']);
check('step 1 is sent', $store->delivery($d1['id'])['state'] === 'sent');
check('the step\'s tag is added', in_array(50, $store->friend($friend['id'])['tags'], true));
check('the tag started its scenario', count($store->enrollments($friend['id'], $tagScenario['id'])) === 1);
check('a third batch sends nothing more', Steps::runDue($env->ctx, $env->now + 50) === 0 && count($env->line->sends('push')) === 1);

// step 2 needs tag 51: skipped, step 3 planned
$env->now += 3600;
Steps::runDue($env->ctx, $env->now + 50);
$d2 = null;
foreach ($store->t['deliveries'] as $d) {
    if ($d['step_id'] === $s2['id']) {
        $d2 = $d;
    }
}
check('step 2 (tag 51 needed): skipped, not sent', isset($d2) && $d2['state'] === 'skipped' && count($env->line->sends('push')) === 1);
$d3 = null;
foreach ($store->t['deliveries'] as $d) {
    if ($d['step_id'] === $s3['id']) {
        $d3 = $d;
    }
}
check('step 3 planned an hour after the skip', isset($d3) && $d3['send_at'] === $env->now + 3600);

// the answer of the send of step 3 is lost: the row stays "sending", taken again after 10 minutes
$env->now += 3600;
$env->line->script['/v2/bot/message/push'] = [['status' => 409, 'headers' => ['x-line-accepted-request-id' => 'step3']]];
$claimed = $store->claimDeliveries($env->now, 20);
check('step 3 taken (and the worker "dies" before sending)', count($claimed) === 1);
check('taken again before 10 minutes: no', count($store->claimDeliveries($env->now + 300, 20)) === 0);
$again = $store->claimDeliveries($env->now + 601, 20);
check('taken again after 10 minutes', count($again) === 1 && $again[0]['retry_key'] === $d3['retry_key']);
$env->now += 601;
Steps::sendOne($env->ctx, $again[0]);
check('LINE answers 409 to the same retry key: sent, not twice', $store->delivery($d3['id'])['state'] === 'sent' && $store->message($store->delivery($d3['id'])['message_id'])['accepted_before'] === true);
check('after the last step the friend is done', $store->enrollment($id)['state'] === 'done');
check('not allowed twice: no second entry after the end', Steps::enroll($env->ctx, $store->friend($friend['id']), $sc) === null);
$store->t['scenarios'][$sc['id']]['allow_reentry'] = true;
check('allowed twice: a second round', Steps::enroll($env->ctx, $store->friend($friend['id']), $store->scenario($sc['id'])) !== null && $store->enrollments($friend['id'], $sc['id'])[1]['round'] === 2);
unset($env->line->script['/v2/bot/message/push']);
Steps::stopFriend($env->ctx, $store->friend($friend['id']));

// ---- stops just before the send --------------------------------------------------
$stopCases = [
    'blocked' => ['state' => 'blocked'],
    'opted out' => ['opted_out' => true],
    'a stop tag' => ['tags' => [99]],
];
foreach ($stopCases as $name => $change) {
    $f = $store->putFriend(['channel_id' => $ch]);
    $e = Steps::enroll($env->ctx, $f, $store->scenario($sc['id']));
    $store->saveFriend($change + $store->friend($f['id']));
    $n = count($env->line->sends('push'));
    $env->now += 600;
    Steps::runDue($env->ctx, $env->now + 50);
    $d = null;
    foreach ($store->t['deliveries'] as $row) {
        if ($row['friend_id'] === $f['id']) {
            $d = $row;
        }
    }
    check("$name after the plan: nothing sent, the step canceled, the scenario stopped", count($env->line->sends('push')) === $n && $d['state'] === 'canceled' && $store->enrollment($e)['state'] === 'stopped');
}
$f = $store->putFriend(['channel_id' => $ch, 'opted_out' => true]);
check('an opted-out friend does not enter', Steps::enroll($env->ctx, $f, $store->scenario($sc['id'])) === null);
$f = $store->putFriend(['channel_id' => $ch]);
$e = Steps::enroll($env->ctx, $f, $store->scenario($sc['id']));
Steps::stopFriend($env->ctx, $f);
check('a block (stopFriend): the planned step canceled at once', $store->enrollment($e)['state'] === 'stopped' && end($store->t['deliveries'])['state'] === 'canceled');

// ---- the quiet hours just before the send, sending off --------------------------------
$env->now = $at('2026-03-05 20:55');
$store->t['channels'][$ch]['quiet_from'] = '21:00';
$store->t['channels'][$ch]['quiet_to'] = '09:00';
$f = $store->putFriend(['channel_id' => $ch]);
$e = Steps::enroll($env->ctx, $f, $store->scenario($sc['id']));
$d = end($store->t['deliveries']);
check('planned at 21:05 (in the quiet hours): moved to 09:00', $fmt($d['send_at']) === '2026-03-06 09:00');
$store->updateDelivery($d['id'], ['send_at' => $at('2026-03-05 21:05')]);
$env->now = $at('2026-03-05 21:05');
$n = count($env->line->sends('push'));
Steps::runDue($env->ctx, $env->now + 50);
check('due in the quiet hours (the hours changed after the plan): moved to 09:00, not sent', count($env->line->sends('push')) === $n && $fmt($store->delivery($d['id'])['send_at']) === '2026-03-06 09:00' && $store->delivery($d['id'])['state'] === 'scheduled');
$env->now = $at('2026-03-06 09:00');
$env->gate = 'send_off';
check('sending off: the batch takes nothing', Steps::runDue($env->ctx, $env->now + 50) === 0 && $store->delivery($d['id'])['state'] === 'scheduled');
$env->gate = null;
Steps::runDue($env->ctx, $env->now + 50);
check('sending on again: sent', $store->delivery($d['id'])['state'] === 'sent' && count($env->line->sends('push')) === $n + 1);

// ---- a full month: the step waits -------------------------------------------------------
$env2 = new Env($at('2026-03-02 10:00'));
$env2->line->script['/v2/bot/message/quota'] = [['status' => 200, 'body' => ['type' => 'limited', 'value' => 200]]];
$env2->line->script['/v2/bot/message/quota/consumption'] = [['status' => 200, 'body' => ['totalUsage' => 200]]];
$tp = $env2->store->putTemplate([]);
$sc2 = $env2->store->putScenario(['channel_id' => $env2->channel['id']]);
$env2->store->putStep(['scenario_id' => $sc2['id'], 'order' => 1, 'templates' => [$tp['id']]]);
$f2 = $env2->store->putFriend(['channel_id' => $env2->channel['id']]);
Steps::enroll($env2->ctx, $f2, $sc2);
Steps::runDue($env2->ctx, $env2->now + 50);
$d = end($env2->store->t['deliveries']);
check('no room in the month: not sent, tried again in an hour', count($env2->line->sends('push')) === 0 && $d['state'] === 'scheduled' && $d['send_at'] === $env2->now + 3600 && $d['error'] === 'quota_exceeded', $d);

done();
