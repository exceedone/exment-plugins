<?php
// ExmentPM: the ranking over time counts what the ranking counts.
//
// Run inside a test Exment that has ExmentPM set up (docker-exment, MySQL / MariaDB):
//   cd /path/to/exment && php /path/to/project-management/tools/test-pm-ranking-series-db.php [--perf=50000]
// Random issues, comments, reactions, ★ and status changes are written straight into the tables
// (with self reactions, authors not known, deleted issues and comments, revisions that are not JSON,
// a project the viewer does not choose), and the counts per day of PortalRankingTrait::rankDaily(),
// summed over a day, weeks and a month, must be those of rankCounts() for the same period, for every
// category and 総合. The completion read here (rankDailyDone without the JSON functions) must give
// the same as the one grouped in SQL. Everything is made in a transaction and rolled back.
// --perf=N also writes N issues, N comments, N revisions and N/2 reactions and times the reads.
require getcwd() . '/vendor/autoload.php';
$app = require getcwd() . '/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
\Exceedone\Exment\Middleware\Morph::defineMorphMap();

use App\Plugins\ExmentPM\PmPortalController;
use App\Plugins\ExmentPM\PortalDefinition;
use App\Plugins\ExmentPM\PortalRankingSeries;
use App\Plugins\ExmentPM\Star;
use Carbon\Carbon;
use Exceedone\Exment\Model\CustomTable;
use Exceedone\Exment\Model\LoginUser;
use Exceedone\Exment\Model\System;

$fail = 0;
function ok($cond, $label, $detail = '')
{
    global $fail;
    echo ($cond ? 'ok   ' : 'FAIL ') . $label . ($cond ? '' : '  -> ' . (is_string($detail) ? $detail : json_encode($detail))) . "\n";
    if (!$cond) {
        $fail++;
    }
}
$perf = 0;
foreach ($_SERVER['argv'] ?? [] as $arg) {
    if (preg_match('/^--perf=(\d+)$/', $arg, $m)) {
        $perf = intval($m[1]);
    }
}

\Auth::guard('admin')->login(LoginUser::where('base_user_id', 1)->first());
System::clearRequestSession();
$def = PortalDefinition::config();
$issueTable = CustomTable::getEloquent(strval($def['issue_table']));
$projectTable = CustomTable::getEloquent('project');
$issueSql = $issueTable->getValueModel()->getTable();
$projectSql = $projectTable->getValueModel()->getTable();
$commentClass = getModelName('comment');
$commentSql = (new $commentClass())->getTable();
$statusCol = strval($def['issue']['status']);
$assigneeCol = strval($def['issue']['assignees']);
$ctl = app(PmPortalController::class);
$call = function (string $method, ...$args) use ($ctl) {
    return \Closure::bind(function () use ($method, $args) {
        return $this->{$method}(...$args);
    }, $ctl, PmPortalController::class)();
};
// the weights of the ranking (a protected static of the controller), read by reflection
$weightsProperty = new \ReflectionProperty(PmPortalController::class, 'rank_weights');
$weightsProperty->setAccessible(true);
$weights = $weightsProperty->getValue();

\DB::beginTransaction();
try {
    $now = Carbon::now();
    $suuid = function () {
        return substr(md5(uniqid('', true) . mt_rand()), 0, 20);
    };
    $at = function (int $daysAgo, int $sec) {
        return Carbon::today()->subDays($daysAgo)->addSeconds($sec)->format('Y-m-d H:i:s');
    };
    $projects = [];
    foreach (['RT1', 'RT2', 'RT3'] as $name) {
        $projects[] = \DB::table($projectSql)->insertGetId(['suuid' => $suuid(), 'value' => json_encode(['name' => $name, 'project_code' => $name]),
            'created_at' => $now, 'updated_at' => $now, 'created_user_id' => 1, 'updated_user_id' => 1]);
    }
    $chosen = [$projects[0], $projects[1]];
    $done = [];
    foreach ($chosen as $pid) {
        foreach ($call('doneKeys', $pid, $statusCol) as $key) {
            $done[strval($key)] = true;
        }
    }
    unset($done['']);
    $doneKeys = array_keys($done);
    ok(!empty($doneKeys), 'the site has done statuses', $doneKeys);
    $statuses = array_merge(array_map('strval', $doneKeys), array_values(array_diff(['1', '2', '3', '4', '5', '6', '7', 'x'], array_map('strval', $doneKeys))));
    $people = [2, 3, 4, 5, 6, 7];

    $make = function (int $nIssues, int $days, int $seed) use (&$projects, $issueSql, $commentSql, $issueTable, $statuses, $people, $suuid, $at, $statusCol, $assigneeCol) {
        mt_srand($seed);
        $pick = function (array $a) {
            return $a[mt_rand(0, count($a) - 1)];
        };
        $issues = [];
        $rows = [];
        $flush = function (string $table, array &$rows) {
            foreach (array_chunk($rows, 1000) as $chunk) {
                \DB::table($table)->insert($chunk);
            }
            $rows = [];
        };
        $firstIssue = intval(\DB::table($issueSql)->max('id')) + 1;
        for ($i = 0; $i < $nIssues; $i++) {
            $as = mt_rand(0, 4) === 0 ? [] : array_values(array_unique([$pick($people), $pick($people)]));
            $author = mt_rand(0, 30) === 0 ? null : $pick($people);
            $created = $at(mt_rand(0, $days), mt_rand(0, 86399));
            $rows[] = ['id' => $firstIssue + $i, 'suuid' => $suuid(), 'parent_type' => 'project', 'parent_id' => $pick($projects),
                'value' => json_encode([$statusCol => $pick($statuses), $assigneeCol => array_map('strval', $as), 'subject' => 'rt']),
                'created_at' => $created, 'updated_at' => $created, 'deleted_at' => mt_rand(0, 20) === 0 ? $created : null,
                'created_user_id' => $author, 'updated_user_id' => $author];
            $issues[] = ['id' => $firstIssue + $i, 'author' => $author];
        }
        $flush($issueSql, $rows);
        $firstComment = intval(\DB::table($commentSql)->max('id')) + 1;
        $comments = [];
        for ($i = 0; $i < $nIssues * 2; $i++) {
            $issue = $pick($issues);
            $author = mt_rand(0, 30) === 0 ? null : $pick($people);
            $created = $at(mt_rand(0, $days), mt_rand(0, 86399));
            $rows[] = ['id' => $firstComment + $i, 'suuid' => $suuid(), 'parent_type' => $issueTable->table_name, 'parent_id' => $issue['id'],
                'value' => json_encode(['comment_detail' => 'rt']), 'created_at' => $created, 'updated_at' => $created,
                'deleted_at' => mt_rand(0, 20) === 0 ? $created : null, 'created_user_id' => $author, 'updated_user_id' => $author];
            $comments[] = ['id' => $firstComment + $i, 'author' => $author];
        }
        $flush($commentSql, $rows);
        $kinds = array_merge(array_map(function ($k) {
            return Star::REACTION_PREFIX . $k;
        }, Star::REACTIONS), ['r:zzz', Star::TYPE_STAR, Star::TYPE_STAR, Star::TYPE_WATCH, Star::TYPE_READ]);
        $seen = [];
        for ($i = 0; $i < $nIssues * 3; $i++) {
            $onIssue = mt_rand(0, 1) === 0;
            $target = $onIssue ? $pick($issues) : $pick($comments);
            $type = $onIssue ? $issueTable->table_name : 'comment';
            $kind = $pick($kinds);
            // one in five by the author: never counted
            $user = mt_rand(0, 4) === 0 && $target['author'] ? $target['author'] : $pick($people);
            $key = $kind . '|' . $type . '|' . $target['id'] . '|' . $user;
            if (isset($seen[$key])) {
                continue;
            }
            $seen[$key] = true;
            $created = $at(mt_rand(0, $days), mt_rand(0, 86399));
            $rows[] = ['star_type' => $kind, 'target_type' => $type, 'target_id' => strval($target['id']), 'user_id' => $user,
                'created_at' => $created, 'updated_at' => $created];
        }
        $flush('exment_stars', $rows);
        for ($i = 0; $i < $nIssues * 2; $i++) {
            $issue = $pick($issues);
            $old = [$statusCol => $pick($statuses)];
            $new = [$statusCol => $pick($statuses)];
            if (mt_rand(0, 2) > 0) {
                $new[$assigneeCol] = mt_rand(0, 3) === 0 ? [] : [strval($pick($people))];
            }
            if (mt_rand(0, 9) === 0) {
                unset($old[$statusCol]);
            }
            $created = $at(mt_rand(0, $days), mt_rand(0, 86399));
            $rows[] = ['suuid' => $suuid(), 'revisionable_type' => $issueTable->table_name, 'revisionable_id' => $issue['id'], 'revision_no' => 1, 'key' => 'value',
                'old_value' => mt_rand(0, 40) === 0 ? 'not json' : json_encode($old), 'new_value' => json_encode($new),
                'created_at' => $created, 'updated_at' => $created, 'deleted_at' => mt_rand(0, 30) === 0 ? $created : null, 'create_user_id' => 1];
        }
        $flush('revisions', $rows);
    };
    $make(400, 70, 7);

    // the counts of rankDaily over [from, to), as rankCounts gives them
    $sumDaily = function (array $daily, string $from, string $to) use ($weights) {
        $out = ['done' => [], 'created' => [], 'comments' => [], 'rx_recv' => [], 'rx_given' => [], 'star' => [], 'total' => []];
        foreach ($daily as $row) {
            if (strcmp($row['d'], substr($from, 0, 10)) < 0 || strcmp($row['d'], substr($to, 0, 10)) >= 0 || $row['u'] <= 0) {
                continue;
            }
            $out[$row['c']][$row['u']] = ($out[$row['c']][$row['u']] ?? 0) + $row['n'];
        }
        foreach (PortalRankingSeries::score(array_values(array_filter($daily, function ($row) use ($from, $to) {
            return strcmp($row['d'], substr($from, 0, 10)) >= 0 && strcmp($row['d'], substr($to, 0, 10)) < 0;
        })), 'total', $weights) as $row) {
            $out['total'][$row['u']] = ($out['total'][$row['u']] ?? 0) + $row['n'];
        }
        foreach ($out as &$byUser) {
            ksort($byUser);
        }

        return $out;
    };
    $norm = function (array $counts) {
        foreach ($counts as &$byUser) {
            $byUser = array_filter($byUser, function ($n, $u) {
                return $n !== 0 && $u > 0;
            }, ARRAY_FILTER_USE_BOTH);
            ksort($byUser);
        }

        return $counts;
    };
    $wide = [Carbon::today()->subDays(80)->format('Y-m-d 00:00:00'), Carbon::tomorrow()->format('Y-m-d 00:00:00')];
    $daily = $call('rankDaily', $chosen, $wide[0], $wide[1]);
    ok(count($daily) > 100, 'rankDaily gives rows per day', count($daily));
    ok(count(array_filter($daily, function ($r) {
        return !preg_match('/^\d{4}-\d{2}-\d{2}$/', $r['d']);
    })) === 0, 'every row has a day');
    $ranges = [];
    for ($w = 0; $w < 10; $w++) {
        $from = Carbon::today()->startOfWeek(Carbon::MONDAY)->subWeeks($w);
        $ranges[] = ['week -' . $w, $from, $from->copy()->addWeek()];
    }
    $m = Carbon::today()->startOfMonth()->subMonth();
    $ranges[] = ['last month', $m, $m->copy()->addMonth()];
    $d = Carbon::today()->subDays(3);
    $ranges[] = ['a day', $d, $d->copy()->addDay()];
    $ranges[] = ['70 days', Carbon::today()->subDays(70), Carbon::tomorrow()];
    $total = 0;
    foreach ($ranges as [$label, $from, $to]) {
        $want = $norm($call('rankCounts', $chosen, $from, $to));
        $got = $norm($sumDaily($daily, $from->format('Y-m-d H:i:s'), $to->format('Y-m-d H:i:s')));
        foreach ($want as $cat => $byUser) {
            $total += array_sum($byUser);
            ok($byUser == $got[$cat], $label . ': ' . $cat . ' as the ranking (' . array_sum($byUser) . ')', ['ranking' => $byUser, 'series' => $got[$cat]]);
        }
    }
    ok($total > 1000, 'the ranges count things', $total);

    // one project: its rows of the two
    $one = $call('rankDaily', [$chosen[0]], $wide[0], $wide[1]);
    $agg = function (array $rows) {
        $o = [];
        foreach ($rows as $r) {
            $k = $r['d'] . '|' . $r['c'] . '|' . $r['u'] . '|' . $r['p'];
            $o[$k] = ($o[$k] ?? 0) + $r['n'];
        }
        ksort($o);

        return $o;
    };
    ok($agg($one) == $agg(array_filter($daily, function ($r) use ($chosen) {
        return $r['p'] === $chosen[0];
    })), 'one project chosen: the rows of that project');
    ok(count(array_filter($daily, function ($r) use ($projects) {
        return $r['p'] === $projects[2];
    })) === 0, 'a project not chosen is not counted');
    ok($call('rankDaily', [], $wide[0], $wide[1]) === [], 'no project: nothing');

    // completion read here (other databases) = grouped in SQL
    $sqlDone = $agg($call('rankDailyDone', $chosen, $wide[0], $wide[1], 'mysql'));
    $phpDone = $agg($call('rankDailyDone', $chosen, $wide[0], $wide[1], 'sqlite'));
    ok(!empty($sqlDone) && $sqlDone == $phpDone, 'completion: read here = grouped in SQL (' . array_sum($sqlDone) . ')');

    if ($perf > 0) {
        $make($perf, 400, 99);
        $time = function (callable $f) {
            $t = microtime(true);
            $r = $f();

            return [round((microtime(true) - $t) * 1000), $r];
        };
        $all = [$projects[0], $projects[1], $projects[2]];
        echo "perf: issues " . \DB::table($issueSql)->count() . ", comments " . \DB::table($commentSql)->count()
            . ", revisions " . \DB::table('revisions')->count() . ", stars " . \DB::table('exment_stars')->count() . "\n";
        foreach ([['day', 30], ['week', 12], ['week', 52], ['month', 12]] as [$unit, $n]) {
            $b = PortalRankingSeries::buckets($unit, $n, Carbon::today()->format('Y-m-d'));
            $prev = PortalRankingSeries::previous($unit, $b);
            [$ms, $rows] = $time(function () use ($call, $all, $prev, $b) {
                return $call('rankDaily', $all, $prev[0]['k'] . ' 00:00:00', $b[count($b) - 1]['to'] . ' 00:00:00');
            });
            [$ms2] = $time(function () use ($rows, $unit, $b, $prev, $weights) {
                $s = PortalRankingSeries::score($rows, 'total', $weights);

                return [PortalRankingSeries::fold($s, $unit, $b, 'u'), PortalRankingSeries::fold($s, $unit, $prev, 'u'), PortalRankingSeries::fold($s, $unit, $b, 'p')];
            });
            echo "perf: $n $unit (+ the $n before): rankDaily {$ms} ms, " . count($rows) . " rows; fold {$ms2} ms\n";
        }
        // each query of one read (12 weeks and the 12 before)
        $log = [];
        \DB::listen(function ($q) use (&$log) {
            $log[] = round($q->time) . ' ms  ' . substr(preg_replace('/\s+/', ' ', $q->sql), 0, 90);
        });
        $b = PortalRankingSeries::buckets('week', 12, Carbon::today()->format('Y-m-d'));
        $call('rankDaily', $all, PortalRankingSeries::previous('week', $b)[0]['k'] . ' 00:00:00', $b[11]['to'] . ' 00:00:00');
        foreach ($log as $line) {
            echo "perf:   $line\n";
        }
        $log = [];
        foreach ([['week', Carbon::today()->startOfWeek(Carbon::MONDAY)], ['month', Carbon::today()->startOfMonth()]] as [$p, $from]) {
            [$ms] = $time(function () use ($call, $all, $from, $p) {
                return $call('rankCounts', $all, $from, $p === 'week' ? $from->copy()->addWeek() : $from->copy()->addMonth());
            });
            echo "perf: the ranking's own count (rankCounts) for this $p: {$ms} ms\n";
        }
    }
} finally {
    \DB::rollBack();
}
echo $fail ? "$fail failed\n" : "all passed\n";
exit($fail ? 1 : 0);
