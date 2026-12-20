<?php

/**
 * ExmentPM: the open issues by assignee across the projects (issues/assignees) - who is listed,
 * the groups and their order, the lines of the file (PortalAssigneeList), without a database;
 * and that the page, its routes and its links are there.
 *
 *   php project-management/tools/test-pm-assignee.php
 */

use App\Plugins\ExmentPM\PortalAssigneeList as A;

$dir = __DIR__ . '/../ExmentPM/';
require $dir . 'PortalAssigneeList.php';

$failed = 0;
function pm_asg_check($name, $cond, $extra = null)
{
    global $failed;
    echo ($cond ? 'ok   ' : 'FAIL ') . $name . ($cond || $extra === null ? '' : '  ' . json_encode($extra, JSON_UNESCAPED_UNICODE)) . PHP_EOL;
    if (!$cond) {
        $failed++;
    }
}

// who is listed
pm_asg_check('nobody asked for: the viewer', A::chosen([], 7, [3, 8]) === [7]);
pm_asg_check('"me" is the viewer; each person once, in the order asked', A::chosen(['8', 'me', '3', '8'], 7, [3, 8]) === [8, 7, 3]);
pm_asg_check('only people the viewer may choose (members of the projects the viewer can open)', A::chosen(['99', '3', 'x', '-1'], 7, [3, 8]) === [3]);
pm_asg_check('nobody left after that: the viewer', A::chosen(['99'], 7, [3, 8]) === [7]);
pm_asg_check('as=none: nobody, on purpose (「全員を外す」)', A::chosen(['none'], 7, [3, 8]) === []);
pm_asg_check('"none" among others is not a person', A::chosen(['none', '3'], 7, [3, 8]) === [3]);
pm_asg_check('the viewer need not be a member', A::chosen(['7'], 7, []) === [7]);
pm_asg_check('at most ' . A::MAX_PEOPLE . ' people', count(A::chosen(range(1, 60), 7, range(1, 60))) === A::MAX_PEOPLE);

// the due filter
pm_asg_check('this week: today and the six days after', A::dueRange('week', '2026-12-08') === ['2026-12-08', '2026-12-14']);
pm_asg_check('overdue: before today', A::dueRange('overdue', '2026-12-08') === [null, '2026-12-07']);
pm_asg_check('overdue on the first of a month', A::dueRange('overdue', '2027-01-01') === [null, '2026-12-31']);
pm_asg_check('anything else: no filter', A::dueRange('', '2026-12-08') === null && A::dueRange('today', '2026-12-08') === null);

// the groups
$row = function ($id, $project, $due, $as, $late = false) {
    return ['id' => $id, 'project_id' => strval($project), 'project' => 'P' . $project, 'key' => 'P' . $project . '-' . $id, 'subject' => 'S' . $id,
        'due' => $due, 'late' => $late, 'as' => $as, 'status' => ['l' => 'Open', 'c' => '#111'], 'priority' => null, 'up' => '2026/12/01 10:00'];
};
$rows = [
    $row(1, 20, '2026-12-20', [3]),
    $row(2, 10, null, [3, 8]),
    $row(3, 10, '2026-12-01', [8], true),
    $row(4, 20, '2026-12-05', [3, 8], true),
    $row(5, 10, '2026-12-01', [3], true),
    $row(6, 30, '2026-12-09', [9]),
];
$people = [8 => 'Hana', 3 => 'Ken'];
$ids = function ($group) {
    return array_map(function ($r) {
        return $r['id'];
    }, $group['rows']);
};

$g = A::arrange($rows, ['10', '20', '30'], $people, 'pj');
pm_asg_check('by project: one group per project, in the order of the projects', array_column($g, 'name') === ['P10', 'P20', 'P30'], array_column($g, 'name'));
pm_asg_check('in a group: the due date first (the newest issue first on the same day), none last', $ids($g[0]) === [5, 3, 2] && $ids($g[1]) === [4, 1], [$ids($g[0]), $ids($g[1])]);
pm_asg_check('the counts of a group: its rows and the overdue ones', $g[0]['count'] === 3 && $g[0]['late'] === 2 && $g[1]['late'] === 1 && $g[2]['late'] === 0);
pm_asg_check('the keys of the groups differ', array_column($g, 'key') === ['p10', 'p20', 'p30']);
$g = A::arrange($rows, ['20', '10'], $people, 'pj');
pm_asg_check('another order of the projects is followed', array_column($g, 'name') === ['P20', 'P10', 'P30'], array_column($g, 'name'));

$g = A::arrange($rows, ['10', '20', '30'], $people, 'as');
pm_asg_check('by assignee: one group per chosen person, in the order chosen', array_column($g, 'name') === ['Hana', 'Ken'] && array_column($g, 'key') === ['u8', 'u3']);
pm_asg_check('an issue of two of them is under both; the rows by project, then the due date', $ids($g[0]) === [3, 2, 4] && $ids($g[1]) === [5, 2, 4, 1], [$ids($g[0]), $ids($g[1])]);
$g = A::arrange($rows, ['10'], [5 => 'Nobody', 3 => 'Ken'], 'as');
pm_asg_check('by assignee: a chosen person with nothing open has a group too, of no rows', count($g) === 2 && $g[0]['name'] === 'Nobody' && $g[0]['count'] === 0 && $g[0]['late'] === 0 && $g[0]['rows'] === [] && $g[1]['count'] === 4, $g[0]);
pm_asg_check('no rows: by project no groups, by assignee the people with 0', A::arrange([], ['10'], $people, 'pj') === [] && array_column(A::arrange([], ['10'], $people, 'as'), 'count') === [0, 0]);

// the days to a due date (the line under the date says them, not the date again)
pm_asg_check('today 0, tomorrow 1, later the days', A::daysLeft('2026-12-08', '2026-12-08') === 0 && A::daysLeft('2026-12-09', '2026-12-08') === 1 && A::daysLeft('2026-12-31', '2026-12-08') === 23);
pm_asg_check('across a year, and a leap day', A::daysLeft('2027-01-01', '2026-12-31') === 1 && A::daysLeft('2028-03-01', '2028-02-28') === 2);
pm_asg_check('a date that has passed is negative', A::daysLeft('2026-12-05', '2026-12-08') === -3);
pm_asg_check('no date, or not a date: none', A::daysLeft(null, '2026-12-08') === null && A::daysLeft('', '2026-12-08') === null && A::daysLeft('soon', '2026-12-08') === null);

// the file: the columns of the screen
$lines = A::lines(A::arrange($rows, ['10', '20', '30'], $people, 'pj'), [3 => 'Ken', 8 => 'Hana']);
pm_asg_check('one line per row, eight columns', count($lines) === 6 && count($lines[0]) === 8);
pm_asg_check('assignees, project, key, subject, status, due, priority, updated', $lines[2] === ['Ken, Hana', 'P10', 'P10-2', 'S2', 'Open', '', '', '2026/12/01 10:00'], $lines[2]);
pm_asg_check('an assignee whose name is not known is left out, not shown as a number', $lines[5][0] === '');

// the page, its routes and the links to it
$config = json_decode(file_get_contents($dir . 'config.json'), true);
$routes = [];
foreach ($config['route'] ?? [] as $r) {
    $routes[$r['uri']] = [$r['method'], $r['function']];
}
$page = file_get_contents($dir . 'PluginPage.php');
foreach (['issues/assignees' => 'assigneeIssues', 'issues/assignees/data' => 'assigneeIssuesData', 'issues/assignees/export' => 'assigneeIssuesExport'] as $uri => $fn) {
    pm_asg_check("GET $uri", ($routes[$uri] ?? null) === ['get', $fn] && strpos($page, "public function $fn()") !== false);
}
$trait = file_get_contents($dir . 'PortalAssigneeTrait.php');
pm_asg_check('the projects the viewer can open, the archived ones left out', strpos($trait, '$this->topbarCards()') !== false && strpos($trait, "empty(\$c['archived'])") !== false);
pm_asg_check('read through the table\'s own model (Exment\'s row permissions), open issues only', strpos($trait, '$this->issue_table->getValueModel()->query()') !== false && strpos($trait, '$this->dashboardWhereOpen($query, $status_key, $done_ids)') !== false);
pm_asg_check('the ids first, then the rows; kept until an issue changes', strpos($trait, 'static::takeSorted($query, PortalAssigneeList::MAX_ROWS + 1)') !== false && strpos($trait, "\$this->pmCached('asg_rows3', [\$this->issueStamp()") !== false);
pm_asg_check('later than tomorrow the row says the days left', strpos($trait, "if (\$days !== null && \$days >= 2) {") !== false && strpos($trait, "PortalDefinition::trans('asg.days_left', ['n' => \$days])") !== false);
pm_asg_check('the overdue count of the whole list is of the issues, each once', strpos($trait, "'late' => count(array_filter(\$read['rows']") !== false);
pm_asg_check('the file is the CSV of the other downloads (UTF-8 with the byte order mark)', strpos($trait, '$this->exportCsv($heads, PortalAssigneeList::lines(') !== false
    && strpos(file_get_contents($dir . 'PortalExportTrait.php'), 'fwrite($out, "\xEF\xBB\xBF");') !== false);
$view = file_get_contents($dir . 'resources/views/by-assignee.blade.php');
pm_asg_check('the rows are links inside one list for the panel an issue opens in', strpos($view, '<div id="pp-g-list" data-pp-issue-list></div>') !== false && strpos($view, '<td class="sub"><a href="\' + esc(r.url) + \'">\' + esc(r.subject) + \'</a>\' + (S.byPa ? \'\' : paLine(r)) + \'</td>') !== false);
pm_asg_check('a meeting view and a print style', strpos($view, 'html.pp-asg-meeting .main-sidebar') !== false && strpos($view, '@media print{') !== false);
pm_asg_check('nothing of the list is put into the page as markup by the server (text through esc)', strpos($view, '{!! json_encode(') !== false && substr_count($view, '{!!') === 1);
pm_asg_check('a link on the dashboard and on the list of every project', strpos(file_get_contents($dir . 'resources/views/list.blade.php'), "PortalDefinition::url('issues', 'assignees')") !== false
    && strpos(file_get_contents($dir . 'resources/views/all-issues.blade.php'), "PortalDefinition::url('issues', 'assignees')") !== false);

$bar = file_get_contents($dir . 'resources/views/_topbar.blade.php');
pm_asg_check('a link in the bar of every page, marked on the page itself', strpos($bar, "href=\"{{ \$topbar['assignees_url'] }}\"") !== false && strpos($bar, "(\$topbar['page'] ?? '') === 'assignees' ? 'on' : ''") !== false
    && strpos($trait, "'topbar' => ['page' => 'assignees'] + \$this->topbarData(null, \$cards)") !== false
    && strpos(file_get_contents($dir . 'PortalTopbarTrait.php'), "'assignees_url' =>") !== false);

echo PHP_EOL . ($failed ? "$failed failed" : 'all passed') . PHP_EOL;
exit($failed ? 1 : 0);
