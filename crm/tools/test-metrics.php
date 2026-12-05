<?php
// ExmentCRM: the numbers of the home (Metrics). Plain PHP, no Exment needed (CI):
//   php crm/tools/test-metrics.php
// The result is the deals in the stage "won" whose won_date is in the period; the forecast is
// the open deals by expected_date (weighted by probability); the target is not counted twice;
// the period, the chart, today's list and the windows of the quotes and the contracts.
require dirname(__DIR__) . '/ExmentCRM/Metrics.php';
require dirname(__DIR__) . '/ExmentCRM/Actuals.php';
require dirname(__DIR__) . '/ExmentCRM/Today.php';

use App\Plugins\ExmentCRM\Actuals;
use App\Plugins\ExmentCRM\Metrics;
use App\Plugins\ExmentCRM\Today;

$bad = 0;
$check = function (string $name, bool $ok, $extra = null) use (&$bad) {
    echo ($ok ? 'OK  ' : 'NG  ') . $name . ($ok || $extra === null ? '' : '  ' . json_encode($extra, JSON_UNESCAPED_UNICODE)) . "\n";
    if (!$ok) {
        $bad++;
    }
};

// periods
$check('this month', Metrics::period('month', '2026-02-10') === ['kind' => 'month', 'from' => '2026-02-01', 'to' => '2026-02-28']);
$check('this quarter (calendar)', Metrics::period('quarter', '2026-11-29') === ['kind' => 'quarter', 'from' => '2026-10-01', 'to' => '2026-12-31']);
$check('this year', Metrics::period('year', '2026-11-29') === ['kind' => 'year', 'from' => '2026-01-01', 'to' => '2026-12-31']);
$check('an unknown period is the month', Metrics::period('week', '2026-11-29')['kind'] === 'month');
$check('the chart starts 5 months before', Metrics::chartFrom('2026-11-29') === '2026-06-01', Metrics::chartFrom('2026-11-29'));

$today = '2026-11-29';
$month = Metrics::period('month', $today);
$deal = function (array $v) {
    return $v + ['id' => 1, 'name' => 'Example deal', 'stage' => 'lead', 'amount' => '0', 'expected_date' => null, 'won_date' => null, 'probability' => null, 'next_action_date' => null, 'owner' => '1'];
};
$deals = [
    $deal(['id' => 1, 'stage' => 'won', 'amount' => '300000', 'won_date' => '2026-11-05', 'expected_date' => '2026-10-31']),
    $deal(['id' => 2, 'stage' => 'won', 'amount' => '100000', 'won_date' => '2026-10-20', 'expected_date' => '2026-11-10']), // won last month
    $deal(['id' => 3, 'stage' => 'won', 'amount' => '50000', 'won_date' => null, 'expected_date' => '2026-11-10']),        // no won_date: not counted
    $deal(['id' => 4, 'stage' => 'proposal', 'amount' => '200000', 'expected_date' => '2026-11-20', 'probability' => 'a', 'next_action_date' => '2026-11-27']),
    $deal(['id' => 5, 'stage' => 'quote', 'amount' => '1,000,000', 'expected_date' => '2026-11-30', 'probability' => 'b']),
    $deal(['id' => 6, 'stage' => 'lead', 'amount' => '400000', 'expected_date' => '2027-01-15', 'probability' => 'c', 'next_action_date' => '2026-11-29']),
    $deal(['id' => 7, 'stage' => 'lost', 'amount' => '900000', 'expected_date' => '2026-11-15', 'next_action_date' => '2026-11-01']),
];
$activities = [
    ['id' => 1, 'subject' => 'Visit', 'activity_at' => '2026-11-29 15:00:00', 'status' => 'planned', 'owner' => '1'],
    ['id' => 2, 'subject' => 'Call', 'activity_at' => '2026-11-29 09:30:00', 'status' => 'done', 'owner' => '1'],
    ['id' => 3, 'subject' => 'Mail', 'activity_at' => '2026-11-29 11:00:00', 'status' => '', 'owner' => '1'],
    ['id' => 4, 'subject' => 'Yesterday', 'activity_at' => '2026-11-28 11:00:00', 'status' => 'planned', 'owner' => '1'],
];
$quotes = [['id' => 1, 'valid_until' => '2026-12-10'], ['id' => 2, 'valid_until' => '2026-12-14'], ['id' => 3, 'valid_until' => '2026-11-28'], ['id' => 4, 'valid_until' => '2027-01-31']];
$contracts = [['id' => 1, 'end_date' => '2027-01-27'], ['id' => 2, 'end_date' => '2027-01-29'], ['id' => 3, 'end_date' => '2026-11-29']];

$s = Metrics::summarize($deals, $activities, $quotes, $contracts, 600000.0, $month, $today);
$check('won: the won deals whose won_date is in the month (not the one won last month, not the one without won_date)', $s['won'] === 300000.0 && $s['won_count'] === 1, [$s['won'], $s['won_count']]);
$check('forecast: the open deals expected in the month (not the lost one)', $s['forecast'] === 1200000.0, $s['forecast']);
$check('weighted: A 80%, B 50%', $s['weighted'] == 660000, $s['weighted']);
$check('rate: won / target', $s['rate'] === 50 && $s['target'] === 600000.0, [$s['rate'], $s['target']]);
$check('open deals: count and amount', $s['open_count'] === 3 && $s['open_amount'] === 1600000.0, [$s['open_count'], $s['open_amount']]);
$check('follow-ups past their date: open deals only, today is not past', array_column($s['overdue'], 'id') === [4], array_column($s['overdue'], 'id'));
$check('activities today: 3, in time order; not done: 2', $s['activities_today'] === 3 && array_column($s['planned_today'], 'id') === [3, 1], array_column($s['planned_today'], 'id'));
$check('quotes within 14 days (today to 12-13)', $s['quotes_ending'] === 1, $s['quotes_ending']);
$check('contracts within 60 days (today to 01-28)', $s['contracts_ending'] === 2, $s['contracts_ending']);
$check('no target: no rate', Metrics::summarize($deals, [], [], [], null, $month, $today)['rate'] === null);
$check('a target of 0: no rate', Metrics::summarize($deals, [], [], [], 0.0, $month, $today)['rate'] === null);

$year = Metrics::summarize($deals, [], [], [], null, Metrics::period('year', $today), $today);
$check('the year: both won deals with a won_date', $year['won'] === 400000.0 && $year['won_count'] === 2, $year['won']);

// the chart
$chart = Metrics::chart($deals, $today);
$months = array_column($chart, 'month');
$check('the chart: 2026-06 to 2027-02', $months[0] === '2026-06' && end($months) === '2027-02' && count($months) === 9, $months);
$byMonth = array_column($chart, null, 'month');
$check('the chart: won by won_date, forecast by expected_date', $byMonth['2026-11']['won'] === 300000.0 && $byMonth['2026-10']['won'] === 100000.0
    && $byMonth['2026-11']['forecast'] === 1200000.0 && $byMonth['2027-01']['forecast'] === 400000.0, $byMonth);

// owners
$rows = [['id' => 1, 'owner' => '1'], ['id' => 2, 'owner' => 2], ['id' => 3, 'owner' => null]];
$check('mine', array_column(Metrics::ofOwners($rows, [1]), 'id') === [1]);
$check('team', array_column(Metrics::ofOwners($rows, ['1', '2']), 'id') === [1, 2]);
$check('all', array_column(Metrics::ofOwners($rows, null), 'id') === [1, 2, 3]);

// quotes and contracts: the owner of their deal, else of their customer; linked to neither: "all" only
$dealOwners = ['10' => '1', '11' => '2', '12' => ''];
$customerOwners = ['20' => '1', '21' => '3'];
$linked = Metrics::withOwners([
    ['id' => 1, 'deal' => 10, 'customer' => 21],     // the deal's owner (1), not the customer's (3)
    ['id' => 2, 'deal' => 11, 'customer' => null],   // 2
    ['id' => 3, 'deal' => null, 'customer' => 20],   // no deal: the customer's owner (1)
    ['id' => 4, 'deal' => 99, 'customer' => 21],     // a deal not found: the customer's owner (3)
    ['id' => 5, 'deal' => null, 'customer' => null], // linked to neither
    ['id' => 6, 'deal' => 12, 'customer' => 99],     // a deal without owner, a customer not found
], array_filter($dealOwners), $customerOwners);
$check('the owner of the deal first', array_column($linked, 'owner', 'id') === [1 => '1', 2 => '2', 3 => '1', 4 => '3', 5 => null, 6 => null], array_column($linked, 'owner', 'id'));
$check('mine: the quotes of my deals and my customers', array_column(Metrics::ofOwners($linked, ['1']), 'id') === [1, 3]);
$check('team: the quotes of the team', array_column(Metrics::ofOwners($linked, ['1', '2']), 'id') === [1, 2, 3]);
$check('linked to neither: in all only', array_column(Metrics::ofOwners($linked, null), 'id') === [1, 2, 3, 4, 5, 6]
    && !in_array(5, array_column(Metrics::ofOwners($linked, ['1', '2', '3']), 'id'), true));
$contracts2 = Metrics::withOwners([
    ['id' => 1, 'end_date' => '2026-12-01', 'deal' => null, 'customer' => 20],
    ['id' => 2, 'end_date' => '2026-12-01', 'deal' => null, 'customer' => null],
], $dealOwners, $customerOwners);
$mine = Metrics::summarize([], [], [], Metrics::ofOwners($contracts2, ['1']), null, $month, $today);
$all = Metrics::summarize([], [], [], Metrics::ofOwners($contracts2, null), null, $month, $today);
$check('a contract without a deal: the customer\'s owner; without either: all only', $mine['contracts_ending'] === 1 && $all['contracts_ending'] === 2, [$mine['contracts_ending'], $all['contracts_ending']]);

// targets: not counted twice
$targets = [
    ['month' => '2026-11-01', 'owner' => '1', 'organization' => null, 'amount' => '100'],
    ['month' => '2026-11-01', 'owner' => '2', 'organization' => null, 'amount' => '200'],
    ['month' => '2026-11-01', 'owner' => null, 'organization' => '10', 'amount' => '500'],
    ['month' => '2026-11-01', 'owner' => null, 'organization' => '20', 'amount' => '700'],
    ['month' => '2026-11-01', 'owner' => null, 'organization' => null, 'amount' => '2000'],
    ['month' => '2026-10-01', 'owner' => '1', 'organization' => null, 'amount' => '999'],
];
$check('target mine: the person\'s (this month only)', Metrics::target($targets, $month, 'mine', 1, ['1', '2'], ['10']) === 100.0);
$check('target team: the organization\'s', Metrics::target($targets, $month, 'team', 1, ['1', '2'], ['10']) === 500.0);
$check('target team without an organization target: the people\'s', Metrics::target($targets, $month, 'team', 1, ['1', '2'], ['30']) === 300.0);
$check('target all: the company\'s', Metrics::target($targets, $month, 'all', 1, [], []) === 2000.0);
$noCompany = array_values(array_filter($targets, function ($t) {
    return $t['owner'] !== null || $t['organization'] !== null;
}));
$check('target all without a company target: the organizations\'', Metrics::target($noCompany, $month, 'all', 1, [], []) === 1200.0);
$check('target all with people only', Metrics::target(array_slice($targets, 0, 2), $month, 'all', 1, [], []) === 300.0);
$check('no target', Metrics::target([], $month, 'mine', 1, [], []) === null);
$check('the quarter adds up the months', Metrics::target($targets, Metrics::period('quarter', $today), 'mine', 1, [], []) === 1099.0);

// values as they come from Exment
$check('day of a date and time', Metrics::day('2026-11-29 10:00:00') === '2026-11-29' && Metrics::day('') === null && Metrics::day(null) === null);
$check('amounts with commas, empty', Metrics::amount('1,234') === 1234.0 && Metrics::amount(null) === 0.0 && Metrics::amount('x') === 0.0);
$check('weights: upper case, unknown', Metrics::weight('A') === 0.8 && Metrics::weight('z') === 0.0);

// target and actual (Actuals): by person, by organization, by month, the total, the CSV
$ad = function (array $v) {
    return $v + ['id' => 1, 'name' => 'Deal', 'stage' => 'lead', 'amount' => '0', 'expected_date' => null, 'won_date' => null, 'probability' => null, 'next_action_date' => null, 'owner' => '1'];
};
$q4 = Metrics::period('quarter', '2026-11-29'); // 2026-10-01 – 2026-12-31
$aDeals = [
    $ad(['id' => 1, 'owner' => '1', 'stage' => 'won', 'amount' => '300', 'won_date' => '2026-10-10']),
    $ad(['id' => 2, 'owner' => '1', 'stage' => 'won', 'amount' => '200', 'won_date' => '2026-11-05']),
    $ad(['id' => 3, 'owner' => '2', 'stage' => 'won', 'amount' => '500', 'won_date' => '2026-11-20']),
    $ad(['id' => 4, 'owner' => '2', 'stage' => 'won', 'amount' => '999', 'won_date' => '2026-09-30']), // before the quarter
    $ad(['id' => 5, 'owner' => '1', 'stage' => 'proposal', 'amount' => '1000', 'expected_date' => '2026-12-15', 'probability' => 'b']),
    $ad(['id' => 6, 'owner' => '3', 'stage' => 'lost', 'amount' => '700', 'expected_date' => '2026-11-15']),
];
$aTargets = [
    ['month' => '2026-10-01', 'owner' => '1', 'organization' => null, 'amount' => '200'],
    ['month' => '2026-11-01', 'owner' => '1', 'organization' => null, 'amount' => '200'],
    ['month' => '2026-12-01', 'owner' => '1', 'organization' => null, 'amount' => '200'],
    ['month' => '2026-11-01', 'owner' => '2', 'organization' => null, 'amount' => '400'],
    ['month' => '2026-11-01', 'owner' => null, 'organization' => '10', 'amount' => '1500'],  // org 10 sets its own
];
$act = Actuals::build($aDeals, $aTargets, $q4, 'team', '1', ['1', '2', '3'], ['10', '20'], ['1', '2', '3'], ['10' => ['1', '2'], '20' => ['3', '1']]);
$byId = function (array $rows) {
    $out = [];
    foreach ($rows as $r) {
        $out[$r['id']] = $r;
    }
    return $out;
};
$p = $byId($act['people']);
$check('actuals: person 1 target, result, rate, gap', [$p['1']['target'], $p['1']['won'], $p['1']['won_count'], $p['1']['rate'], $p['1']['gap']] === [600.0, 500.0, 2, 83, 100.0], $p['1']);
$check('actuals: person 1 forecast weighted (B 50%)', $p['1']['weighted'] == 500.0, $p['1']);
$check('actuals: person 2 beyond the target (negative gap), the deal before the quarter left out', [$p['2']['won'], $p['2']['rate'], $p['2']['gap']] === [500.0, 125, -100.0], $p['2']);
$check('actuals: person 3 without a target: no rate, no gap; a lost deal counts nothing', [$p['3']['target'], $p['3']['rate'], $p['3']['gap'], $p['3']['won'], $p['3']['weighted']] === [null, null, null, 0.0, 0.0], $p['3']);
$check('actuals: people by result, largest first', array_column($act['people'], 'id') === ['1', '2', '3'] || array_column($act['people'], 'id') === ['2', '1', '3'], array_column($act['people'], 'id'));
$o = $byId($act['organizations']);
$check('actuals: an organization with its own target uses it (not its people\'s)', [$o['10']['target'], $o['10']['won'], $o['10']['members']] === [1500.0, 1000.0, 2], $o['10']);
$check('actuals: an organization without one adds up its people\'s', [$o['20']['target'], $o['20']['won']] === [600.0, 500.0], $o['20']);
$check('actuals: the total of the team: the organization in November, the people in October and December (as the home)', $act['total']['target'] === Metrics::target($aTargets, $q4, 'team', '1', ['1', '2', '3'], ['10', '20']) && $act['total']['target'] === 200.0 + 1500.0 + 200.0, $act['total']);
$check('actuals: the total result is the home\'s', $act['total']['won'] === Metrics::summarize($aDeals, [], [], [], null, $q4, '2026-11-29')['won'] && $act['total']['won'] === 1000.0, $act['total']);
$check('actuals: 3 months in the quarter', array_column($act['months'], 'month') === ['2026-10', '2026-11', '2026-12'], array_column($act['months'], 'month'));
$check('actuals: the months add up to the total result', array_sum(array_column($act['months'], 'won')) === $act['total']['won']);
$check('actuals: November target of the team (organization 10)', $act['months'][1]['target'] === 1500.0, $act['months'][1]);
$check('actuals: a month of the year: 12 months', count(Actuals::months(Metrics::period('year', '2026-11-29'))) === 12 && count(Actuals::months($month)) === 1);
$mine = Actuals::build(Metrics::ofOwners($aDeals, ['1']), $aTargets, $q4, 'mine', '1', ['1'], [], ['1'], []);
$check('actuals mine: one person, no organization, the total is the person', count($mine['people']) === 1 && $mine['organizations'] === [] && $mine['total']['won'] === 500.0 && $mine['total']['target'] === 600.0, $mine['total']);

// the CSV: a text read as a formula gets a quote; numbers stay numbers
$check('csv cell: = + - @ get a quote', Actuals::cell('=HYPERLINK("http://x")') === '\'=HYPERLINK("http://x")' && Actuals::cell('+1') === "'+1" && Actuals::cell('-2') === "'-2" && Actuals::cell('@SUM(A1)') === "'@SUM(A1)");
$check('csv cell: a tab or a line break first gets a quote', Actuals::cell("\tx") === "'\tx" && Actuals::cell("\rx") === "'\rx");
$check('csv cell: plain text and numbers as they are', Actuals::cell('山田 太郎') === '山田 太郎' && Actuals::cell(-100.0) === -100.0 && Actuals::cell(5) === 5 && Actuals::cell('') === '' && Actuals::cell(null) === '');
$labels = array_combine(['kind', 'name', 'person', 'organization', 'total', 'target', 'won', 'won_count', 'rate', 'weighted', 'gap'], ['K', 'N', 'P', 'O', 'T', 'TG', 'W', 'WC', 'R', 'WF', 'G']);
$rows = Actuals::csvRows($act, ['1' => '=cmd|calc', '2' => 'Hanako'], ['10' => '@Sales', '20' => 'Support'], $labels);
$check('csv rows: header, 3 people, 2 organizations, the total', count($rows) === 1 + 3 + 2 + 1 && $rows[0][0] === 'K' && end($rows)[0] === 'T', count($rows));
$names = array_column(array_slice($rows, 1), 1);
$check('csv rows: names read as formulas are quoted, a person without a name is #id', in_array("'=cmd|calc", $names, true) && in_array("'@Sales", $names, true) && in_array('#3', $names, true) && !in_array('=cmd|calc', $names, true), $names);
$csv = Actuals::csv($rows);
$check('csv text: BOM, CRLF, the quoted name kept', substr($csv, 0, 3) === "\xEF\xBB\xBF" && strpos($csv, "\r\n") !== false && strpos($csv, "'=cmd|calc") !== false && substr_count($csv, "\r\n") === count($rows));
$check('csv text: a negative gap is a number', strpos($csv, ',-100,') !== false || strpos($csv, ',-100' . "\r\n") !== false, $csv);


// the target of a quarter or a year is the sum of its months, each by the rule
$byMonth = [
    ['month' => '2026-10-01', 'owner' => '1', 'organization' => null, 'amount' => '100'],
    ['month' => '2026-10-01', 'owner' => '2', 'organization' => null, 'amount' => '200'],
    ['month' => '2026-11-01', 'owner' => '1', 'organization' => null, 'amount' => '100'],
    ['month' => '2026-11-01', 'owner' => '2', 'organization' => null, 'amount' => '200'],
    ['month' => '2026-12-01', 'owner' => '1', 'organization' => null, 'amount' => '100'],
    ['month' => '2026-12-01', 'owner' => null, 'organization' => '10', 'amount' => '1000'], // December only
];
$check('target all of a quarter: the months without a company or organization target take the people\'s', Metrics::target($byMonth, $q4, 'all', 1, [], []) === 300.0 + 300.0 + 1000.0, Metrics::target($byMonth, $q4, 'all', 1, [], []));
$check('target team of a quarter: the organization in December, the people before', Metrics::target($byMonth, $q4, 'team', '1', ['1', '2'], ['10']) === 300.0 + 300.0 + 1000.0, Metrics::target($byMonth, $q4, 'team', '1', ['1', '2'], ['10']));
$check('target of a month with nothing: null; a quarter with one month: that month', Metrics::target($byMonth, Metrics::period('month', '2027-01-10'), 'all', 1, [], []) === null && Metrics::target(array_slice($byMonth, 4, 1), $q4, 'mine', '1', [], []) === 100.0);
$q4m = array_sum(array_map(function ($m) use ($byMonth) {
    return (float) Metrics::target($byMonth, $m, 'all', 1, [], []);
}, Actuals::months($q4)));
$check('target of a quarter = the sum of its months', Metrics::target($byMonth, $q4, 'all', 1, [], []) === $q4m);
// the home and the page of target and actual give the same numbers
foreach (['mine' => [['1'], ['1'], []], 'team' => [['1', '2'], ['1', '2'], ['10']], 'all' => [null, [], []]] as $scope => [$owners, $team, $orgs]) {
    $scoped = Metrics::ofOwners($aDeals, $owners);
    $people = $owners ?? ['1', '2', '3'];
    $page = Actuals::build($scoped, $byMonth, $q4, $scope, '1', $team, $orgs, $people, []);
    $home = Metrics::summarize($scoped, [], [], [], Metrics::target($byMonth, $q4, $scope, '1', $team, $orgs), $q4, '2026-11-29');
    $check("home = target and actual ($scope): target, result, rate, weighted", [$page['total']['target'], $page['total']['won'], $page['total']['rate'], $page['total']['weighted']] === [$home['target'], $home['won'], $home['rate'], $home['weighted']], [$page['total'], $home['target'], $home['won']]);
    $check("home = target and actual ($scope): the months add up to the total target", array_sum(array_map('floatval', array_column($page['months'], 'target'))) === (float) $page['total']['target']);
}

// today's visits and follow-ups (Today)
$td = '2026-12-07'; // a Monday
$acts = [
    ['id' => 1, 'subject' => 'Visit A', 'activity_at' => '2026-12-07 15:00:00', 'status' => 'planned', 'deal' => 10, 'owner' => '1'],
    ['id' => 2, 'subject' => 'Call B', 'activity_at' => '2026-12-07 09:30:00', 'status' => '', 'deal' => null, 'owner' => '1'],
    ['id' => 3, 'subject' => 'Done C', 'activity_at' => '2026-12-07 08:00:00', 'status' => 'done', 'deal' => 11, 'owner' => '1'],
    ['id' => 4, 'subject' => 'Next D', 'activity_at' => '2026-12-10 10:00:00', 'status' => 'planned', 'deal' => 10, 'owner' => '1'],
    ['id' => 5, 'subject' => 'Far E', 'activity_at' => '2026-12-20 10:00:00', 'status' => 'planned', 'deal' => 10, 'owner' => '1'],
    ['id' => 6, 'subject' => 'Done later F', 'activity_at' => '2026-12-09 10:00:00', 'status' => 'done', 'deal' => 10, 'owner' => '1'],
    ['id' => 7, 'subject' => 'No date', 'activity_at' => '', 'status' => 'planned', 'deal' => 10, 'owner' => '1'],
];
$tDeals = [
    $ad(['id' => 10, 'name' => 'Late', 'stage' => 'proposal', 'next_action_date' => '2026-12-01']),
    $ad(['id' => 11, 'name' => 'Today', 'stage' => 'quote', 'next_action_date' => '2026-12-07']),
    $ad(['id' => 12, 'name' => 'Later', 'stage' => 'lead', 'next_action_date' => '2026-12-09']),
    $ad(['id' => 13, 'name' => 'No next, far', 'stage' => 'lead', 'expected_date' => '2027-03-01']),
    $ad(['id' => 14, 'name' => 'No next, near', 'stage' => 'proposal', 'expected_date' => '2026-12-20']),
    $ad(['id' => 15, 'name' => 'No next, no date', 'stage' => 'lead']),
    $ad(['id' => 16, 'name' => 'Won', 'stage' => 'won', 'next_action_date' => '2026-11-01']),
    $ad(['id' => 17, 'name' => 'Lost', 'stage' => 'lost']),
    $ad(['id' => 18, 'name' => 'Very late', 'stage' => 'lead', 'next_action_date' => '2026-11-20 00:00:00']),
];
$plan = Today::plan($acts, $tDeals, $td);
$check('today: still to do, by time (an empty status is not done)', array_column($plan['planned'], 'id') === [2, 1], array_column($plan['planned'], 'id'));
$check('today: done today apart', array_column($plan['done'], 'id') === [3]);
$check('today: coming up within 7 days, not done, not today', array_column($plan['upcoming'], 'id') === [4], array_column($plan['upcoming'], 'id'));
$check('today: an activity without a date is left out', !in_array(7, array_merge(array_column($plan['planned'], 'id'), array_column($plan['upcoming'], 'id')), true));
$check('today: follow-ups late, the oldest first (a date and time read as its day)', array_column($plan['overdue'], 'id') === [18, 10] && $plan['overdue'][0]['next_action_date'] === '2026-11-20', array_column($plan['overdue'], 'id'));
$check('today: follow-ups of today', array_column($plan['due_today'], 'id') === [11]);
$check('today: a deal won or lost is never to follow; a later date is not yet', !in_array(16, array_column($plan['overdue'], 'id'), true) && !in_array(12, array_merge(array_column($plan['overdue'], 'id'), array_column($plan['due_today'], 'id')), true));
$check('today: open deals without a next action, the nearest expected date first', array_column($plan['no_next'], 'id') === [14, 13, 15] && $plan['no_next_more'] === 0, array_column($plan['no_next'], 'id'));
$many = [];
for ($i = 1; $i <= Today::NO_NEXT_MAX + 5; $i++) {
    $many[] = $ad(['id' => 100 + $i, 'stage' => 'lead']);
}
$big = Today::plan([], $many, $td);
$check('today: at most NO_NEXT_MAX deals without a next action, the rest counted', count($big['no_next']) === Today::NO_NEXT_MAX && $big['no_next_more'] === 5);
$check('postpone: tomorrow, in a week', Today::postpone('tomorrow', $td) === '2026-12-08' && Today::postpone('next_week', $td) === '2026-12-14');
$check('postpone: next Monday (on a Monday: a week later; on a Friday: 3 days)', Today::postpone('next_monday', $td) === '2026-12-14' && Today::postpone('next_monday', '2026-12-11') === '2026-12-14');
$check('postpone: a month end and a year end', Today::postpone('tomorrow', '2026-12-31') === '2027-01-01' && Today::postpone('next_week', '2027-02-25') === '2027-03-04');
$check('postpone: an unknown choice is refused', Today::postpone('yesterday', $td) === null && Today::postpone('', $td) === null);
echo $bad === 0 ? "all passed\n" : "$bad failed\n";
exit($bad === 0 ? 0 : 1);
