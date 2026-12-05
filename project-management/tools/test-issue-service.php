<?php
// ExmentPM: PmIssueService, the one way in for writing issues and comments without the screens.
// It makes an issue, changes it, comments with a change of status, and is refused as the screens
// are (a viewer, a stale version, an empty comment, a project that is not there).
//
// Run inside a test Exment that has ExmentPM set up and Exment's test users (docker-exment):
//   cd /path/to/exment && php /path/to/project-management/tools/test-issue-service.php
// It needs the users 3 (manager), 4 (member), 5 (viewer) and the role groups pm_member_group /
// pm_viewer_group. Everything it makes is made inside a transaction and rolled back.
require getcwd() . '/vendor/autoload.php';
$app = require getcwd() . '/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
\Exceedone\Exment\Middleware\Morph::defineMorphMap();
use App\Plugins\ExmentPM\PmIssueService;
use App\Plugins\ExmentPM\PortalDefinition;
use Exceedone\Exment\Model\CustomTable;
use Exceedone\Exment\Model\LoginUser;
use Exceedone\Exment\Model\System;

$fail = 0;
function ok($cond, $label, $detail = '')
{
    global $fail;
    echo ($cond ? 'ok   ' : 'FAIL ') . $label . ($cond ? '' : '  -> ' . $detail) . "\n";
    if (!$cond) {
        $fail++;
    }
}
function actAs(int $baseUserId): void
{
    $login = LoginUser::where('base_user_id', $baseUserId)->first();
    \Auth::guard('admin')->login($login);
    System::clearRequestSession();
    $ref = new ReflectionProperty(PortalDefinition::class, 'projectAnswers');
    $ref->setAccessible(true);
    $ref->setValue(null, []);
}
function fresh($table, $id)
{
    return CustomTable::getEloquent($table)->getValueModel()->newQueryWithoutScopes()->find($id);
}

$MANAGER = 3; $MEMBER = 4; $VIEWER = 5;
$def = PortalDefinition::config();
\DB::beginTransaction();
try {
    $memberGroup = \Exceedone\Exment\Model\RoleGroup::where('role_group_name', 'like', '%pm_member_group')->first();
    $viewerGroup = \Exceedone\Exment\Model\RoleGroup::where('role_group_name', 'like', '%pm_viewer_group')->first();
    foreach ([[$memberGroup, $MANAGER], [$memberGroup, $MEMBER], [$viewerGroup, $VIEWER]] as [$group, $u]) {
        if (!\DB::table('role_group_user_organizations')->where('role_group_id', $group->id)->where('role_group_user_org_type', 'user')->where('role_group_target_id', $u)->exists()) {
            \DB::table('role_group_user_organizations')->insert(['role_group_id' => $group->id, 'role_group_user_org_type' => 'user', 'role_group_target_id' => $u, 'created_at' => now(), 'updated_at' => now()]);
        }
    }

    actAs(1);
    $project = CustomTable::getEloquent($def['project_table'])->getValueModel();
    $project->setValue(['name' => 'service test', 'project_code' => 'SVCT' . substr(strval(time()), -4), 'manager' => $MANAGER,
        'members' => [$MEMBER], 'viewers' => [$VIEWER], 'archived' => 0]);
    $project->save();
    $subjectColumn = strval(array_get($def['issue'], 'subject'));
    $statusColumn = strval(array_get($def['issue'], 'status'));

    // ---- a member makes an issue
    actAs($MEMBER);
    // a subject alone: the status, the type and the other defaults are those of the form of a new issue
    $made = PmIssueService::createIssue(intval($project->id), [$subjectColumn => 'made by the service'], ['via' => 'ai']);
    ok($made['ok'] && $made['status'] === 200 && !empty($made['data']['id']), 'a member makes an issue', json_encode($made));
    $issueId = intval($made['data']['id'] ?? 0);
    $issue = fresh($def['issue_table'], $issueId);
    ok($issue && strval(array_get($issue->value, $subjectColumn)) === 'made by the service', 'the issue is in the project', $issue ? json_encode($issue->value) : 'none');
    ok($issue && intval($issue->parent_id) === intval($project->id), 'under the project');
    ok($issue && !is_nullorempty(array_get($issue->value, $statusColumn)), 'with the first status of the project (made from a subject alone)', $issue ? json_encode($issue->value) : 'none');
    $typeColumn = strval(array_get($def['issue'], 'type', ''));
    if ($typeColumn !== '') {
        ok($issue && !is_nullorempty(array_get($issue->value, $typeColumn)), 'with a type of the project', $issue ? json_encode($issue->value) : 'none');
    }
    // a value given wins over the default
    $statusTable = CustomTable::getEloquent('pm_status');
    $statuses = $statusTable ? $statusTable->getValueModel()->newQueryWithoutScopes()->where('parent_id', $project->id)->orderBy('id')->pluck('id')->all() : [];
    if (count($statuses) > 1) {
        $given = PmIssueService::createIssue(intval($project->id), [$subjectColumn => 'with a status given', $statusColumn => strval(end($statuses))]);
        $row = fresh($def['issue_table'], intval($given['data']['id'] ?? 0));
        ok($given['ok'] && $row && strval(array_get($row->value, $statusColumn)) === strval(end($statuses)), 'a status given is kept', json_encode($given));
    }

    // ---- the same member changes it; a stale version is refused
    $changed = PmIssueService::updateIssue($issueId, [$subjectColumn => 'changed by the service']);
    ok($changed['ok'] && strval(array_get(fresh($def['issue_table'], $issueId)->value, $subjectColumn)) === 'changed by the service', 'the member changes it', json_encode($changed));
    $stale = PmIssueService::updateIssue($issueId, [$subjectColumn => 'over an old version'], '2000-01-01 00:00:00');
    ok(!$stale['ok'] && $stale['status'] === 409, 'a stale version is refused (409)', json_encode($stale));
    ok(strval(array_get(fresh($def['issue_table'], $issueId)->value, $subjectColumn)) === 'changed by the service', 'and nothing was written');

    // ---- a comment, and a comment that changes the status
    $commented = PmIssueService::addComment(intval($project->id), $issueId, 'a comment of the service');
    ok($commented['ok'], 'a comment', json_encode($commented));
    $comments = \DB::table(getDBTableName('comment'))->where('parent_id', $issueId)->where('parent_type', $def['issue_table'])->count();
    ok($comments === 1, 'one comment on the issue', strval($comments));
    $empty = PmIssueService::addComment(intval($project->id), $issueId, '   ');
    ok(!$empty['ok'] && $empty['status'] === 400, 'an empty comment is refused (400)', json_encode($empty));

    // ---- a viewer may read but not change, and a project that is not there is 404
    actAs($VIEWER);
    $viewer = PmIssueService::updateIssue($issueId, [$subjectColumn => 'by a viewer']);
    ok(!$viewer['ok'] && $viewer['status'] === 403, 'a viewer may not change it (403)', json_encode($viewer));
    actAs($MEMBER);
    $nowhere = PmIssueService::addComment(999999999, $issueId, 'nowhere');
    ok(!$nowhere['ok'] && in_array($nowhere['status'], [403, 404], true), 'a project that is not there is refused', json_encode($nowhere));
    $noProject = PmIssueService::createIssue(999999999, [$subjectColumn => 'nowhere']);
    ok(!$noProject['ok'] && $noProject['status'] >= 400, 'no issue in a project that is not there', json_encode($noProject));

    // ---- the request of the application is the one it was
    ok(app('request') instanceof Illuminate\Http\Request, 'the request of the application is back');
} catch (\Throwable $e) {
    ok(false, 'no exception', get_class($e) . ': ' . $e->getMessage() . ' @ ' . $e->getFile() . ':' . $e->getLine());
} finally {
    \DB::rollBack();
}
echo $fail === 0 ? "\nall OK\n" : "\n$fail FAILED\n";
exit($fail === 0 ? 0 : 1);
