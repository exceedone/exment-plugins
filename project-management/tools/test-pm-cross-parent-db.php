<?php
// ExmentPM: a parent issue in another project, through the real saves.
//
// Run inside a test Exment that has ExmentPM set up (docker-exment):
//   cd /path/to/exment && php /path/to/project-management/tools/test-pm-cross-parent-db.php
// A child in project B under a parent in project A is saved (the switch cross_parent is on by
// default and when empty), refused when B turns it off, refused when the user may not open A, a
// loop across the projects is still refused; the issue screen of the parent lists the child of the
// other project with its key, and hides it from a user who may not open B. Everything is made
// inside a transaction and rolled back.
require getcwd() . '/vendor/autoload.php';
$app = require getcwd() . '/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
\Exceedone\Exment\Middleware\Morph::defineMorphMap();
use App\Plugins\ExmentPM\PortalDefinition;
use App\Plugins\ExmentPM\PortalRules;
use Exceedone\Exment\Model\CustomTable;
use Exceedone\Exment\Model\LoginUser;
use Exceedone\Exment\Model\System;
use Illuminate\Validation\ValidationException;

$fail = 0;
function ok($cond, $label, $detail = '')
{
    global $fail;
    echo ($cond ? 'ok   ' : 'FAIL ') . $label . ($cond ? '' : '  -> ' . $detail) . "\n";
    if (!$cond) {
        $fail++;
    }
}
function trySave($model): ?string
{
    try {
        $model->save();
        return null;
    } catch (ValidationException $e) {
        return implode(' / ', \Illuminate\Support\Arr::flatten($e->errors()));
    }
}
$loginAs = function (int $userId) {
    \Auth::guard('admin')->login(LoginUser::where('base_user_id', $userId)->first());
    System::clearRequestSession();
};
$loginAs(1);
$def = PortalDefinition::config();
$issueTable = strval(array_get($def, 'issue_table'));
$parentCol = strval(array_get($def, 'issue.parent', 'parent_issue'));
$projectTable = CustomTable::getEloquent('project');
$hasSwitch = \Exceedone\Exment\Model\CustomColumn::getEloquent('cross_parent', $projectTable) !== null;
ok($hasSwitch, 'schema 32: the project has the switch cross_parent');

\DB::beginTransaction();
try {
    $makeProject = function (string $name, array $more = []) use ($projectTable) {
        $p = $projectTable->getValueModel();
        $p->setValue(array_merge(['name' => $name, 'project_code' => 'XP' . strtoupper(substr(md5($name . microtime()), 0, 5)), 'manager' => 1, 'members' => [1], 'archived' => 0, 'subtasking' => 1, 'cross_parent' => 1], $more));
        $p->save();
        return $p;
    };
    $own = function (string $table, $projectId) {
        $t = CustomTable::getEloquent($table);
        $row = $t ? $t->getValueModel()->newQueryWithoutScopes()->where('parent_type', 'project')->where('parent_id', $projectId)->orderBy('id')->first() : null;
        return $row ? strval($row->id) : null;
    };
    $make = function (string $subject, $projectId, ?int $parent = null) use ($own, $issueTable, $parentCol) {
        $issue = CustomTable::getEloquent($issueTable)->getValueModel();
        $issue->parent_type = 'project';
        $issue->parent_id = $projectId;
        $issue->setValue(array_merge(array_filter(['status' => $own('pm_status', $projectId), 'issue_type' => $own('pm_issue_type', $projectId)]), ['subject' => $subject], $parent ? [$parentCol => $parent] : []));
        $error = trySave($issue);
        return [$error === null ? intval($issue->id) : null, $error];
    };
    $a = $makeProject('cross parent A');
    $b = $makeProject('cross parent B');
    [$pa] = $make('parent in A', $a->id);
    ok($pa !== null, 'the parent is saved in A');

    [$kb, $err] = $make('child in B', $b->id, $pa);
    ok($kb !== null, 'a child in B under the parent in A is saved (on by default)', strval($err));

    // no value at all is on too: a project made before the column was added (schema 32)
    $db = getDBTableName($projectTable);
    $raw = (array) json_decode(strval(\DB::table($db)->where('id', $b->id)->value('value')), true);
    unset($raw['cross_parent']);
    \DB::table($db)->where('id', $b->id)->update(['value' => json_encode($raw)]);
    \Exceedone\Exment\Model\System::clearRequestSession();
    ok(PortalRules::crossParentEnabled($def, $b->id) === true, 'a project without the value: on');
    [$kb2, $err] = $make('child 2 in B', $b->id, $pa);
    ok($kb2 !== null, 'and a child is saved there', strval($err));
    $b = $projectTable->getValueModel()->newQueryWithoutScopes()->find($b->id);

    // B turns it off
    $b->setValue('cross_parent', '0')->save();
    [$none, $err] = $make('child 3 in B', $b->id, $pa);
    ok($none === null && $err === PortalDefinition::trans('rules.parent_other_project'), 'off: refused, saying so', strval($err));
    $b->setValue('cross_parent', '1')->save();

    // a loop across the projects
    $parentInA = CustomTable::getEloquent($issueTable)->getValueModel()->newQueryWithoutScopes()->find($pa);
    $parentInA->setValue($parentCol, $kb);
    $err = trySave($parentInA);
    ok($err === PortalDefinition::trans('rules.parent_loop'), 'a loop across the projects is refused', strval($err));

    // the issue screen of the parent: the child of B, with its key
    $controller = app(\App\Plugins\ExmentPM\PmPortalController::class);
    $rel = (function ($project, $issue) {
        return $this->crossProjectRelatives($project, $issue);
    })->call($controller, $a, CustomTable::getEloquent($issueTable)->getValueModel()->newQueryWithoutScopes()->find($pa));
    $keys = array_column($rel['children'], 'k');
    ok(count($rel['children']) === 2 && empty(array_filter($rel['children'], fn ($c) => !empty($c['hidden']))), 'the parent lists its two children of B', json_encode($rel));
    ok(!empty($keys) && strpos(strval($keys[0]), '-' . $kb) !== false, 'with the key of B', json_encode($keys));
    // the page of A: its issue's children in B, for the roll-up
    $xk = (function ($project) {
        return $this->crossProjectChildren($project);
    })->call($controller, $a);
    ok(count($xk[strval($pa)] ?? []) === 2 && isset($xk[strval($pa)][0]['done'], $xk[strval($pa)][0]['k']), 'the page of A carries the two children of B with done and key', json_encode($xk));
    $relKid = (function ($project, $issue) {
        return $this->crossProjectRelatives($project, $issue);
    })->call($controller, $b, CustomTable::getEloquent($issueTable)->getValueModel()->newQueryWithoutScopes()->find($kb));
    ok(isset($relKid['parent']['k']) && strpos($relKid['parent']['k'], '-' . $pa) !== false, 'the child shows its parent of A', json_encode($relKid));

    // a user who may open B but not A: the parent is only said to be there, and cannot be picked
    // a user of the test data who sees only the projects they are on (not a group that sees all)
    $limited = null;
    // made here when the test data has none: a user in the plugin's member group only, who
    // sees the projects they are on (the member group's grant is on the shared rows)
    $memberGroup = \Exceedone\Exment\Model\RoleGroup::where('role_group_name', \App\Plugins\ExmentPM\PortalSchema::ROLE_GROUP_MEMBER)->first();
    $candidates = range(2, 10);
    if ($memberGroup) {
        $u = CustomTable::getEloquent('user')->getValueModel();
        $u->setValue(['user_code' => 'xp' . substr(md5(microtime()), 0, 6), 'user_name' => 'cross parent tester', 'email' => 'xp' . substr(md5(microtime()), 0, 6) . '@example.com']);
        $u->save();
        $lu = new LoginUser();
        $lu->base_user_id = $u->id;
        $lu->password = bcrypt('x' . microtime());
        $lu->save();
        $rg = new \Exceedone\Exment\Model\RoleGroupUserOrganization();
        $rg->role_group_id = $memberGroup->id;
        $rg->role_group_user_org_type = 'user';
        $rg->role_group_target_id = $u->id;
        $rg->save();
        System::clearRequestSession();
        System::clearCache();
        array_unshift($candidates, intval($u->id));
    }
    foreach ($candidates as $uid) {
        if (!LoginUser::where('base_user_id', $uid)->exists()) {
            continue;
        }
        $b->setValue(['members' => [1, $uid]])->save();
        $loginAs($uid);
        if (PortalRules::projectReadable($def, $b->id) && !PortalRules::projectReadable($def, $a->id)) {
            $limited = $uid;
            break;
        }
        $loginAs(1);
    }
    // the trail above an issue (BC-1), as the user who is signed in sees it
    $trail = function ($project, $id) use ($controller, $issueTable) {
        $issue = CustomTable::getEloquent($issueTable)->getValueModel()->newQueryWithoutScopes()->find($id);

        return (function () use ($project, $issue) {
            return $this->ancestorsOf($project, collect([$issue]));
        })->call($controller)[intval($id)] ?? [];
    };
    if ($limited === null) {
        echo "skip the checks of a user who may not open A: no such user in this test data\n";
    } else {
        echo "user $limited: may open B, not A\n";
        [$none, $err] = $make('child of B by a user who may not open A', $b->id, $pa);
        ok($none === null && $err === PortalDefinition::trans('rules.parent_no_access'), 'a parent in a project the user may not open is refused', strval($err));
        $relKid = (function ($project, $issue) {
            return $this->crossProjectRelatives($project, $issue);
        })->call($controller, $b, CustomTable::getEloquent($issueTable)->getValueModel()->newQueryWithoutScopes()->find($kb));
        $up = $trail($b, $kb);
        ok(count($up) === 1 && $up[0]['ok'] === false && $up[0]['key'] === '' && $up[0]['s'] === '' && !isset($up[0]['u']), 'the trail names that parent without its key, title and address', json_encode($up));
        ok(($relKid['parent']['hidden'] ?? false) === true && !isset($relKid['parent']['s']), 'its parent in A: no key, no title', json_encode($relKid));
    }
    $loginAs(1);
    $up = $trail($b, $kb);
    $codeA = strtoupper(strval($a->getValue('project_code')));
    ok(count($up) === 1 && $up[0]['ok'] === true && $up[0]['key'] === $codeA . '-' . intval(is_object($pa) ? $pa->id : $pa), 'the trail: the parent has the key of its own project', json_encode($up));
    ok(strpos(strval($up[0]['u'] ?? ''), PortalDefinition::projectUrl($a) . '#issue-') === 0, 'and the address of its own project', json_encode($up));
} finally {
    \DB::rollBack();
}
echo $fail === 0 ? "all ok\n" : "$fail failed\n";
exit($fail === 0 ? 0 : 1);
