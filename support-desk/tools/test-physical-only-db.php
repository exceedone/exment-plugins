<?php
// ExmentSupportDesk on tables that keep no JSON copy of their single values (Exment 8.0, physical
// only: the single values are only in the typed columns), in an Exment with ExmentSupportDesk set up
// (install-smoke runs it after smoke.php), from the root of the Exment:
//   php /path/to/support-desk/tools/test-physical-only-db.php
// A ticket is made, found, listed, filtered, sorted, changed and linked to a problem as the desk does.
// An Exment without physical-only tables (7.3, 8.0 before them), or a site whose desk tables keep the
// copy: "skip" (exit 0), unless SD_REQUIRE_PHYSICAL_ONLY=1. What the test makes is rolled back.
require getcwd() . '/vendor/autoload.php';
$app = require getcwd() . '/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

use Exceedone\Exment\Model\LoginUser;
use Exceedone\Exment\Model\Plugin;
use Exceedone\Exment\Model\System;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

$ok = 0; $bad = 0;
$check = function ($label, $cond, $extra = '') use (&$ok, &$bad) { echo ($cond ? 'OK  ' : 'NG  '), $label, $cond ? '' : "  $extra", "\n"; $cond ? $ok++ : $bad++; };
$require = in_array(strtolower(strval(getenv('SD_REQUIRE_PHYSICAL_ONLY'))), ['1', 'true', 'yes'], true);
$skip = function ($why) use ($require) { echo ($require ? 'NG  ' : 'skip: '), $why, "\n"; exit($require ? 1 : 0); };

$plugin = Plugin::where('plugin_name', 'ExmentSupportDesk')->first();
if (!$plugin) { echo "ExmentSupportDesk is not installed here\n"; exit(1); }
$plugin->requirePlugin();
$I = 'App\Plugins\ExmentSupportDesk\Its';
$Tickets = 'App\Plugins\ExmentSupportDesk\Tickets';
$Problems = 'App\Plugins\ExmentSupportDesk\Problems';
$Knowledge = 'App\Plugins\ExmentSupportDesk\Knowledge';
$Report = 'App\Plugins\ExmentSupportDesk\Report';
$Desk = 'App\Plugins\ExmentSupportDesk\Desk';
Auth::guard('admin')->setUser(LoginUser::query()->whereIn('base_user_id', (array) System::system_admin_users())->first());
if (!$I::isInstalled()) { echo "set up ExmentSupportDesk first\n"; exit(1); }
if (!class_exists('Exceedone\Exment\Services\Storage\ShadowlessQuery')) {
    $skip('this Exment has no physical-only tables');
}

$tables = [$I::T_TICKET, $I::T_MESSAGE, $I::T_CUSTOMER, $I::T_CONTACT, $I::T_CATEGORY, $I::T_SLA, $I::T_KNOWLEDGE, $I::T_ASSET, $I::T_PROBLEM];
$physical = [];
foreach ($tables as $t) {
    if ($I::table($t) !== null && $I::physicalOnly($t)) {
        $physical[] = $t;
    }
}
echo 'physical only: ', implode(', ', $physical) ?: '(none)', "\n";
if (!in_array($I::T_TICKET, $physical, true)) {
    $skip('the tickets of the desk keep the JSON copy on this site');
}
$check('every table of the desk is physical only', count($physical) === count($tables), implode(', ', array_diff($tables, $physical)));
$check('the key of a single value is its typed column', strpos($I::key($I::T_TICKET, 'status'), 'pcol_') === 0, $I::key($I::T_TICKET, 'status'));

$desk = (new ReflectionClass($Desk))->newInstanceWithoutConstructor();
$call = function ($name, ...$args) use ($desk) {
    $m = new ReflectionMethod($desk, $name);
    $m->setAccessible(true);
    return $m->invoke($desk, ...$args);
};
$ids = function ($q) { return array_map('intval', $q->pluck('id')->all()); };
$filters = function (array $f) {
    return $f + ['kw' => '', 'status' => [], 'priority' => [], 'channel' => [], 'category' => '', 'customer' => '', 'assignee' => '', 'tags' => '', 'tag_mode' => 'and', 'from' => '', 'to' => '', 'sort' => 'due'];
};

DB::beginTransaction();
try {
    $mark = 'physonly' . bin2hex(random_bytes(4));
    $ticket = $Tickets::create([
        'subject' => "Printer down $mark",
        'description' => 'The printer on the 3rd floor does not print.',
        'requester_email' => "$mark@example.com",
        'requester_name' => 'Physical Only',
        'priority' => 'urgent',
        'channel' => 'mail',
        'tags' => "printer, $mark",
    ], ['body' => "Hello, $mark in the message."]);
    $id = intval($ticket->id);
    $check('a ticket is made', $id > 0);

    // the row as stored: no single value in the JSON (the typed columns hold them)
    $raw = json_decode(strval(DB::table(getDBTableName($I::T_TICKET))->where('id', $id)->value('value')), true) ?: [];
    $check('the JSON of the row keeps no single value', !array_key_exists('subject', $raw) && !array_key_exists('status', $raw), json_encode($raw));
    $fresh = $Tickets::find($id);
    $check('the ticket reads its values', isset($fresh) && $fresh->getValue('subject') === "Printer down $mark" && strval(array_get($fresh->value, 'status')) === 'new');
    $no = strval(array_get($fresh->value, 'ticket_no'));
    $check('found by its number', $no !== '' && optional($Tickets::findByNo($no))->id == $id, "ticket_no '$no'");
    $loaded = $I::loadedValue($fresh);
    $check('the value it was loaded with has its single values', ($loaded['status'] ?? null) === 'new' && ($loaded['subject'] ?? null) === "Printer down $mark", json_encode($loaded));

    // the queues and the filters of the desk
    $check('in the queue "todo"', in_array($id, $ids($desk->queueQuery('todo')), true));
    $check('not in the queue "resolved"', !in_array($id, $ids($desk->queueQuery('resolved')), true));
    $check('in the queue "unassigned" (the whole list when the rules gave it an assignee)', in_array($id, $ids($desk->queueQuery(empty(array_get($fresh->value, 'assignee')) ? 'unassigned' : 'all')), true));
    foreach ([
        'a word of the subject' => ['kw' => $mark],
        'the status and the priority' => ['status' => ['new'], 'priority' => ['urgent']],
        'a tag' => ['tags' => $mark],
        'the customer' => ['customer' => strval(array_get($fresh->value, 'customer'))],
    ] as $label => $f) {
        if (($f['customer'] ?? null) === '') {
            continue;
        }
        $q = $desk->queueQuery('all');
        $call('applyFilters', $q, $filters($f));
        $check("filtered by $label", in_array($id, $ids($q), true));
    }
    $q = $desk->queueQuery('all');
    $call('applyFilters', $q, $filters(['priority' => ['low']]));
    $check('not found by another priority', !in_array($id, $ids($q), true));
    foreach (['priority', 'due', 'new'] as $sort) {
        $q = $desk->queueQuery('todo');
        $call('applySort', $q, $sort);
        $list = $ids($q);
        $check("sorted by $sort", in_array($id, $list, true));
        if ($sort === 'priority') {
            $first = $Tickets::find($list[0] ?? 0);
            $check('an urgent ticket comes first', isset($first) && strval(array_get($first->value, 'priority')) === 'urgent');
        }
    }

    // the messages, read with a select of some columns
    $messages = $I::table($I::T_MESSAGE)->getValueModel()->query()->withoutGlobalScope(\Exceedone\Exment\Model\CustomValueModelScope::class)
        ->where('parent_type', $I::T_TICKET)->where('parent_id', $id)->get($I::valueSelect($I::T_MESSAGE, ['id', 'parent_id', 'value']));
    $check('its message, read with some columns', $messages->count() === 1 && strpos(strval(array_get($messages->first()->value, 'body')), $mark) !== false);
    $check('its customer messages', count($Tickets::messages($fresh, true)) === 1);
    $q = $desk->queueQuery('all');
    $call('applyFilters', $q, $filters(['kw' => "$mark in the message"]));
    $check('found by a word of its message', in_array($id, $ids($q), true));

    // a change saved through Exment, then found by its new status
    $fresh->setValue(['status' => 'resolved']);
    $fresh->save();
    $check('found by its new status', in_array($id, $ids($desk->queueQuery('resolved')), true) && !in_array($id, $ids($desk->queueQuery('todo')), true));
    $after = $Tickets::find($id);
    $check('the rules of the desk ran on the save (resolved_at)', !empty(array_get($after->value, 'resolved_at')));

    // a problem: made from the ticket, found by its number, its tickets found
    if ($I::table($I::T_PROBLEM) !== null) {
        $problem = $Problems::createFrom($after);
        $pno = strval(array_get($Problems::find($problem->id)->value, 'problem_no'));
        $check('the problem is found by its number', $pno === '' || optional($Problems::findByNo($pno))->id == $problem->id, "problem_no '$pno'");
        $check('the tickets of the problem', in_array($id, array_map('intval', $Problems::tickets($problem)->pluck('id')->all()), true));
        $check('the list of the problems', count($Problems::listRows(true)) >= 1);
    }

    // the report of the month and the knowledge search run
    $report = $Report::build(date('Y-m'));
    $check('the report of the month', is_array($report));
    $check('the knowledge search', is_array($Knowledge::search('printer', false)) && is_array($Knowledge::popular(5)));
} catch (\Throwable $e) {
    $check('no error', false, get_class($e) . ': ' . $e->getMessage() . ' at ' . $e->getFile() . ':' . $e->getLine());
} finally {
    DB::rollBack();
}

echo "\n$ok ok, $bad failed\n";
exit($bad === 0 ? 0 : 1);
