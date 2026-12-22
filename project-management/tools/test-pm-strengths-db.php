<?php
// ExmentPM: strengths and assignment proposals on a real Exment.
//
//   - the feature off (as it is at first): no page, no link, no reading, nothing on the issue screen
//   - the numbers of each person and work type, from the history of real saves: finished, on time, the gap to
//     the estimate, put back; what is not counted (filed as done, a duplicate, a parent, a slip); handed back in
//     the same save; the same category name in two projects; not known yet below five
//   - who sees what, asked of the server: a member their own only, the manager the members of the projects they
//     manage and only the issues of those projects, somebody outside nothing, an administrator every project
//   - a proposal is one person with the reason and nobody else's name; No brings the next one and is kept with
//     its reason; Yes is an ordinary save (the history has it, by who answered; the person is told); never over an
//     assignee there is, never after somebody else's change, never without a Yes (the nightly fill neither)
//   - the queue, in its order, with "skip"
//   - reading on: only what changed, a deleted issue leaves, a cut history loses nothing
//
// Run inside a test Exment that has ExmentPM set up (install-smoke, docker-exment):
//   cd /path/to/exment && php /path/to/project-management/tools/test-pm-strengths-db.php
// Everything is made inside a transaction and rolled back.
require getcwd() . '/vendor/autoload.php';
$app = require getcwd() . '/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
\Exceedone\Exment\Middleware\Morph::defineMorphMap();

use App\Plugins\ExmentPM\IssueAutofill;
use App\Plugins\ExmentPM\PluginBatch;
use App\Plugins\ExmentPM\PmPortalController;
use App\Plugins\ExmentPM\PortalDefinition;
use App\Plugins\ExmentPM\PortalMembership;
use App\Plugins\ExmentPM\PortalSchema;
use App\Plugins\ExmentPM\PortalWorkDone;
use Exceedone\Exment\Model\CustomTable;
use Exceedone\Exment\Model\LoginUser;
use Exceedone\Exment\Model\System;
use Exceedone\Exment\Services\Features;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

$fail = 0;
function ok($cond, $label, $detail = '')
{
    global $fail;
    echo ($cond ? 'ok   ' : 'FAIL ') . $label . ($cond ? '' : '  -> ' . (is_string($detail) ? $detail : json_encode($detail, JSON_UNESCAPED_UNICODE))) . "\n";
    if (!$cond) {
        $fail++;
    }
}

// notices at once, not by a queue after the commit there is not
config(['cache.default' => 'array', 'exment.notify_mode' => 'sync', 'queue.default' => 'sync']);
$loginAs = function (int $userId) {
    \Auth::guard('admin')->login(LoginUser::where('base_user_id', $userId)->first());
    System::clearRequestSession();
};
// (a console run may not have built the plugin, which registers it)
PortalWorkDone::registerFeature();
$feature = function (bool $on) {
    Features::save([PortalWorkDone::FEATURE => ['enabled' => $on, 'role_groups' => null, 'menu' => true]]);
    System::clearCache();
};
/** A request to a method of the portal, as somebody: [status, data]. */
$ask = function (int $userId, string $method, array $args = [], array $input = [], string $verb = 'GET') use ($loginAs) {
    $loginAs($userId);
    \Illuminate\Support\Facades\Cache::flush();
    $request = \Illuminate\Http\Request::create('/', $verb, $input);
    $request->headers->set('Accept', 'application/json');
    app()->instance('request', $request);
    try {
        $response = app(PmPortalController::class)->{$method}($request, ...$args);
    } catch (HttpExceptionInterface $e) {
        return [$e->getStatusCode(), []];
    }

    return [$response->getStatusCode(), $response->getData(true)];
};
$def = PortalDefinition::config();
$projectTable = CustomTable::getEloquent($def['project_table']);
$issueTable = CustomTable::getEloquent($def['issue_table']);
$categoryTable = CustomTable::getEloquent($def['category_table']);
$is = $def['issue'];
$resolution = PortalSchema::ISSUE_COLUMNS['resolution'];

\DB::beginTransaction();
try {
    $loginAs(1);
    $group = \Exceedone\Exment\Model\RoleGroup::where('role_group_name', PortalSchema::ROLE_GROUP_MEMBER)->first();
    $person = function (string $name) use ($group) {
        $code = 'st' . substr(md5($name . microtime()), 0, 8);
        $u = CustomTable::getEloquent('user')->getValueModel();
        $u->setValue(['user_code' => $code, 'user_name' => $name, 'email' => $code . '@example.com']);
        $u->save();
        $login = new LoginUser();
        $login->base_user_id = $u->id;
        $login->password = bcrypt($code);
        $login->save();
        $member = new \Exceedone\Exment\Model\RoleGroupUserOrganization();
        $member->role_group_id = $group->id;
        $member->role_group_user_org_type = 'user';
        $member->role_group_target_id = $u->id;
        $member->save();

        return intval($u->id);
    };
    $boss = $person('ST Boss');
    $ann = $person('ST Ann');
    $ben = $person('ST Ben');
    $cat = $person('ST Cat');
    $out = $person('ST Outsider');
    System::clearRequestSession();
    System::clearCache();

    $makeProject = function (string $name, int $manager, array $members) use ($projectTable) {
        $p = $projectTable->getValueModel();
        $p->setValue(['name' => $name, 'project_code' => 'ST' . strtoupper(substr(md5($name . microtime()), 0, 6)), 'manager' => $manager, 'members' => $members, 'archived' => 0, 'subtasking' => 1, 'ai_assign' => 1]);
        $p->save();

        return $p;
    };
    $p = $makeProject('strengths P', $boss, [$ann, $ben, $cat]);
    // managed by somebody else: what Ann does here is none of the boss's business
    $q = $makeProject('strengths Q', 1, [$ann, $boss]);
    $rows = function (string $role, $project) use ($def) {
        return CustomTable::getEloquent($def[$role])->getValueModel()->newQueryWithoutScopes()
            ->where('parent_type', 'project')->where('parent_id', $project->id)->orderBy('id')->get();
    };
    $status = [];
    foreach ([$p, $q] as $project) {
        foreach ($rows('status_table', $project) as $row) {
            $status[$project->id][boolval(array_get($row->value, 'is_done')) ? 'done' : 'open'][] = strval($row->id);
        }
    }
    ok(count($status[$p->id]['open'] ?? []) > 0 && count($status[$p->id]['done'] ?? []) > 0, 'the statuses of a new project are there', $status);
    $category = function (string $name, $project, ?int $default = null) use ($categoryTable) {
        $c = $categoryTable->getValueModel();
        $c->setValue(array_filter(['name' => $name, 'project' => $project->id, PortalSchema::CATEGORY_COLUMNS['default_assignee'] => $default]));
        $c->save();

        return strval($c->id);
    };
    $screens = $category('Screens', $p);
    $screensQ = $category(' screens ', $q);
    $reports = $category('Reports', $p);
    $withDefault = $category('Default', $p, $cat);
    $duplicate = null;
    foreach (CustomTable::getEloquent($def['resolution_table'])->getValueModel()->newQueryWithoutScopes()->get() as $row) {
        if (array_get($row->value, 'name') === PortalDefinition::trans('schema.values.resolution.duplicate')) {
            $duplicate = strval($row->id);
        }
    }

    $today = now();
    $day = function (int $ago) use ($today) {
        return $today->copy()->subDays($ago)->format('Y-m-d');
    };
    // every save is dated: the times of the history are what is counted
    $dateFrom = intval(\DB::table('revisions')->max('id'));
    $dated = function ($issue, string $at) use ($issueTable, &$dateFrom) {
        \DB::table('revisions')->where('revisionable_type', $issueTable->table_name)->where('revisionable_id', $issue->id)
            ->where('id', '>', $dateFrom)->update(['created_at' => $at]);
        $dateFrom = intval(\DB::table('revisions')->max('id'));
    };
    $make = function ($project, array $value, int $ago) use ($issueTable, $status, $is, $dated, $day) {
        $issue = $issueTable->getValueModel();
        $issue->parent_type = 'project';
        $issue->parent_id = $project->id;
        $issue->setValue($value + [$is['subject'] => 'st', $is['status'] => $status[$project->id]['open'][0]]);
        $issue->save();
        $dated($issue, $day($ago) . ' 09:00:00');

        return $issue;
    };
    $change = function ($issue, array $value, int $ago, string $time = '10:00:00') use ($issueTable, $dated, $day) {
        // two changes in one second would be in the order of their numbers all the same
        $issue = $issueTable->getValueModel()->newQueryWithoutScopes()->find($issue->id);
        $issue->setValue($value)->save();
        $dated($issue, $day($ago) . ' ' . $time);

        return $issue;
    };
    $done = function ($issue, int $ago, array $more = [], string $time = '10:00:00') use ($change, $status, $is) {
        return $change($issue, [$is['status'] => $status[$issue->parent_id]['done'][0]] + $more, $ago, $time);
    };
    $as = function (...$ids) {
        return array_map('strval', $ids);
    };

    // ---- the work -----------------------------------------------------------------
    // Ann, Screens: 8 finished, 7 of them on time; the gaps +0, +50, +100 % and more
    foreach (range(1, 6) as $n) {
        $i = $make($p, [$is['category'] => [$screens], $is['assignees'] => $as($ann), $is['due'] => $day(10), $is['estimate'] => 2, $is['actual'] => 2 + ($n - 1) * 0.5], 30);
        $done($i, 12);
    }
    $late = $done($make($p, [$is['category'] => [$screens], $is['assignees'] => $as($ann), $is['due'] => $day(20)], 30), 15);
    // put back after two days, and finished again: one issue, two endings
    $again = $done($make($p, [$is['category'] => [$screens], $is['assignees'] => $as($ann), $is['due'] => $day(5)], 30), 14);
    $change($again, [$is['status'] => $status[$p->id]['open'][0]], 12);
    $done($again, 8);
    // not counted: filed as done, a duplicate, a parent (its child counts), a slip put right in ten minutes
    $make($p, [$is['category'] => [$screens], $is['assignees'] => $as($ann), $is['status'] => $status[$p->id]['done'][0]], 9);
    ok($duplicate !== null, 'the reason "duplicate" is there');
    $done($make($p, [$is['category'] => [$screens], $is['assignees'] => $as($ann)], 30), 9, [$resolution => $duplicate]);
    $parent = $make($p, [$is['category'] => [$reports], $is['assignees'] => $as($ann)], 30);
    $done($make($p, [$is['category'] => [$reports], $is['assignees'] => $as($ben), $is['parent'] => $parent->id], 30), 9);
    $done($parent, 9);
    $slip = $done($make($p, [$is['category'] => [$reports], $is['assignees'] => $as($ann), $is['due'] => $day(1)], 30), 7);
    $change($slip, [$is['status'] => $status[$p->id]['open'][0]], 7, '10:10:00');
    // finished and handed back to the boss in one save: Ben's work
    $done($make($p, [$is['category'] => [$reports], $is['assignees'] => $as($ben), $is['due'] => $day(1)], 30), 6, [$is['assignees'] => $as($boss)]);
    // given to Ben after the due date: finished, but the lateness is not his
    $given = $make($p, [$is['category'] => [$reports], $is['assignees'] => $as($ann), $is['due'] => $day(20)], 30);
    $change($given, [$is['assignees'] => $as($ben)], 10);
    $done($given, 6);
    // two assignees: one each, no hours
    $done($make($p, [$is['category'] => [$reports], $is['assignees'] => $as($ann, $ben), $is['estimate'] => 1, $is['actual'] => 9], 30), 5);
    // too long ago
    $done($make($p, [$is['category'] => [$screens], $is['assignees'] => $as($ben)], 800), 700);
    // Ann in the project of somebody else, the category with the same name
    $done($make($q, [$is['category'] => [$screensQ], $is['assignees'] => $as($ann), $is['due'] => $day(1)], 30), 4);
    // Cat: two finished without a category (counted by their issue type): the line on categories
    $done($make($p, [$is['assignees'] => $as($cat)], 30), 6);
    $done($make($p, [$is['assignees'] => $as($cat)], 30), 5);
    // open now: Ben 3, one overdue
    $make($p, [$is['assignees'] => $as($ben), $is['due'] => $day(3)], 9);
    $make($p, [$is['assignees'] => $as($ben)], 9);
    $make($p, [$is['assignees'] => $as($ben)], 9);

    // ---- off, as it is at first -------------------------------------------------------
    $feature(false);
    ok(!PortalWorkDone::enabled(), 'off at first');
    foreach (['strengthsData' => [], 'strengthsIssues' => [], 'strengthsQueue' => [], 'issueProposal' => [$p->id, $parent->id], 'postIssueProposal' => [$p->id, $parent->id]] as $method => $args) {
        list($code) = $ask($boss, $method, $args);
        ok($code === 404, 'off: ' . $method . ' answers 404', strval($code));
    }
    $loginAs($boss);
    $bar = function () {
        return (function () {
            return $this->topbarData(null, null);
        })->call(app(PmPortalController::class));
    };
    ok($bar()['strengths_url'] === '', 'off: no link in the bar');
    ok(PortalWorkDone::batchDue() === false && \DB::table(PortalWorkDone::DONE)->whereIn('user_id', [$ann, $ben])->count() === 0, 'off: the batch reads nothing, nothing was copied');
    $payload = function ($project) {
        System::clearRequestSession();

        return (function ($project) {
            return $this->wholePayload($project)[0];
        })->call(app(PmPortalController::class), $project);
    };
    ok(empty($payload($p)['proposals']), 'off: the issue screen does not ask');

    // ---- on ------------------------------------------------------------------------------
    $feature(true);
    ok(PortalWorkDone::enabled(), 'on');
    $loginAs($boss);
    ok($bar()['strengths_url'] !== '' && !empty($payload($p)['proposals']), 'on: the link, and the issue screen asks for the manager');
    $loginAs($ann);
    ok(empty($payload($p)['proposals']), 'the issue screen of a member does not ask');
    \DB::table(PortalWorkDone::MARKS)->delete();
    \DB::table(PortalWorkDone::DONE)->delete();
    ok(PortalWorkDone::batchDue(), 'the first reading is due for the batch');
    ok(PortalWorkDone::refresh(0) === false && !PortalWorkDone::ready(), 'out of time: goes on the next time');
    $turns = 0;
    while (!PortalWorkDone::refresh(5) && $turns++ < 200);
    ok(PortalWorkDone::ready() && !PortalWorkDone::batchDue(), 'read to its end: not due again tonight', $turns);

    // the numbers, for the manager: worked out by hand above
    list($code, $j) = $ask($boss, 'strengthsData', [], ['who' => 'members', 'days' => 180]);
    ok($code === 200, 'the manager sees the members', $code);
    $names = array_column($j['people'], 'n');
    ok($names === ['ST Ann', 'ST Ben', 'ST Boss', 'ST Cat'], 'the people of the managed project, by name', $names);
    $kind = array_flip(array_column($j['kinds'], 'l'));
    $cell = function (string $who, string $label) use ($j, $names, $kind) {
        return $j['people'][array_search($who, $names, true)]['cells'][$kind[$label] ?? -1] ?? null;
    };
    $c = $cell('ST Ann', 'Screens');
    ok($c !== null && $c['n'] === 8 && $c['due_n'] === 8 && $c['due_ok'] === 7 && $c['on_time'] === 88, 'Ann, Screens: 8 finished, 7 of 8 on time = 88%', $c);
    ok($c['ends'] === 9 && $c['back'] === 1 && $c['reopened'] === 11, 'Ann, Screens: 1 of 9 endings put back = 11%', $c);
    ok($c['gap_n'] === 6 && $c['gap'] === 63, 'Ann, Screens: the middle of 0, 25, 50, 75, 100, 125% = 63%', $c);
    $c = $cell('ST Ann', 'Reports');
    ok($c !== null && $c['n'] === 1 && $c['on_time'] === null && $c['gap'] === null && $c['reopened'] === null, 'Ann, Reports: 1 (with Ben), not known yet; no parent, no slip', $c);
    $c = $cell('ST Ben', 'Reports');
    ok($c !== null && $c['n'] === 4 && $c['due_n'] === 1 && $c['due_ok'] === 1 && $c['gap_n'] === 0, 'Ben, Reports: the child, the one handed back, the one got late (not counted as late), the one of two', $c);
    ok($cell('ST Ben', 'Screens') === null && $cell('ST Boss', 'Reports') === null, 'nothing from before the period, nothing for who it was handed back to');
    $row = $j['people'][array_search('ST Ben', $names, true)];
    ok($row['open'] === 3 && $row['late'] === 1, 'Ben: 3 open, 1 overdue', $row);
    ok($j['has_gap'] === true, 'the gap to the estimate is shown: Ann has 6 with hours', $j['has_gap']);
    ok($j['by_type'] === false, 'most of the finished issues of the members have a category: no line on categories', $j['by_type']);
    ok(PortalWorkDone::gapKnown($issueTable, $projectTable->table_name, now()->addDay()->format('Y-m-d')) === false, 'nothing with hours since tomorrow: no gap anywhere');
    list(, $jCat) = $ask($cat, 'strengthsData');
    ok($jCat['by_type'] === true && $jCat['people'][0]['all']['n'] === 2, 'Cat: both finished by the issue type: the line on categories', $jCat);
    ok($jCat['has_gap'] === true, 'the gap is shown for the whole site, also to Cat, who has no hours', $jCat['has_gap']);
    list(, $j90) = $ask($boss, 'strengthsData', [], ['who' => 'members', 'days' => 7]);
    ok($j90['days'] === 180, 'a period that is not offered: the usual one');

    // ---- who sees what -------------------------------------------------------------------
    list($code, $mine) = $ask($ann, 'strengthsData');
    ok($code === 200 && array_column($mine['people'], 'n') === ['ST Ann'], 'a member sees their own numbers only', $mine);
    ok($mine['people'][0]['all']['n'] === 10, 'their own in every project they can open, the two "Screens" one work type', [$mine['people'][0]['all'], array_column($mine['kinds'], 'l')]);
    ok(count(array_filter(array_column($mine['kinds'], 'l'), function ($l) {
        return strtolower(trim($l)) === 'screens';
    })) === 1, 'the same name in two projects is one work type');
    foreach ([[$ann, 'a member'], [$out, 'somebody outside']] as [$id, $who]) {
        list($code) = $ask($id, 'strengthsData', [], ['who' => 'members']);
        ok($code === 403, $who . ' does not see the members', $code);
        list($code) = $ask($id, 'strengthsIssues', [], ['who' => 'members', 'user' => $ben]);
        ok($code === 403, $who . ' does not see the issues of another person', $code);
        list($code) = $ask($id, 'strengthsIssues', [], ['who' => 'me', 'user' => $ben]);
        ok($code === 403, $who . ' neither by asking for their own', $code);
        list($code) = $ask($id, 'strengthsQueue');
        ok($code === 403, $who . ' has no queue', $code);
    }
    list(, $none) = $ask($out, 'strengthsData');
    ok(count($none['people']) === 1 && $none['people'][0]['all'] === null, 'somebody outside: their own row, empty', $none);
    list($code, $list) = $ask($boss, 'strengthsIssues', [], ['who' => 'members', 'user' => $ann, 'kind' => $j['kinds'][$kind['Screens']]['k'], 'days' => 180]);
    ok($code === 200 && count($list['issues']) === 8 && count(array_unique(array_column($list['issues'], 'project'))) === 1, 'the issues behind a cell, of the managed project only', $list);
    list($code) = $ask($boss, 'strengthsIssues', [], ['who' => 'members', 'user' => $out]);
    ok($code === 403, 'the manager does not see somebody who is on none of their projects', $code);
    list(, $all) = $ask(1, 'strengthsData', [], ['who' => 'members']);
    $allNames = array_column($all['people'], 'n');
    $annAll = $all['people'][array_search('ST Ann', $allNames, true)]['all'];
    ok(in_array('ST Ben', $allNames, true) && $annAll['n'] === 10, 'an administrator, who may edit every project: the members of all of them', $annAll);

    // ---- a proposal: one person, the reason -------------------------------------------------
    $free = $make($p, [$is['category'] => [$screens], $is['due'] => $day(-5), $is['subject'] => 'free'], 1);
    list($code) = $ask($ann, 'issueProposal', [$p->id, $free->id]);
    ok($code === 403, 'a member is not shown a proposal', $code);
    list($code) = $ask($out, 'issueProposal', [$p->id, $free->id]);
    ok($code === 403 || $code === 404, 'somebody outside neither', $code);
    list($code) = $ask($ann, 'postIssueProposal', [$p->id, $free->id], ['answer' => 'yes', 'user' => $ann], 'POST');
    ok($code === 403, 'and cannot answer one', $code);
    list($code, $j1) = $ask($boss, 'issueProposal', [$p->id, $free->id]);
    ok($code === 200 && ($j1['proposal']['user'] ?? null) === $ann, 'Screens: Ann, who did it eight times', $j1);
    $why = implode(' / ', $j1['proposal']['why'] ?? []);
    ok(strpos($why, '8') !== false && strpos($why, '88%') !== false, 'the reason holds the numbers', $why);
    ok(strpos(strval($j1['proposal']['why'][0] ?? ''), '88%') === false && strpos(strval($j1['proposal']['why'][1] ?? ''), '88%') !== false, 'what is open now first, then the work done before', $j1['proposal']['why']);
    ok(strpos(json_encode($j1), 'ST Ben') === false && strpos(json_encode($j1), 'ST Cat') === false && count($j1['proposal']) === 4, 'nobody else is in the answer', $j1);
    $now = function ($issue) use ($issueTable, $is) {
        return PortalMembership::ids(array_get($issueTable->getValueModel()->newQueryWithoutScopes()->find($issue->id)->value, $is['assignees']));
    };
    ok($now($free) === [], 'nothing is assigned by proposing');

    // No, with a reason: the next person, and it is kept
    list($code, $j2) = $ask($boss, 'postIssueProposal', [$p->id, $free->id], ['answer' => 'no', 'user' => $ann, 'reason' => 'busy'], 'POST');
    ok($code === 200 && !in_array($j2['proposal']['user'] ?? $ann, [$ann], true), 'No: the next person', $j2);
    $kept = \DB::table(PortalWorkDone::ANSWERS)->where('issue_id', $free->id)->first();
    ok($kept->answer === 'no' && $kept->reason === 'busy' && intval($kept->user_id) === $ann && intval($kept->created_user_id) === $boss && strpos(strval($kept->basis), '"n":8') !== false, 'the No is kept: who, why, by whom, the numbers', (array) $kept);
    ok($now($free) === [], 'a No assigns nobody');
    list(, $j3) = $ask($boss, 'issueProposal', [$p->id, $free->id]);
    ok(($j3['proposal']['user'] ?? null) === $j2['proposal']['user'], 'opened again: still the next one, not the one refused', $j3);
    // "for training": who has done the least of it (nobody but Ann did: who has the least open)
    list(, $j4) = $ask($boss, 'postIssueProposal', [$p->id, $free->id], ['answer' => 'no', 'user' => $j3['proposal']['user'], 'reason' => 'no such reason'], 'POST');
    ok(\DB::table(PortalWorkDone::ANSWERS)->where('issue_id', $free->id)->orderBy('id', 'desc')->first()->reason === null, 'a reason that is not offered is none');
    $seen = [$ann, $j3['proposal']['user']];
    while (($j4['proposal'] ?? null) !== null && count($seen) < 10) {
        $seen[] = $j4['proposal']['user'];
        list(, $j4) = $ask($boss, 'postIssueProposal', [$p->id, $free->id], ['answer' => 'no', 'user' => $j4['proposal']['user']], 'POST');
    }
    sort($seen);
    $everybody = [$boss, $ann, $ben, $cat];
    sort($everybody);
    ok($seen === $everybody && $j4['ok'] === true, 'each member once, then nobody left', [$seen, $j4]);
    ok($now($free) === [], 'after every No: still nobody assigned');

    // Yes: an ordinary save
    $two = $make($p, [$is['category'] => [$screens]], 1);
    list(, $j5) = $ask($boss, 'issueProposal', [$p->id, $two->id]);
    if ($j5['proposal']['user'] === $boss) {
        // (nobody is told of what they did themselves: somebody else for this check)
        list(, $j5) = $ask($boss, 'postIssueProposal', [$p->id, $two->id], ['answer' => 'no', 'user' => $boss], 'POST');
    }
    list($code) = $ask($boss, 'postIssueProposal', [$p->id, $two->id], ['answer' => 'yes', 'user' => $out, 'updated_at' => $j5['proposal']['updated_at']], 'POST');
    ok($code === 400 && $now($two) === [], 'a Yes for somebody who is not on the project is refused', $code);
    list($code) = $ask($boss, 'postIssueProposal', [$p->id, $two->id], ['answer' => 'yes', 'user' => $j5['proposal']['user'], 'updated_at' => '2001-01-01 00:00:00'], 'POST');
    ok($code === 409 && $now($two) === [], 'a Yes after somebody else\'s change is refused', $code);
    list($code) = $ask($boss, 'postIssueProposal', [$p->id, $two->id], ['answer' => 'maybe', 'user' => $ben], 'POST');
    ok($code === 400, 'neither yes nor no: refused', $code);
    $bells = \DB::table('notify_navbars')->where('target_user_id', $j5['proposal']['user'])->count();
    list($code, $j6) = $ask($boss, 'postIssueProposal', [$p->id, $two->id], ['answer' => 'yes', 'user' => $j5['proposal']['user'], 'updated_at' => $j5['proposal']['updated_at']], 'POST');
    ok($code === 200 && ($j6['assigned']['id'] ?? null) === $j5['proposal']['user'] && $now($two) === [$j5['proposal']['user']], 'Yes: assigned', $j6);
    $last = \DB::table('revisions')->where('revisionable_type', $issueTable->table_name)->where('revisionable_id', $two->id)->orderBy('id', 'desc')->first();
    ok(intval($last->create_user_id) === $boss && PortalMembership::ids(array_get(json_decode(strval($last->new_value), true), $is['assignees'])) === [$j5['proposal']['user']], 'the history has it, by who answered', (array) $last);
    ok(\DB::table('notify_navbars')->where('target_user_id', $j5['proposal']['user'])->count() > $bells, 'the person is told, as with every save');
    list($code) = $ask($boss, 'postIssueProposal', [$p->id, $two->id], ['answer' => 'yes', 'user' => $ben], 'POST');
    ok($code === 409 && $now($two) === [$j5['proposal']['user']], 'never over an assignee there is', $code);
    list(, $j7) = $ask($boss, 'issueProposal', [$p->id, $two->id]);
    ok(!empty($j7['off']), 'an assigned issue has no proposal', $j7);
    list(, $j8) = $ask($boss, 'issueProposal', [$p->id, $parent->id]);
    ok(!empty($j8['off']), 'nor a finished one', $j8);

    // the category's default assignee first
    $three = $make($p, [$is['category'] => [$withDefault]], 1);
    list(, $j9) = $ask($boss, 'issueProposal', [$p->id, $three->id]);
    ok(($j9['proposal']['user'] ?? null) === $cat && in_array(PortalDefinition::trans('strengths.why_default'), $j9['proposal']['why'], true), 'the default assignee of the category first, said so', $j9);

    // the nightly fill leaves the assignee to a person while the feature is on
    $loginAs(1);
    $fill = (new IssueAutofill())->applyEmpty($p, $issueTable->getValueModel()->find($three->id), 'batch', true);
    ok($fill['rule'] === [], 'on: the nightly fill does not assign', $fill);
    $feature(false);
    $fill = (new IssueAutofill())->applyEmpty($p, $issueTable->getValueModel()->find($three->id), 'batch', true);
    ok($fill['rule'] === [$is['assignees']], 'off: it does, as before', $fill);
    $feature(true);

    // ---- the queue ------------------------------------------------------------------------------
    list($code, $k) = $ask($boss, 'strengthsQueue');
    ok($code === 200 && ($k['issue']['id'] ?? null) === intval($free->id) && $k['left'] === 2, 'the queue: the one with a due date first, 2 left', $k);
    ok(($k['proposal'] ?? null) === null, 'everybody was refused for it: nobody is proposed', $k);
    list(, $k) = $ask($boss, 'strengthsQueue', [], ['skip' => $free->id]);
    ok(($k['issue']['id'] ?? null) === intval($three->id) && ($k['proposal']['user'] ?? null) === $cat, 'skipped: the next one, with its proposal', $k);
    list(, $k) = $ask($boss, 'strengthsQueue', [], ['skip' => $free->id . ',' . $three->id]);
    ok($k['issue'] === null && $k['left'] === 0, 'then none', $k);

    // ---- reading on -------------------------------------------------------------------------------
    $mark = PortalWorkDone::mark()['id'];
    $done($two, 0);
    ok(PortalWorkDone::refresh(20) && PortalWorkDone::mark()['id'] > $mark, 'reads on from the mark');
    list(, $j) = $ask($boss, 'strengthsData', [], ['who' => 'members']);
    $total = array_sum(array_column(array_column($j['people'], 'all'), 'n'));
    $count = \DB::table(PortalWorkDone::DONE)->count();
    PortalWorkDone::refresh(20);
    ok(\DB::table(PortalWorkDone::DONE)->count() === $count, 'read again: no row twice', $count);
    // the history is cut (Exment keeps 100 changes an issue): what was copied stays
    $firstEnd = \DB::table(PortalWorkDone::DONE)->where('issue_id', $again->id)->orderBy('revision_id')->first();
    \DB::table('revisions')->where('revisionable_type', $issueTable->table_name)->where('revisionable_id', $again->id)->where('id', '<=', $firstEnd->revision_id)->delete();
    $change($again, [$is['subject'] => 'renamed'], 0);
    PortalWorkDone::refresh(20);
    ok(\DB::table(PortalWorkDone::DONE)->where('issue_id', $again->id)->count() === 2, 'a cut history loses nothing already copied');
    // deleted: gone from the numbers
    $issueTable->getValueModel()->find($late->id)->delete();
    list(, $j) = $ask($boss, 'strengthsData', [], ['who' => 'members']);
    ok(array_sum(array_column(array_column($j['people'], 'all'), 'n')) === $total - 1, 'a deleted issue is not counted', [$total, $j]);

    // an archived project has no queue and no answers
    $loginAs($boss);
    $projectTable->getValueModel()->find($p->id)->setValue(['archived' => 1])->save();
    list(, $k) = $ask($boss, 'strengthsQueue');
    ok(($k['issue'] ?? null) === null, 'an archived project has no queue', $k);
    list($code) = $ask($boss, 'postIssueProposal', [$p->id, $three->id], ['answer' => 'yes', 'user' => $cat], 'POST');
    ok($code === 403 && $now($three) === [], 'and takes no Yes', $code);
} catch (\Throwable $e) {
    ok(false, 'the check ran', get_class($e) . ': ' . $e->getMessage() . ' @ ' . $e->getFile() . ':' . $e->getLine());
} finally {
    \DB::rollBack();
}

echo $fail ? "FAILED: {$fail}\n" : "all ok\n";
exit($fail ? 1 : 0);
