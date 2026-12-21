<?php
// ExmentPM: an issue opened in the panel the first time after a change (the server's kept lists emptied: "cold")
// and again ("warm"), on a small site and on a big one, for a light issue and for a heavy one.
//
// What is opened: the light page of the issue (<project page>?pp_issue=<id>; the panel's frame), its inside alone
// (pp_part=1; the next issues of an open panel, and an issue read ahead) and the issue's details (issue_details).
// What is printed for each: the time, the queries, the bytes, the parts of the time (Server-Timing) and the
// statements that took the most time; on the big site the plan (EXPLAIN) of the statements over the comments,
// the attachments, the revisions and the marks.
//
//   1. a small site: one project, a light issue (5 KB of description, 4 revisions, nothing else) and two heavy
//      ones - H5 (5 children, 5 relations, 5 comments, 3 attachments, 5 revisions) and H40 (40 children,
//      20 relations both ways, 40 long comments, 10 attachments, 300 revisions, 20 KB of description with
//      10 images and tables);
//   2. the same site made big: more projects of many issues, PM_COMMENTS (default 25,000) comments on other
//      issues, revisions and attachments of other issues, PM_USERS users (default 300) and organizations.
//
// Checked: the light issue opens with the same queries on the big site as on the small one (site-wide counts
// do not add queries) and in a time near the small site's; H40 opens with the queries of H5 (nothing per child,
// relation, comment, revision or attachment: at most PM_COLD_EXTRA, default 3, more); the cold opening of each
// issue takes at most PM_COLD_RATIO (default 3) times the warm one plus PM_COLD_SLACK ms (default 250).
//
// Run inside a test Exment that has ExmentPM set up (install-smoke, docker-exment):
//   cd /path/to/exment && php /path/to/project-management/tools/test-pm-issue-cold-db.php
// Everything is made inside a transaction and rolled back. The rows of the big site are written straight into
// the tables (copied from one saved through Exment, the typed columns of Exment 8.0 made by Exment's projection),
// as tools/test-pm-project-payload-db.php does.
require getcwd() . '/vendor/autoload.php';
$app = require getcwd() . '/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
\Exceedone\Exment\Middleware\Morph::defineMorphMap();

use App\Plugins\ExmentPM\PortalDefinition;
use App\Plugins\ExmentPM\PortalTiming;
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

config(['cache.default' => 'array', 'exment.pmportal.server_timing' => true]);
$guard = strval(config('admin.auth.guard') ?: 'admin');
$login = LoginUser::where('base_user_id', 1)->first();
\Illuminate\Support\Facades\Auth::guard($guard)->setUser($login);
\Illuminate\Support\Facades\Auth::shouldUse($guard);

$extra = intval(getenv('PM_COLD_EXTRA') ?: 3);
$ratio = floatval(getenv('PM_COLD_RATIO') ?: 3);
$slack = floatval(getenv('PM_COLD_SLACK') ?: 250);
$commentsBig = max(1000, intval(getenv('PM_COMMENTS') ?: 25000));
$usersBig = max(10, intval(getenv('PM_USERS') ?: 300));
$def = PortalDefinition::config();
$is = $def['issue'];
$issueTable = CustomTable::getEloquent(strval(array_get($def, 'issue_table')));
$projectTable = CustomTable::getEloquent(strval(array_get($def, 'project_table', 'project')));
$commentTable = CustomTable::getEloquent(SystemTableName::COMMENT);
$documentTable = CustomTable::getEloquent(SystemTableName::DOCUMENT);
$userTable = CustomTable::getEloquent(SystemTableName::USER);
$orgTable = CustomTable::getEloquent(SystemTableName::ORGANIZATION);
$relatedTable = CustomTable::getEloquent(strval(array_get($def, 'related_table')));
$rel = (array) array_get($def, 'related_row', []);

/** Markdown of about $bytes bytes: headings, tables, lists, links; $images images of the editor among them. */
function pm_cold_body(int $bytes, string $salt = '', int $images = 0): string
{
    $out = '';
    $n = 0;
    while (strlen($out) < $bytes) {
        $n++;
        $out .= "## 項目 {$n} の確認{$salt}\n\n説明の文です。**大事なところ**と `code` と https://example.com/path/{$n} があります。\n\n";
        if ($n <= $images) {
            $uuid = sprintf('%08x-0000-4000-8000-%012x', $n, $n);
            $out .= '<img src="/admin/files/' . $uuid . '" data-exment-file-uuid="' . $uuid . '" alt="image ' . $n . '">' . "\n\n";
        }
        $out .= "| 項目 | 状態 | 担当 | メモ |\n|---|:-:|--:|---|\n";
        for ($r = 0; $r < 6; $r++) {
            $out .= "| 行{$r} | 完了 | 山田 | [リンク](https://example.com/{$r}) と *強調* |\n";
        }
        $out .= "\n- 箇条書き 1\n  - 入れ子 a\n- [ ] やること\n\n> 引用の行\n\n";
    }

    return $out;
}

/**
 * Rows copied from one row of the table ($templateId), each with the value $make($i) gives (merged into the
 * template's value), written straight into the table 500 at a time; on a table of Exment 8.0 the typed columns
 * made by Exment's projection. $extra($i) more columns (parent_id, created_user_id, created_at...).
 */
function pm_cold_copy(CustomTable $table, int $templateId, int $count, \Closure $make, ?\Closure $extra = null): void
{
    if ($count <= 0) {
        return;
    }
    $dbTable = getDBTableName($table);
    $template = (array) \DB::table($dbTable)->where('id', $templateId)->first();
    $keep = array_values(array_filter(array_keys($template), function ($c) {
        return $c !== 'id' && strpos($c, 'column_') !== 0;
    }));
    $baseValue = json_decode(strval($template['value'] ?? '{}'), true) ?: [];
    $projector = \App\Plugins\ExmentPM\Migrate\MigrateSchema::storageProjector(intval($table->id));
    $rows = [];
    for ($i = 1; $i <= $count; $i++) {
        $row = [];
        foreach ($keep as $c) {
            $row[$c] = $template[$c];
        }
        $row['value'] = json_encode(array_merge($baseValue, $make($i)), JSON_UNESCAPED_UNICODE);
        foreach (($extra ? $extra($i) : []) as $c => $v) {
            $row[$c] = $v;
        }
        if ($projector !== null) {
            foreach (array_keys($row) as $c) {
                if ($c === 'value_original' || strpos($c, 'pcol_') === 0) {
                    $row[$c] = null;
                }
            }
            $row = array_intersect_key($projector($row), array_flip($keep));
        }
        if (array_key_exists('suuid', $row)) {
            $row['suuid'] = substr(md5($table->table_name . $i . microtime()), 0, 20);
        }
        $rows[] = $row;
        if (count($rows) === 500) {
            \DB::table($dbTable)->insert($rows);
            $rows = [];
        }
    }
    if ($rows) {
        \DB::table($dbTable)->insert($rows);
    }
}

/** A fresh controller (what it keeps for one request is not kept for the next). */
function pm_cold_controller(): \App\Plugins\ExmentPM\PmPortalController
{
    return app(\App\Plugins\ExmentPM\PmPortalController::class);
}

/** The statements as one kind: the values and the lists of values taken out. */
function pm_cold_norm(string $sql): string
{
    $norm = preg_replace(['/\s+/', "/'(?:[^'\\\\]|\\\\.)*'/", '/\b\d+\b/', '/\?(\s*,\s*\?)+/', '/\(\s*\?\s*\)/'], [' ', '?', '?', '?', '(?)'], $sql);

    return mb_strimwidth(strval($norm), 0, 220, '…');
}

/**
 * One way of opening an issue, $times times: cold (the server's kept lists emptied and the issue's time moved
 * first, as after an edit) or warm. The time is the least of the runs; the queries, the bytes and the parts are
 * of the last run.
 *
 * @return array{ms: float, queries: int, bytes: int, body: string, sql: array<string, array{n: int, ms: float}>, timing: string, raw: array<int, array{0: string, 1: array, 2: float}>}
 */
function pm_cold_measure(\Closure $run, $cold, int $issueId, int $times = 3): array
{
    global $issueTable;
    $best = null;
    for ($k = 0; $k < $times; $k++) {
        // 'edit': the issue changed (its time moved, the project's count of saves too), what Exment keeps stays;
        // true: everything kept emptied as well (a cache cleared, a deploy)
        if ($cold) {
            if ($cold !== 'edit') {
                \Illuminate\Support\Facades\Cache::flush();
            }
            \DB::table(getDBTableName($issueTable))->where('id', $issueId)->update(['updated_at' => date('Y-m-d H:i:s', time() + 10 + $k)]);
            $model = $issueTable->getValueModel()->newQueryWithoutScopes()->find($issueId);
            if ($model !== null) {
                \App\Plugins\ExmentPM\PortalIssueGen::changed($model);
            }
        }
        \Exceedone\Exment\Model\System::clearCache();
        // one listener for the whole run of the tool (a listener added for each run would count each query again)
        $GLOBALS['pm_cold_log'] = ['on' => false, 'sql' => [], 'raw' => [], 'count' => 0];
        static $listening = false;
        if (!$listening) {
            $listening = true;
            \DB::listen(function ($q) {
                $log = &$GLOBALS['pm_cold_log'];
                if (!$log['on']) {
                    return;
                }
                $log['count']++;
                $norm = pm_cold_norm(strval($q->sql));
                $log['sql'][$norm]['n'] = ($log['sql'][$norm]['n'] ?? 0) + 1;
                $log['sql'][$norm]['ms'] = ($log['sql'][$norm]['ms'] ?? 0) + floatval($q->time);
                // who asks the schema (information_schema, SHOW): the first frame of ExmentPM, else of Exment
                $by = '';
                if (stripos(strval($q->sql), 'information_schema') !== false || stripos(ltrim(strval($q->sql)), 'show ') === 0) {
                    $plugin = '';
                    $core = '';
                    foreach (debug_backtrace(DEBUG_BACKTRACE_IGNORE_ARGS, 60) as $f) {
                        $file = str_replace('\\', '/', strval($f['file'] ?? ''));
                        if ($plugin === '' && strpos($file, 'ExmentPM') !== false) {
                            $plugin = basename($file) . ':' . ($f['line'] ?? 0);
                        }
                        if ($core === '' && preg_match('~/exment/src/(.+)$~', $file, $mm) && strpos($file, '/Database/') === false) {
                            $core = $mm[1] . ':' . ($f['line'] ?? 0);
                        }
                    }
                    $by = trim($core . ' ' . $plugin);
                }
                $log['raw'][] = [strval($q->sql), (array) $q->bindings, floatval($q->time), $by];
            });
        }
        PortalTiming::start();
        $GLOBALS['pm_cold_log']['on'] = true;
        $start = microtime(true);
        $response = $run();
        $ms = (microtime(true) - $start) * 1000;
        $GLOBALS['pm_cold_log']['on'] = false;
        $sql = $GLOBALS['pm_cold_log']['sql'];
        $raw = $GLOBALS['pm_cold_log']['raw'];
        $count = $GLOBALS['pm_cold_log']['count'];
        $body = is_object($response) && method_exists($response, 'getContent') ? strval($response->getContent()) : strval($response);
        uasort($sql, function ($a, $b) {
            return $b['ms'] <=> $a['ms'];
        });
        $r = ['ms' => $ms, 'queries' => $count, 'bytes' => strlen($body), 'body' => $body, 'sql' => $sql,
            'timing' => PortalTiming::lastHeader() ?: PortalTiming::header(), 'raw' => $raw];
        if ($best === null || $ms < $best['ms']) {
            $best = array_merge($r, ['queries' => $count]);
        }
        $best['queries'] = $count;
        $best['body'] = $body;
        $best['sql'] = $sql;
        $best['timing'] = $r['timing'];
        $best['raw'] = $raw;
    }

    return $best;
}

/** The parts of the time (Server-Timing) as "name ms/queries", the ones over 2 ms. */
function pm_cold_parts(string $timing): string
{
    $out = [];
    foreach (explode(', ', $timing) as $part) {
        if (preg_match('/^pm-([a-z0-9_-]+);dur=([0-9.]+);desc="(\d+) queries"/', $part, $m) && (floatval($m[2]) >= 2 || intval($m[3]) > 0) && $m[1] !== 'total') {
            $out[] = sprintf('%s %.0f/%d', $m[1], floatval($m[2]), intval($m[3]));
        }
    }

    return implode('  ', $out);
}

/** The light page's data as the page reads it, without what moves from one build to the next. */
function pm_cold_data(string $body): string
{
    if (!preg_match('~<script type="application/json" id="pmportal-data"[^>]*>(.*?)</script>~s', $body, $m)) {
        return '';
    }
    $data = json_decode($m[1], true);
    if (!is_array($data)) {
        return md5($m[1]);
    }
    unset($data['now'], $data['stamp']);

    return json_encode($data, JSON_UNESCAPED_UNICODE);
}

\DB::beginTransaction();
try {
    $makeProject = function (string $name) use ($projectTable) {
        $project = $projectTable->getValueModel();
        $project->setValue(['name' => $name, 'project_code' => 'CO' . strtoupper(substr(md5($name . microtime()), 0, 6)), 'manager' => 1,
            'members' => [1], 'archived' => 0, 'subtasking' => 1]);
        $project->save();

        return $project;
    };
    $project = $makeProject('cold');
    $own = function (string $table) use ($project) {
        $t = CustomTable::getEloquent($table);

        return $t ? $t->getValueModel()->newQueryWithoutScopes()->where('parent_type', 'project')->where('parent_id', $project->id)->orderBy('id')->pluck('id')->map(function ($v) {
            return strval($v);
        })->all() : [];
    };
    $statuses = $own('pm_status');
    $makeIssue = function ($project, string $subject, string $body = '', ?int $parent = null) use ($issueTable, $projectTable, $is, $statuses) {
        $issue = $issueTable->getValueModel();
        $issue->parent_type = $projectTable->table_name;
        $issue->parent_id = $project->id;
        $issue->setValue(array_filter([
            array_get($is, 'subject') => $subject,
            array_get($is, 'description') => $body,
            array_get($is, 'status') => $statuses[0] ?? null,
            array_get($is, 'parent') => $parent ? strval($parent) : null,
        ], function ($v) {
            return $v !== null && $v !== '';
        }));
        $issue->save();

        return $issue;
    };
    $edit = function (int $id, array $value) use ($issueTable) {
        $issue = $issueTable->getValueModel()->find($id);
        $issue->setValue($value);
        $issue->save();
    };
    $commentModel = getModelName(SystemTableName::COMMENT);
    $docModel = getModelName(SystemTableName::DOCUMENT);
    $comment = function (int $issueId, string $text) use ($commentModel, $issueTable) {
        $c = new $commentModel();
        $c->parent_type = $issueTable->table_name;
        $c->parent_id = $issueId;
        $c->setValue('comment_detail', $text);
        $c->save();

        return intval($c->id);
    };
    $attach = function (int $issueId, string $name) use ($docModel, $issueTable) {
        $d = new $docModel();
        $d->parent_type = $issueTable->table_name;
        $d->parent_id = $issueId;
        $d->setValue(['document_name' => $name, 'file_uuid' => md5($name . microtime())]);
        $d->save();

        return intval($d->id);
    };
    $relate = function (int $from, int $to) use ($relatedTable, $rel) {
        if ($relatedTable === null) {
            return;
        }
        $types = \App\Plugins\ExmentPM\PortalSchema::relationInverse();
        $r = $relatedTable->getValueModel();
        $r->setValue(array_filter([
            strval(array_get($rel, 'from')) => strval($from),
            strval(array_get($rel, 'to')) => strval($to),
            strval(array_get($rel, 'type')) => strval(array_key_first($types) ?: 'relates'),
        ]));
        $r->save();
    };
    // the revisions of an issue past the ones saved through Exment: copies of its last one (the whole value
    // before and after, as Exment keeps it), each a change of the description, the subject or the status
    $moreRevisions = function (int $issueId, int $count) use ($issueTable, $is, $statuses) {
        $last = (array) \DB::table('revisions')->where('revisionable_type', $issueTable->table_name)->where('revisionable_id', $issueId)
            ->orderByDesc('revision_no')->first();
        if (empty($last) || $count <= 0) {
            return;
        }
        $no = intval($last['revision_no']);
        $new = json_decode(strval($last['new_value']), true);
        $rows = [];
        for ($i = 1; $i <= $count; $i++) {
            $old = $new;
            if (is_array($new)) {
                switch ($i % 3) {
                    case 0:
                        $new[array_get($is, 'description')] = strval($new[array_get($is, 'description')] ?? '') . "\n追記 {$i}";
                        break;
                    case 1:
                        $new[array_get($is, 'subject')] = 'heavy issue (' . $i . ')';
                        break;
                    default:
                        $new[array_get($is, 'status')] = $statuses[$i % max(1, count($statuses))] ?? null;
                }
            }
            $row = $last;
            unset($row['id']);
            $row['revision_no'] = ++$no;
            // as Exment writes them: the keys sorted (RevisionableTrait::getSortedJson), json_encode's own escapes
            if (is_array($old)) {
                ksort($old);
            }
            if (is_array($new)) {
                ksort($new);
            }
            $row['old_value'] = is_array($old) ? json_encode($old) : $last['old_value'];
            $row['new_value'] = is_array($new) ? json_encode($new) : $last['new_value'];
            if (array_key_exists('suuid', $row)) {
                $row['suuid'] = substr(md5('rev' . $issueId . $i . microtime()), 0, 20);
            }
            $row['created_at'] = $row['updated_at'] = date('Y-m-d H:i:s', strtotime('2026-11-01 00:00:00') + $i * 60);
            $rows[] = $row;
            if (count($rows) === 100) {
                \DB::table('revisions')->insert($rows);
                $rows = [];
            }
        }
        if ($rows) {
            \DB::table('revisions')->insert($rows);
        }
    };

    // ---- 1. the small site
    $normal = [];
    for ($n = 1; $n <= 50; $n++) {
        $normal[] = intval($makeIssue($project, 'normal issue ' . $n)->id);
    }
    // a light issue: 5 KB of description, 4 revisions
    $light = intval($makeIssue($project, 'light issue', pm_cold_body(5000))->id);
    for ($e = 1; $e <= 3; $e++) {
        $edit($light, [array_get($is, 'subject') => 'light issue (' . $e . ')']);
    }
    // the heavy ones
    $heavy = function (string $name, int $children, int $relations, int $comments, int $files, int $revisions, int $bytes, int $images)
        use ($project, $makeIssue, $edit, $comment, $attach, $relate, $moreRevisions, $normal, $is) {
        $id = intval($makeIssue($project, $name, pm_cold_body($bytes, '', $images))->id);
        for ($c = 1; $c <= $children; $c++) {
            $makeIssue($project, $name . ' child ' . $c, '', $id);
        }
        for ($r = 0; $r < $relations; $r++) {
            $other = $normal[$r % count($normal)];
            ($r % 2) ? $relate($other, $id) : $relate($id, $other);
        }
        for ($c = 1; $c <= $comments; $c++) {
            $comment($id, "コメント {$c}\n\n" . pm_cold_body(1500 + 300 * ($c % 5), ' c' . $c));
        }
        for ($f = 1; $f <= $files; $f++) {
            $attach($id, "file-{$f}." . (($f % 2) ? 'png' : 'pdf'));
        }
        // a few saves through Exment (the template of the others), the rest copied
        $saved = min($revisions, 3);
        for ($e = 1; $e <= $saved; $e++) {
            $edit($id, [array_get($is, 'description') => pm_cold_body($bytes, ' (' . $e . ')', $images)]);
        }
        $moreRevisions($id, $revisions - $saved);

        return $id;
    };
    // the files of half of the images (the others are images whose file is gone: Exment's own lookup then)
    for ($n = 2; $n <= 10; $n += 2) {
        try {
            \DB::table('files')->insert(['uuid' => sprintf('%08x-0000-4000-8000-%012x', $n, $n), 'local_dirname' => 'pmcold', 'local_filename' => 'image' . $n . '.png',
                'filename' => 'image' . $n . '.png', 'created_at' => date('Y-m-d H:i:s'), 'updated_at' => date('Y-m-d H:i:s')]);
        } catch (\Throwable $e) {
            echo '     (no file row for the images: ' . $e->getMessage() . ")\n";
            break;
        }
    }
    $h5 = $heavy('heavy issue 5', 5, 5, 5, 3, 5, 5000, 2);
    $h40 = $heavy('heavy issue 40', 40, 20, 40, 10, 300, 20000, 10);
    $revCount = function (int $id) use ($issueTable) {
        return \DB::table('revisions')->where('revisionable_type', $issueTable->table_name)->where('revisionable_id', $id)->count();
    };
    echo '     small site: project ' . $project->id . ', ' . (count($normal) + 3 + 45) . ' issues; light ' . $light . ' (' . $revCount($light)
        . ' revisions), H5 ' . $h5 . ' (' . $revCount($h5) . '), H40 ' . $h40 . ' (' . $revCount($h40) . " revisions)\n";

    $part = function (int $issueId, bool $pre = false) use ($project) {
        return function () use ($project, $issueId, $pre) {
            app()->instance('request', \Illuminate\Http\Request::create('/', 'GET', array_filter(['pp_issue' => strval($issueId), 'pp_part' => '1', 'pp_pre' => $pre ? '1' : null])));

            return (function ($project, $issueId) {
                return $this->lightIssuePage($project, strval($issueId), true);
            })->call(pm_cold_controller(), $project, $issueId);
        };
    };
    $page = function (int $issueId) use ($project) {
        return function () use ($project, $issueId) {
            app()->instance('request', \Illuminate\Http\Request::create('/', 'GET', ['pp_issue' => strval($issueId)]));

            return (function ($project, $issueId) {
                return $this->lightIssuePage($project, strval($issueId), false);
            })->call(pm_cold_controller(), $project, $issueId);
        };
    };
    $details = function (int $issueId) use ($project) {
        return function () use ($project, $issueId) {
            return pm_cold_controller()->issueDetails(\Illuminate\Http\Request::create('/issue_details', 'GET', ['ids' => strval($issueId)]), $project->id);
        };
    };
    // the classes read once (the first run of a PHP process reads them; not what is measured)
    pm_cold_measure($page($normal[0]), true, $normal[0], 1);

    $results = [];
    $run = function (string $site, string $name, int $id) use (&$results, $part, $page, $details) {
        foreach (['page' => $page, 'part' => $part, 'details' => $details] as $kind => $make) {
            foreach (['cold' => true, 'edit' => 'edit', 'warm' => false] as $state => $cold) {
                $results[$site][$name][$kind][$state] = pm_cold_measure($make($id), $cold, $id);
            }
        }
    };
    $show = function (string $site) use (&$results) {
        foreach ($results[$site] as $name => $byKind) {
            foreach ($byKind as $kind => $byState) {
                foreach ($byState as $state => $r) {
                    printf("     %-5s %-5s %-7s %-4s %7.1f ms %4d queries %8d bytes | %s\n", $site, $name, $kind, $state, $r['ms'], $r['queries'], $r['bytes'], pm_cold_parts($r['timing']));
                }
            }
        }
    };
    $top = function (array $r, string $label, int $n = 8) {
        echo "     the statements that took the most time, {$label}:\n";
        $shown = 0;
        foreach ($r['sql'] as $norm => $s) {
            printf("       %7.1f ms %3d x  %s\n", $s['ms'], $s['n'], $norm);
            if (++$shown >= $n) {
                break;
            }
        }
    };

    $run('small', 'light', $light);
    $run('small', 'H5', $h5);
    $run('small', 'H40', $h40);
    $show('small');
    $top($results['small']['H40']['part']['cold'], 'H40, the inside of the light page, cold');
    $top($results['small']['H40']['details']['cold'], 'H40, the details, cold', 5);

    // ---- 2. the same site made big
    $t0 = microtime(true);
    $others = [];
    $issueTemplate = $normal[0];
    for ($p = 1; $p <= 6; $p++) {
        $other = $makeProject('cold other ' . $p);
        $others[] = intval($other->id);
        pm_cold_copy($issueTable, $issueTemplate, 400, function ($i) use ($is, $p) {
            return [array_get($is, 'subject') => 'other ' . $p . ' issue ' . $i . ' ' . str_repeat('x', $i % 30),
                array_get($is, 'description') => str_repeat('A description of the issue. ', 20 + $i % 40)];
        }, function ($i) use ($other) {
            return ['parent_id' => $other->id, 'updated_at' => date('Y-m-d H:i:s', strtotime('2026-10-01') + $i * 60)];
        });
    }
    // more issues in the project of the light issue too
    pm_cold_copy($issueTable, $issueTemplate, 600, function ($i) use ($is) {
        return [array_get($is, 'subject') => 'more issue ' . $i];
    }, function ($i) use ($project) {
        return ['parent_id' => $project->id, 'updated_at' => date('Y-m-d H:i:s', strtotime('2026-09-01') + $i * 60)];
    });
    $allIssues = \DB::table(getDBTableName($issueTable))->where('id', '<>', $light)->whereNotIn('id', [$h5, $h40])->pluck('id')->map(function ($v) {
        return intval($v);
    })->all();
    // the comments: on the other issues (of this project and the others), by several people, over two years
    $templateComment = $comment($normal[1], 'the template comment');
    $nIssues = count($allIssues);
    pm_cold_copy($commentTable, $templateComment, $commentsBig, function ($i) {
        return ['comment_detail' => 'a comment ' . $i . ' ' . str_repeat('text of the comment ', 3 + $i % 20)];
    }, function ($i) use ($allIssues, $nIssues) {
        return ['parent_id' => $allIssues[($i * 7919) % $nIssues], 'created_user_id' => 1 + $i % 20,
            'created_at' => date('Y-m-d H:i:s', strtotime('2025-01-01') + $i * 2400)];
    });
    // attachments of other issues
    $templateDoc = $attach($normal[1], 'template.txt');
    pm_cold_copy($documentTable, $templateDoc, 3000, function ($i) {
        return ['document_name' => 'doc-' . $i . '.pdf', 'file_uuid' => md5('doc' . $i)];
    }, function ($i) use ($allIssues, $nIssues) {
        return ['parent_id' => $allIssues[($i * 104729) % $nIssues]];
    });
    // revisions of other issues
    $revTemplate = (array) \DB::table('revisions')->where('revisionable_type', $issueTable->table_name)->where('revisionable_id', $light)->orderByDesc('revision_no')->first();
    $rows = [];
    for ($i = 1; $i <= 20000; $i++) {
        $row = $revTemplate;
        unset($row['id']);
        $row['revisionable_id'] = $allIssues[($i * 31) % $nIssues];
        $row['revision_no'] = 2 + intdiv($i, $nIssues);
        if (array_key_exists('suuid', $row)) {
            $row['suuid'] = substr(md5('orev' . $i), 0, 20);
        }
        $rows[] = $row;
        if (count($rows) === 500) {
            \DB::table('revisions')->insert($rows);
            $rows = [];
        }
    }
    if ($rows) {
        \DB::table('revisions')->insert($rows);
    }
    // marks of the comments and the issues (stars, reads) by many people
    $marks = [];
    $now = date('Y-m-d H:i:s');
    for ($i = 1; $i <= 20000; $i++) {
        $marks[] = ['star_type' => ($i % 3) ? 'read' : 'star', 'target_type' => ($i % 2) ? $issueTable->table_name : 'comment',
            'target_id' => strval($allIssues[$i % $nIssues]), 'user_id' => 2 + $i % 200, 'created_at' => $now, 'updated_at' => $now];
        if (count($marks) === 500) {
            \DB::table('exment_stars')->insert($marks);
            $marks = [];
        }
    }
    if ($marks) {
        \DB::table('exment_stars')->insert($marks);
    }
    // users and organizations
    $userTemplate = intval(\DB::table(getDBTableName($userTable))->orderBy('id')->value('id'));
    $salt = strtolower(substr(md5(microtime()), 0, 6));
    pm_cold_copy($userTable, $userTemplate, $usersBig, function ($i) use ($salt) {
        return ['user_code' => 'cold' . $salt . $i, 'user_name' => 'cold user ' . $i, 'email' => 'cold' . $salt . $i . '@example.com'];
    });
    $orgTemplate = intval(\DB::table(getDBTableName($orgTable))->orderBy('id')->value('id'));
    if ($orgTemplate > 0) {
        pm_cold_copy($orgTable, $orgTemplate, 60, function ($i) use ($salt) {
            return ['organization_code' => 'cold' . $salt . $i, 'organization_name' => 'cold organization ' . $i];
        });
    }
    // the light issue's project has the new people as members (the people the page names)
    $members = \DB::table(getDBTableName($userTable))->orderByDesc('id')->limit(40)->pluck('id')->map(function ($v) {
        return intval($v);
    })->all();
    // and a member who is not an administrator (the plugin's member group): Exment narrows what such a person's
    // queries read (the comments and the attachments by the records they hang off, the issues by their shares)
    $memberId = 0;
    $memberGroup = \Exceedone\Exment\Model\RoleGroup::where('role_group_name', \App\Plugins\ExmentPM\PortalSchema::ROLE_GROUP_MEMBER)->first();
    if ($memberGroup) {
        $u = $userTable->getValueModel();
        $u->setValue(['user_code' => 'coldm' . $salt, 'user_name' => 'cold member', 'email' => 'coldm' . $salt . '@example.com']);
        $u->save();
        $lu = new LoginUser();
        $lu->base_user_id = $u->id;
        $lu->password = bcrypt('x' . microtime());
        $lu->save();
        $rg = new \Exceedone\Exment\Model\RoleGroupUserOrganization();
        $rg->role_group_id = $memberGroup->id;
        $rg->role_group_user_org_type = 'user';
        $rg->role_group_target_id = $u->id;
        $rg->save();
        $memberId = intval($u->id);
        $members[] = $memberId;
    }
    $pm = $projectTable->getValueModel()->find($project->id);
    $pm->setValue('members', array_values(array_unique(array_merge([1], $members))));
    $pm->save();
    $project = $projectTable->getValueModel()->find($project->id);
    printf("     big site made in %.1f s: %d issues, %d comments, %d attachments, %d revisions, %d marks, %d users, %d organizations, %d projects\n",
        microtime(true) - $t0,
        \DB::table(getDBTableName($issueTable))->count(), \DB::table(getDBTableName($commentTable))->count(), \DB::table(getDBTableName($documentTable))->count(),
        \DB::table('revisions')->count(), \DB::table('exment_stars')->count(), \DB::table(getDBTableName($userTable))->count(),
        \DB::table(getDBTableName($orgTable))->count(), \DB::table(getDBTableName($projectTable))->count());
    // (no ANALYZE TABLE: it would end the transaction - the plans read the statistics InnoDB keeps by itself)

    $run('big', 'light', $light);
    $run('big', 'H40', $h40);
    // the light issue opened by the member (not an administrator)
    $asMember = false;
    if ($memberId > 0) {
        $as = function (int $userId) use ($guard) {
            \Illuminate\Support\Facades\Auth::guard($guard)->setUser(LoginUser::where('base_user_id', $userId)->first());
            \Exceedone\Exment\Model\System::clearRequestSession();
            \Exceedone\Exment\Model\System::clearCache();
        };
        $as($memberId);
        try {
            $run('big', 'member', $light);
            $asMember = strpos($results['big']['member']['part']['cold']['body'], 'light issue') !== false;
        } finally {
            $as(1);
        }
        if (!$asMember) {
            echo "     (the member does not see the light issue in this test data: the member's numbers are of a page without it)\n";
        }
    }
    $show('big');
    if (isset($results['big']['member'])) {
        $top($results['big']['member']['part']['cold'], 'light issue on the big site opened by a member, the inside, cold', 10);
    }
    $top($results['big']['light']['part']['cold'], 'light issue on the big site, the inside of the light page, cold', 12);
    $top($results['big']['light']['page']['cold'], 'light issue on the big site, the light page, cold', 6);

    // every statement of one opening of the light issue (inside, warm), most often first: what each opening costs
    $all = $results['big']['light']['part']['warm']['sql'];
    uasort($all, function ($a, $b) {
        return [$b['n'], $b['ms']] <=> [$a['n'], $a['ms']];
    });
    echo '     every statement of one warm opening of the light issue (inside, big site): ' . array_sum(array_column($all, 'n')) . " queries\n";
    foreach ($all as $norm => $v) {
        printf("       %2d x %6.1f ms  %s\n", $v['n'], $v['ms'], mb_strimwidth($norm, 0, 160, '…'));
    }
    // what a cold opening reads that a warm one does not, and what an opening after an edit does (the light issue)
    foreach (['cold', 'edit'] as $state) {
        echo "     the statements of a {$state} opening a warm one does not make (light issue, big site, inside):\n";
        foreach ($results['big']['light']['part'][$state]['sql'] as $norm => $s) {
            $more = $s['n'] - ($results['big']['light']['part']['warm']['sql'][$norm]['n'] ?? 0);
            if ($more > 0) {
                printf("       +%2d x %6.1f ms  %s\n", $more, $s['ms'], $norm);
            }
        }
    }
    // the tables whose columns are asked of the database (information_schema) by one opening
    $schema = [];
    foreach ($results['big']['light']['part']['cold']['raw'] as [$sql, $bindings, $t, $by]) {
        if (stripos($sql, 'information_schema') !== false || stripos($sql, 'show ') === 0) {
            $table = preg_match("/table_name\\s*=\\s*'([^']+)'/i", $sql, $tm) ? $tm[1] : strval(end($bindings));
            $what = (stripos($sql, 'show ') === 0 ? 'SHOW TABLES' : $table) . '  <- ' . $by;
            $schema[$what]['n'] = ($schema[$what]['n'] ?? 0) + 1;
            $schema[$what]['ms'] = ($schema[$what]['ms'] ?? 0) + $t;
        }
    }
    $warmSchema = 0;
    foreach ($results['big']['light']['part']['warm']['raw'] as [$sql]) {
        if (stripos($sql, 'information_schema') !== false || stripos($sql, 'show ') === 0) {
            $warmSchema++;
        }
    }
    echo '     the questions to the schema of one opening (light issue, inside, cold): ' . array_sum(array_column($schema, 'n')) . ' (warm: ' . $warmSchema . ")\n";
    foreach ($schema as $what => $v) {
        printf("       %2d x %6.1f ms  %s\n", $v['n'], $v['ms'], $what);
    }

    // what grew from the small site to the big one, by statement (the inside of the light page, cold)
    echo "     the statements that took longer on the big site (light issue, inside, cold):\n";
    $grew = [];
    foreach ($results['big']['light']['part']['cold']['sql'] as $norm => $s) {
        $grew[$norm] = $s['ms'] - ($results['small']['light']['part']['cold']['sql'][$norm]['ms'] ?? 0);
    }
    arsort($grew);
    foreach (array_slice($grew, 0, 8, true) as $norm => $d) {
        printf("       +%6.1f ms  %s\n", $d, $norm);
    }

    // the plans of the statements over the comments, the attachments, the revisions and the marks
    echo "     the plans (EXPLAIN) of the statements over the comments, the attachments, the revisions, the marks (big site, light issue, inside, cold):\n";
    $watch = [getDBTableName($commentTable), getDBTableName($documentTable), 'revisions', 'exment_stars'];
    $explained = [];
    $scans = [];
    $raws = $results['big']['light']['part']['cold']['raw'];
    if (isset($results['big']['member'])) {
        $raws = array_merge($raws, $results['big']['member']['part']['cold']['raw']);
    }
    foreach ($raws as [$sql, $bindings, $ms]) {
        $hit = null;
        foreach ($watch as $t) {
            if (stripos($sql, '`' . $t . '`') !== false || preg_match('/\bfrom\s+' . preg_quote($t, '/') . '\b/i', $sql)) {
                $hit = $t;
                break;
            }
        }
        if ($hit === null || stripos(ltrim($sql), 'select') !== 0) {
            continue;
        }
        $norm = pm_cold_norm($sql);
        if (isset($explained[$norm])) {
            continue;
        }
        $explained[$norm] = true;
        try {
            $plan = \DB::select('EXPLAIN ' . $sql, $bindings);
        } catch (\Throwable $e) {
            continue;
        }
        printf("       %6.1f ms  %s\n", $ms, $norm);
        foreach ($plan as $p) {
            $p = (array) $p;
            printf("               %-14s type=%-7s key=%-28s rows=%-7s %s\n", strval($p['table'] ?? ''), strval($p['type'] ?? ''), strval($p['key'] ?? ''), strval($p['rows'] ?? ''), mb_strimwidth(strval($p['Extra'] ?? ''), 0, 60, '…'));
            if (in_array(strval($p['table'] ?? ''), $watch, true) && strval($p['type'] ?? '') === 'ALL' && intval($p['rows'] ?? 0) > 1000) {
                $scans[] = $norm;
            }
        }
    }

    // ---- the checks
    $q = function (string $site, string $name, string $kind, string $state = 'cold') use (&$results) {
        return intval($results[$site][$name][$kind][$state]['queries']);
    };
    $ms = function (string $site, string $name, string $kind, string $state = 'cold') use (&$results) {
        return floatval($results[$site][$name][$kind][$state]['ms']);
    };
    foreach (['page', 'part', 'details'] as $kind) {
        ok($q('big', 'light', $kind) - $q('small', 'light', $kind) <= 1,
            "light issue, {$kind}: the big site adds no queries (" . $q('small', 'light', $kind) . ' small, ' . $q('big', 'light', $kind) . ' big)', '');
        ok($q('small', 'H40', $kind) - $q('small', 'H5', $kind) <= $extra,
            "heavy issue, {$kind}: nothing per child, relation, comment, revision or attachment (" . $q('small', 'H5', $kind) . ' queries for H5, ' . $q('small', 'H40', $kind) . ' for H40)', '');
    }
    ok(empty($scans), 'no statement reads the whole table of the comments, the attachments, the revisions or the marks', implode(' | ', array_unique($scans)));
    foreach (['light', 'H40'] as $name) {
        foreach (['part', 'details'] as $kind) {
            $budget = $ms('big', $name, $kind, 'warm') * $ratio + $slack;
            ok($ms('big', $name, $kind) <= $budget, sprintf('%s, %s, big site: cold %.0f ms within %.0f ms (%.0f x warm %.0f ms + %.0f)', $name, $kind,
                $ms('big', $name, $kind), $budget, $ratio, $ms('big', $name, $kind, 'warm'), $slack), '');
        }
    }
    if ($asMember) {
        ok($ms('big', 'member', 'part') <= $ms('big', 'member', 'part', 'warm') * $ratio + $slack, sprintf('light issue opened by a member, inside, big site: cold %.0f ms, warm %.0f ms',
            $ms('big', 'member', 'part'), $ms('big', 'member', 'part', 'warm')), '');
    }
    ok($ms('big', 'light', 'part') <= $ms('small', 'light', 'part') * 2 + 100, sprintf('light issue, inside: %.0f ms on the big site, %.0f ms on the small one', $ms('big', 'light', 'part'), $ms('small', 'light', 'part')), '');

    // the same page cold and warm, and read ahead (pp_pre=1) the same but for the mark of reading
    // (after an edit and warm: the same time of the issue's last change)
    foreach (['light', 'H40'] as $name) {
        $c = pm_cold_data($results['big'][$name]['part']['edit']['body']);
        $w = pm_cold_data($results['big'][$name]['part']['warm']['body']);
        ok($c !== '' && $c === $w, "{$name}: the page is the same after an edit (kept lists not used) and warm (" . strlen($c) . ' bytes of data)', strlen($c) . ' / ' . strlen($w));
    }
    $json = json_decode(strval($results['big']['H40']['details']['cold']['body']), true);
    $timeline = (array) array_get($json, 'details.' . $h40 . '.timeline', []);
    $count = function (string $tp) use ($timeline) {
        return count(array_filter($timeline, function ($t) use ($tp) {
            return ($t['tp'] ?? '') === $tp;
        }));
    };
    printf("     H40's details: %d comments, %d changes, %d files in the history, %d attachments, partial %s\n", $count('cmt'), $count('chg'), $count('file'),
        count((array) array_get($json, 'details.' . $h40 . '.files', [])), json_encode(array_get($json, 'details.' . $h40 . '.partial', false)));
    // the history read without the descriptions a change left as they were, and whole (as before): the same
    if (property_exists(\App\Plugins\ExmentPM\PmPortalController::class, 'revisionLean')) {
        $both = [];
        foreach ([true, false] as $lean) {
            $c = pm_cold_controller();
            (function () use ($lean) {
                $this->revisionLean = $lean;
            })->call($c);
            $t = microtime(true);
            $d = json_decode(strval($c->issueDetails(\Illuminate\Http\Request::create('/issue_details', 'GET', ['ids' => strval($h40)]), $project->id)->getContent()), true);
            $both[$lean ? 'lean' : 'whole'] = [json_encode(array_get($d, 'details.' . $h40), JSON_UNESCAPED_UNICODE), (microtime(true) - $t) * 1000];
        }
        printf("     H40's details: the history read lean %.1f ms, whole %.1f ms\n", $both['lean'][1], $both['whole'][1]);
        ok($both['lean'][0] === $both['whole'][0] && strlen($both['lean'][0]) > 1000, 'H40: the details are the same with the history read lean and whole (' . strlen($both['lean'][0]) . ' bytes)', strlen($both['lean'][0]) . ' / ' . strlen($both['whole'][0]));
    }
    $raw = strval($issueTable->getValueModel()->newQueryWithoutScopes()->find($h40)->getValue(array_get($is, 'description')));
    $expected = \Exceedone\Exment\ColumnItems\CustomColumns\Editor::replaceImgUrl($raw);
    ok(strval(array_get($json, 'details.' . $h40 . '.description')) === $expected && substr_count($expected, '/files/') >= 5,
        'the description of H40 has the addresses of its images as Exment makes them (' . substr_count($expected, '/files/') . ' found)', '');
    ok($count('cmt') === 40 && $count('file') === 10, 'the details of H40 carry its 40 comments and 10 attachments', $count('cmt') . ' / ' . $count('file'));
    $kids = 0;
    if (preg_match('~<script type="application/json" id="pmportal-data"[^>]*>(.*?)</script>~s', $results['big']['H40']['part']['cold']['body'], $m)) {
        $data = json_decode($m[1], true);
        $kids = is_array($data) ? count((array) array_get($data, 'issues', [])) : 0;
    }
    ok($kids >= 41, 'the light page of H40 carries its children (' . $kids . ' rows)', strval($kids));
} catch (\Throwable $e) {
    ok(false, 'the check ran', get_class($e) . ': ' . $e->getMessage() . ' @ ' . $e->getFile() . ':' . $e->getLine());
} finally {
    \DB::rollBack();
}

echo $fail ? "FAILED: {$fail}\n" : "all ok\n";
exit($fail ? 1 : 0);
