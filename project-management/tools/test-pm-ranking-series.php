<?php

/**
 * ExmentPM: the ranking over time (ranking?v=ts) without a database - the periods (day, week from
 * Monday, month), the periods before, the arrows, a week or a month summed from the days, 総合 from
 * the points of the ranking, the rows with the difference, the sums and the lines of the file; and
 * that the page, its route and its texts are there.
 *
 *   php project-management/tools/test-pm-ranking-series.php
 */

use App\Plugins\ExmentPM\PortalRankingSeries as S;

$dir = __DIR__ . '/../ExmentPM/';
require $dir . 'PortalRankingSeries.php';

$failed = 0;
function pm_rts_check($name, $cond, $extra = null)
{
    global $failed;
    echo ($cond ? 'ok   ' : 'FAIL ') . $name . ($cond || $extra === null ? '' : '  ' . json_encode($extra, JSON_UNESCAPED_UNICODE)) . PHP_EOL;
    if (!$cond) {
        $failed++;
    }
}
$keys = function (array $buckets) {
    return array_map(function ($b) {
        return $b['k'];
    }, $buckets);
};

// what is asked, made safe
pm_rts_check('nothing asked: 12 weeks to today', S::normalize(null, null, null, '2026-12-11') === ['week', 12, '2026-12-11']);
pm_rts_check('a unit it does not know: weeks', S::normalize('year', '3', '2026-12-01', '2026-12-11') === ['week', 3, '2026-12-01']);
pm_rts_check('at most the periods of the unit, at least one', S::normalize('day', '5000', null, '2026-12-11')[1] === 92 && S::normalize('month', '-4', null, '2026-12-11')[1] === 1);
pm_rts_check('not after today', S::normalize('day', 7, '2027-01-05', '2026-12-11')[2] === '2026-12-11');
pm_rts_check('not a day: today', S::normalize('day', 7, '2026-02-30', '2026-12-11')[2] === '2026-12-11' && S::normalize('day', 7, "2026-12-01'", '2026-12-11')[2] === '2026-12-11');

// the periods
pm_rts_check('a week starts on Monday (as the ranking)', S::bucketKey('week', '2026-12-13') === '2026-12-07' && S::bucketKey('week', '2026-12-07') === '2026-12-07');
pm_rts_check('a month starts on the 1st', S::bucketKey('month', '2026-02-28') === '2026-02-01');
pm_rts_check('7 days to the 11th', $keys(S::buckets('day', 7, '2026-12-11')) === ['2026-12-05', '2026-12-06', '2026-12-07', '2026-12-08', '2026-12-09', '2026-12-10', '2026-12-11']);
$weeks = S::buckets('week', 3, '2026-12-11');
pm_rts_check('3 weeks: Mondays, the last one holds the day', $keys($weeks) === ['2026-11-23', '2026-11-30', '2026-12-07'] && $weeks[2]['to'] === '2026-12-14', $weeks);
$months = S::buckets('month', 3, '2027-01-31');
pm_rts_check('3 months over the end of a year; to is the next 1st', $keys($months) === ['2026-11-01', '2026-12-01', '2027-01-01'] && $months[2]['to'] === '2027-02-01');
pm_rts_check('a month from the 31st does not jump a month', $keys(S::buckets('month', 2, '2026-03-31')) === ['2026-02-01', '2026-03-01']);
pm_rts_check('labels: day and week n/j, month Y/m', S::buckets('day', 1, '2026-12-05')[0]['l'] === '12/5' && $weeks[0]['l'] === '11/23' && $months[0]['l'] === '2026/11');
pm_rts_check('the periods before: as many, just before', $keys(S::previous('week', $weeks)) === ['2026-11-02', '2026-11-09', '2026-11-16']
    && $keys(S::previous('month', $months)) === ['2026-08-01', '2026-09-01', '2026-10-01']);

// the arrows
pm_rts_check('← 12 weeks: the Sunday of the week 12 weeks before', S::shift('week', 12, '2026-12-11', -1, '2026-12-11') === '2026-09-20');
pm_rts_check('→ never after today', S::shift('week', 12, '2026-09-20', 1, '2026-12-11') === '2026-12-11' && S::shift('day', 30, '2026-12-01', 1, '2026-12-11') === '2026-12-11');
pm_rts_check('← 3 months: the last day of that month', S::shift('month', 3, '2026-12-11', -1, '2026-12-11') === '2026-09-30');
pm_rts_check('← 7 days', S::shift('day', 7, '2026-12-11', -1, '2026-12-11') === '2026-12-04');

// counted per day by the database, summed here
$daily = [
    ['d' => '2026-12-07', 'c' => 'done', 'u' => 3, 'p' => 10, 'n' => 2],
    ['d' => '2026-12-08', 'c' => 'created', 'u' => 3, 'p' => 10, 'n' => 1],
    ['d' => '2026-12-13', 'c' => 'comments', 'u' => 3, 'p' => 20, 'n' => 4],
    ['d' => '2026-12-09', 'c' => 'rx_given', 'u' => 3, 'p' => 20, 'n' => 9],
    ['d' => '2026-12-01', 'c' => 'done', 'u' => 5, 'p' => 20, 'n' => 1],
    ['d' => '2026-12-02', 'c' => 'star', 'u' => 5, 'p' => 10, 'n' => 2],
    ['d' => '2026-11-20', 'c' => 'done', 'u' => 5, 'p' => 10, 'n' => 3],
    ['d' => '2026-12-10', 'c' => 'created', 'u' => 0, 'p' => 10, 'n' => 5],
];
$w = ['done' => 3, 'created' => 1, 'comments' => 1, 'rx_recv' => 1, 'star' => 1];
$total = S::score($daily, 'total', $w);
pm_rts_check('総合: the points of the ranking; 付けたリアクション has none; nobody (0) is not counted',
    array_sum(array_column($total, 'n')) === 6 + 1 + 4 + 3 + 2 + 9 && count($total) === 6, $total);
pm_rts_check('a category alone: its own counts', array_column(S::score($daily, 'done', $w), 'n') === [2, 1, 3]);
$two = S::buckets('week', 2, '2026-12-11');
$by = S::fold($total, 'week', $two, 'u');
pm_rts_check('a week is the sum of its days (Sunday 13th in the week of the 7th)', $by[3] === ['2026-12-07' => 6 + 1 + 4] && $by[5] === ['2026-11-30' => 3 + 2], $by);
pm_rts_check('a day outside the periods is left out', !isset($by[5]['2026-11-16']));
pm_rts_check('per project', S::fold($total, 'week', $two, 'p') === [10 => ['2026-12-07' => 7, '2026-11-30' => 2], 20 => ['2026-12-07' => 4, '2026-11-30' => 3]]);
$before = S::fold($total, 'week', S::previous('week', $two), 'u');
pm_rts_check('the periods before', $before === [5 => ['2026-11-16' => 9]], $before);

$rows = S::table(['3' => ['2026-12-07' => 11], '5' => ['2026-11-30' => 5], '8' => ['2026-12-07' => 5], '9' => ['2026-12-07' => 1]],
    [5 => ['2026-11-16' => 9], 7 => ['2026-11-16' => 4], 8 => ['2026-11-23' => 5]], $two, [3 => 'Ken', 5 => 'Ann', 7 => 'Bob', 8 => 'Cy']);
pm_rts_check('rows: the most first, ties share a rank (then the most before, then the name)',
    array_column($rows, 'n') === ['Ken', 'Ann', 'Cy', 'Bob'] && array_column($rows, 'rank') === [1, 2, 2, 4], $rows);
pm_rts_check('values per period, total, before and the difference', $rows[0]['pts'] === [0, 11] && $rows[0]['prev'] === 0 && $rows[0]['diff'] === 11
    && $rows[1]['pts'] === [5, 0] && $rows[1]['prev'] === 9 && $rows[1]['diff'] === -4 && $rows[2]['diff'] === 0);
pm_rts_check('somebody with only the periods before is a row (0, going down)', $rows[3]['total'] === 0 && $rows[3]['diff'] === -4);
pm_rts_check('only the ids that have a name (a user no longer there, a project the viewer cannot open)', !in_array(9, array_column($rows, 'id'), true));
pm_rts_check('the sums of the periods', S::totals(['3' => ['2026-12-07' => 11], '5' => ['2026-11-30' => 5, '2026-12-07' => 1]], $two) === [5, 12]);
$lines = S::lines(array_slice($rows, 0, 2), [5, 12], 13, 'Total');
pm_rts_check('the file: rank, name, each period, total, before, difference; then the sums',
    $lines[0] === [1, 'Ken', 0, 11, 11, 0, 11] && $lines[2] === ['', 'Total', 5, 12, 17, 13, 4], $lines);

// the page, the route, the texts
$view = file_get_contents($dir . 'resources/views/ranking.blade.php');
$part = file_get_contents($dir . 'resources/views/_ranking-series.blade.php');
$trait = file_get_contents($dir . 'PortalRankingTrait.php');
$config = json_decode(file_get_contents($dir . 'config.json'), true);
pm_rts_check('the head switches between the ranking and the series', strpos($view, "\$mode_urls['ts']") !== false && strpos($view, "@include(PortalDefinition::view('_ranking-series'))") !== false);
pm_rts_check('the file has its route and its method', in_array(['method' => 'get', 'uri' => 'ranking/export', 'function' => 'rankingExport'], $config['routes'] ?? $config['route'] ?? [], true)
    && preg_match('/function rankingExport\(\)/', file_get_contents($dir . 'PluginPage.php')) === 1);
pm_rts_check('the same filters as the ranking (one reader of c, pj and the projects)', substr_count($trait, '$this->rankFilters($request)') === 2 && substr_count($trait, '$this->topbarCards()') === 1);
pm_rts_check('grouped by the day in the database', strpos($trait, '->groupByRaw($day(') !== false && strpos($trait, "->groupByRaw('DATE(") !== false);
pm_rts_check('the JSON for the script is escaped for a <script> block', strpos($part, 'JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT') !== false);
$langs = ['ja', 'en', 'vi', 'de', 'es', 'ko', 'zh_CN'];
preg_match_all("/\\\$r\('([a-z_]+)'/", $view . $part, $m);
preg_match_all("/'(ts_[a-z_]+)'/", $trait, $m2);
$used = array_filter(array_unique(array_merge($m[1], $m2[1], ['ts_unit_day', 'ts_unit_week', 'ts_unit_month', 'ts_n_day', 'ts_n_week', 'ts_n_month'])), function ($k) {
    return substr($k, -1) !== '_'; // a prefix: its keys are listed
});
foreach ($langs as $lang) {
    $file = require $dir . 'resources/lang/' . $lang . '/pmportal.php';
    $missing = array_values(array_filter($used, function ($k) use ($file) {
        return !isset($file['rank'][$k]);
    }));
    pm_rts_check($lang . ': every text of the series', empty($missing), $missing);
}

echo $failed ? "$failed failed" . PHP_EOL : 'all passed' . PHP_EOL;
exit($failed ? 1 : 0);
