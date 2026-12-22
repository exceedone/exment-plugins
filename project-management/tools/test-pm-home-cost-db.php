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

        $d = $this->buildDashboard($cards);
        $d['cards'] = $cards;

        return $d;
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

    $sidsOf = function ($m) use ($statusIds) {
        return $statusIds[intval($m->parent_id)] ?? [];
    };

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

    // ---- what the home keeps, and what ends it (each at once)
    $ids = function (array $rows) {
        return array_map(function ($r) {
            return intval($r['id']);
        }, $rows);
    };
    $isUnread = function (int $id) use ($ids) {
        return in_array($id, $ids(pm_hc_dashboard()['tabs']['unread']), true);
    };
    // a comment of somebody else on an issue, a little after now (after the reader's reading)
    $later = 10;
    $comment = function (int $issueId) use ($commentModel, $issueTable, $commentTable, $others, &$later) {
        $c = new $commentModel();
        $c->parent_type = $issueTable->table_name;
        $c->parent_id = $issueId;
        $c->setValue('comment_detail', 'comment ' . $later);
        $c->save();
        \DB::table(getDBTableName($commentTable))->where('id', $c->id)->update(['created_user_id' => $others[0], 'created_at' => date('Y-m-d H:i:s', time() + $later)]);
        $later += 5;

        return $commentModel::withTrashed()->find($c->id);
    };
    $issueOf = function (int $id) use ($issueTable) {
        return $issueTable->getValueModel()->newQueryWithoutScopes()->find($id);
    };
    // issues of the reader read now: nothing new on them
    $quiet = array_slice($ids(pm_hc_dashboard()['tabs']['assigned']), 1, 4);
    foreach ($quiet as $qid) {
        Star::markRead($issueTable->table_name, $qid, $me, true);
    }
    pm_hc_dashboard();
    if (count($quiet) >= 3 && $others[0] !== $me) {
        list($x, $z, $y) = $quiet;
        ok(!$isUnread($x), 'an issue just read is not unread');
        // a comment that is not the newest of the site (one on another issue after it)
        $c = $comment($x);
        $comment($z);
        ok($isUnread($x), 'a comment of somebody else: unread at once');
        $c->delete();
        ok(!$isUnread($x), 'that comment (not the newest of the site) put in the trash: not unread at once');
        $c->restore();
        ok($isUnread($x), 'and restored: unread again at once');
        $c->forceDelete();
        ok(!$isUnread($x), 'and deleted for good: not unread at once');
        // the newest comment of the site
        $n = $comment($y);
        ok($isUnread($y), 'the newest comment of the site: unread at once');
        $n->delete();
        ok(!$isUnread($y), 'the newest comment put in the trash: not unread at once');
        $n->restore();
        ok($isUnread($y), 'and restored: unread again at once');
        $n->forceDelete();
        ok(!$isUnread($y), 'and deleted for good: not unread at once');
        // edited (its text): still unread, the line read again
        $e = $comment($x);
        $e->setValue('comment_detail', 'comment edited');
        $e->save();
        ok($isUnread($x), 'a comment edited: still unread');
        // marked unread by hand
        $w = $quiet[3] ?? $z;
        Star::markRead($issueTable->table_name, $w, $me, true);
        $before = pm_hc_dashboard()['kpi']['unread'];
        Star::markRead($issueTable->table_name, $w, $me, false);
        $after = pm_hc_dashboard()['kpi']['unread'];
        ok($after === $before + 1, 'marked unread by hand: one unread more at once (' . $before . ' -> ' . $after . ')');
    } else {
        ok(false, 'issues of the reader to comment on');
    }

    // the assignee changed: in "assigned" at once, and out again
    $notMine = $issueTable->getValueModel()->newQueryWithoutScopes()->whereIn('id', $issueIds)->where('created_user_id', '<>', $me)->get()
        ->first(function ($m) use ($is, $me, $sidsOf) {
            $v = (array) $m->value;
            $assignees = array_map('intval', (array) array_get($v, array_get($is, 'assignees')));
            return !in_array($me, $assignees, true) && strval(array_get($v, array_get($is, 'status'))) === strval($sidsOf($m)[0] ?? '');
        });
    if ($notMine !== null) {
        $d = pm_hc_dashboard();
        ok(!in_array(intval($notMine->id), $ids($d['tabs']['assigned']), true), 'an open issue of somebody else: not in "assigned"');
        $pid = strval($notMine->parent_id);
        $mine = intval($d['cards'][$pid]['mine'] ?? -1);
        // due long ago: first of the list (the list shows the first 40 by due date)
        $notMine->setValue(array_get($is, 'assignees'), [$me]);
        $notMine->setValue(array_get($is, 'due'), '2020-01-01');
        $notMine->save();
        $d2 = pm_hc_dashboard();
        ok(in_array(intval($notMine->id), $ids($d2['tabs']['assigned']), true) && intval($d2['cards'][$pid]['mine'] ?? -1) === $mine + 1,
            'assigned to the reader: in "assigned" and in the count of the project at once (' . $mine . ' -> ' . intval($d2['cards'][$pid]['mine'] ?? -1) . ')');
        $notMine->setValue(array_get($is, 'assignees'), [$others[0]]);
        $notMine->save();
        ok(!in_array(intval($notMine->id), $ids(pm_hc_dashboard()['tabs']['assigned']), true), 'assigned to somebody else again: out of "assigned" at once');
    } else {
        ok(false, 'an open issue of somebody else');
    }

    // moved to another project: the row names the other project at once
    $d = pm_hc_dashboard();
    $row = $d['tabs']['assigned'][0] ?? null;
    if ($row !== null && count($projects) > 1) {
        $to = intval($row['project_id']) === intval($projects[0]->id) ? $projects[1] : $projects[0];
        $m = $issueOf(intval($row['id']));
        $m->parent_id = $to->id;
        // the lists of the project it goes to (its states; no milestone, category or parent of the other)
        $m->setValue(array_filter([array_get($is, 'status') => $statusIds[$to->id][0] ?? null]));
        foreach (['milestone', 'category', 'parent', 'type', 'priority'] as $k) {
            if (array_get($is, $k)) {
                $m->setValue(array_get($is, $k), null);
            }
        }
        $m->save();
        $moved = null;
        foreach (pm_hc_dashboard()['tabs']['assigned'] as $r) {
            if (intval($r['id']) === intval($row['id'])) {
                $moved = $r;
            }
        }
        ok($moved !== null && intval($moved['project_id']) === intval($to->id), 'an issue moved to another project: its row names that project at once', json_encode($moved));
    }

    // put in the trash: out of the lists and the counts at once
    $d = pm_hc_dashboard();
    $row = $d['tabs']['assigned'][0] ?? null;
    if ($row !== null) {
        $issueOf(intval($row['id']))->delete();
        $d2 = pm_hc_dashboard();
        ok(!in_array(intval($row['id']), $ids($d2['tabs']['assigned']), true) && $d2['kpi']['open'] <= $d['kpi']['open'],
            'an issue put in the trash: out of "assigned" at once', json_encode([$d['kpi'], $d2['kpi']]));
    }

    // written past Exment's models (SQL, with its time): the stamp of the issues sees it
    $d = pm_hc_dashboard();
    $row = $d['tabs']['assigned'][0] ?? null;
    if ($row !== null) {
        $m = $issueOf(intval($row['id']));
        $sids = $sidsOf($m);
        $doneSid = end($sids);
        $value = (array) json_decode(strval(\DB::table($m->getTable())->where('id', $m->id)->value('value')), true);
        $value[array_get($is, 'status')] = $doneSid;
        $columns = ['value' => json_encode($value, JSON_UNESCAPED_UNICODE), 'updated_at' => date('Y-m-d H:i:s', time() + 60)];
        $projector = \App\Plugins\ExmentPM\Migrate\MigrateSchema::storageProjector(intval($issueTable->id));
        if ($projector !== null) {
            $full = (array) \DB::table($m->getTable())->where('id', $m->id)->first();
            $full = array_merge($full, $columns);
            foreach (array_keys($full) as $c) {
                if ($c === 'value_original' || strpos($c, 'pcol_') === 0) {
                    $full[$c] = null;
                }
            }
            $columns = array_intersect_key($projector($full), array_flip(array_merge(array_keys($columns), array_filter(array_keys($full), function ($c) {
                return strpos($c, 'pcol_') === 0 || $c === 'value_original';
            }))));
        }
        \DB::table($m->getTable())->where('id', $m->id)->update($columns);
        $d2 = pm_hc_dashboard();
        ok(!in_array(intval($row['id']), $ids($d2['tabs']['assigned']), true), 'an issue closed by SQL (with its time): out of "assigned" at once');
    }

    // the day turns (in the reader's time zone): an issue due today is overdue the next day
    $d = pm_hc_dashboard();
    $row = $d['tabs']['assigned'][0] ?? null;
    if ($row !== null) {
        $m = $issueOf(intval($row['id']));
        $m->setValue(array_get($is, 'due'), \App\Plugins\ExmentPM\PortalTime::today());
        $m->save();
        $pid = strval($m->parent_id);
        $today = pm_hc_dashboard();
        \Carbon\Carbon::setTestNow(\Carbon\Carbon::now()->addDay());
        $tomorrow = pm_hc_dashboard();
        \Illuminate\Support\Facades\Cache::flush();
        $fresh = pm_hc_dashboard();
        \Carbon\Carbon::setTestNow();
        $late = function ($d) use ($m) {
            foreach ($d['tabs']['assigned'] as $r) {
                if (intval($r['id']) === intval($m->id)) {
                    return !empty($r['late']);
                }
            }
            return null;
        };
        ok($late($today) !== true && $late($tomorrow) !== false && intval($tomorrow['cards'][$pid]['overdue']) > intval($today['cards'][$pid]['overdue'])
            && $tomorrow['kpi'] === $fresh['kpi'] && $tomorrow['cards'][$pid] === $fresh['cards'][$pid],
            'due today: overdue when the day turns (the row and the count of the project), the same as read afresh ('
            . intval($today['cards'][$pid]['overdue']) . ' -> ' . intval($tomorrow['cards'][$pid]['overdue']) . ')', json_encode([$late($today), $late($tomorrow)]));
    }

    // who may see what: a member taken off a project no longer sees its issues on the home, at once
    $group = \Exceedone\Exment\Model\RoleGroup::where('role_group_name', \App\Plugins\ExmentPM\PortalSchema::ROLE_GROUP_MEMBER)->first();
    $userTable = CustomTable::getEloquent('user');
    if ($group !== null) {
        $u = $userTable->getValueModel();
        $code = 'pmhc' . substr(md5(microtime()), 0, 6);
        $u->setValue(['user_code' => $code, 'user_name' => 'home member', 'email' => $code . '@example.com']);
        $u->save();
        $lu = new LoginUser();
        $lu->base_user_id = $u->id;
        $lu->password = bcrypt('pm-home-member');
        $lu->save();
        $rg = new \Exceedone\Exment\Model\RoleGroupUserOrganization();
        $rg->role_group_id = $group->id;
        $rg->role_group_user_org_type = 'user';
        $rg->role_group_target_id = $u->id;
        $rg->save();
        $p0 = $projects[0];
        $p0->setValue('members', array_merge($users, [intval($u->id)]));
        $p0->save();
        $task = $issueTable->getValueModel();
        $task->parent_type = $projectTable->table_name;
        $task->parent_id = $p0->id;
        $task->setValue(array_filter([array_get($is, 'subject') => 'for the member', array_get($is, 'status') => $statusIds[$p0->id][0] ?? null, array_get($is, 'assignees') => [intval($u->id)]]));
        $task->save();
        \Exceedone\Exment\Model\System::clearCache();
        \Illuminate\Support\Facades\Auth::guard($guard)->setUser($lu);
        $seen = in_array(intval($task->id), $ids(pm_hc_dashboard()['tabs']['assigned']), true);
        \Illuminate\Support\Facades\Auth::guard($guard)->setUser($login);
        $p0->setValue('members', $users);
        $p0->save();
        \Exceedone\Exment\Model\System::clearRequestSession();
        \Illuminate\Support\Facades\Auth::guard($guard)->setUser($lu);
        $kept = pm_hc_dashboard();
        \Illuminate\Support\Facades\Cache::flush();
        \Exceedone\Exment\Model\System::clearRequestSession();
        $fresh = pm_hc_dashboard();
        \Illuminate\Support\Facades\Auth::guard($guard)->setUser($login);
        \Exceedone\Exment\Model\System::clearRequestSession();
        $strip = function ($d) {
            unset($d['feed']);
            return $d;
        };
        ok($seen && $strip($kept) === $strip($fresh), 'a member taken off the project: their home at once the same as read afresh (the issue '
            . (in_array(intval($task->id), $ids($fresh['tabs']['assigned']), true) ? 'still theirs: assigned to them' : 'gone') . ')');
        // the shares of the issue taken away (past Exment's screens: by SQL): the home follows at once
        \DB::table('custom_value_authoritables')->where('parent_type', $issueTable->table_name)->where('parent_id', $task->id)->delete();
        \Exceedone\Exment\Model\System::clearRequestSession();
        \Illuminate\Support\Facades\Auth::guard($guard)->setUser($lu);
        $kept = pm_hc_dashboard();
        \Illuminate\Support\Facades\Cache::flush();
        \Exceedone\Exment\Model\System::clearRequestSession();
        $fresh = pm_hc_dashboard();
        \Illuminate\Support\Facades\Auth::guard($guard)->setUser($login);
        \Exceedone\Exment\Model\System::clearRequestSession();
        ok($strip($kept) === $strip($fresh), 'the shares of their issue taken away (SQL): their home at once the same as read afresh (the issue '
            . (in_array(intval($task->id), $ids($fresh['tabs']['assigned']), true) ? 'still theirs through the project' : 'gone') . ')');
    }

    // ---- the keys only go forward: a row deleted for good takes the newest id back (207, rc.12)
    // Somebody else writes c0, c1, c2 on an issue; the reader opens the home after each step. The feed
    // (最近の更新) must show the comments that are there, never one deleted for good.
    if ($editorLogin !== null) {
        $feedIssue = $issueTable->getValueModel();
        $feedIssue->parent_type = $projectTable->table_name;
        $feedIssue->parent_id = $projects[0]->id;
        $feedIssue->setValue(array_filter([array_get($is, 'subject') => 'feed keys', array_get($is, 'status') => $statusIds[$projects[0]->id][0] ?? null]));
        $feedIssue->save();
        $tag = 'fwd' . substr(md5(microtime()), 0, 6);
        $feedTags = function (array $d) use ($tag) {
            $out = [];
            foreach ((array) ($d['feed'] ?? []) as $entry) {
                if (preg_match('/' . $tag . '-(c\d)/', strval($entry['extra'] ?? ''), $m)) {
                    $out[] = $m[1];
                }
            }
            sort($out);
            return $out;
        };
        $as = function ($who) use ($guard) {
            \Illuminate\Support\Facades\Auth::guard($guard)->setUser($who);
            \Exceedone\Exment\Model\System::clearRequestSession();
        };
        $written = [];
        $write = function (string $name) use ($commentModel, $issueTable, $feedIssue, $tag, $as, $editorLogin, $login, &$written) {
            $as($editorLogin);
            $c = new $commentModel();
            $c->parent_type = $issueTable->table_name;
            $c->parent_id = $feedIssue->id;
            $c->setValue('comment_detail', $tag . '-' . $name);
            $c->save();
            $as($login);
            $written[$name] = intval($c->id);
        };
        $find = function (string $name) use ($commentModel, &$written) {
            return $commentModel::withTrashed()->find($written[$name]);
        };
        // the project's feed ({id}/feed), as its page asks for it
        $projectFeedTags = function ($projectId, string $prefix) {
            \Exceedone\Exment\Model\System::clearRequestSession();
            $request = \Illuminate\Http\Request::create('/feed', 'GET', ['limit' => 30]);
            $text = strval(app(\App\Plugins\ExmentPM\PmPortalController::class)->projectFeed($request, $projectId)->getContent());
            preg_match_all('/' . $prefix . '-([cd]\d)/', $text, $m);
            $out = array_values(array_unique($m[1]));
            sort($out);
            return $out;
        };
        $step = function (string $label, array $expect) use ($feedTags, $projectFeedTags, $feedIssue, $tag) {
            $kept = $feedTags(pm_hc_dashboard());
            ok($kept === $expect, 'the home\'s feed after ' . $label . ': ' . json_encode($kept), json_encode(['expected' => $expect, 'shown' => $kept]));
            $pf = $projectFeedTags($feedIssue->parent_id, $tag);
            ok($pf === $expect, 'the project\'s feed after ' . $label . ': ' . json_encode($pf), json_encode(['expected' => $expect, 'shown' => $pf]));
        };
        pm_hc_dashboard();
        $write('c0');
        $step('c0 written', ['c0']);
        $write('c1');
        $step('c1 written', ['c0', 'c1']);
        $write('c2');
        $step('c2 written', ['c0', 'c1', 'c2']);
        $find('c2')->delete();
        $find('c1')->delete();
        $step('c2 and c1 deleted', ['c0']);
        $find('c1')->restore();
        $step('c1 restored', ['c0', 'c1']);
        $find('c2')->forceDelete();
        $step('c2 deleted for good', ['c0', 'c1']);
        $find('c0')->delete();
        $step('c0 deleted', ['c1']);
        $find('c0')->forceDelete();
        $step('c0 deleted for good (the newest id and its history go back)', ['c1']);

        // a number lost (the cache emptied, or the key put out by the store) starts again beyond what it was
        if (defined(\App\Plugins\ExmentPM\PortalIssueGen::class . '::PORTAL')) {
            $key = 'pmportal_issue_gen:' . \DB::connection()->getDatabaseName() . ':' . \App\Plugins\ExmentPM\PortalIssueGen::PORTAL;
            $was = \App\Plugins\ExmentPM\PortalIssueGen::named(\App\Plugins\ExmentPM\PortalIssueGen::PORTAL);
            \Illuminate\Support\Facades\Cache::forget($key);
            $now = \App\Plugins\ExmentPM\PortalIssueGen::named(\App\Plugins\ExmentPM\PortalIssueGen::PORTAL);
            ok($now > $was, 'the number of the portal\'s records lost: it starts again beyond what it was (' . $was . ' -> ' . $now . ')');
        }
        $write('c3');
        $step('the number lost, then c3 written', ['c1', 'c3']);

        // 207's shortest: a comment that is NOT the newest deleted for good at once (the API, force=1, no trash):
        // the newest id does not move at all - the key must still change
        $find('c1')->forceDelete();
        $step('c1 (not the newest) deleted for good, without the trash', ['c3']);
        $write('c4');
        $write('c5');
        $step('c4 and c5 written', ['c3', 'c4', 'c5']);
        $find('c4')->forceDelete();
        $step('c4 (between) deleted for good', ['c3', 'c5']);
        $find('c5')->forceDelete();
        $step('c5 (the newest) deleted for good', ['c3']);

        // files of the issue (Exment's documents): one that is not the newest deleted for good
        $docModel = getModelName(SystemTableName::DOCUMENT);
        $docs = [];
        foreach (['d0', 'd1'] as $name) {
            $as($editorLogin);
            $d = new $docModel();
            $d->parent_type = $issueTable->table_name;
            $d->parent_id = $feedIssue->id;
            $d->setValue(['document_name' => $tag . '-' . $name . '.txt', 'file_uuid' => (string) \Illuminate\Support\Str::uuid()]);
            $d->save();
            $as($login);
            $docs[$name] = intval($d->id);
        }
        $docTags = function () use ($projectFeedTags, $feedIssue, $tag) {
            return array_values(array_filter($projectFeedTags($feedIssue->parent_id, $tag), function ($t) {
                return $t[0] === 'd';
            }));
        };
        ok($docTags() === ['d0', 'd1'], 'the project\'s feed: the two files (' . json_encode($docTags()) . ')');
        $docModel::withTrashed()->find($docs['d0'])->forceDelete();
        ok($docTags() === ['d1'], 'a file that is not the newest deleted for good: out of the project\'s feed at once (' . json_encode($docTags()) . ')');
        $docModel::withTrashed()->find($docs['d1'])->forceDelete();
        ok($docTags() === [], 'the newest file deleted for good: out at once (' . json_encode($docTags()) . ')');

        // after cache:clear
        \Illuminate\Support\Facades\Cache::flush();
        $step('the cache emptied', ['c3']);

        // an issue deleted for good with its comments and files at once
        $write('c6');
        $as($editorLogin);
        $d = new $docModel();
        $d->parent_type = $issueTable->table_name;
        $d->parent_id = $feedIssue->id;
        $d->setValue(['document_name' => $tag . '-d2.txt', 'file_uuid' => (string) \Illuminate\Support\Str::uuid()]);
        $d->save();
        $as($login);
        ok($feedTags(pm_hc_dashboard()) === ['c3', 'c6'] && $projectFeedTags($feedIssue->parent_id, $tag) === ['c3', 'c6', 'd2'], 'c6 and a file written: in the feeds');
        $issueTable->getValueModel()->newQueryWithoutScopes()->find($feedIssue->id)->forceDelete();
        $kept = $feedTags(pm_hc_dashboard());
        $pf = $projectFeedTags($feedIssue->parent_id, $tag);
        ok($kept === [] && $pf === [], 'the issue deleted for good with its comments and files: none of them in the feeds at once', json_encode([$kept, $pf]));
    }

    // {id}/feed has no rights in its key: the project's check (404) runs before the cache is read. A person
    // taken off the project is refused at once, although another member's reading has just filled the cache.
    $memberGroup = \Exceedone\Exment\Model\RoleGroup::where('role_group_name', \App\Plugins\ExmentPM\PortalSchema::ROLE_GROUP_MEMBER)->first();
    if ($memberGroup !== null) {
        $made = [];
        foreach (['a', 'b'] as $n) {
            $u = CustomTable::getEloquent('user')->getValueModel();
            $code = 'pmfd' . $n . substr(md5(microtime()), 0, 6);
            $u->setValue(['user_code' => $code, 'user_name' => 'feed member ' . $n, 'email' => $code . '@example.com']);
            $u->save();
            $lu = new LoginUser();
            $lu->base_user_id = $u->id;
            $lu->password = bcrypt('pm-feed-' . $n);
            $lu->save();
            $rg = new \Exceedone\Exment\Model\RoleGroupUserOrganization();
            $rg->role_group_id = $memberGroup->id;
            $rg->role_group_user_org_type = 'user';
            $rg->role_group_target_id = $u->id;
            $rg->save();
            $made[$n] = [intval($u->id), $lu];
        }
        $fp = $projects[count($projects) - 1];
        $fp->setValue('members', [$me, $made['a'][0], $made['b'][0]]);
        $fp->save();
        \Exceedone\Exment\Model\System::clearCache();
        $feedAs = function ($loginUser) use ($guard, &$fp) {
            \Illuminate\Support\Facades\Auth::guard($guard)->setUser($loginUser);
            \Exceedone\Exment\Model\System::clearRequestSession();
            try {
                $r = app(\App\Plugins\ExmentPM\PmPortalController::class)->projectFeed(\Illuminate\Http\Request::create('/feed', 'GET', ['limit' => 10]), $fp->id);
                return $r->getStatusCode();
            } catch (\Symfony\Component\HttpKernel\Exception\HttpException $e) {
                return $e->getStatusCode();
            }
        };
        $before = $feedAs($made['b'][1]);
        // taken off by the project's manager
        \Illuminate\Support\Facades\Auth::guard($guard)->setUser($login);
        \Exceedone\Exment\Model\System::clearRequestSession();
        $fp = $projectTable->getValueModel()->newQueryWithoutScopes()->find($fp->id);
        $fp->setValue('members', [$me, $made['a'][0]]);
        $fp->save();
        \Exceedone\Exment\Model\System::clearCache();
        $filled = $feedAs($made['a'][1]);
        $after = $feedAs($made['b'][1]);
        \Illuminate\Support\Facades\Auth::guard($guard)->setUser($login);
        \Exceedone\Exment\Model\System::clearRequestSession();
        ok($before === 200 && $filled === 200 && in_array($after, [403, 404], true),
            'a person taken off the project: {id}/feed refused at once, after another member\'s reading filled the cache (' . $before . ', ' . $filled . ', ' . $after . ')');
    }

    // an issue deleted for good: the stamp of its project does not come back to the one before it was made
    $stampOf = function ($projectId) {
        \Exceedone\Exment\Model\System::clearRequestSession();
        return (function ($id) {
            return $this->issueStamp($id);
        })->call(app(\App\Plugins\ExmentPM\PmPortalController::class), intval($projectId));
    };
    $s0 = $stampOf($projects[0]->id);
    $newest = $issueTable->getValueModel();
    $newest->parent_type = $projectTable->table_name;
    $newest->parent_id = $projects[0]->id;
    $newest->setValue([array_get($is, 'subject') => 'deleted for good']);
    $newest->save();
    $newest->forceDelete();
    $s2 = $stampOf($projects[0]->id);
    ok($s2 !== $s0, 'the newest issue deleted for good: the stamp of the project is not the one before it was made (' . $s0 . ' / ' . $s2 . ')');

    // a share made and deleted for good: who may see what is not the word of before
    $r0 = \App\Plugins\ExmentPM\PortalPayloadCache::rightsStamp([$issueTable->table_name, $projectTable->table_name]);
    $share = new \Exceedone\Exment\Model\CustomValueAuthoritable();
    $share->parent_type = $issueTable->table_name;
    $share->parent_id = $issueIds[0];
    $share->authoritable_type = 'data_read';
    $share->authoritable_user_org_type = 'user';
    $share->authoritable_target_id = $others[0];
    $share->save();
    $share->delete();
    $r2 = \App\Plugins\ExmentPM\PortalPayloadCache::rightsStamp([$issueTable->table_name, $projectTable->table_name]);
    ok($r2 !== $r0, 'a share made and deleted for good: the word of who may see what is not the one of before');
} catch (\Throwable $e) {
    ok(false, 'the check ran', get_class($e) . ': ' . $e->getMessage() . ' @ ' . $e->getFile() . ':' . $e->getLine());
} finally {
    \DB::rollBack();
}

echo $fail ? "FAILED: {$fail}\n" : "all ok\n";
exit($fail ? 1 : 0);
