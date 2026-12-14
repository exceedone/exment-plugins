<?php

/**
 * ExmentPM: a project that holds its status list twice (PortalStatusSets), without a database -
 * the copies marked for the list screen, the status an issue takes when it moves to another
 * project, and which rows the repair puts together.
 *
 *   php project-management/tools/test-pm-status-sets.php
 */

use App\Plugins\ExmentPM\PortalStatusSets;

require __DIR__ . '/../ExmentPM/PortalStatusSets.php';

$failed = 0;
function pm_sets_check($name, $cond)
{
    global $failed;
    echo ($cond ? 'ok   ' : 'FAIL ') . $name . PHP_EOL;
    if (!$cond) {
        $failed++;
    }
}

// a project whose list was written twice: 86-90 and 91-95
$names = ['未対応', '処理中', 'レビュー中', '処理済み', '完了'];
$statuses = [];
foreach ([86, 91] as $base) {
    foreach ($names as $n => $name) {
        $statuses[] = ['k' => strval($base + $n), 'l' => $name, 'c' => '#888', 'done' => $n >= 3];
    }
}
usort($statuses, function ($a, $b) use ($names) {
    return array_search($a['l'], $names) <=> array_search($b['l'], $names) ?: intval($a['k']) <=> intval($b['k']);
});

$marked = PortalStatusSets::same($statuses);
$same = [];
foreach ($marked as $s) {
    if (isset($s['same'])) {
        $same[$s['k']] = $s['same'];
    }
}
pm_sets_check('same: each copy points at the first status of its name', $same === ['91' => '86', '92' => '87', '93' => '88', '94' => '89', '95' => '90']);
pm_sets_check('same: the first of each name is left as it is', count(array_filter($marked, function ($s) {
    return !isset($s['same']);
})) === 5);
pm_sets_check('same: a list without copies is unchanged', PortalStatusSets::same(array_slice($statuses, 0, 1)) === array_slice($statuses, 0, 1));
$mixed = [['k' => '1', 'l' => '完了', 'done' => true], ['k' => '2', 'l' => '完了', 'done' => false]];
pm_sets_check('same: one name with another done flag is not a copy', !isset(PortalStatusSets::same($mixed)[1]['same']));

// moving an issue
$meta = [
    '10' => ['l' => 'Open', 'done' => false],
    '11' => ['l' => 'Doing', 'done' => false],
    '12' => ['l' => 'Resolved', 'done' => true],
    '13' => ['l' => 'Closed', 'done' => true],
];
$order = ['10', '11', '12', '13'];
pm_sets_check('move: the status of the same name', PortalStatusSets::pickOnMove('90', 'Doing', false, $meta, $order) === '11');
pm_sets_check('move: no name alike, a finished issue takes the final status', PortalStatusSets::pickOnMove('90', '完了', true, $meta, $order) === '13');
pm_sets_check('move: no name alike, an open issue takes the first open status', PortalStatusSets::pickOnMove('86', '未対応', false, $meta, $order) === '10');
pm_sets_check('move: a shared status stays', PortalStatusSets::pickOnMove('12', 'Other', false, $meta, $order) === '12');
pm_sets_check('move: done not known, the first status', PortalStatusSets::pickOnMove('99', '', null, $meta, $order) === '10');
pm_sets_check('move: an empty list gives nothing', PortalStatusSets::pickOnMove('99', 'x', true, [], []) === null);
$plain = ['a' => ['l' => 'A'], 'b' => ['l' => 'B']];
pm_sets_check('move: a list without done flags gives its first status', PortalStatusSets::pickOnMove('99', 'x', true, $plain, ['a', 'b']) === 'a');

// the repair's plan
$rows = [];
foreach ([86, 91] as $base) {
    foreach ($names as $n => $name) {
        $rows[] = ['id' => $base + $n, 'project' => 18, 'name' => $name, 'order' => $n, 'done' => $n >= 3];
    }
}
$rows[] = ['id' => 1, 'project' => null, 'name' => '未対応', 'order' => 0, 'done' => false];     // shared
$rows[] = ['id' => 2, 'project' => 19, 'name' => '未対応', 'order' => 0, 'done' => false];       // another project
$rows[] = ['id' => 3, 'project' => 19, 'name' => '完了', 'order' => 4, 'done' => true];
$rows[] = ['id' => 4, 'project' => 19, 'name' => '完了', 'order' => 5, 'done' => false];         // same name, not done
$plan = PortalStatusSets::plan($rows, [91 => 11, 90 => 1]);
pm_sets_check('plan: the row most issues point at is kept (未対応: 91)', ($plan['merge'][86] ?? null) === 91);
pm_sets_check('plan: then the first (完了: 90 has the issue, 95 goes into it)', ($plan['merge'][95] ?? null) === 90);
pm_sets_check('plan: unused copies go into the first in order', ($plan['merge'][92] ?? null) === 87 && ($plan['merge'][93] ?? null) === 88 && ($plan['merge'][94] ?? null) === 89);
pm_sets_check('plan: five copies in all', count($plan['merge']) === 5);
pm_sets_check('plan: shared rows and other projects are not put together', !isset($plan['merge'][1]) && !isset($plan['merge'][2]));
pm_sets_check('plan: one name with different done flags is a conflict, left as it is', $plan['conflicts'] === [[3, 4]] && !isset($plan['merge'][3]) && !isset($plan['merge'][4]));
pm_sets_check('plan: a list without copies has nothing to do', PortalStatusSets::plan(array_slice($rows, 0, 5), []) === ['merge' => [], 'conflicts' => []]);

echo PHP_EOL . ($failed ? $failed . ' failed' : 'all passed') . PHP_EOL;
exit($failed ? 1 : 0);
