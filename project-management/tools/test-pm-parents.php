<?php

/**
 * ExmentPM: the parent issue on the rows of the lists across the projects (担当者別・今日・
 * ダッシュボード・すべてのプロジェクトの課題・検索) - the short subject, the parents put on the
 * rows, the grouping (PortalIssueParents), without a database; and that every list reads the
 * parents in one query.
 *
 *   php project-management/tools/test-pm-parents.php
 */

use App\Plugins\ExmentPM\PortalIssueParents as P;

$dir = __DIR__ . '/../ExmentPM/';
require $dir . 'PortalIssueParents.php';

$failed = 0;
function pm_pa_check($name, $cond, $extra = null)
{
    global $failed;
    echo ($cond ? 'ok   ' : 'FAIL ') . $name . ($cond || $extra === null ? '' : '  ' . json_encode($extra, JSON_UNESCAPED_UNICODE)) . PHP_EOL;
    if (!$cond) {
        $failed++;
    }
}

// the short subject
pm_pa_check('a short subject as it is', P::short('ログイン画面') === 'ログイン画面');
pm_pa_check('spaces and line breaks become one space', P::short("  a \n\t b  ") === 'a b');
$long = str_repeat('課題', 40);
pm_pa_check('a long subject is cut, with …', mb_strwidth(P::short($long), 'UTF-8') <= P::WIDTH && mb_substr(P::short($long), -1) === '…', P::short($long));
pm_pa_check('exactly the width: not cut', P::short(str_repeat('a', P::WIDTH)) === str_repeat('a', P::WIDTH));

// the ids
$rows = [
    ['id' => 1, 'pa_id' => 10],
    ['id' => 2, 'pa_id' => null],
    ['id' => 3, 'pa_id' => 10],
    ['id' => 4, 'pa_id' => 20],
    ['id' => 5],
];
pm_pa_check('the parents, each once', P::ids($rows) === [10, 20]);
pm_pa_check('no parents: none', P::ids([['id' => 1, 'pa_id' => null]]) === []);

// the parents on the rows
$parents = [10 => ['id' => 10, 'k' => 'PM-10', 's' => 'Parent', 'u' => '/pm/1#issue-PM-10']];
$out = P::attach($rows, $parents);
pm_pa_check('a parent the user can open is on its rows', $out[0]['pa'] === $parents[10] && $out[2]['pa'] === $parents[10]);
pm_pa_check('a parent not read (no right, another project): none', $out[3]['pa'] === null);
pm_pa_check('no parent: none', $out[1]['pa'] === null && $out[4]['pa'] === null);
pm_pa_check('pa_id is taken off', !array_key_exists('pa_id', $out[0]) && !array_key_exists('pa_id', $out[1]));
pm_pa_check('an issue is never its own parent', P::attach([['id' => 10, 'pa_id' => 10]], $parents)[0]['pa'] === null);

// the grouping: in the order of the rows, 「親なし」 last
$pa = function ($id) {
    return ['id' => $id, 'k' => 'PM-' . $id, 's' => 'P' . $id, 'u' => '/pm#issue-' . $id];
};
$g = P::group([
    ['id' => 1, 'pa' => $pa(20)],
    ['id' => 2, 'pa' => null],
    ['id' => 3, 'pa' => $pa(10)],
    ['id' => 4, 'pa' => $pa(20)],
    ['id' => 5, 'pa' => null],
]);
$ids = function ($group) {
    return array_map(function ($r) {
        return $r['id'];
    }, $group['rows']);
};
pm_pa_check('a parent where its first row was', count($g) === 3 && $g[0]['pa']['id'] === 20 && $g[1]['pa']['id'] === 10 && $g[2]['pa'] === null, $g);
pm_pa_check('the order of the rows is kept inside a group', $ids($g[0]) === [1, 4] && $ids($g[1]) === [3] && $ids($g[2]) === [2, 5]);
pm_pa_check('no rows: no groups', P::group([]) === []);
pm_pa_check('no parents at all: one group, 「親なし」', count(P::group([['id' => 1, 'pa' => null]])) === 1);

// the lists: one query each for the parents, after the rows
$dash = file_get_contents($dir . 'PortalDashboardTrait.php');
pm_pa_check('dashboardRow carries the parent\'s id', strpos($dash, "'pa_id' => \$this->dashboardParentId(\$v, \$is),") !== false);
pm_pa_check('the parents: one whereIn over the ids, through getValueModel() (row permissions), only of projects the user can open',
    strpos($dash, "->whereIn('id', \$ids)->get();") !== false && strpos($dash, '$this->dashboardLean($this->issue_table->getValueModel()->query())') !== false
    && strpos($dash, "\$card = array_get(\$cards, strval(intval(\$parent->parent_id)));") !== false);
pm_pa_check('the tabs of the dashboard and 未読', strpos($dash, 'return $this->dashboardParents($out, $cards);') !== false && strpos($dash, '$rows = $this->dashboardParents($rows, $cards);') !== false);
pm_pa_check('the lists kept in the cache under new names (an old entry has no parents)', strpos($dash, "pmCached('assigned2'") !== false && strpos($dash, "pmCached('created2'") !== false);
pm_pa_check('担当者別', strpos(file_get_contents($dir . 'PortalAssigneeTrait.php'), "'rows' => \$this->dashboardParents(\$rows, \$cards)") !== false);
pm_pa_check('今日・今後・受信箱', strpos(file_get_contents($dir . 'PortalTodayTrait.php'), '$out = $this->dashboardParents($out, $cards);') !== false);
pm_pa_check('すべてのプロジェクトの課題', strpos(file_get_contents($dir . 'PortalAllIssuesTrait.php'), '$rows = $this->dashboardParents($rows, $cards);') !== false);
pm_pa_check('the search of the bar', strpos(file_get_contents($dir . 'PortalTopbarTrait.php'), "'items' => \$this->dashboardParents(\$items, \$cards),") !== false);

// the words, in every language
foreach (glob($dir . 'resources/lang/*/pmportal.php') as $file) {
    $lang = require $file;
    $all = $lang['all'] ?? [];
    $miss = array_values(array_filter(['parent', 'by_parent', 'by_parent_help', 'no_parent'], function ($k) use ($all) {
        return !isset($all[$k]) || trim(strval($all[$k])) === '';
    }));
    pm_pa_check('the words in ' . basename(dirname($file)), $miss === [], $miss);
}

echo PHP_EOL . ($failed ? $failed . ' failed' : 'all passed') . PHP_EOL;
exit($failed ? 1 : 0);
