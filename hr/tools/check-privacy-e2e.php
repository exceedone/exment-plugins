<?php
// ExmentHR: who sees what, inside an Exment (not run by CI). On an Exment 7.3.x with the test data
// (php artisan exment:inittest), the HR pack (with exment's HR pack change for 7.3.4: the staff
// role group has no permission on its tables), this plugin installed and its feature on, run:
//   php artisan tinker path/to/check-privacy-e2e.php
// It needs the role groups and the employees of the seed used for the pull request (the HR pack's
// 人事・総務: user2; 社員: dev1-userD, user3, dev1-userC; dev1-userD's manager: user3) and the
// ids in hrids.json next to it. It checks the five rules of Roster:
// 1 fixed fields by level, 2 only the roles of the pack, 3 search only and at most 50,
// 4 the staff cannot edit the staff list (so not their own manager), and the HR numbers.
// Rule 5 (the operation log) and the 403 are checked through the browser.
use Exceedone\Exment\Model\CustomTable;
use Exceedone\Exment\Model\LoginUser;
use Exceedone\Exment\Model\System;
use App\Plugins\ExmentHR\Roster;
use App\Plugins\ExmentHR\Privacy;
use App\Plugins\ExmentHR\HRData;

foreach (glob(storage_path('app/plugins/ExmentHR/*.php')) as $f) { require_once $f; }
$d = json_decode(file_get_contents(__DIR__ . '/hrids.json'), true);
$E = $d['emp'];
$bad = 0;
$check = function (string $name, bool $ok, $extra = null) use (&$bad) {
    echo ($ok ? 'OK  ' : 'NG  ') . $name . ($ok ? '' : '  ' . json_encode($extra, JSON_UNESCAPED_UNICODE)) . PHP_EOL;
    if (!$ok) { $bad++; }
};
$as = function (string $code) {
    $base = CustomTable::getEloquent('user')->getValueModel()->query()->withoutGlobalScopes()->where(\App\Plugins\ExmentHR\HR::key('user', 'user_code'), $code)->first();
    \Illuminate\Support\Facades\Auth::guard('admin')->logout(); System::clearRequestSession();
    \Illuminate\Support\Facades\Auth::guard('admin')->login(LoginUser::where('base_user_id', $base->id)->first());
};
$personal = ['employee_no', 'employment_type', 'join_date', 'status', 'note', 'manager', 'manager_name'];
$hasPersonal = function (?array $row) use ($personal) { return is_array($row) && count(array_intersect($personal, array_keys($row))) > 0; };

// 1. fixed fields by level
$as('dev1-userC');
$r = Roster::find($E['user1']);
$check('1 another employee sees only the directory fields of user1', is_array($r) && !$hasPersonal($r) && $r['level'] === 'directory', $r);
$check('1 ... and the directory fields are there (name, department, position, extension, place)', ($r['position'] ?? '') === '主任' && ($r['extension'] ?? '') === '1201' && ($r['name'] ?? '') === 'dev1-userD', $r);
$as('dev1-userD');
$r = Roster::find($E['user1']);
$check('1 the employee sees their own personal fields', ($r['note'] ?? '') === 'SECRET-NOTE-USER1 健康の配慮' && $r['level'] === 'full', $r);
$check('1 the employee does not see the personal fields of their manager', !$hasPersonal(Roster::find($E['user3'])));
$as('user3');
$check('1 the manager sees the personal fields of their report', (Roster::find($E['user1'])['note'] ?? '') === 'SECRET-NOTE-USER1 健康の配慮');
$check('1 the manager does not see those of another department', !$hasPersonal(Roster::find($E['userC'])));
$check('1 the manager: their report listed (full)', in_array($E['user1'], array_column(Roster::reports(), 'id')) && count(Roster::reports()) === 1);
$as('user2');
$check('1 HR sees the personal fields of everyone', (Roster::find($E['userC'])['note'] ?? '') === 'SECRET-NOTE-USERC' && (Roster::find($E['user1'])['note'] ?? '') !== '');
// the directory never carries personal fields
$as('dev1-userC');
$found = Roster::search(Privacy::search('主任', null));
$check('1 a directory search: directory fields only, the retired one left out', count($found) === 1 && !$hasPersonal($found[0]) && $found[0]['id'] === $E['user1'], $found);
// 2. only the roles of the pack
$as('dev0-userB');
$check('2 no role of the pack: nothing is read', Roster::search(Privacy::search('主任', null)) === [] && Roster::find($E['user1']) === null && Roster::mine() === null);
// 3. search only, at most 50, no list of everyone
$as('dev1-userC');
$check('3 no text and no department: nothing listed', Privacy::search('', '') === null);
$check('3 a search of 61 matching (60 + 1): 50', count(Roster::search(Privacy::search('', '4'))) === 50, count(Roster::search(Privacy::search('', '4'))));
// 4. the manager column cannot be edited by the staff
foreach (['dev1-userD', 'user3', 'dev1-userC'] as $code) {
    $as($code);
    $row = CustomTable::getEloquent('hr_employee')->getValueModel()->query()->withoutGlobalScopes()->find($E['user1']);
    $check("4 $code cannot edit the staff list (own manager included)", $row->enableEdit(true) !== true);
    $check("4 $code has no permission on the staff list table at all", !CustomTable::getEloquent('hr_employee')->hasPermission());
}
$as('user2');
$check('4 HR can edit it', CustomTable::getEloquent('hr_employee')->getValueModel()->query()->find($E['user1'])->enableEdit(true) === true);
// the HR panel and the tasks
$as('user2');
$h = HRData::home(null);
$check('HR panel: 4 active + 60, 1 retired; the procedure with progress 1 / 3', ($h['admin']['by_status']['active'] ?? 0) === 64 && ($h['admin']['by_status']['retired'] ?? 0) === 1
    && ($h['admin']['procedures'][0]['progress'] ?? null) === ['done' => 1, 'total' => 3, 'rate' => 33], $h['admin'] ?? null);
$as('dev1-userD');
$h = HRData::home(null);
$check('dev1-userD (staff): no HR panel; no tasks (the staff do not see the tasks table)', $h['admin'] === null && $h['tasks'] === [], $h['tasks']);
echo $bad === 0 ? 'all passed' : "$bad failed", PHP_EOL;
