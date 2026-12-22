<?php
// ExmentPM: what a project's page (show) costs on the server, its kept copy gone (the first opening after a
// change): the queries by part of the page (Server-Timing), the queries run more than once with the same
// values, and what the page is made of (its bytes). A project of many issues, members, milestones and
// categories is made; the page is built as a manager and as a member who may not manage.
//
// Checked (with room): the queries of the page, the same query run again in one page, the bytes of the
// page and of its parts; a member who may not manage gets no settings (in the page or asked for alone).
//
// Run inside a test Exment that has ExmentPM set up (install-smoke, docker-exment):
//   cd /path/to/exment && php /path/to/project-management/tools/test-pm-show-cost-db.php
//   PM_ISSUES=2000        the issues of the project
//   PM_SHOW_QUERIES=100   the most queries the page may run
//   PM_SHOW_REPEATS=10    the most queries the page may run again with the same values
//   PM_SHOW_BYTES=260000  the most bytes the page may have (ExmentPM's part, not Exment's frame; with the
//                         settings pane in it, as before exment.pmportal.lazy_settings, about 400 KB)
//   PM_SHOW_LIST=1        every query of the page, by part
// Everything is made inside a transaction and rolled back.
require getcwd() . '/vendor/autoload.php';
$app = require getcwd() . '/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
\Exceedone\Exment\Middleware\Morph::defineMorphMap();

use App\Plugins\ExmentPM\PortalDefinition;
use App\Plugins\ExmentPM\PortalSchema;
use App\Plugins\ExmentPM\PortalTiming;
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

$count = max(50, intval(getenv('PM_ISSUES') ?: 2000));
$maxQueries = intval(getenv('PM_SHOW_QUERIES') ?: 100);
$maxRepeats = intval(getenv('PM_SHOW_REPEATS') ?: 10);
$maxBytes = intval(getenv('PM_SHOW_BYTES') ?: 260000);
$list = getenv('PM_SHOW_LIST') === '1';
$def = PortalDefinition::config();
$is = $def['issue'];
$issueTable = CustomTable::getEloquent(strval(array_get($def, 'issue_table')));
$projectTable = CustomTable::getEloquent(strval(array_get($def, 'project_table', 'project')));
$cols = PortalSchema::ISSUE_COLUMNS;
$userTable = CustomTable::getEloquent('user');

/** A user of the site (made when there are fewer than $n), and a login for the first one made. */
function pm_sc_users(int $n): array
{
    global $userTable;
    $ids = \DB::table(getDBTableName($userTable))->whereNull('deleted_at')->orderBy('id')->limit($n)->pluck('id')->map(function ($v) {
        return intval($v);
    })->all();
    for ($k = count($ids); $k < $n; $k++) {
        $u = $userTable->getValueModel();
        $code = 'pmsc' . $k . substr(md5(microtime()), 0, 5);
        $u->setValue(['user_code' => $code, 'user_name' => 'member ' . $k, 'email' => $code . '@example.com']);
        $u->save();
        $ids[] = intval($u->id);
    }

    return $ids;
}

/** A login for a user (made when there is none). */
function pm_sc_login(int $userId)
{
    $login = LoginUser::where('base_user_id', $userId)->first();
    if ($login === null) {
        $login = new LoginUser();
        $login->base_user_id = $userId;
        $login->password = bcrypt('pmsc-' . $userId);
        $login->save();
    }

    return $login;
}

function pm_sc_act_as(int $userId): void
{
    global $guard;
    $login = pm_sc_login($userId);
    \Illuminate\Support\Facades\Auth::guard($guard)->setUser($login);
    \Illuminate\Support\Facades\Auth::shouldUse($guard);
    \Exceedone\Exment\Model\System::clearRequestSession();
}

/**
 * A project of $count issues: statuses, types, priorities, assignees, parents, milestones, categories,
 * stars and readings, members, and a few issues related to issues of another project.
 */
function pm_sc_project(int $count, string $name, array $members, ?int $relatedTo = null): \Exceedone\Exment\Model\CustomValue
{
    global $projectTable, $issueTable, $is, $cols, $def;
    $project = $projectTable->getValueModel();
    $project->setValue(['name' => $name, 'project_code' => 'SC' . strtoupper(substr(md5(microtime() . $name), 0, 6)), 'manager' => 1,
        'members' => $members, 'archived' => 0, 'subtasking' => 1]);
    $project->save();
    $own = function (string $table) use ($project, $projectTable) {
        $t = CustomTable::getEloquent($table);
        return $t ? $t->getValueModel()->newQueryWithoutScopes()->where('parent_type', $projectTable->table_name)->where('parent_id', $project->id)
            ->orderBy('id')->pluck('id')->map(function ($v) { return strval($v); })->all() : [];
    };
    $statuses = $own('pm_status');
    $types = $own('pm_issue_type');
    $priorities = $own('pm_priority');
    $made = function (?string $table, int $n, string $label) use ($project, $def) {
        $t = $table ? CustomTable::getEloquent($table) : null;
        if (!$t) {
            return [];
        }
        $ids = [];
        for ($k = 1; $k <= $n; $k++) {
            $row = $t->getValueModel();
            $values = ['name' => $label . ' ' . $k, 'project' => strval($project->id)];
            if ($t->table_name === strval(array_get($def, 'milestone_table'))) {
                $values += ['due_date' => sprintf('2027-%02d-01', $k)];
            }
            try {
                $row->setValue($values);
                $row->save();
                $ids[] = strval($row->id);
            } catch (\Throwable $e) {
                return $ids;
            }
        }
        return $ids;
    };
    $milestones = $made(array_get($def, 'milestone_table'), 6, 'milestone');
    $categories = $made(array_get($def, 'category_table'), 8, 'category');

    $first = $issueTable->getValueModel();
    $first->parent_type = $projectTable->table_name;
    $first->parent_id = $project->id;
    $first->setValue(array_filter([array_get($is, 'subject') => 'issue 1', array_get($is, 'status') => $statuses[0] ?? null, array_get($is, 'type') => $types[0] ?? null]));
    $first->save();
    $table = $first->getTable();
    $template = (array) \DB::table($table)->where('id', $first->id)->first();
    $keep = array_values(array_filter(array_keys($template), function ($c) {
        return $c !== 'id' && strpos($c, 'column_') !== 0;
    }));
    $projector = \App\Plugins\ExmentPM\Migrate\MigrateSchema::storageProjector(intval($issueTable->id));
    $rows = [];
    $base = intval($first->id);
    for ($i = 2; $i <= $count; $i++) {
        $value = array_filter([
            array_get($is, 'subject') => 'issue ' . $i . ' ' . str_repeat('x', $i % 40),
            array_get($is, 'status') => $statuses[$i % max(1, count($statuses))] ?? null,
            array_get($is, 'type') => $types[$i % max(1, count($types))] ?? null,
            array_get($is, 'priority') => $priorities[$i % max(1, count($priorities))] ?? null,
            array_get($is, 'assignees') => ($i % 3) ? [$members[$i % count($members)]] : null,
            array_get($is, 'start') => sprintf('2026-%02d-%02d', 1 + $i % 12, 1 + $i % 27),
            array_get($is, 'due') => ($i % 4) ? sprintf('2027-%02d-%02d', 1 + $i % 12, 1 + $i % 27) : null,
            array_get($is, 'progress') => ($i % 5) * 20,
            array_get($is, 'parent') => ($i % 10 === 0) ? strval($base) : null,
            array_get($is, 'milestone') => ($milestones && $i % 2) ? $milestones[$i % count($milestones)] : null,
            array_get($is, 'category') => ($categories && $i % 3 === 0) ? [$categories[$i % count($categories)]] : null,
            array_get($is, 'description') => str_repeat('A long description of the issue. ', 10 + $i % 20),
            $cols['managers'] => ($i % 5 === 0) ? [1] : null,
        ], function ($v) { return $v !== null && $v !== '' && $v !== []; });
        $row = [];
        foreach ($keep as $c) {
            $row[$c] = $template[$c];
        }
        $row['value'] = json_encode($value, JSON_UNESCAPED_UNICODE);
        if ($projector !== null) {
            foreach (array_keys($row) as $c) {
                if ($c === 'value_original' || strpos($c, 'pcol_') === 0) {
                    $row[$c] = null;
                }
            }
            $row = array_intersect_key($projector($row), array_flip($keep));
        }
        if (array_key_exists('suuid', $row)) {
            $row['suuid'] = substr(md5($name . $i . microtime()), 0, 20);
        }
        $row['updated_at'] = date('Y-m-d H:i:s', strtotime('2026-12-01 00:00:00') + $i * 60);
        $rows[] = $row;
        if (count($rows) === 500) {
            \DB::table($table)->insert($rows);
            $rows = [];
        }
    }
    if ($rows) {
        \DB::table($table)->insert($rows);
    }
    $ids = $issueTable->getValueModel()->newQueryWithoutScopes()->where('parent_id', $project->id)->where('parent_type', $projectTable->table_name)
        ->orderBy('id')->pluck('id')->all();
    $marks = [];
    $now = date('Y-m-d H:i:s');
    foreach ($ids as $n => $id) {
        if ($n % 7 === 0) {
            $marks[] = ['star_type' => 'star', 'target_type' => $issueTable->table_name, 'target_id' => strval($id), 'user_id' => 1, 'created_at' => $now, 'updated_at' => $now];
        }
        if ($n % 3 === 0) {
            $marks[] = ['star_type' => 'read', 'target_type' => $issueTable->table_name, 'target_id' => strval($id), 'user_id' => 1, 'created_at' => $now, 'updated_at' => $now];
        }
    }
    foreach (array_chunk($marks, 500) as $chunk) {
        \DB::table('exment_stars')->insert($chunk);
    }
    // a few issues related to issues of another project (the relations, the far ends)
    $relTable = CustomTable::getEloquent(strval(array_get($def, 'related_table')));
    $rel = (array) array_get($def, 'related_row', []);
    if ($relatedTo !== null && $relTable) {
        $far = $issueTable->getValueModel()->newQueryWithoutScopes()->where('parent_id', $relatedTo)->orderBy('id')->limit(5)->pluck('id')->all();
        foreach ($far as $k => $farId) {
            $link = $relTable->getValueModel();
            $link->setValue(array_filter([strval(array_get($rel, 'from')) => strval($ids[$k + 1]), strval(array_get($rel, 'to')) => strval($farId),
                strval(array_get($rel, 'type')) => 'relates']));
            try {
                $link->save();
            } catch (\Throwable $e) {
                break;
            }
        }
    }

    return $project;
}

/** The settings tab's pane asked for alone (show?pp_settings=1): [status, body, queries]. */
function pm_sc_settings($project): array
{
    $queries = [];
    $GLOBALS['pm_sc_on'] = true;
    $GLOBALS['pm_sc_q'] = &$queries;
    $request = \Illuminate\Http\Request::create('/admin/plugins/exment_pm/' . PortalDefinition::projectSegment($project), 'GET', ['pp_settings' => '1']);
    app()->instance('request', $request);
    \Illuminate\Support\Facades\Facade::clearResolvedInstance('request');
    try {
        $out = app(\App\Plugins\ExmentPM\PmPortalController::class)->show($request, new \ExmentAdminCore\Admin\Layout\Content(), PortalDefinition::projectSegment($project));
    } finally {
        $GLOBALS['pm_sc_on'] = false;
    }
    if ($out instanceof \Symfony\Component\HttpFoundation\Response) {
        return [$out->getStatusCode(), strval($out->getContent()), $queries, strval($out->headers->get('X-PP-Settings'))];
    }

    return [0, '', $queries, ''];
}

/**
 * The page of the project as it is opened with no kept copy: [the response's HTML (ExmentPM's part), the
 * queries (sql, bindings, part), the Server-Timing header, ms].
 */
function pm_sc_show($project): array
{
    \Illuminate\Support\Facades\Cache::flush();
    \Exceedone\Exment\Model\System::clearCache();
    $queries = [];
    $GLOBALS['pm_sc_on'] = true;
    $GLOBALS['pm_sc_q'] = &$queries;
    $request = \Illuminate\Http\Request::create('/admin/plugins/exment_pm/' . PortalDefinition::projectSegment($project), 'GET');
    app()->instance('request', $request);
    \Illuminate\Support\Facades\Facade::clearResolvedInstance('request');
    $controller = app(\App\Plugins\ExmentPM\PmPortalController::class);
    $start = microtime(true);
    $content = new \ExmentAdminCore\Admin\Layout\Content();
    $out = $controller->show($request, $content, PortalDefinition::projectSegment($project));
    $ms = (microtime(true) - $start) * 1000;
    $GLOBALS['pm_sc_on'] = false;
    $header = PortalTiming::lastHeader();
    $html = '';
    if ($out instanceof \ExmentAdminCore\Admin\Layout\Content) {
        $rows = (function () {
            return $this->rows ?? [];
        })->call($out);
        foreach ($rows as $row) {
            foreach ((function () {
                return $this->columns ?? [];
            })->call($row) as $column) {
                foreach ((function () {
                    return $this->contents ?? [];
                })->call($column) as $c) {
                    $html .= is_string($c) ? $c : (method_exists($c, 'render') ? strval($c->render()) : strval($c));
                }
            }
        }
    } elseif ($out instanceof \Symfony\Component\HttpFoundation\Response) {
        $html = strval($out->getContent());
    }

    return [$html, $queries, $header, $ms];
}

\DB::listen(function ($q) {
    if (!empty($GLOBALS['pm_sc_on'])) {
        $GLOBALS['pm_sc_q'][] = [strval($q->sql), (array) $q->bindings, floatval($q->time)];
    }
});

/** The parts of the page by their queries: [name, ms, queries] in order (Server-Timing). */
function pm_sc_parts(string $header): array
{
    $out = [];
    foreach (explode(', ', $header) as $part) {
        if (preg_match('/^pm-([a-z0-9_-]+);dur=([0-9.]+);desc="(\d+) queries"/', $part, $m) && $m[1] !== 'total' && $m[1] !== 'boot') {
            $out[] = [$m[1], floatval($m[2]), intval($m[3])];
        }
    }

    return $out;
}

function pm_sc_shape(string $sql): string
{
    return mb_strimwidth(preg_replace(['/\s+/', '/`exm__[0-9a-f]+`/', '/`column_[0-9a-f]+`/', '/\?(\s*,\s*\?)+/'], [' ', '`exm__#`', '`column_#`', '?'], $sql), 0, 170, '…');
}

/** What the page's HTML is made of, in bytes. */
function pm_sc_bytes(string $html): array
{
    $b = ['whole' => strlen($html)];
    $b['payload (#pmportal-data)'] = preg_match('/<script[^>]*id="pmportal-data"[^>]*>(.*?)<\/script>/s', $html, $m) ? strlen($m[1]) : 0;
    $b['words (#pmportal-lang)'] = preg_match('/<script[^>]*id="pmportal-lang"[^>]*>(.*?)<\/script>/s', $html, $m) ? strlen($m[1]) : 0;
    $scripts = 0;
    $styles = 0;
    preg_match_all('/<script\b[^>]*>(.*?)<\/script>/s', $html, $all);
    foreach ($all[1] as $s) {
        $scripts += strlen($s);
    }
    preg_match_all('/<style\b[^>]*>(.*?)<\/style>/s', $html, $all);
    foreach ($all[1] as $s) {
        $styles += strlen($s);
    }
    $b['inline scripts (all)'] = $scripts;
    $b['inline styles'] = $styles;
    $b['settings (#pp-settings and its script)'] = 0;
    $at = strpos($html, 'class="pp-set-nav"') !== false ? strpos($html, 'id="pp-settings"') : false;
    if ($at !== false) {
        $from = strrpos(substr($html, 0, $at), '<style>');
        $end = strpos($html, '</script>', $at);
        $b['settings (#pp-settings and its script)'] = ($end === false ? strlen($html) : $end) - ($from === false ? $at : $from);
    }

    return $b;
}

/** A user in ExmentPM's member role group (may use the portal, manages nothing). */
function pm_sc_member(): int
{
    global $userTable;
    $group = \Exceedone\Exment\Model\RoleGroup::where('role_group_name', PortalSchema::ROLE_GROUP_MEMBER)->first();
    $u = $userTable->getValueModel();
    $code = 'pmscm' . substr(md5(microtime()), 0, 6);
    $u->setValue(['user_code' => $code, 'user_name' => 'show cost member', 'email' => $code . '@example.com']);
    $u->save();
    pm_sc_login(intval($u->id));
    if ($group !== null) {
        $rg = new \Exceedone\Exment\Model\RoleGroupUserOrganization();
        $rg->role_group_id = $group->id;
        $rg->role_group_user_org_type = 'user';
        $rg->role_group_target_id = $u->id;
        $rg->save();
    }
    \Exceedone\Exment\Model\System::clearRequestSession();
    \Exceedone\Exment\Model\System::clearCache();

    return intval($u->id);
}

\DB::beginTransaction();
try {
    $members = pm_sc_users(8);
    $memberId = pm_sc_member();
    $members[] = $memberId;
    pm_sc_act_as(1);
    $other = pm_sc_project(40, 'show cost other', [1]);
    $project = pm_sc_project($count, 'show cost', $members, intval($other->id));
    // the member's rights come from the project: not its manager, not a manager of the issues
    echo "     the project: {$count} issues, " . count($members) . " members, milestones, categories, related issues elsewhere\n";

    // ---- as the manager (user 1)
    pm_sc_act_as(1);
    pm_sc_show($project);
    list($html, $queries, $header, $ms) = pm_sc_show($project);
    $parts = pm_sc_parts($header);
    $total = count($queries);
    printf("     the page as its manager (no kept copy): %.0f ms, %d queries (%.1f ms of SQL), %d bytes\n", $ms, $total, array_sum(array_column($queries, 2)), strlen($html));
    // the queries by part: each part's are the next ones in order
    // the queries before the clock started (finding the project, outside the parts)
    $k = max(0, $total - array_sum(array_column($parts, 2)));
    for ($j = 0; $j < $k; $j++) {
        $queries[$j][3] = '(before)';
    }
    $byPart = [];
    foreach ($parts as $p) {
        for ($j = 0; $j < $p[2] && $k < $total; $j++, $k++) {
            $queries[$k][3] = $p[0];
        }
        $byPart[] = sprintf('%s %.0f/%d', $p[0], $p[1], $p[2]);
    }
    for (; $k < $total; $k++) {
        $queries[$k][3] = '(after)';
    }
    echo '     by part (ms/queries): ' . implode(', ', $byPart) . "\n";
    // the same statement with the same values, more than once in the page
    $seen = [];
    foreach ($queries as $q) {
        $key = $q[0] . '|' . json_encode($q[1]);
        if (!isset($seen[$key])) {
            $seen[$key] = ['n' => 0, 'parts' => [], 'sql' => $q[0]];
        }
        $seen[$key]['n']++;
        $seen[$key]['parts'][$q[3] ?? '?'] = true;
    }
    $repeats = 0;
    echo "     run again with the same values:\n";
    foreach ($seen as $s) {
        if ($s['n'] > 1) {
            $repeats += $s['n'] - 1;
            printf("       x%d  [%s] %s\n", $s['n'], implode(',', array_keys($s['parts'])), pm_sc_shape($s['sql']));
        }
    }
    // the same statement with other values (one per row?), more than twice
    $shapes = [];
    foreach ($queries as $q) {
        $shape = pm_sc_shape($q[0]);
        $shapes[$shape] = ($shapes[$shape] ?? 0) + 1;
    }
    arsort($shapes);
    echo "     the same statement, other values (3 times or more):\n";
    foreach ($shapes as $shape => $n) {
        if ($n >= 3) {
            printf("       x%d  %s\n", $n, $shape);
        }
    }
    if ($list) {
        foreach ($queries as $n => $q) {
            printf("       %3d %-16s %6.1fms %s %s\n", $n + 1, $q[3] ?? '?', $q[2], pm_sc_shape($q[0]), mb_strimwidth(json_encode($q[1]), 0, 60, '…'));
        }
    }
    echo "     the bytes of the page:\n";
    foreach (pm_sc_bytes($html) as $what => $n) {
        printf("       %-42s %8d\n", $what, $n);
    }
    echo 'SHOWCOST|manager|' . $total . '|' . $repeats . '|' . strlen($html) . '|' . round($ms) . "\n";
    if ($maxQueries > 0) {
        ok($total <= $maxQueries, 'the page runs at most ' . $maxQueries . ' queries: ' . $total, strval($total));
    }
    if ($maxRepeats > 0) {
        ok($repeats <= $maxRepeats, 'at most ' . $maxRepeats . ' queries run again with the same values: ' . $repeats, strval($repeats));
    }
    if ($maxBytes > 0) {
        ok(strlen($html) <= $maxBytes, 'the page is at most ' . $maxBytes . ' bytes: ' . strlen($html), strval(strlen($html)));
    }

    // ---- Exment's entry for the short-lived addresses of pictures: drawn with the page only when the route is there
    // and switched on (exment.file_urls_batch); else empty, and the page asks nothing of it
    if (method_exists(\App\Plugins\ExmentPM\PmPortalController::class, 'filesUrlsEntry')) {
        $want = (config('exment.file_urls_batch', false) && \Illuminate\Support\Facades\Route::has('exment.files_urls')) ? route('exment.files_urls') : '';
        ok(strpos($html, 'data-pp-files-urls="' . e($want) . '"') !== false, 'the entry of short-lived addresses drawn with the page: "' . $want . '" (route '
            . (\Illuminate\Support\Facades\Route::has('exment.files_urls') ? 'there' : 'not there') . ', switch ' . var_export((bool) config('exment.file_urls_batch', false), true) . ')');
        ok(strpos($html, 'files_urls') === false || $want !== '', 'and not in the project\'s kept data when there is none');
    }

    // ---- the settings tab: read when it is shown, its manager's only
    $lazy = method_exists(\App\Plugins\ExmentPM\PmPortalController::class, 'settingsLazy') && \App\Plugins\ExmentPM\PmPortalController::settingsLazy();
    if ($lazy) {
        ok(strpos($html, 'data-pp-lazy=') !== false && strpos($html, 'pp-set-nav') === false, 'the manager\'s page: the settings tab without its pane (read when shown)');
        list($status, $pane, $pq, $mark) = pm_sc_settings($project);
        ok($status === 200 && $mark === '1' && strpos($pane, 'id="pp-settings"') !== false && strpos($pane, 'pp-set-nav') !== false,
            'the pane asked for alone: its markup and script (' . strlen($pane) . ' bytes, ' . count($pq) . ' queries)', $status . ' ' . substr($pane, 0, 200));
        echo 'SHOWCOST|settings-pane|' . count($pq) . '|0|' . strlen($pane) . "|0\n";
    }

    // ---- as a member who may not manage the project
    pm_sc_act_as($memberId);
    ok(!\App\Plugins\ExmentPM\PortalMembership::canManage($project), 'the member may not manage the project');
    list($mhtml, $mqueries) = pm_sc_show($project);
    ok(strlen($mhtml) > 1000 && strpos($mhtml, 'pmportal-data') !== false && strpos($mhtml, 'pp-set-nav') === false,
        'a member who may not manage: the page, without the settings', strval(strlen($mhtml)));
    echo 'SHOWCOST|member|' . count($mqueries) . '|0|' . strlen($mhtml) . "|0\n";
    if ($lazy) {
        ok(strpos($mhtml, 'data-pp-lazy=') === false, 'a member who may not manage: no address of the settings pane in the page');
        list($status, $pane) = pm_sc_settings($project);
        ok($status === 403 && $pane === '', 'a member who may not manage: the settings pane asked for alone is refused (' . $status . ')', $status . ' ' . substr($pane, 0, 100));
    }
} catch (\Throwable $e) {
    ok(false, 'the check ran', get_class($e) . ': ' . $e->getMessage() . ' @ ' . $e->getFile() . ':' . $e->getLine());
} finally {
    \DB::rollBack();
}

echo $fail ? "FAILED: {$fail}\n" : "all ok\n";
exit($fail ? 1 : 0);
