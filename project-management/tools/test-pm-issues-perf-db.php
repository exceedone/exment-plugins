<?php
// ExmentPM: opening a project (the page a switch of the project loads, /plugins/exment_pm/<CODE>#issues)
// costs about the same number of SQL queries whatever the number of its issues. Two projects are made,
// one of few issues and one of many, and the page's data (buildPayload, as on a page whose kept copy is
// gone: after any change of an issue) and the top bar are built for each. Printed: the time, the queries,
// the bytes of the data, the parts of the time (Server-Timing) and the statements run most often.
// Checked: the project of many issues runs at most PM_PERF_EXTRA (default 10) queries more than the
// one of few (no query per issue).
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
$def = PortalDefinition::config();
$is = $def['issue'];
$issueTable = CustomTable::getEloquent(strval(array_get($def, 'issue_table')));
$projectTable = CustomTable::getEloquent(strval(array_get($def, 'project_table', 'project')));
$cols = PortalSchema::ISSUE_COLUMNS;
$users = \DB::table(CustomTable::getEloquent('user')->getDBTableName())->orderBy('id')->limit(8)->pluck('id')->map(function ($v) {
    return intval($v);
})->all();
if (empty($users)) {
    $users = [1];
}

/** A project of $count issues (statuses, types, priorities, assignees, parents, milestones, categories, stars). */
function pm_perf_project(int $count, string $name): \Exceedone\Exment\Model\CustomValue
{
    global $projectTable, $issueTable, $is, $cols, $users, $def;
    $project = $projectTable->getValueModel();
    $project->setValue(['name' => $name, 'project_code' => 'PF' . strtoupper(substr(md5(microtime() . $name), 0, 6)), 'manager' => 1,
        'members' => $users, 'archived' => 0, 'subtasking' => 1]);
    $project->save();
    $own = function (string $table) use ($project) {
        $t = CustomTable::getEloquent($table);
        return $t ? $t->getValueModel()->newQueryWithoutScopes()->where('parent_type', $project->getCustomTable()->table_name)->where('parent_id', $project->id)
            ->orderBy('id')->pluck('id')->map(function ($v) { return strval($v); })->all() : [];
    };
    $statuses = $own('pm_status');
    $types = $own('pm_issue_type');
    $priorities = $own('pm_priority');
    // milestones and categories of the project: the list names them in each row
    $made = function (?string $table, int $n, string $label) use ($project) {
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
    $first->parent_type = $project->getCustomTable()->table_name;
    $first->parent_id = $project->id;
    $first->setValue(array_filter([array_get($is, 'subject') => 'issue 1', array_get($is, 'status') => $statuses[0] ?? null, array_get($is, 'type') => $types[0] ?? null]));
    $first->save();
    $table = $first->getTable();
    $template = (array) \DB::table($table)->where('id', $first->id)->first();
    $keep = array_values(array_filter(array_keys($template), function ($c) {
        // the columns Exment fills from value (column_<hash>) are generated by the database
        return $c !== 'id' && strpos($c, 'column_') !== 0;
    }));
    // typed columns (pcol_*) of an Exment 8.0 table: filled from the JSON as Exment would
    $storage = '\\Exceedone\\Exment\\Services\\Storage\\TableStorage';
    $projection = '\\Exceedone\\Exment\\Services\\Storage\\Projection';
    $typed = class_exists($storage) && class_exists($projection) && $storage::installed() && !$storage::fresh($issueTable)->isJson();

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
            array_get($is, 'description') => str_repeat('A long description of the issue. ', 20 + $i % 30),
            $cols['subject_sub'] => ($i % 6 === 0) ? 'second line ' . $i : null,
            $cols['managers'] => ($i % 5 === 0) ? [1] : null,
        ], function ($v) { return $v !== null && $v !== '' && $v !== []; });
        $row = [];
        foreach ($keep as $c) {
            $row[$c] = $template[$c];
        }
        $row['value'] = json_encode($value, JSON_UNESCAPED_UNICODE);
        if ($typed) {
            $cells = $projection::of($issueTable, $value);
            foreach ($cells->typed() as $column => $v) {
                if (in_array($column, $keep, true)) {
                    $row[$column] = $v;
                }
            }
            if (in_array('value_original', $keep, true)) {
                $original = $cells->original();
                $row['value_original'] = empty($original) ? null : json_encode($original);
            }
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
    $ids = $issueTable->getValueModel()->newQueryWithoutScopes()->where('parent_id', $project->id)->where('parent_type', $project->getCustomTable()->table_name)->orderBy('id')->pluck('id')->all();
    ok(count($ids) === $count, $name . ': ' . $count . ' issues', strval(count($ids)));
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
 * @return array{ms: float, queries: int, bytes: int, timing: string, sql: array<string, int>, rows: int}
 */
function pm_perf_open($project): array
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
    $out = (function ($project) {
        list($payload, $json) = $this->wholePayload($project, true);
        $topbar = $this->topbarData(strval($project->id));

        return [$payload, strval($json), $topbar];
    })->call($controller, $project);
    $ms = (microtime(true) - $start) * 1000;
    $listening = false;
    arsort($sql);

    return ['ms' => $ms, 'queries' => $count, 'bytes' => strlen($out[1]), 'timing' => PortalTiming::header(), 'sql' => $sql,
        'rows' => count((array) array_get($out[0], 'issues', []))];
}

\DB::beginTransaction();
try {
    $few = pm_perf_project($small, 'perf few');
    $many = pm_perf_project($big, 'perf many');

    // twice each, the second counts (the first fills what PHP and the database keep)
    pm_perf_open($few);
    $a = pm_perf_open($few);
    pm_perf_open($many);
    $b = pm_perf_open($many);

    foreach ([[$small, $a], [$big, $b]] as list($n, $r)) {
        printf("     %5d issues: %7.0f ms  %4d queries  %8d bytes  %d rows\n", $n, $r['ms'], $r['queries'], $r['bytes'], $r['rows']);
    }
    $parts = function (string $header) {
        $out = [];
        foreach (explode(', ', $header) as $part) {
            if (preg_match('/^pm-([a-z0-9_-]+);dur=([0-9.]+)/', $part, $m)) {
                $out[$m[1]] = floatval($m[2]);
            }
        }
        return $out;
    };
    $ta = $parts($a['timing']);
    $tb = $parts($b['timing']);
    echo "     the parts of the time (Server-Timing, ms):\n";
    foreach (array_unique(array_merge(array_keys($ta), array_keys($tb))) as $k) {
        printf("       %-18s %5d issues %7.1f   %5d issues %7.1f\n", $k, $small, $ta[$k] ?? 0, $big, $tb[$k] ?? 0);
    }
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
    ok($b['queries'] - $a['queries'] <= $extra, 'no query per issue: ' . $b['queries'] . ' queries for ' . $big . ' issues, ' . $a['queries'] . ' for ' . $small . ' (at most ' . $extra . ' more)',
        ($b['queries'] - $a['queries']) . ' more');
} finally {
    \DB::rollBack();
}

echo $fail ? "\n{$fail} FAILED\n" : "\nall ok\n";
exit($fail ? 1 : 0);
