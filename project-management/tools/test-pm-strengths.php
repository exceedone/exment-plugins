<?php

/**
 * ExmentPM: strengths and assignment proposals - the endings read from a history, the numbers and
 * who is proposed (PortalStrengths), without a database; and what the code promises: off at first,
 * asked of the server who may, no AI, the words in every language.
 *
 *   php project-management/tools/test-pm-strengths.php
 */

use App\Plugins\ExmentPM\PortalStrengths as S;

$dir = __DIR__ . '/../ExmentPM/';
require $dir . 'PortalStrengths.php';

$failed = 0;
function pm_st_check(string $name, bool $ok, $extra = ''): void
{
    global $failed;
    echo ($ok ? 'ok   ' : 'FAIL ') . $name . ($ok ? '' : '  ' . json_encode($extra, JSON_UNESCAPED_UNICODE)) . PHP_EOL;
    $failed += $ok ? 0 : 1;
}

// ---- the endings ---------------------------------------------------------------------
$columns = ['status' => 'st', 'assignees' => 'as', 'due' => 'due'];
/** A history from the states an issue went through: [time, status, assignees, due]. */
$ends = function (array $states, array $now = []) use ($columns) {
    $revisions = [];
    $old = null;
    foreach ($states as $n => $s) {
        $new = ['st' => $s[1], 'as' => $s[2] ?? ['1'], 'due' => $s[3] ?? null];
        // Exment's first change holds the value as filed on both sides
        $revisions[] = ['id' => $n + 1, 'at' => $s[0], 'old' => $old ?? $new, 'new' => $new];
        $old = $new;
    }

    return S::completions($revisions, ['9' => true, '10' => true], $columns, $now);
};
$e = $ends([['2026-01-01 09:00:00', '1', ['1'], '2026-01-10'], ['2026-01-10 23:00:00', '9', ['1'], '2026-01-10']]);
pm_st_check('finished on the due date itself: in time', count($e) === 1 && $e[0]['users'] === [1 => true] && $e[0]['due'] === '2026-01-10', $e);
$e = $ends([['2026-01-01 09:00:00', '1', ['1'], '2026-01-10'], ['2026-01-11 00:01:00', '9', ['1'], '2026-01-10']]);
pm_st_check('the day after: late', $e[0]['users'] === [1 => false], $e);
$e = $ends([['2026-01-01 09:00:00', '1', ['1'], '2026-01-10'], ['2026-01-09 09:00:00', '1', ['1'], '2026-01-20'], ['2026-01-15 09:00:00', '9', ['1'], '2026-01-20']]);
pm_st_check('the due date moved: the one it had at the end', $e[0]['users'] === [1 => true] && $e[0]['due'] === '2026-01-20', $e);
$e = $ends([['2026-01-01 09:00:00', '1'], ['2026-01-02 09:00:00', '9']]);
pm_st_check('no due date: neither', $e[0]['users'] === [1 => null] && $e[0]['due'] === null, $e);
pm_st_check('filed as done: no ending', $ends([['2026-01-01 09:00:00', '9']]) === []);
pm_st_check('from one done status to another: no second ending', count($ends([['2026-01-01 09:00:00', '1'], ['2026-01-02 09:00:00', '9'], ['2026-01-03 09:00:00', '10']])) === 1);
$e = $ends([['2026-01-01 09:00:00', '1'], ['2026-01-02 09:00:00', '9'], ['2026-01-05 09:00:00', '1'], ['2026-01-06 09:00:00', '9']]);
pm_st_check('put back and finished again: two endings, the first put back', count($e) === 2 && $e[0]['back'] === '2026-01-05 09:00:00' && $e[1]['back'] === null, $e);
$e = $ends([['2026-01-01 09:00:00', '1'], ['2026-01-02 09:00:00', '9'], ['2026-01-02 09:59:00', '1'], ['2026-01-06 09:00:00', '9']]);
pm_st_check('put back within the hour: a slip, not counted', count($e) === 1 && $e[0]['at'] === '2026-01-06 09:00:00', $e);
$e = $ends([['2026-01-01 09:00:00', '1', ['1']], ['2026-01-02 09:00:00', '9', ['5']]]);
pm_st_check('handed back in the same save: for who had it before', array_keys($e[0]['users']) === [1], $e);
$e = $ends([['2026-01-01 09:00:00', '1', []], ['2026-01-02 09:00:00', '9', ['5']]]);
pm_st_check('nobody before: for who has it now', array_keys($e[0]['users']) === [5], $e);
$e = $ends([['2026-01-01 09:00:00', '1', []], ['2026-01-02 09:00:00', '9', []]], [7]);
pm_st_check('nobody in the history: the assignee of today', array_keys($e[0]['users']) === [7], $e);
$e = $ends([['2026-01-01 09:00:00', '1', ['1'], '2026-01-10'], ['2026-01-12 09:00:00', '1', ['1', '2'], '2026-01-10'], ['2026-01-13 09:00:00', '9', ['1', '2'], '2026-01-10']]);
pm_st_check('got after the due date: late for who had it, not for who got it', $e[0]['users'] === [1 => false, 2 => null], $e);

// ---- the numbers ------------------------------------------------------------------------
$row = function (array $more = []) {
    return $more + ['user_id' => 1, 'on_time' => true, 'reopened_at' => null, 'is_last' => true, 'people' => 1, 'estimate_h' => null, 'actual_h' => null, 'kinds' => ['a']];
};
$kinds = function ($r) {
    return $r['kinds'];
};
$t = S::table([$row(), $row(), $row(), $row(['on_time' => false])], $kinds)[1]['a'];
pm_st_check('4 finished: how many, but no share (not known yet)', $t['n'] === 4 && $t['due_ok'] === 3 && $t['on_time'] === null && $t['reopened'] === null && $t['gap'] === null, $t);
$t = S::table([$row(), $row(), $row(), $row(), $row(['on_time' => false])], $kinds)[1]['a'];
pm_st_check('5: 80% in time', $t['on_time'] === 80 && $t['reopened'] === 0, $t);
$t = S::table([$row(), $row(), $row(), $row(), $row(['on_time' => null]), $row(['on_time' => null])], $kinds)[1]['a'];
pm_st_check('each number by its own count: 6 finished, 4 with a due date', $t['n'] === 6 && $t['on_time'] === null && $t['reopened'] === 0, $t);
$t = S::table([$row(['estimate_h' => 2, 'actual_h' => 2]), $row(['estimate_h' => 2, 'actual_h' => 3]), $row(['estimate_h' => 1, 'actual_h' => 40]), $row(['estimate_h' => 4, 'actual_h' => 2]),
    $row(['estimate_h' => 10, 'actual_h' => 12]), $row(['estimate_h' => 1, 'actual_h' => 9, 'people' => 2]), $row(['estimate_h' => 1])], $kinds)[1]['a'];
pm_st_check('the gap: the middle one (+20%), one wild issue does not move it; not of two people, not of one number', $t['gap_n'] === 5 && $t['gap'] === 20, $t);
$t = S::table([$row(['is_last' => false, 'reopened_at' => '2026-01-01 00:00:00']), $row(), $row(['kinds' => ['b', 'c']])], $kinds)[1];
pm_st_check('an ending put back is an ending, not a finished issue; two categories count once in all', $t['']['n'] === 2 && $t['']['ends'] === 3 && $t['']['back'] === 1 && $t['b']['n'] === 1 && $t['c']['n'] === 1, $t);

// ---- who is proposed ------------------------------------------------------------------------
$cell = function (int $n, int $ok, int $back = 0) {
    return ['n' => $n, 'due_n' => $n, 'due_ok' => $ok, 'ends' => $n, 'back' => $back];
};
$who = function (?array $cell, int $open = 0, int $late = 0, bool $busy = false, int $latest = 0) {
    return ['cell' => $cell, 'open' => $open, 'late' => $late, 'busy' => $busy, 'latest' => $latest];
};
pm_st_check('nobody: null', S::pick([], [], 15) === null);
pm_st_check('the one who does it well, not the one who never did', S::pick([1 => $who(null), 2 => $who($cell(14, 13), 3)], [], 15) === 2);
pm_st_check('one lucky issue does not beat twenty', S::pick([1 => $who($cell(1, 1)), 2 => $who($cell(20, 18))], [], 15) === 2);
pm_st_check('experience counts without due dates too', S::pick([1 => $who(null), 2 => $who(['n' => 9, 'due_n' => 0, 'due_ok' => 0, 'ends' => 9, 'back' => 0])], [], 15) === 2);
pm_st_check('a strong person with much to do: somebody else', S::pick([1 => $who($cell(18, 17), 11, 2), 2 => $who($cell(14, 13), 3)], [], 15) === 2);
pm_st_check('done before comes first, while there is room; with half of the cap to do, somebody new', S::pick([1 => $who($cell(6, 5), 7), 2 => $who($cell(3, 3))], [], 15) === 1
    && S::pick([1 => $who($cell(12, 11), 6, 2), 2 => $who($cell(3, 3), 1)], [], 15) === 2);
pm_st_check('at the cap: never, an overdue issue counts twice', S::pick([1 => $who($cell(20, 20), 8, 7)], [], 15) === null && S::pick([1 => $who($cell(20, 20), 8, 6)], [], 15) === 1);
pm_st_check('refused: the next, then nobody', S::pick([1 => $who($cell(9, 9)), 2 => $who(null)], [1], 15) === 2 && S::pick([1 => $who(null), 2 => $who(null)], [1, 2], 15) === null);
pm_st_check('the default assignee first, unless refused or at the cap', S::pick([1 => $who($cell(20, 20)), 2 => $who(null)], [], 15, 2) === 2
    && S::pick([1 => $who($cell(20, 20)), 2 => $who(null)], [2], 15, 2) === 1 && S::pick([1 => $who($cell(20, 20)), 2 => $who(null, 15)], [], 15, 2) === 1);
pm_st_check('for training: who did the least of it, then who has the least open', S::pick([1 => $who($cell(20, 20)), 2 => $who($cell(1, 1), 1), 3 => $who($cell(1, 1), 4)], [1], 15, null, true) === 2);
pm_st_check('said to be busy: three more to do', S::load($who(null, 2, 1, true)) === 6 && S::pick([1 => $who($cell(9, 9), 12, 0, true)], [], 15) === null);
pm_st_check('all the same: who got the last issue the longest ago', S::pick([1 => $who(null, 1, 0, false, 90), 2 => $who(null, 1, 0, false, 80)], [], 15) === 2);
pm_st_check('the work moves on as it is given: not always the same person', (function () use ($who, $cell) {
    $people = [1 => $who($cell(20, 20)), 2 => $who($cell(6, 5)), 3 => $who(null)];
    $got = [1 => 0, 2 => 0, 3 => 0];
    for ($n = 1; $n <= 20; $n++) {
        $u = S::pick($people, [], 15);
        $got[$u]++;
        $people[$u]['open']++;
        $people[$u]['latest'] = $n;
    }

    return $got[1] >= 8 && $got[3] >= 2 && max($got) < 12;
})());

// ---- small things ----------------------------------------------------------------------------
pm_st_check('the same name is the same work type', S::nameKey(' Ｗｅｂ　画面 ') === S::nameKey('web 画面') && S::nameKey('API') !== S::nameKey('App'));
pm_st_check('the period and the reason: only the ones offered', S::period('365') === 365 && S::period('7') === S::PERIOD && S::period([]) === S::PERIOD && S::reason('busy') === 'busy' && S::reason('x') === null && S::reason(['busy']) === null);

// ---- what the code promises --------------------------------------------------------------------
$trait = file_get_contents($dir . 'PortalStrengthsTrait.php');
$work = file_get_contents($dir . 'PortalWorkDone.php');
$pure = file_get_contents($dir . 'PortalStrengths.php');
$config = json_decode(file_get_contents($dir . 'config.json'), true);
$page = file_get_contents($dir . 'PluginPage.php');
$routes = 0;
foreach ($config['route'] as $r) {
    if (strpos($r['function'], 'strengths') === 0 || strpos($r['function'], 'ssueProposal') !== false) {
        $routes++;
        pm_st_check($r['method'] . ' ' . $r['uri'] . ': the page has the method, the method asks whether the feature is on',
            strpos($page, 'public function ' . $r['function'] . '(') !== false
            && preg_match('/function ' . $r['function'] . '\([^{]*\{\s*(\$this->strengthsOn\(\);|list\([^)]*\) = \$this->strengthsIssue\()/', $trait) === 1);
    }
}
pm_st_check('six routes', $routes === 6, $routes);
pm_st_check('no AI and nothing sent anywhere', !preg_match('/JevClient|AiFeature|AiProviders|Http::|curl_/', $trait . $work . $pure));
pm_st_check('a Yes is the ordinary save, there is no other one', substr_count($trait, 'PmIssueService::updateIssue(') === 1 && !preg_match('/->save\(|setValue\(/', $trait . $work));
pm_st_check('the nightly fill leaves the assignee while the feature is on', strpos(file_get_contents($dir . 'IssueAutofill.php'), '$rule = PortalWorkDone::enabled() ? [] :') !== false);
foreach (['ja', 'en', 'de', 'es', 'ko', 'vi', 'zh_CN'] as $locale) {
    $words = (require $dir . "resources/lang/$locale/pmportal.php")['strengths'] ?? [];
    $keys = $keys ?? array_keys($words);
    pm_st_check("$locale: every word", array_keys($words) === $keys && count($words) > 50 && !in_array('', $words, true), array_diff($keys, array_keys($words)));
}

echo $failed ? "FAILED: $failed" . PHP_EOL : 'all ok' . PHP_EOL;
exit($failed ? 1 : 0);
