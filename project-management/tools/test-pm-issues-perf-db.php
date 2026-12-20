<?php
// ExmentPM: opening a project (the page a switch of the project loads, /plugins/exment_pm/<CODE>#issues)
// costs about the same number of SQL queries whatever the number of its issues. Two projects are made,
// one of few issues and one of many, and the page's data (buildPayload, as on a page whose kept copy is
// gone: after any change of an issue) and the top bar are built for each. Printed: the time, the queries,
// the bytes of the data, the parts of the time (Server-Timing) and the statements run most often.
// Each is built twice: "before", a table with typed columns (Exment 8.0) read whole as ExmentPM did
// before, and "after", read light: from its JSON copy, or without the copy from its typed columns as
// Exment puts a row together, the description left out (PortalDashboardTrait::$leanTyped; the same on a
// JSON table). Checked: the page is the same both ways, and the project of many issues runs at most
// PM_PERF_EXTRA (default 10) queries more than the one of few (no query per issue), and an issue costs the
// page at most PM_PERF_BYTES (default 400) bytes whatever its description (a project of PM_LONG_ISSUES,
// default 1,000, issues of 15 KB descriptions). The page no longer carries the screens of the ten issues
// changed last (their description and comments): those are left out of the comparison.
//
// Run inside a test Exment that has ExmentPM set up (install-smoke, docker-exment):
//   cd /path/to/exment && php /path/to/project-management/tools/test-pm-issues-perf-db.php
//   PM_ISSUES=3000     the issues of the big project (default 3000; the small one has 30)
//   PM_PERF_EXTRA=10   the queries the big project may run more than the small one
// Everything is made inside a transaction and rolled back. The issues are written straight into the
// table (one saved through Exment, the others copied from it with other values).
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

config(['cache.default' => 'array', 'exment.pmportal.server_timing' => true]);
$guard = strval(config('admin.auth.guard') ?: 'admin');
$login = LoginUser::where('base_user_id', 1)->first();
\Illuminate\Support\Facades\Auth::guard($guard)->setUser($login);
\Illuminate\Support\Facades\Auth::shouldUse($guard);

$big = max(100, intval(getenv('PM_ISSUES') ?: 3000));
$small = 30;
$extra = intval(getenv('PM_PERF_EXTRA') ?: 10);
$longCount = max(10, intval(getenv('PM_LONG_ISSUES') ?: 1000));
$longBytes = 15000;
// the bytes of the page an issue may cost (a row of the list: the description does not travel)
$perIssue = intval(getenv('PM_PERF_BYTES') ?: 400);
$def = PortalDefinition::config();
$is = $def['issue'];
$issueTable = CustomTable::getEloquent(strval(array_get($def, 'issue_table')));
$projectTable = CustomTable::getEloquent(strval(array_get($def, 'project_table', 'project')));
$cols = PortalSchema::ISSUE_COLUMNS;
$users = \DB::table(getDBTableName(CustomTable::getEloquent('user')))->orderBy('id')->limit(8)->pluck('id')->map(function ($v) {
    return intval($v);
})->all();
if (empty($users)) {
    $users = [1];
}

/**
 * A copied row as Exment writes it on a table on typed columns: issue 1's typed columns emptied, then the
 * row's own made from its JSON (MigrateSchema::storageProjector, the importer's).
 *
 * @param array<string, mixed> $row
 * @param array<int, string> $keep the columns of the table that are written
 * @return array<string, mixed>
 */
function pm_perf_project_row(array $row, \Closure $projector, array $keep): array
{
    foreach (array_keys($row) as $c) {
        if ($c === 'value_original' || strpos($c, 'pcol_') === 0) {
            $row[$c] = null;
        }
    }

    return array_intersect_key($projector($row), array_flip($keep));
}

/**
 * The rows made are read by Exment as written (each its own values, the typed columns too) and one is
 * saved through Exment (a row Exment refuses to save is not as Exment writes it).
 */
function pm_perf_rows_check(int $projectId, string $name): void
{
    global $issueTable, $projectTable, $is;
    $subject = strval(array_get($is, 'subject'));
    $ids = $issueTable->getValueModel()->newQueryWithoutScopes()->where('parent_id', $projectId)->where('parent_type', $projectTable->table_name)
        ->orderBy('id')->limit(3)->pluck('id')->all();
    if (count($ids) < 3) {
        return;
    }
    $read = function ($id) use ($issueTable, $subject) {
        \Exceedone\Exment\Model\System::clearCache();
        $model = $issueTable->getValueModel()->newQueryWithoutScopes()->find($id);

        return $model === null ? null : strval($model->getValue($subject));
    };
    $two = $read($ids[1]);
    $three = $read($ids[2]);
    ok(strpos(strval($two), 'issue 2') === 0 && strpos(strval($three), 'issue 3') === 0, $name . ': Exment reads each row\'s own values', $two . ' / ' . $three);
    try {
        $model = $issueTable->getValueModel()->newQueryWithoutScopes()->find($ids[1]);
        $model->setValue($subject, 'issue 2 saved');
        $model->save();
        $saved = $read($ids[1]) === 'issue 2 saved';
        $why = strval($read($ids[1]));
    } catch (\Throwable $e) {
        $saved = false;
        $why = $e->getMessage();
    }
    ok($saved, $name . ': a row made here is saved through Exment', $why);
}

/** A project of $count issues (statuses, types, priorities, assignees, parents, milestones, categories, stars). */
function pm_perf_project(int $count, string $name, int $descBytes = 0): \Exceedone\Exment\Model\CustomValue
{
    global $projectTable, $issueTable, $is, $cols, $users, $def;
    $project = $projectTable->getValueModel();
    $project->setValue(['name' => $name, 'project_code' => 'PF' . strtoupper(substr(md5(microtime() . $name), 0, 6)), 'manager' => 1,
        'members' => $users, 'archived' => 0, 'subtasking' => 1]);
    $project->save();
    $own = function (string $table) use ($project, $projectTable) {
        $t = CustomTable::getEloquent($table);
        return $t ? $t->getValueModel()->newQueryWithoutScopes()->where('parent_type', $projectTable->table_name)->where('parent_id', $project->id)
            ->orderBy('id')->pluck('id')->map(function ($v) { return strval($v); })->all() : [];
    };
    $statuses = $own('pm_status');
    $types = $own('pm_issue_type');
    $priorities = $own('pm_priority');
    // milestones and categories of the project: the list names them in each row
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
                echo '     (no ' . $label . ': ' . $e->getMessage() . ")\n";
                return [];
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
        // the columns Exment fills from value (column_<hash>) are generated by the database
        return $c !== 'id' && strpos($c, 'column_') !== 0;
    }));
    // an Exment 8.0 table on typed columns: the row as Exment writes it (the typed columns and
    // value_original from Exment's projection; without the JSON copy, the single values out of the JSON)
    $projector = \App\Plugins\ExmentPM\Migrate\MigrateSchema::storageProjector(intval($issueTable->id));

    $rows = [];
    $base = intval($first->id);
    for ($i = 2; $i <= $count; $i++) {
        $value = array_filter([
            array_get($is, 'subject') => 'issue ' . $i . ' ' . str_repeat('x', $i % 40),
            array_get($is, 'status') => $statuses[$i % max(1, count($statuses))] ?? null,
            array_get($is, 'type') => $types[$i % max(1, count($types))] ?? null,
            array_get($is, 'priority') => $priorities[$i % max(1, count($priorities))] ?? null,
            array_get($is, 'assignees') => ($i % 3) ? [$users[$i % count($users)]] : null,
            array_get($is, 'start') => sprintf('2026-%02d-%02d', 1 + $i % 12, 1 + $i % 27),
            array_get($is, 'due') => ($i % 4) ? sprintf('2027-%02d-%02d', 1 + $i % 12, 1 + $i % 27) : null,
            array_get($is, 'progress') => ($i % 5) * 20,
            array_get($is, 'estimate') => ($i % 7) ? $i % 13 : null,
            array_get($is, 'parent') => ($i % 10 === 0) ? strval($base) : null,
            array_get($is, 'milestone') => ($milestones && $i % 2) ? $milestones[$i % count($milestones)] : null,
            array_get($is, 'category') => ($categories && $i % 3 === 0) ? [$categories[$i % count($categories)]] : null,
            // about 1 KB, or $descBytes (a project of long issues)
            array_get($is, 'description') => $descBytes > 0 ? substr(str_repeat('A long description of the issue, line ' . $i . ". ", intdiv($descBytes, 30) + 2), 0, $descBytes)
                : str_repeat('A long description of the issue. ', 20 + $i % 30),
            $cols['subject_sub'] => ($i % 6 === 0) ? 'second line ' . $i : null,
            $cols['managers'] => ($i % 5 === 0) ? [1] : null,
        ], function ($v) { return $v !== null && $v !== '' && $v !== []; });
        $row = [];
        foreach ($keep as $c) {
            $row[$c] = $template[$c];
        }
        $row['value'] = json_encode($value, JSON_UNESCAPED_UNICODE);
        if ($projector !== null) {
            $row = pm_perf_project_row($row, $projector, $keep);
        }
        if (array_key_exists('suuid', $row)) {
            $row['suuid'] = substr(md5($name . $i . microtime()), 0, 20);
        }
        $row['updated_at'] = date('Y-m-d H:i:s', strtotime('2026-12-01 00:00:00') + $i * 60);
        $rows[] = $row;
        if (count($rows) === ($descBytes > 0 ? 100 : 500)) {
            \DB::table($table)->insert($rows);
            $rows = [];
        }
    }
    if ($rows) {
        \DB::table($table)->insert($rows);
    }
    $ids = $issueTable->getValueModel()->newQueryWithoutScopes()->where('parent_id', $project->id)->where('parent_type', $projectTable->table_name)->orderBy('id')->pluck('id')->all();
    ok(count($ids) === $count, $name . ': ' . $count . ' issues', strval(count($ids)));
    if ($name === 'perf few') {
        pm_perf_rows_check(intval($project->id), $name);
    }
    $marks = [];
    $now = date('Y-m-d H:i:s');
    foreach ($ids as $n => $id) {
        if ($n % 7 === 0) {
            $marks[] = ['star_type' => 'star', 'target_type' => $issueTable->table_name, 'target_id' => strval($id), 'user_id' => 1, 'created_at' => $now, 'updated_at' => $now];
        }
        if ($n % 3 === 0) {
            $marks[] = ['star_type' => 'read', 'target_type' => $issueTable->table_name, 'target_id' => strval($id), 'user_id' => 1, 'created_at' => $now, 'updated_at' => ($n % 2) ? '2026-11-01 00:00:00' : '2030-01-01 00:00:00'];
        }
    }
    foreach (array_chunk($marks, 500) as $chunk) {
        \DB::table('exment_stars')->insert($chunk);
    }

    return $project;
}

/**
 * The page of the project as a switch opens it, its kept copy gone: the time, the queries, the bytes.
 *
 * @return array{ms: float, queries: int, bytes: int, timing: string, sql: array<string, int>, rows: int, page: string|false}
 */
function pm_perf_open($project, bool $old = false): array
{
    $controller = app(\App\Plugins\ExmentPM\PmPortalController::class);
    $sql = [];
    $count = 0;
    $listening = true;
    \DB::listen(function ($q) use (&$sql, &$count, &$listening) {
        if (!$listening) {
            return;
        }
        $count++;
        // the statement without its values: the same statement run per issue shows as one, many times
        $norm = preg_replace(['/\s+/', "/'(?:[^'\\\\]|\\\\.)*'/", '/\b\d+\b/', '/\?(\s*,\s*\?)+/', '/\(\s*\?\s*\)/'], [' ', '?', '?', '?', '(?)'], strval($q->sql));
        $norm = mb_strimwidth(strval($norm), 0, 220, '…');
        $sql[$norm] = ($sql[$norm] ?? 0) + 1;
    });
    \Illuminate\Support\Facades\Cache::flush();
    \Exceedone\Exment\Model\System::clearCache();
    PortalTiming::start();
    $start = microtime(true);
    $out = (function ($project, $old) {
        // old: a table with typed columns read whole, and the screens of the ten issues changed last
        // in the page, as before (PortalDashboardTrait::$leanTyped, exment.pmportal.embed_details)
        $this->leanTyped = !$old;
        config(['exment.pmportal.embed_details' => $old ? 10 : null]);
        list($payload, $json) = $this->wholePayload($project, true);
        $topbar = $this->topbarData(strval($project->id));

        return [$payload, strval($json), $topbar];
    })->call($controller, $project, $old);
    $ms = (microtime(true) - $start) * 1000;
    $listening = false;
    arsort($sql);

    $page = $out[0];
    // the time of building; the issue screens the old page carried (the same data, asked for by the list)
    unset($page['now'], $page['details'], $page['features']['embedded']);

    return ['ms' => $ms, 'queries' => $count, 'bytes' => strlen($out[1]), 'timing' => PortalTiming::header(), 'sql' => $sql,
        'rows' => count((array) array_get($out[0], 'issues', [])), 'page' => json_encode($page, JSON_UNESCAPED_UNICODE | JSON_PARTIAL_OUTPUT_ON_ERROR)];
}

\DB::beginTransaction();
try {
    $few = pm_perf_project($small, 'perf few');
    $many = pm_perf_project($big, 'perf many');
    $long = pm_perf_project($longCount, 'perf long', $longBytes);

    $storage = '\\Exceedone\\Exment\\Services\\Storage\\TableStorage';
    $typed = class_exists($storage) && $storage::installed() && !$storage::fresh($issueTable)->isJson();
    echo '     the issue table: ' . ($typed ? (\App\Plugins\ExmentPM\PortalValueKey::lacksCopy($issueTable) ? 'typed columns without the JSON copy' : 'typed columns and the JSON copy') : 'JSON') . "\n";

    // twice each, the second counts (the first fills what PHP and the database keep); "before" reads a
    // table with typed columns whole, as ExmentPM did before (the same on a JSON table)
    $runs = [];
    foreach (['before' => true, 'after' => false] as $label => $old) {
        pm_perf_open($few, $old);
        $runs[$label][$small] = pm_perf_open($few, $old);
        pm_perf_open($many, $old);
        $runs[$label][$big] = pm_perf_open($many, $old);
        $runs[$label]['long'] = pm_perf_open($long, $old);
    }
    foreach ($runs as $label => $byCount) {
        foreach ($byCount as $n => $r) {
            printf("     %-6s %5d issues%s: %7.0f ms  %4d queries  %8d bytes (%d a row)  %d rows\n", $label, $n === 'long' ? $longCount : $n,
                $n === 'long' ? ' of ' . intdiv($longBytes, 1000) . ' KB' : '', $r['ms'], $r['queries'], $r['bytes'], intdiv($r['bytes'], max(1, $r['rows'])), $r['rows']);
        }
    }
    $parts = function (string $header) {
        $out = [];
        foreach (explode(', ', $header) as $part) {
            if (preg_match('/^pm-([a-z0-9_-]+);dur=([0-9.]+);desc="(\d+) queries"/', $part, $m)) {
                $out[$m[1]] = sprintf('%7.1f ms %4d q', floatval($m[2]), intval($m[3]));
            }
        }
        return $out;
    };
    foreach ([$big => $big . ' issues', 'long' => $longCount . ' issues of ' . intdiv($longBytes, 1000) . ' KB'] as $key => $what) {
        $tb = $parts($runs['before'][$key]['timing']);
        $ta = $parts($runs['after'][$key]['timing']);
        echo "     the parts of the time for {$what} (Server-Timing):  before | after\n";
        foreach (array_unique(array_merge(array_keys($tb), array_keys($ta))) as $k) {
            printf("       %-18s %s | %s\n", $k, $tb[$k] ?? '-', $ta[$k] ?? '-');
        }
    }
    $a = $runs['after'][$small];
    $b = $runs['after'][$big];
    echo "     the statements run more often on the big project:\n";
    $shown = 0;
    foreach ($b['sql'] as $norm => $times) {
        $before = $a['sql'][$norm] ?? 0;
        if ($times > $before) {
            printf("       %4d (few: %d)  %s\n", $times, $before, $norm);
            if (++$shown >= 15) {
                break;
            }
        }
    }
    if ($shown === 0) {
        echo "       (none)\n";
    }
    ok($b['rows'] >= $big - 1, 'the page lists the ' . $big . ' issues', strval($b['rows']));
    $l = $runs['after']['long'];
    ok($runs['before'][$big]['page'] === $b['page'] && $runs['before'][$small]['page'] === $a['page'] && $runs['before']['long']['page'] === $l['page'],
        'the page is the same before and after, but the issue screens it no longer carries (' . strlen(strval($b['page'])) . ' bytes)');
    $rowOf = function (array $r) {
        return intdiv($r['bytes'], max(1, $r['rows']));
    };
    ok($rowOf($l) <= $perIssue && $rowOf($b) <= $perIssue, 'an issue costs the page at most ' . $perIssue . ' bytes, whatever its description: '
        . $rowOf($b) . ' (1 KB), ' . $rowOf($l) . ' (' . intdiv($longBytes, 1000) . ' KB)', $rowOf($b) . ' / ' . $rowOf($l));
    ok($l['bytes'] < $longCount * 1000, 'the descriptions do not travel with the page (' . $l['bytes'] . ' bytes for ' . $longCount . ' issues of ' . intdiv($longBytes, 1000) . ' KB)');
    ok($b['queries'] - $a['queries'] <= $extra, 'no query per issue: ' . $b['queries'] . ' queries for ' . $big . ' issues, ' . $a['queries'] . ' for ' . $small . ' (at most ' . $extra . ' more)',
        ($b['queries'] - $a['queries']) . ' more');

    // The paged load (exment.pmportal.paged_issues, off by default): the page carries the first rows of the
    // list, the others come in parts (projectIssues) - together the same rows as the whole page, each part
    // with about the queries of a small one.
    $whole = json_decode(strval($b['page']), true);
    $wholeRows = [];
    foreach ((array) ($whole['issues'] ?? []) as $r) {
        ksort($r);
        $wholeRows[strval($r['id'])] = json_encode($r, JSON_UNESCAPED_UNICODE);
    }
    ok(($whole['paged'] ?? null) === null, 'off by default: every row comes with the page');
    config(['exment.pmportal.paged_issues' => 1000]);
    pm_perf_open($many);
    $p = pm_perf_open($many);
    $paged = json_decode(strval($p['page']), true);
    $pg = (array) ($paged['paged'] ?? []);
    printf("     paged (exment.pmportal.paged_issues=1000) %5d issues: %7.0f ms  %4d queries  %8d bytes (the whole page: %d bytes)  %d rows of %d\n",
        $big, $p['ms'], $p['queries'], $p['bytes'], $b['bytes'], $p['rows'], intval($pg['total'] ?? 0));
    ok($p['rows'] === 100 && intval($pg['total'] ?? 0) === count($wholeRows) && intval($pg['first'] ?? 0) === 100,
        'paged: the page carries the first 100 rows and the number of all', $p['rows'] . ' / ' . json_encode($pg));
    ok(array_sum((array) ($pg['counts'] ?? [])) === count($wholeRows), 'paged: with the numbers of all the rows by status');
    ok($p['bytes'] < $b['bytes'] / 3, 'paged: the page is lighter (' . $p['bytes'] . ' bytes, ' . $b['bytes'] . ' whole)');
    ok($p['queries'] <= $b['queries'] + 2, 'paged: no more queries than the whole page', $p['queries'] . ' / ' . $b['queries']);
    $controller = app(\App\Plugins\ExmentPM\PmPortalController::class);
    $part = function (int $offset, int $limit) use ($controller, $many) {
        \Illuminate\Support\Facades\Cache::flush();
        $n = 0;
        \DB::listen(function () use (&$n) {
            $n++;
        });
        $t = microtime(true);
        $res = $controller->projectIssues(\Illuminate\Http\Request::create('/', 'GET', ['offset' => $offset, 'limit' => $limit]), strval($many->id));
        $ms = (microtime(true) - $t) * 1000;
        $count = $n;
        $n = -1000000;  // the listener stays: what comes after is not counted here

        return [json_decode(strval($res->getContent()), true), $count, $ms, strlen(strval($res->getContent()))];
    };
    $got = [];
    foreach ((array) ($paged['issues'] ?? []) as $r) {
        ksort($r);
        $got[strval($r['id'])] = json_encode($r, JSON_UNESCAPED_UNICODE);
    }
    $partQueries = [];
    $partMs = 0.0;
    $partBytes = 0;
    for ($offset = 100; $offset < count($wholeRows) + 500; $offset += 500) {
        [$body, $q, $ms, $bytes] = $part($offset, 500);
        if (!($body['ok'] ?? false)) {
            ok(false, 'paged: the part from ' . $offset . ' is read', substr(json_encode($body), 0, 200));
            break;
        }
        $partQueries[] = $q;
        $partMs += $ms;
        $partBytes += $bytes;
        foreach ((array) $body['issues'] as $r) {
            ksort($r);
            $got[strval($r['id'])] = json_encode($r, JSON_UNESCAPED_UNICODE);
        }
        if (count((array) $body['issues']) < 500) {
            break;
        }
    }
    printf("     paged: %d parts of 500 rows, %.0f ms, %s queries, %d bytes in all\n", count($partQueries), $partMs, implode('/', $partQueries), $partBytes);
    $same = count($got) === count($wholeRows);
    $differs = '';
    foreach ($wholeRows as $id => $json) {
        if (($got[$id] ?? null) !== $json) {
            $same = false;
            $differs = $id . ': ' . substr(strval($got[$id] ?? 'missing'), 0, 160) . ' / ' . substr($json, 0, 160);
            break;
        }
    }
    ok($same, 'paged: the first rows and the parts are the rows of the whole page, each the same', count($got) . ' / ' . count($wholeRows) . ' ' . $differs);
    [, $smallQ] = $part(100, 10);
    ok($partQueries !== [] && max($partQueries) - $smallQ <= $extra, 'paged: no query per issue in a part (' . max($partQueries ?: [0]) . ' for 500 rows, ' . $smallQ . ' for 10)');
    config(['exment.pmportal.paged_issues' => 0]);
} catch (\Throwable $e) {
    // an error is a failed check (the console would print it and end with 0)
    ok(false, 'the check ran to its end', get_class($e) . ': ' . $e->getMessage() . ' (' . basename($e->getFile()) . ':' . $e->getLine() . ')');
} finally {
    \DB::rollBack();
}

echo $fail ? "\n{$fail} FAILED\n" : "\nall ok\n";
exit($fail ? 1 : 0);
