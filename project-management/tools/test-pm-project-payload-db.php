<?php
// ExmentPM: the payload of the project page (the list of a project's issues) is the same whichever
// way it is read - the rows of the base query with only the values the page uses and the marks
// (stars, watches, favorites, reads, comments, aliases) through a subquery of the project's issues
// (the default), or Eloquent models with the value less its description and lists of ids as before
// (PmPortalController::$payloadLight and $payloadTargets false). And how long each part takes, on
// a project of many issues. To compare two versions of ExmentPM on the same data, see PM_PROJECT below.
//
// Run inside a test Exment that has ExmentPM set up (docker-exment):
//   cd /path/to/exment && php /path/to/project-management/tools/test-pm-project-payload-db.php
//   PM_ISSUES=5000 ...   the number of issues of the project (default 400)
// A project and its issues are made inside a transaction and rolled back. The issues are written
// straight into the table (one saved through Exment, the others copied from it with other
// values): saving 5,000 through Exment would take minutes and is not what is tested here.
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

// the cache in memory, emptied before each build: a kept list would make the two builds the same
config(['cache.default' => 'array', 'exment.pmportal.server_timing' => true]);
\Auth::guard('admin')->login(LoginUser::where('base_user_id', 1)->first());

$count = max(10, intval(getenv('PM_ISSUES') ?: 400));
$def = PortalDefinition::config();
$is = $def['issue'];
$issueTable = CustomTable::getEloquent(strval(array_get($def, 'issue_table')));
$projectTable = CustomTable::getEloquent('project');
$cols = PortalSchema::ISSUE_COLUMNS;

// The page of a project as it is, to a file (nothing made): to compare two versions of ExmentPM on
// the same data - a project kept with PM_KEEP=1, dumped with each version, the files compared.
//   PM_PROJECT=<id> PM_DUMP=/tmp/a.json php .../test-pm-project-payload-db.php
$given = intval(getenv('PM_PROJECT') ?: 0);
if ($given > 0) {
    $project = $projectTable->getValueModel()->newQueryWithoutScopes()->find($given);
    if ($project === null) {
        echo "FAIL no project {$given}\n";
        exit(1);
    }
    \Illuminate\Support\Facades\Cache::flush();
    $payload = (function ($project) {
        return $this->buildPayload($project);
    })->call(app(\App\Plugins\ExmentPM\PmPortalController::class), $project);
    unset($payload['now']); // the time of building
    $json = json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_PARTIAL_OUTPUT_ON_ERROR);
    file_put_contents(strval(getenv('PM_DUMP') ?: '/tmp/pm-payload.json'), $json);
    echo 'dumped the page of project ' . $given . ' (' . strlen($json) . " bytes)\n";
    exit(0);
}

\DB::beginTransaction();
try {
    $project = $projectTable->getValueModel();
    $project->setValue(['name' => 'payload test', 'project_code' => 'PL' . strtoupper(substr(md5(microtime()), 0, 6)), 'manager' => 1, 'members' => [1], 'archived' => 0, 'subtasking' => 1]);
    $project->save();
    $own = function (string $table) use ($project) {
        $t = CustomTable::getEloquent($table);
        return $t ? $t->getValueModel()->newQueryWithoutScopes()->where('parent_type', 'project')->where('parent_id', $project->id)->orderBy('id')->pluck('id')->map(function ($v) { return strval($v); })->all() : [];
    };
    $statuses = $own('pm_status');
    $types = $own('pm_issue_type');
    $priorities = $own('pm_priority');
    // the resolution is a row of the resolution table (shared by the space): the column holds its id
    $resolutionTable = CustomTable::getEloquent(strval(array_get($def, 'resolution_table') ?: 'pm_resolution'));
    $resolutions = $resolutionTable ? $resolutionTable->getValueModel()->newQueryWithoutScopes()->orderBy('id')->pluck('id')->map(function ($v) { return strval($v); })->all() : [];

    // one issue through Exment: the row the others are copied from
    $first = $issueTable->getValueModel();
    $first->parent_type = 'project';
    $first->parent_id = $project->id;
    $first->setValue(array_filter([array_get($is, 'subject') => 'issue 1', array_get($is, 'status') => $statuses[0] ?? null, array_get($is, 'type') => $types[0] ?? null]));
    $first->save();
    $table = $first->getTable();
    $template = (array) \DB::table($table)->where('id', $first->id)->first();
    $keep = array_values(array_filter(array_keys($template), function ($c) {
        // the columns Exment fills from value (column_<hash>) are generated by the database
        return $c !== 'id' && strpos($c, 'column_') !== 0;
    }));

    // an Exment 8.0 table on typed columns: the row as Exment writes it (the typed columns and value_original
    // from Exment's projection, the importer's; without the JSON copy, the single values out of the JSON).
    // Copied as it is, every row kept issue 1's typed columns, and on a table without the copy its JSON held
    // single values Exment then refuses to save.
    $projector = \App\Plugins\ExmentPM\Migrate\MigrateSchema::storageProjector(intval($issueTable->id));
    $rows = [];
    $base = intval($first->id);
    for ($i = 2; $i <= $count; $i++) {
        $value = array_filter([
            array_get($is, 'subject') => 'issue ' . $i . ' ' . str_repeat('x', $i % 40),
            array_get($is, 'status') => $statuses[$i % max(1, count($statuses))] ?? null,
            array_get($is, 'type') => $types[$i % max(1, count($types))] ?? null,
            array_get($is, 'priority') => $priorities[$i % max(1, count($priorities))] ?? null,
            array_get($is, 'assignees') => ($i % 3) ? [1] : null,
            array_get($is, 'start') => sprintf('2026-%02d-%02d', 1 + $i % 12, 1 + $i % 27),
            array_get($is, 'due') => ($i % 4) ? sprintf('2027-%02d-%02d', 1 + $i % 12, 1 + $i % 27) : null,
            array_get($is, 'progress') => ($i % 5) * 20,
            array_get($is, 'estimate') => ($i % 7) ? $i % 13 : null,
            array_get($is, 'actual') => ($i % 9) ? ($i % 11) / 2 : null,
            array_get($is, 'parent') => ($i % 10 === 0) ? strval($base) : null,
            array_get($is, 'description') => str_repeat('A long description of the issue. ', 40 + $i % 60),
            $cols['subject_sub'] => ($i % 6 === 0) ? 'second line ' . $i : null,
            $cols['due_time'] => ($i % 8 === 0) ? '09:30' : null,
            $cols['managers'] => ($i % 5 === 0) ? [1] : null,
            $cols['difficulty'] => ($i % 3 === 0) ? 'normal' : null,
            // what an import left: kept in the issue, shown only on its own screen
            $cols['source_key'] => ($i % 2) ? 'RM-' . $i : null,
            $cols['source_url'] => ($i % 2) ? 'https://redmine.example.com/issues/' . $i : null,
            $cols['source_created_by'] => ($i % 2) ? 'someone ' . ($i % 17) : null,
            $cols['source_created_at'] => ($i % 2) ? '2020-01-01 10:00:00' : null,
            $cols['custom_fields'] => ($i % 2) ? json_encode(array_fill(0, 12, ['name' => 'field of the old tracker', 'value' => str_repeat('v', 30)])) : null,
            $cols['resolution'] => ($i % 4 === 0 && $resolutions) ? $resolutions[$i % count($resolutions)] : null,
        ], function ($v) { return $v !== null && $v !== ''; });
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
            $row['suuid'] = substr(md5($i . microtime()), 0, 20);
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
    ok($issueTable->getValueModel()->newQueryWithoutScopes()->where('parent_id', $project->id)->count() === $count, 'the project has ' . $count . ' issues');
    // Exment reads each row's own values (the typed columns too), and saves a row made here
    $made = $issueTable->getValueModel()->newQueryWithoutScopes()->where('parent_id', $project->id)->orderBy('id')->limit(3)->pluck('id')->all();
    $subjectOf = function ($id) use ($issueTable, $is) {
        \Exceedone\Exment\Model\System::clearCache();
        $model = $issueTable->getValueModel()->newQueryWithoutScopes()->find($id);
        return $model === null ? '' : strval($model->getValue(array_get($is, 'subject')));
    };
    ok(count($made) === 3 && strpos($subjectOf($made[1]), 'issue 2 ') === 0 && strpos($subjectOf($made[2]), 'issue 3 ') === 0,
        'Exment reads each row\'s own values', count($made) === 3 ? $subjectOf($made[1]) . ' / ' . $subjectOf($made[2]) : '');
    try {
        $saved = $issueTable->getValueModel()->newQueryWithoutScopes()->find($made[1]);
        $saved->setValue(array_get($is, 'subject'), 'issue 2 saved');
        $saved->save();
        ok($subjectOf($made[1]) === 'issue 2 saved', 'a row made here is saved through Exment', $subjectOf($made[1]));
    } catch (\Throwable $e) {
        ok(false, 'a row made here is saved through Exment', $e->getMessage());
    }

    // stars, watches and reads (the reader's and another person's) and comments by another person:
    // what the list marks (star, my star, watching, unread)
    $ids = $issueTable->getValueModel()->newQueryWithoutScopes()->where('parent_id', $project->id)->orderBy('id')->pluck('id')->all();
    $other = intval(\DB::table($table)->max('id')) + 7; // not the reader (user 1); whoever it is
    $marks = [];
    $now = date('Y-m-d H:i:s');
    foreach ($ids as $n => $id) {
        $mark = function (string $type, int $user, $at) use (&$marks, $issueTable, $id, $now) {
            $marks[] = ['star_type' => $type, 'target_type' => $issueTable->table_name, 'target_id' => strval($id), 'user_id' => $user, 'created_at' => $now, 'updated_at' => $at];
        };
        if ($n % 7 === 0) {
            $mark('star', 1, $now);
        }
        if ($n % 11 === 0) {
            $mark('star', $other, $now);
        }
        if ($n % 13 === 0) {
            $mark('watch', 1, $now);
        }
        if ($n % 17 === 0) {
            $mark('fav', 1, $now);
        }
        if ($n % 3 === 0) {
            // read before or after the issue's last change; every 50th marked unread by hand (no time)
            $mark('read', 1, ($n % 50 === 0) ? null : (($n % 2) ? '2026-11-01 00:00:00' : '2030-01-01 00:00:00'));
        }
    }
    foreach (array_chunk($marks, 500) as $chunk) {
        \DB::table('exment_stars')->insert($chunk);
    }
    // the alias of some (the list shows it beside the key)
    if (\App\Plugins\ExmentPM\PortalIssueAliases::exists()) {
        $aliases = [];
        foreach ($ids as $n => $id) {
            if ($n % 19 === 0) {
                $alias = 'ALIAS' . $n . strtoupper(substr(md5(microtime() . $n), 0, 4));
                $aliases[] = ['issue_id' => $id, 'kind' => 'name', 'alias' => $alias, 'alias_lower' => strtolower($alias)];
            }
        }
        foreach (array_chunk($aliases, 500) as $chunk) {
            \DB::table('pm_portal_issue_aliases')->insert($chunk);
        }
        ok(count($aliases) > 0, 'aliases: ' . count($aliases));
    }
    $commentModel = getModelName(\Exceedone\Exment\Enums\SystemTableName::COMMENT);
    foreach (array_slice($ids, 0, 40) as $n => $id) {
        $comment = new $commentModel();
        $comment->parent_type = $issueTable->table_name;
        $comment->parent_id = $id;
        $comment->setValue('comment_detail', 'a comment ' . $n);
        $comment->save();
        // by someone else, after the reader's reads of some issues and before others
        \DB::table($comment->getTable())->where('id', $comment->id)->update(['created_user_id' => $other, 'created_at' => ($n % 2) ? '2029-01-01 00:00:00' : '2026-10-01 00:00:00']);
    }
    ok(count($marks) > 0, 'stars, watches and reads: ' . count($marks) . ', comments: 40');

    $controller = app(\App\Plugins\ExmentPM\PmPortalController::class);
    $build = function (bool $old) use ($controller, $project) {
        \Illuminate\Support\Facades\Cache::flush();
        PortalTiming::start();
        $payload = (function ($project, $old) {
            $this->payloadLight = !$old;
            $this->payloadTargets = !$old;
            return $this->buildPayload($project);
        })->call($controller, $project, $old);
        return [$payload, PortalTiming::header()];
    };
    $times = function (string $header) {
        $out = [];
        foreach (explode(', ', $header) as $part) {
            if (preg_match('/^pm-([a-z0-9_-]+);dur=([0-9.]+)/', $part, $m)) {
                $out[$m[1]] = floatval($m[2]);
            }
        }
        return $out;
    };

    // twice each, the second time counts (the first fills what PHP and the database keep)
    $build(true);
    list($old, $oldHeader) = $build(true);
    $build(false);
    list($new, $newHeader) = $build(false);
    $t0 = $times($oldHeader);
    $t1 = $times($newHeader);
    foreach (array_unique(array_merge(array_keys($t0), array_keys($t1))) as $k) {
        printf("     %-12s old %8.1f ms   new %8.1f ms\n", $k, $t0[$k] ?? 0, $t1[$k] ?? 0);
    }

    // the same page: every part of the payload, as the page gets it (but the time it was built)
    unset($old['now'], $new['now']);
    $a = json_encode($old, JSON_UNESCAPED_UNICODE | JSON_PARTIAL_OUTPUT_ON_ERROR);
    $b = json_encode($new, JSON_UNESCAPED_UNICODE | JSON_PARTIAL_OUTPUT_ON_ERROR);
    $same = $a === $b;
    if (!$same) {
        foreach ((array) $old as $k => $v) {
            if (json_encode($v) !== json_encode(array_get((array) $new, $k))) {
                echo '     differs: ' . $k . "\n";
            }
        }
    }
    ok($same, 'the payload is the same (' . strlen($a) . ' bytes)');
    $paged = array_get((array) $new, 'paged');
    if ($paged === null) {
        $lists = array_keys(array_filter((array) $new, function ($v) use ($count) {
            return is_array($v) && count($v) === $count;
        }));
        ok(count($lists) > 0, 'the page lists the ' . $count . ' issues (' . implode(', ', $lists) . ')');
    } else {
        // a project over exment.pmportal.paged_issues (1,000 by default): the page carries the first rows
        // and the number of all; the others come in parts (GET {id}/issues?offset&limit)
        $first = count((array) array_get((array) $new, 'issues', []));
        ok(intval(array_get($paged, 'total')) === $count && $first === min(100, $count),
            'the page (paged) carries the first ' . $first . ' of the ' . $count . ' issues', json_encode(array_diff_key((array) $paged, ['sum' => 1])) . ', ' . $first . ' rows');
        $ids = [];
        foreach ((array) array_get((array) $new, 'issues', []) as $r) {
            $ids[intval($r['id'])] = true;
        }
        $chunk = max(1, intval(array_get($paged, 'chunk', 500)));
        for ($offset = $first; $offset < $count + $chunk; $offset += $chunk) {
            $res = json_decode(strval($controller->projectIssues(\Illuminate\Http\Request::create('/', 'GET', ['offset' => $offset, 'limit' => $chunk]), strval($project->id))->getContent()), true);
            foreach ((array) ($res['issues'] ?? []) as $r) {
                $ids[intval($r['id'])] = true;
            }
            if (count((array) ($res['issues'] ?? [])) < $chunk) {
                break;
            }
        }
        ok(count($ids) === $count, 'the first rows and the parts are the ' . $count . ' issues', strval(count($ids)));
    }
} finally {
    if (getenv('PM_KEEP') && isset($project->id)) {
        // kept for PM_PROJECT (a test site only: the project and its issues stay)
        \DB::commit();
        echo "     kept project {$project->id}\n";
    } else {
        \DB::rollBack();
    }
}

echo $fail ? "\n{$fail} FAILED\n" : "\nall ok\n";
exit($fail ? 1 : 0);
