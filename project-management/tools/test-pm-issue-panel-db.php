<?php
// ExmentPM: an issue opened in the panel over the list (issue-panel.js). The panel's frame reads the light
// page of the issue (<project page>?pp_issue=<id>; the inside alone, pp_part=1, for the issues after the
// first), and the issue's own screen on the project's page reads the issue details (issue_details). Both
// are built here for an issue of a long description (PM_PANEL_BYTES, default 18,000 bytes of Markdown
// with tables and lists), a history of edits and 5 comments, then 20 comments: the time, the queries and
// the bytes are printed. Checked: the queries do not grow with the comments (at most PM_PANEL_EXTRA,
// default 2, more for 20 than for 5), the light page read ahead (pp_pre=1) marks nothing as read, and the
// empty light page the panel's frame is made with (pp_shell=1) reads nothing of the project.
//
// Run inside a test Exment that has ExmentPM set up (install-smoke, docker-exment):
//   cd /path/to/exment && php /path/to/project-management/tools/test-pm-issue-panel-db.php
// Everything is made inside a transaction and rolled back.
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

$bytes = max(2000, intval(getenv('PM_PANEL_BYTES') ?: 18000));
$extra = intval(getenv('PM_PANEL_EXTRA') ?: 2);
$def = PortalDefinition::config();
$is = $def['issue'];
$issueTable = CustomTable::getEloquent(strval(array_get($def, 'issue_table')));
$projectTable = CustomTable::getEloquent(strval(array_get($def, 'project_table', 'project')));

/** A description of $bytes bytes: headings, tables, lists, quotes, links, as a long issue is written. */
function pm_panel_body(int $bytes, string $salt = ''): string
{
    $out = '';
    $n = 0;
    while (strlen($out) < $bytes) {
        $n++;
        $out .= "## 項目 {$n} の確認{$salt}\n\n説明の文です。**大事なところ**と `code` と https://example.com/path/{$n} があります。\n\n";
        $out .= "| 項目 | 状態 | 担当 | メモ |\n|---|:-:|--:|---|\n";
        for ($r = 0; $r < 6; $r++) {
            $out .= "| 行{$r} | 完了 | 山田 | [リンク](https://example.com/{$r}) と *強調* |\n";
        }
        $out .= "\n- 箇条書き 1\n  - 入れ子 a\n  - 入れ子 b\n- [ ] やること\n- [x] 済み\n1. 番号 1\n2. 番号 2\n\n> 引用の行\n> 二行目\n\n";
    }

    return $out;
}

/**
 * One way of opening the issue: the time, the queries and the bytes (the second of two runs: the first
 * fills what PHP and the database keep).
 *
 * @return array{ms: float, queries: int, bytes: int, body: string, sql: array<string, int>, timing: string}
 */
function pm_panel_measure(\Closure $run): array
{
    $best = null;
    for ($k = 0; $k < 2; $k++) {
        $sql = [];
        $count = 0;
        $listening = true;
        \DB::listen(function ($q) use (&$sql, &$count, &$listening) {
            if (!$listening) {
                return;
            }
            $count++;
            $norm = preg_replace(['/\s+/', "/'(?:[^'\\\\]|\\\\.)*'/", '/\b\d+\b/', '/\?(\s*,\s*\?)+/', '/\(\s*\?\s*\)/'], [' ', '?', '?', '?', '(?)'], strval($q->sql));
            $norm = mb_strimwidth(strval($norm), 0, 200, '…');
            $sql[$norm] = ($sql[$norm] ?? 0) + 1;
        });
        \Illuminate\Support\Facades\Cache::flush();
        \Exceedone\Exment\Model\System::clearCache();
        PortalTiming::start();
        $start = microtime(true);
        $response = $run();
        $ms = (microtime(true) - $start) * 1000;
        $listening = false;
        $body = is_object($response) && method_exists($response, 'getContent') ? strval($response->getContent()) : strval($response);
        arsort($sql);
        $best = ['ms' => $ms, 'queries' => $count, 'bytes' => strlen($body), 'body' => $body, 'sql' => $sql, 'timing' => PortalTiming::lastHeader() ?: PortalTiming::header()];
    }

    return $best;
}

/** A fresh controller (what it keeps for one request is not kept for the next). */
function pm_panel_controller(): \App\Plugins\ExmentPM\PmPortalController
{
    return app(\App\Plugins\ExmentPM\PmPortalController::class);
}

\DB::beginTransaction();
try {
    $project = $projectTable->getValueModel();
    $project->setValue(['name' => 'panel', 'project_code' => 'PN' . strtoupper(substr(md5(microtime()), 0, 6)), 'manager' => 1,
        'members' => [1], 'archived' => 0]);
    $project->save();
    $issue = $issueTable->getValueModel();
    $issue->parent_type = $projectTable->table_name;
    $issue->parent_id = $project->id;
    $issue->setValue([array_get($is, 'subject') => 'a long issue', array_get($is, 'description') => pm_panel_body($bytes)]);
    $issue->save();
    // a history of edits of the long text (each revision keeps the whole text twice)
    for ($e = 1; $e <= 6; $e++) {
        $issue = $issueTable->getValueModel()->find($issue->id);
        $issue->setValue(array_get($is, 'description'), pm_panel_body($bytes, ' (' . $e . ')'));
        $issue->save();
    }
    $issueId = intval($issue->id);
    $desc = strval($issueTable->getValueModel()->find($issueId)->getValue(array_get($is, 'description')));
    $revs = \DB::table('revisions')->where('revisionable_type', $issueTable->table_name)->where('revisionable_id', $issueId)->count();
    echo '     the issue: ' . strlen($desc) . ' bytes of description, ' . $revs . " revisions\n";

    $commentModel = getModelName(SystemTableName::COMMENT);
    $comment = function (int $n) use ($commentModel, $issueTable, $issueId) {
        $c = new $commentModel();
        $c->parent_type = $issueTable->table_name;
        $c->parent_id = $issueId;
        $c->setValue('comment_detail', "コメント {$n}\n\n" . pm_panel_body(600 + 200 * ($n % 5), ' c' . $n));
        $c->save();
    };
    for ($n = 1; $n <= 5; $n++) {
        $comment($n);
    }

    $readMarks = function () use ($issueTable, $issueId) {
        return \DB::table('exment_stars')->where('star_type', 'read')->where('target_type', $issueTable->table_name)
            ->where('target_id', strval($issueId))->where('user_id', 1)->count();
    };
    $details = function () use ($project, $issueId) {
        return pm_panel_controller()->issueDetails(\Illuminate\Http\Request::create('/issue_details', 'GET', ['ids' => strval($issueId)]), $project->id);
    };
    $light = function (bool $part, bool $pre = false) use ($project, $issueId) {
        return function () use ($project, $issueId, $part, $pre) {
            $request = \Illuminate\Http\Request::create('/', 'GET', array_filter(['pp_issue' => strval($issueId), 'pp_part' => $part ? '1' : null, 'pp_pre' => $pre ? '1' : null]));
            app()->instance('request', $request);

            return (function ($project, $issueId, $part) {
                return $this->lightIssuePage($project, strval($issueId), $part);
            })->call(pm_panel_controller(), $project, $issueId, $part);
        };
    };

    $runs = [];
    foreach ([5, 20] as $comments) {
        for ($n = $comments === 20 ? 6 : 99; $n <= $comments; $n++) {
            $comment($n);
        }
        $runs[$comments]['details'] = pm_panel_measure($details);
        $runs[$comments]['light'] = pm_panel_measure($light(false));
        $runs[$comments]['part'] = pm_panel_measure($light(true));
    }
    foreach ($runs as $comments => $byKind) {
        foreach ($byKind as $kind => $r) {
            printf("     %2d comments  %-8s %7.1f ms  %4d queries  %8d bytes\n", $comments, $kind, $r['ms'], $r['queries'], $r['bytes']);
        }
    }
    // what the light page's inside is made of: the data of the page, the words of the screen, the rest (markup)
    $partBody = $runs[5]['part']['body'];
    $sizeOf = function (string $id) use ($partBody) {
        return preg_match('~<script type="application/json" id="' . $id . '"[^>]*>(.*?)</script>~s', $partBody, $m) ? strlen($m[1]) : 0;
    };
    $dataBytes = $sizeOf('pmportal-data');
    $langBytes = $sizeOf('pmportal-lang');
    printf("     the light page's inside, 5 comments: %d bytes = data %d + words %d + markup and the rest %d (the issue's details alone: %d)\n",
        strlen($partBody), $dataBytes, $langBytes, strlen($partBody) - $dataBytes - $langBytes, $runs[5]['details']['bytes']);
    echo "     the parts of the time of the light page's inside, 5 comments (Server-Timing):\n";
    foreach (explode(', ', $runs[5]['part']['timing']) as $part) {
        if (preg_match('/^pm-([a-z0-9_-]+);dur=([0-9.]+);desc="(\d+) queries"/', $part, $m)) {
            printf("       %-18s %7.1f ms %4d q\n", $m[1], floatval($m[2]), intval($m[3]));
        }
    }
    echo "     the statements of the light page's inside, 20 comments (most often first):\n";
    $shown = 0;
    foreach ($runs[20]['part']['sql'] as $norm => $times) {
        printf("       %4d (5 comments: %d)  %s\n", $times, $runs[5]['part']['sql'][$norm] ?? 0, $norm);
        if (++$shown >= 12) {
            break;
        }
    }
    foreach (['details', 'light', 'part'] as $kind) {
        $q5 = $runs[5][$kind]['queries'];
        $q20 = $runs[20][$kind]['queries'];
        ok($q20 - $q5 <= $extra, $kind . ': no query per comment (' . $q5 . ' queries with 5 comments, ' . $q20 . ' with 20)', ($q20 - $q5) . ' more');
    }
    $json = json_decode($runs[20]['details']['body'], true);
    $timeline = (array) array_get($json, 'details.' . $issueId . '.timeline', []);
    $cmts = count(array_filter($timeline, function ($t) {
        return ($t['tp'] ?? '') === 'cmt';
    }));
    ok($cmts === 20, 'the details carry the 20 comments', strval($cmts));
    ok(strval(array_get($json, 'details.' . $issueId . '.description')) !== '', 'the details carry the description');
    ok(strpos($runs[20]['part']['body'], 'a long issue') !== false, 'the light page carries the issue');

    // (a version of ExmentPM before the panel read ahead: what it costs is printed, the rest skipped)
    if (!method_exists(\App\Plugins\ExmentPM\PmPortalController::class, 'lightShellPage')) {
        throw new \RuntimeException('skip');
    }
    // read ahead (pp_pre=1): the same page, nothing marked as read; the page then marks it when it is shown
    \DB::table('exment_stars')->where('star_type', 'read')->where('target_type', $issueTable->table_name)->where('target_id', strval($issueId))->delete();
    $pre = pm_panel_measure($light(true, true));
    ok($readMarks() === 0, 'a light page read ahead (pp_pre=1) marks nothing as read', strval($readMarks()));
    $saysRead = function (string $body) {
        return preg_match('/"light":\{"id":\d+,"read":true/', $body) === 1;
    };
    ok($saysRead($runs[20]['part']['body']) && !$saysRead($pre['body']), 'a light page read ahead does not say it marked the issue as read (the page then marks it)');
    ok(strpos($pre['body'], 'a long issue') !== false, 'a light page read ahead carries the issue');
    pm_panel_measure($light(true));
    ok($readMarks() === 1, 'the light page asked for when it is shown marks the issue as read', strval($readMarks()));

    // the empty light page the panel's frame is made with before an issue is opened (pp_shell=1)
    $shell = pm_panel_measure(function () use ($project) {
        app()->instance('request', \Illuminate\Http\Request::create('/', 'GET', ['pp_shell' => '1']));

        return (function ($project) {
            return $this->lightShellPage($project);
        })->call(pm_panel_controller(), $project);
    });
    printf("     the frame's empty light page (pp_shell=1): %7.1f ms  %4d queries  %8d bytes\n", $shell['ms'], $shell['queries'], $shell['bytes']);
    ok($shell['queries'] <= 3, 'the empty light page reads (almost) nothing (' . $shell['queries'] . ' queries)', strval($shell['queries']));
    ok(strpos($shell['body'], 'ppLightGo') !== false && strpos($shell['body'], 'data-pp-shell') !== false, 'the empty light page can take an issue (ppLightGo) and says it is empty');
    ok(strpos($shell['body'], 'a long issue') === false && strpos($shell['body'], 'id="pmportal"') === false, 'the empty light page carries no issue');
} catch (\Throwable $e) {
    if ($e instanceof \RuntimeException && $e->getMessage() === 'skip') {
        echo "     (no read ahead in this version: skipped)\n";
    } else {
        ok(false, 'the check ran', get_class($e) . ': ' . $e->getMessage() . ' @ ' . $e->getFile() . ':' . $e->getLine());
    }
} finally {
    \DB::rollBack();
}

echo $fail ? "FAILED: {$fail}\n" : "all ok\n";
exit($fail ? 1 : 0);
