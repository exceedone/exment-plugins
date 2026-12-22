<?php
// ExmentPM: what the portal's home (the project cards and the dashboard: the tabs of "my issues", the unread
// tab, the feed) costs on the server on a site of some size: projects of thousands of issues, the reader's
// many read marks, comments and history of others. The page is built twice: with nothing kept (the first
// visit after a change) and again (the next visit). Printed: the time and the queries by part (Server-Timing),
// the statements that take longest with their plan (EXPLAIN), the statements run again with the same values.
//
// Checked: the second visit runs at most PM_HOME_WARM_QUERIES queries (default 55) and no statement over
// PM_HOME_SLOW_MS (default 0: not checked); what the home shows follows at once a save of an issue (the
// closed tab, the counts), a reading of an issue by the reader and a comment of somebody else (the unread
// tab and its count).
//
// Run inside a test Exment that has ExmentPM set up (install-smoke, docker-exment):
//   cd /path/to/exment && php /path/to/project-management/tools/test-pm-home-cost-db.php
//   PM_HOME_PROJECTS=6  PM_HOME_ISSUES=1000   the projects and the issues of each
// Everything is made inside a transaction and rolled back.
require getcwd() . '/vendor/autoload.php';
$app = require getcwd() . '/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
\Exceedone\Exment\Middleware\Morph::defineMorphMap();

use App\Plugins\ExmentPM\PortalDefinition;
use App\Plugins\ExmentPM\PortalTiming;
use App\Plugins\ExmentPM\Star;
use Exceedone\Exment\Enums\SystemTableName;
use Exceedone\Exment\Model\CustomTable;
use Exceedone\Exment\Model\LoginUser;

$fail = 0;
function ok($cond, $label, $detail = '')
{
    global $fail;
    echo ($cond ? 'ok   ' : 'FAIL ') . $label . ($cond ? '' : '  -> ' . $detail) . "\n";
    if (!$cond) {
        $fail++;
    }
}

config(['cache.default' => 'array', 'exment.pmportal.server_timing' => true, 'exment.pmportal.public_assets' => false]);
$guard = strval(config('admin.auth.guard') ?: 'admin');
$login = LoginUser::where('base_user_id', 1)->first();
\Illuminate\Support\Facades\Auth::guard($guard)->setUser($login);
\Illuminate\Support\Facades\Auth::shouldUse($guard);

$projectsN = max(1, intval(getenv('PM_HOME_PROJECTS') ?: 6));
$issuesN = max(20, intval(getenv('PM_HOME_ISSUES') ?: 1000));
$warmMax = intval(getenv('PM_HOME_WARM_QUERIES') ?: 55);
$slowMax = floatval(getenv('PM_HOME_SLOW_MS') ?: 0);
$def = PortalDefinition::config();
$is = $def['issue'];
$issueTable = CustomTable::getEloquent(strval(array_get($def, 'issue_table')));
$projectTable = CustomTable::getEloquent(strval(array_get($def, 'project_table', 'project')));
$commentTable = CustomTable::getEloquent(SystemTableName::COMMENT);
$me = 1;
$users = \DB::table(getDBTableName(CustomTable::getEloquent('user')))->whereNull('deleted_at')->orderBy('id')->limit(6)->pluck('id')->map(function ($v) {
    return intval($v);
})->all();
$others = array_values(array_diff($users, [$me]));
if (empty($others)) {
    $others = [$me];
}

/**
 * Rows copied from one saved through Exment, with other values (on a table on typed columns: as Exment
 * writes them, MigrateSchema::storageProjector).
 *
 * @param array<int, array<string, mixed>> $values for each row: its JSON value and its own columns
 */
function pm_hc_copy($table, $template, array $values): void
{
    $name = $template->getTable();
    $tpl = (array) \DB::table($name)->where('id', $template->id)->first();
    $keep = array_values(array_filter(array_keys($tpl), function ($c) {
        return $c !== 'id' && strpos($c, 'column_') !== 0;
    }));
    $projector = \App\Plugins\ExmentPM\Migrate\MigrateSchema::storageProjector(intval($table->id));
    $rows = [];
    foreach ($values as $n => $v) {
        $row = [];
        foreach ($keep as $c) {
            $row[$c] = $tpl[$c];
        }
        foreach ($v as $c => $x) {
            if ($c !== 'value') {
                $row[$c] = $x;
            }
        }
        $row['value'] = json_encode($v['value'], JSON_UNESCAPED_UNICODE);
        if ($projector !== null) {
            foreach (array_keys($row) as $c) {
                if ($c === 'value_original' || strpos($c, 'pcol_') === 0) {
                    $row[$c] = null;
                }
            }
            $row = array_intersect_key($projector($row), array_flip($keep));
        }
        if (array_key_exists('suuid', $row)) {
            $row['suuid'] = substr(md5($name . $n . microtime()), 0, 20);
        }
        $rows[] = $row;
        if (count($rows) === 500) {
            \DB::table($name)->insert($rows);
            $rows = [];
        }
    }
    if ($rows) {
        \DB::table($name)->insert($rows);
    }
}

/** The home as a visit builds it: [Server-Timing header, queries (sql, bindings, ms), ms]. */
function pm_hc_home(bool $cold): array
{
    if ($cold) {
        \Illuminate\Support\Facades\Cache::flush();
    }
    \Exceedone\Exment\Model\System::clearRequestSession();
    $GLOBALS['pm_hc_q'] = [];
    $GLOBALS['pm_hc_on'] = true;
    $request = \Illuminate\Http\Request::create('/admin/plugins/exment_pm', 'GET');
    app()->instance('request', $request);
    \Illuminate\Support\Facades\Facade::clearResolvedInstance('request');
    $start = microtime(true);
    app(\App\Plugins\ExmentPM\PmPortalController::class)->index($request, new \ExmentAdminCore\Admin\Layout\Content());
    $ms = (microtime(true) - $start) * 1000;
    $GLOBALS['pm_hc_on'] = false;

    return [PortalTiming::lastHeader(), $GLOBALS['pm_hc_q'], $ms];
}

/** The dashboard's data as the home has it (kpi, tabs). */
function pm_hc_dashboard(): array
{
    \Exceedone\Exment\Model\System::clearRequestSession();
    $controller = app(\App\Plugins\ExmentPM\PmPortalController::class);

    return (function () {
        $cards = [];
        foreach ($this->project_table->getValueModel()->get() as $p) {
            $cards[strval($p->id)] = ['id' => $p->id, 'name' => strval($p->getLabel()), 'key' => '', 'url' => '', 'archived' => false];
        }

        return $this->buildDashboard($cards);
    })->call($controller);
}

\DB::listen(function ($q) {
    if (!empty($GLOBALS['pm_hc_on'])) {
        $GLOBALS['pm_hc_q'][] = [strval($q->sql), (array) $q->bindings, floatval($q->time)];
    }
});

function pm_hc_shape(string $sql): string
{
    return mb_strimwidth(preg_replace(['/\s+/', '/`exm__[0-9a-f]+`/', '/`column_[0-9a-f]+`/', '/\?(\s*,\s*\?)+/'], [' ', '`exm__#`', '`column_#`', '?'], $sql), 0, 190, '…');
}

function pm_hc_report(string $label, array $run): array
{
    list($header, $queries, $ms) = $run;
    $parts = [];
    $byPart = [];
    foreach (explode(', ', $header) as $part) {
        if (preg_match('/^pm-([a-z0-9_-]+);dur=([0-9.]+);desc="(\d+) queries"/', $part, $m) && $m[1] !== 'total' && $m[1] !== 'boot') {
            $parts[] = [$m[1], floatval($m[2]), intval($m[3])];
            $byPart[$m[1]] = sprintf('%.0f/%d', floatval($m[2]), intval($m[3]));
        }
    }
    // the queries before the clock started (the request's own, outside the parts) are not in any part
    $k = max(0, count($queries) - array_sum(array_column($parts, 2)));
    for ($j = 0; $j < $k; $j++) {
        $queries[$j][3] = '(before)';
    }
    foreach ($parts as $p) {
        for ($j = 0; $j < $p[2] && $k < count($queries); $j++, $k++) {
            $queries[$k][3] = $p[0];
        }
    }
    printf("     %s: %.0f ms, %d queries (%.1f ms of SQL)\n", $label, $ms, count($queries), array_sum(array_column($queries, 2)));
    echo '       by part (ms/queries): ' . implode(', ', array_map(function ($k, $v) {
        return $k . ' ' . $v;
    }, array_keys($byPart), $byPart)) . "\n";
    $slow = $queries;
    usort($slow, function ($a, $b) {
        return $b[2] <=> $a[2];
    });
    echo "       the slowest statements:\n";
    foreach (array_slice($slow, 0, 6) as $q) {
        printf("         %6.1f ms [%s] %s\n", $q[2], $q[3] ?? '?', pm_hc_shape($q[0]));
    }
    if (getenv('PM_HOME_LIST') === '1') {
        foreach ($queries as $n => $q) {
            printf("       %3d %-18s %6.1fms %s\n", $n + 1, $q[3] ?? '?', $q[2], pm_hc_shape($q[0]));
        }
    }
    $seen = [];
    foreach ($queries as $q) {
        $key = $q[0] . '|' . json_encode($q[1]);
        $seen[$key] = ($seen[$key] ?? 0) + 1;
    }
    foreach ($seen as $key => $n) {
        if ($n > 1) {
            printf("       again with the same values x%d: %s\n", $n, pm_hc_shape(explode('|', $key)[0]));
        }
    }
    echo 'HOMECOST|' . $label . '|' . count($queries) . '|' . round(array_sum(array_column($queries, 2))) . '|' . round($ms) . '|'
        . implode(',', array_map(function ($k, $v) {
            return $k . '=' . $v;
        }, array_keys($byPart), $byPart)) . "\n";

    $GLOBALS['pm_hc_parts'][$label] = $parts;

    return $queries;
}

/** The queries of a part of the last report of $label. */
function pm_hc_part(string $label, string $name): int
{
    foreach ($GLOBALS['pm_hc_parts'][$label] ?? [] as $p) {
        if ($p[0] === $name) {
            return $p[2];
        }
    }

    return -1;
}

/** The plan of a statement (MySQL / MariaDB), in one line per table. */
function pm_hc_explain(array $q): void
{
    if (!in_array(\DB::connection()->getDriverName(), ['mysql', 'mariadb'], true) || stripos(ltrim($q[0]), 'select') !== 0) {
        return;
    }
    try {
        foreach (\DB::select('EXPLAIN ' . $q[0], $q[1]) as $row) {
            $r = (array) $row;
            printf("           plan: %s type=%s key=%s rows=%s extra=%s\n", strval($r['table'] ?? ''), strval($r['type'] ?? ''), strval($r['key'] ?? '-'),
                strval($r['rows'] ?? ''), mb_strimwidth(strval($r['Extra'] ?? ''), 0, 80, '…'));
        }
    } catch (\Throwable $e) {
        echo '           plan: ' . mb_strimwidth($e->getMessage(), 0, 120, '…') . "\n";
    }
}

\DB::beginTransaction();
try {
    // ---- the site: projects of many issues, the reader assigned to some, comments and readings
    $statusIds = [];
    $projects = [];
    for ($p = 1; $p <= $projectsN; $p++) {
        $project = $projectTable->getValueModel();
        $project->setValue(['name' => 'home cost ' . $p, 'project_code' => 'HC' . $p . strtoupper(substr(md5(microtime() . $p), 0, 5)), 'manager' => $me,
            'members' => $users, 'archived' => 0]);
        $project->save();
        $projects[] = $project;
        $st = CustomTable::getEloquent('pm_status');
        $statusIds[$project->id] = $st ? $st->getValueModel()->newQueryWithoutScopes()->where('parent_type', $projectTable->table_name)
            ->where('parent_id', $project->id)->orderBy('id')->pluck('id')->map(function ($v) { return strval($v); })->all() : [];
    }
    $now = time();
    $firstIssue = null;
    foreach ($projects as $project) {
        $sids = $statusIds[$project->id];
        $first = $issueTable->getValueModel();
        $first->parent_type = $projectTable->table_name;
        $first->parent_id = $project->id;
        $first->setValue(array_filter([array_get($is, 'subject') => 'issue 1', array_get($is, 'status') => $sids[0] ?? null]));
        $first->save();
        $firstIssue = $firstIssue ?? $first;
        $values = [];
        for ($i = 2; $i <= $issuesN; $i++) {
            $by = $others[$i % count($others)];
            $values[] = [
                'parent_id' => $project->id,
                'parent_type' => $projectTable->table_name,
                'created_user_id' => ($i % 9 === 0) ? $me : $by,
                'updated_user_id' => $by,
                'created_at' => date('Y-m-d H:i:s', $now - 86400 * 200 + $i * 60),
                'updated_at' => date('Y-m-d H:i:s', $now - 86400 * (($i % 60) + 1)),
                'value' => array_filter([
                    array_get($is, 'subject') => 'issue ' . $i,
                    // most issues done, as on a site that has run for a while
                    array_get($is, 'status') => $sids ? $sids[($i % 5 === 0) ? 0 : count($sids) - 1] : null,
                    array_get($is, 'assignees') => ($i % 4 === 0) ? [$me] : [$by],
                    array_get($is, 'due') => ($i % 3) ? date('Y-m-d', $now + 86400 * (($i % 40) - 20)) : null,
                    array_get($is, 'description') => str_repeat('A description. ', 20),
                ], function ($v) { return $v !== null; }),
            ];
        }
        pm_hc_copy($issueTable, $first, $values);
    }
    $issueIds = $issueTable->getValueModel()->newQueryWithoutScopes()->whereIn('parent_id', array_map(function ($p) {
        return $p->id;
    }, $projects))->orderBy('id')->pluck('id')->all();
    // the reader's read marks: most issues, some read before their last change
    $marks = [];
    $stamp = date('Y-m-d H:i:s', $now - 86400 * 10);
    foreach ($issueIds as $n => $id) {
        if ($n % 4 !== 3) {
            $marks[] = ['star_type' => 'read', 'target_type' => $issueTable->table_name, 'target_id' => strval($id), 'user_id' => $me,
                'created_at' => $stamp, 'updated_at' => $stamp];
        }
        foreach ($others as $o) {
            if (($n + $o) % 3 === 0) {
                $marks[] = ['star_type' => 'read', 'target_type' => $issueTable->table_name, 'target_id' => strval($id), 'user_id' => $o,
                    'created_at' => $stamp, 'updated_at' => $stamp];
            }
        }
    }
    foreach (array_chunk($marks, 1000) as $chunk) {
        \DB::table('exment_stars')->insert($chunk);
    }
    // comments of others in the last weeks, on many issues
    $commentModel = getModelName(SystemTableName::COMMENT);
    $c = new $commentModel();
    $c->parent_type = $issueTable->table_name;
    $c->parent_id = $issueIds[0];
    $c->setValue('comment_detail', 'a comment');
    $c->save();
    $values = [];
    foreach ($issueIds as $n => $id) {
        if ($n % 2 === 0) {
            for ($k = 0; $k < 2; $k++) {
                $at = date('Y-m-d H:i:s', $now - 3600 * (($n * 7 + $k * 13) % (24 * 45)));
                $values[] = ['parent_type' => $issueTable->table_name, 'parent_id' => $id, 'created_user_id' => $others[($n + $k) % count($others)],
                    'updated_user_id' => $others[($n + $k) % count($others)], 'created_at' => $at, 'updated_at' => $at, 'value' => ['comment_detail' => 'comment ' . $n]];
            }
        }
    }
    pm_hc_copy($commentTable, $c, $values);
    // changes by somebody else (the history the unread tab tells of): issues of the reader saved through
    // Exment, so their revisions are as Exment writes them (the whole value, a long description)
    $editor = $others[0];
    $editorLogin = LoginUser::where('base_user_id', $editor)->first();
    if ($editorLogin === null && $editor !== $me) {
        $editorLogin = new LoginUser();
        $editorLogin->base_user_id = $editor;
        $editorLogin->password = bcrypt('pm-home-cost');
        $editorLogin->save();
    }
    $revisions = 0;
    if ($editorLogin !== null) {
        \Illuminate\Support\Facades\Auth::guard($guard)->setUser($editorLogin);
        $edited = $issueTable->getValueModel()->newQueryWithoutScopes()->whereIn('id', $issueIds)->where('created_user_id', $me)
            ->orderBy('id', 'desc')->limit(intval(getenv('PM_HOME_EDITS') ?: 150))->get();
        foreach ($edited as $n => $model) {
            for ($k = 0; $k < 2; $k++) {
                $model->setValue(array_get($is, 'subject'), 'issue edited ' . $n . '-' . $k);
                $model->setValue(array_get($is, 'description'), str_repeat('A longer description, edited. ', 300 + $k));
                $model->save();
                $revisions++;
            }
        }
        \Illuminate\Support\Facades\Auth::guard($guard)->setUser($login);
    }
    echo '     the site: ' . count($projects) . ' projects, ' . count($issueIds) . ' issues, ' . count($marks) . ' read marks, ' . count($values) . ' comments, '
        . \DB::table('revisions')->where('revisionable_type', $issueTable->table_name)->whereIn('revisionable_id', $issueIds)->count() . " revisions\n";

    // ---- the home: nothing kept, then again
    pm_hc_home(true);
    $cold = pm_hc_report('home, nothing kept', pm_hc_home(true));
    $warm = pm_hc_report('home, again', pm_hc_home(false));
    $slow = $cold;
    usort($slow, function ($a, $b) {
        return $b[2] <=> $a[2];
    });
    echo "     the plans of the slowest (nothing kept):\n";
    foreach (array_slice($slow, 0, 5) as $q) {
        printf("         %6.1f ms %s\n", $q[2], pm_hc_shape($q[0]));
        pm_hc_explain($q);
    }
    // what is kept until an issue, a comment or a read changes is not read again on the next visit
    ok(pm_hc_part('home, again', 'dash-tabs') <= 5, 'the home again: the tabs of "my issues" in at most 5 queries, "closed this week" kept ('
        . pm_hc_part('home, again', 'dash-tabs') . '; 6 before)', strval(pm_hc_part('home, again', 'dash-tabs')));
    ok(pm_hc_part('home, again', 'dash-unread-reads') <= 1, 'the home again: the comments of others kept, the reads already read ('
        . pm_hc_part('home, again', 'dash-unread-reads') . '; 2 before)', strval(pm_hc_part('home, again', 'dash-unread-reads')));
    ok(pm_hc_part('home, again', 'dash-unread-ids') <= 2, 'the home again: the watched issues read once, the reads once ('
        . pm_hc_part('home, again', 'dash-unread-ids') . '; 3 before)', strval(pm_hc_part('home, again', 'dash-unread-ids')));
    ok(count($warm) <= $warmMax, 'the home again: at most ' . $warmMax . ' queries (' . count($warm) . ')', strval(count($warm)));
    if ($slowMax > 0) {
        $worst = max(array_column($warm, 2) ?: [0]);
        ok($worst <= $slowMax, 'the home again: no statement over ' . $slowMax . ' ms (' . round($worst, 1) . ')', strval($worst));
    }

    // ---- what the home shows follows at once
    $d0 = pm_hc_dashboard();
    // an issue of the reader closed now: in "closed this week" and out of the open ones, at once
    $d1 = pm_hc_dashboard();
    $openRow = $d1['tabs']['assigned'][0] ?? null;
    $open = $openRow ? $issueTable->getValueModel()->newQueryWithoutScopes()->find(intval($openRow['id'])) : null;
    $sids = $open ? ($statusIds[intval($open->parent_id)] ?? []) : [];
    if ($open !== null && count($sids) > 1) {
        $open->setValue(array_get($is, 'status'), end($sids));
        $open->save();
        $d2 = pm_hc_dashboard();
        $closedIds = array_map(function ($r) {
            return intval($r['id']);
        }, $d2['tabs']['closed']);
        $openIds = array_map(function ($r) {
            return intval($r['id']);
        }, $d2['tabs']['assigned']);
        ok(in_array(intval($open->id), $closedIds, true) && !in_array(intval($open->id), $openIds, true),
            'an issue of the reader closed: in "closed this week" and out of the open ones at once (' . $d1['kpi']['closed'] . ' -> ' . $d2['kpi']['closed'] . ')', json_encode([$d1['kpi'], $d2['kpi']]));
    } else {
        ok(false, 'an open issue of the reader to close');
    }
    // the reader reads an unread issue: one less, at once
    $d3 = pm_hc_dashboard();
    $first = $d3['tabs']['unread'][0] ?? null;
    if ($first !== null) {
        Star::markRead($issueTable->table_name, intval($first['id']), $me, true);
        $d4 = pm_hc_dashboard();
        $still = array_map(function ($r) {
            return intval($r['id']);
        }, $d4['tabs']['unread']);
        ok($d4['kpi']['unread'] === $d3['kpi']['unread'] - 1 && !in_array(intval($first['id']), $still, true),
            'an issue read: one unread less at once (' . $d3['kpi']['unread'] . ' -> ' . $d4['kpi']['unread'] . ')', json_encode([$d3['kpi'], $d4['kpi']]));
        // somebody else comments on it: unread again at once
        $c2 = new $commentModel();
        $c2->parent_type = $issueTable->table_name;
        $c2->parent_id = intval($first['id']);
        $c2->setValue('comment_detail', 'a new comment');
        $c2->created_user_id = $others[0];
        $c2->save();
        \DB::table(getDBTableName($commentTable))->where('id', $c2->id)->update(['created_user_id' => $others[0], 'created_at' => date('Y-m-d H:i:s', time() + 2)]);
        $d5 = pm_hc_dashboard();
        ok($others[0] === $me || $d5['kpi']['unread'] === $d4['kpi']['unread'] + 1, 'a comment of somebody else on it: unread again at once (' . $d5['kpi']['unread'] . ')', json_encode($d5['kpi']));
    } else {
        ok(false, 'something is unread on this site');
    }
} catch (\Throwable $e) {
    ok(false, 'the check ran', get_class($e) . ': ' . $e->getMessage() . ' @ ' . $e->getFile() . ':' . $e->getLine());
} finally {
    \DB::rollBack();
}

echo $fail ? "FAILED: {$fail}\n" : "all ok\n";
exit($fail ? 1 : 0);
