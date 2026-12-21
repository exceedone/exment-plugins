<?php
// ExmentPM CP-1: an issue's comments a page at a time. An issue of many comments sends its latest
// 50 and how many there are (cmt_n, more); the earlier ones are read 50 at a time
// (GET {id}/issue/{issue_id}/comments?before=<comment id>, issueComments), or down to the comment a
// link names (&to=<comment id>).
//
// Made: an issue of PM_CP_COMMENTS (default 2,000) comments over some days (three at a time of the
// same minute, so a page ends inside a minute), changes of the issue and attachments between them;
// then PM_CP_BIG (default 20,000) comments. Printed: the time, the queries and the bytes of the
// issue's details and of the light page's inside (what the panel reads), with all the comments
// (exment.pmportal.comments_page = 0, as before) and a page of them.
// Checked:
//   - the first answer carries at most 50 comments and the number of all of them;
//   - its queries do not grow with the comments (200 against 2,000);
//   - the earlier parts read one after the other, put one before the other, are the whole timeline
//     (comments, changes, attachments, the issue made) in the order and with nothing twice: the same
//     as all of it read at once;
//   - a link to a comment far back (CP-2, around=) reads that comment with 25 on each side at once, with
//     the queries of one page whatever its distance (10,000 back of 20,001); the gaps it leaves, filled
//     50 at a time from either side, make the whole timeline again (nothing twice, nothing left out);
//   - reading down to a comment (to=) reads them all; the same rights as the issue (another project: 404),
//     a comment of another issue is not a place to read from (409);
//   - the read receipts: reading the earlier comments marks nothing; a reader who read before the
//     newest comment is still told so (old) when the comments are paged;
//   - a confirmation asked of the reader on an earlier comment (not sent) is still said (more.rv).
//
// Run inside a test Exment that has ExmentPM set up (install-smoke, docker-exment):
//   cd /path/to/exment && php /path/to/project-management/tools/test-pm-comment-paging-db.php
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

if (!method_exists(\App\Plugins\ExmentPM\PmPortalController::class, 'issueComments')) {
    echo "     (no paged comments in this version of ExmentPM: skipped)\nall ok\n";
    exit(0);
}

config(['cache.default' => 'array', 'exment.pmportal.server_timing' => true]);
$guard = strval(config('admin.auth.guard') ?: 'admin');
$login = LoginUser::where('base_user_id', 1)->first();
\Illuminate\Support\Facades\Auth::guard($guard)->setUser($login);
\Illuminate\Support\Facades\Auth::shouldUse($guard);

$small = max(300, intval(getenv('PM_CP_COMMENTS') ?: 2000));
$big = max($small, intval(getenv('PM_CP_BIG') ?: 20000));
$def = PortalDefinition::config();
$is = $def['issue'];
$issueTable = CustomTable::getEloquent(strval(array_get($def, 'issue_table')));
$projectTable = CustomTable::getEloquent(strval(array_get($def, 'project_table', 'project')));
$commentTable = CustomTable::getEloquent(SystemTableName::COMMENT);
$documentTable = CustomTable::getEloquent(SystemTableName::DOCUMENT);
$commentModel = getModelName(SystemTableName::COMMENT);

/** Rows like the one of $templateId, $count of them, written at once (with the typed columns of Exment 8.0). */
function pm_cp_copy(CustomTable $table, int $templateId, int $from, int $to, \Closure $make): void
{
    $dbTable = getDBTableName($table);
    $template = (array) \DB::table($dbTable)->where('id', $templateId)->first();
    $keep = array_values(array_filter(array_keys($template), function ($c) {
        return $c !== 'id' && strpos($c, 'column_') !== 0;
    }));
    $baseValue = json_decode(strval($template['value'] ?? '{}'), true) ?: [];
    $projector = class_exists(\App\Plugins\ExmentPM\Migrate\MigrateSchema::class) && method_exists(\App\Plugins\ExmentPM\Migrate\MigrateSchema::class, 'storageProjector')
        ? \App\Plugins\ExmentPM\Migrate\MigrateSchema::storageProjector(intval($table->id)) : null;
    $rows = [];
    for ($i = $from; $i <= $to; $i++) {
        $row = [];
        foreach ($keep as $c) {
            $row[$c] = $template[$c];
        }
        list($value, $extra) = $make($i);
        $row['value'] = json_encode(array_merge($baseValue, $value), JSON_UNESCAPED_UNICODE);
        foreach ($extra as $c => $v) {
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

/** The time, the queries and the bytes of one request (the second of $runs: the first fills what PHP and the database keep). */
function pm_cp_measure(\Closure $run, int $runs = 2): array
{
    $best = null;
    for ($k = 0; $k < $runs; $k++) {
        // (new variables for each run: the listener of the run before holds the old ones by reference)
        unset($count, $listening);
        $count = 0;
        $listening = true;
        \DB::listen(function ($q) use (&$count, &$listening) {
            if ($listening) {
                $count++;
            }
        });
        \Illuminate\Support\Facades\Cache::flush();
        \Exceedone\Exment\Model\System::clearCache();
        PortalTiming::start();
        $start = microtime(true);
        $response = $run();
        $ms = (microtime(true) - $start) * 1000;
        $listening = false;
        $body = is_object($response) && method_exists($response, 'getContent') ? strval($response->getContent()) : strval($response);
        $best = ['ms' => $ms, 'queries' => $count, 'bytes' => strlen($body), 'body' => $body, 'status' => is_object($response) && method_exists($response, 'getStatusCode') ? $response->getStatusCode() : 200];
    }

    return $best;
}

function pm_cp_controller(): \App\Plugins\ExmentPM\PmPortalController
{
    return app(\App\Plugins\ExmentPM\PmPortalController::class);
}

/** What a line of the timeline is, to compare two timelines. */
function pm_cp_sig(array $line): string
{
    return implode('|', [$line['tp'] ?? '', $line['cid'] ?? '', $line['rid'] ?? '', $line['name'] ?? '', $line['by'] ?? '', $line['at'] ?? '']);
}

/**
 * The queries an answer may take more than another of fewer comments and still not grow with them: a
 * kept value read once more on one of the runs (Exment's caches warm up unevenly), and one for the
 * confirmations asked of the reader once there are some (Star::pendingReviews then reads their issues).
 */
const PM_CP_SLACK = 3;

\DB::beginTransaction();
try {
    $base = \Carbon\Carbon::now()->subDays(30)->startOfMinute();
    $project = $projectTable->getValueModel();
    $project->setValue(['name' => 'paging', 'project_code' => 'CP' . strtoupper(substr(md5(microtime()), 0, 6)), 'manager' => 1,
        'members' => [1], 'archived' => 0]);
    $project->save();
    $newIssue = function (string $subject) use ($issueTable, $projectTable, $project, $is) {
        $issue = $issueTable->getValueModel();
        $issue->parent_type = $projectTable->table_name;
        $issue->parent_id = $project->id;
        $issue->setValue([array_get($is, 'subject') => $subject, array_get($is, 'description') => 'issue ' . $subject]);
        $issue->save();

        return $issue;
    };
    $issue = $newIssue('many comments');
    $issueId = intval($issue->id);
    // changes of the issue, put between the comments (at :30 of a minute: never the time of a comment)
    for ($e = 1; $e <= 6; $e++) {
        $one = $issueTable->getValueModel()->find($issueId);
        $one->setValue(array_get($is, 'description'), 'issue many comments (' . $e . ')');
        $one->save();
    }
    \DB::table(getDBTableName($issueTable))->where('id', $issueId)->update(['created_at' => $base->copy()->subDay(), 'updated_at' => $base->copy()->subDay()]);
    $revs = \DB::table('revisions')->where('revisionable_type', $issueTable->table_name)->where('revisionable_id', $issueId)->orderBy('id')->pluck('id')->all();
    foreach ($revs as $k => $rid) {
        // the first (the issue made) before the comments; the others among comments 1..2,000 and after them
        $at = $k === 0 ? $base->copy()->subDay() : $base->copy()->addMinutes([0, 3, 200, 340, 600, 666, 900][$k] ?? 950)->addSeconds(30);
        \DB::table('revisions')->where('id', $rid)->update(['created_at' => $at]);
    }

    // comment i at $base + floor(i / 3) minutes: three of each minute
    $tpl = new $commentModel();
    $tpl->parent_type = $issueTable->table_name;
    $tpl->parent_id = $issueId;
    $tpl->setValue('comment_detail', 'template');
    $tpl->save();
    $tplId = intval($tpl->id);
    $makeComment = function ($i) use ($base) {
        $at = $base->copy()->addMinutes(intdiv($i, 3))->format('Y-m-d H:i:s');

        return [['comment_detail' => "コメント {$i}\n\n" . str_repeat('確認しました。次の作業に進みます。', 4)],
            ['created_at' => $at, 'updated_at' => $at, 'created_user_id' => 1 + ($i % 2), 'updated_user_id' => 1]];
    };
    // 200 first (the queries are measured with them below), the rest after
    pm_cp_copy($commentTable, $tplId, 1, 200, $makeComment);
    \DB::table(getDBTableName($commentTable))->where('id', $tplId)->delete();
    // attachments among the comments
    $docTpl = getModelName(SystemTableName::DOCUMENT);
    $doc = new $docTpl();
    $doc->parent_type = $issueTable->table_name;
    $doc->parent_id = $issueId;
    $doc->setValue(['document_name' => 'template.txt', 'file_uuid' => (string) \Illuminate\Support\Str::uuid()]);
    $doc->save();
    $docTplId = intval($doc->id);
    pm_cp_copy($documentTable, $docTplId, 1, 3, function ($i) use ($base) {
        $at = $base->copy()->addMinutes([1 => 10, 2 => 400, 3 => 640][$i])->addSeconds(30)->format('Y-m-d H:i:s');

        return [['document_name' => 'file' . $i . '.txt', 'file_uuid' => (string) \Illuminate\Support\Str::uuid()], ['created_at' => $at, 'updated_at' => $at, 'created_user_id' => 1]];
    });
    \DB::table(getDBTableName($documentTable))->where('id', $docTplId)->delete();

    // ---- the queries do not grow with the comments: 200 comments, then $small (below)
    config(['exment.pmportal.comments_page' => 50]);
    $q200 = pm_cp_measure((function () use ($project, $issueId) {
        return pm_cp_controller()->issueDetails(\Illuminate\Http\Request::create('/issue_details', 'GET', ['ids' => strval($issueId)]), $project->id);
    }));
    $firstId = intval(\DB::table(getDBTableName($commentTable))->where('parent_type', $issueTable->table_name)->where('parent_id', $issueId)->min('id'));
    pm_cp_copy($commentTable, $firstId, 201, $small, $makeComment);

    $ids = \DB::table(getDBTableName($commentTable))->where('parent_type', $issueTable->table_name)->where('parent_id', $issueId)
        ->orderBy('created_at')->orderBy('id')->pluck('id')->map(function ($v) {
            return intval($v);
        })->all();
    echo '     the issue: ' . count($ids) . ' comments, ' . count($revs) . " revisions, 3 attachments\n";

    $details = function ($id = null) use ($project, $issueId) {
        return function () use ($project, $issueId, $id) {
            return pm_cp_controller()->issueDetails(\Illuminate\Http\Request::create('/issue_details', 'GET', ['ids' => strval($id ?? $issueId)]), $project->id);
        };
    };
    $part = function () use ($project, $issueId) {
        $request = \Illuminate\Http\Request::create('/', 'GET', ['pp_issue' => strval($issueId), 'pp_part' => '1', 'pp_pre' => '1']);
        app()->instance('request', $request);

        return (function ($project, $issueId) {
            return $this->lightIssuePage($project, strval($issueId), true);
        })->call(pm_cp_controller(), $project, $issueId);
    };
    $older = function (int $before, int $to = 0, $issue = null) use ($project, $issueId) {
        return function () use ($project, $issueId, $before, $to, $issue) {
            $q = ['before' => strval($before)] + ($to > 0 ? ['to' => strval($to)] : []);

            return pm_cp_controller()->issueComments(\Illuminate\Http\Request::create('/comments', 'GET', $q), $project->id, $issue ?? $issueId);
        };
    };
    $ask = function (array $q, $issue = null) use ($project, $issueId) {
        return function () use ($project, $issueId, $q, $issue) {
            return pm_cp_controller()->issueComments(\Illuminate\Http\Request::create('/comments', 'GET', array_map('strval', $q)), $project->id, $issue ?? $issueId);
        };
    };
    // a part from the server in place of a gap, as the screen does (cmtSplice)
    $splice = function (array $tl, int $at, array $j) {
        $gap = $tl[$at];
        $out = [];
        if (intval($j['older'] ?? 0) > 0) {
            $out[] = ['tp' => 'gap', 'after' => $gap['after'], 'before' => intval($j['first'])];
        }
        $out = array_merge($out, (array) ($j['timeline'] ?? []));
        if (intval($j['newer'] ?? 0) > 0 && $gap['before']) {
            $out[] = ['tp' => 'gap', 'after' => intval($j['last']), 'before' => $gap['before']];
        }
        array_splice($tl, $at, 1, $out);

        return $tl;
    };
    $detailOf = function (array $r) use ($issueId) {
        return (array) array_get(json_decode($r['body'], true), 'details.' . $issueId, []);
    };
    $cmts = function (array $timeline) {
        return array_values(array_map(function ($t) {
            return intval($t['cid']);
        }, array_filter($timeline, function ($t) {
            return ($t['tp'] ?? '') === 'cmt';
        })));
    };

    // ---- the numbers: all the comments (as before) and a page of them, for $small comments
    $print = function (string $label, array $r) {
        printf("     %-44s %8.1f ms  %4d queries  %9d bytes\n", $label, $r['ms'], $r['queries'], $r['bytes']);
    };
    config(['exment.pmportal.comments_page' => 0]);
    $allSmall = pm_cp_measure($details());
    $allSmallPart = pm_cp_measure($part);
    config(['exment.pmportal.comments_page' => 50]);
    $pageSmall = pm_cp_measure($details());
    $pageSmallPart = pm_cp_measure($part);
    $print("details, {$small} comments, all (before)", $allSmall);
    $print("details, {$small} comments, a page (50)", $pageSmall);
    $print("light page's inside, {$small} comments, all (before)", $allSmallPart);
    $print("light page's inside, {$small} comments, a page", $pageSmallPart);

    $first = $detailOf($pageSmall);
    $firstCmts = $cmts((array) ($first['timeline'] ?? []));
    ok(count($firstCmts) === 50, 'the first answer carries 50 comments', strval(count($firstCmts)));
    ok($firstCmts === array_slice($ids, -50), 'the latest 50, in their order', json_encode(array_slice($firstCmts, 0, 3)));
    ok(intval($first['cmt_n'] ?? 0) === $small, 'and the number of all of them (cmt_n)', json_encode($first['cmt_n'] ?? null));
    ok(intval(array_get($first, 'more.n')) === $small - 50 && intval(array_get($first, 'more.before')) === $ids[$small - 50],
        'and how many earlier ones, before which comment (more)', json_encode($first['more'] ?? null));
    ok(strpos($pageSmallPart['body'], '"cmt_n":' . $small) !== false, 'the light page\'s inside carries the number too');
    $allTimeline = (array) ($detailOf($allSmall)['timeline'] ?? []);
    ok(count($cmts($allTimeline)) === $small && !isset($detailOf($allSmall)['more']['n']), 'comments_page = 0: all of them, as before', strval(count($cmts($allTimeline))));

    $other = $newIssue('another');
    ok($pageSmall['queries'] <= $q200['queries'] + PM_CP_SLACK, 'the queries do not grow with the comments (' . $q200['queries'] . " for 200, {$pageSmall['queries']} for {$small})",
        "{$pageSmall['queries']} for {$small} against {$q200['queries']} for 200 (+" . PM_CP_SLACK . ' allowed)');

    // ---- the earlier parts, one after the other: the whole timeline in its order
    $paged = (array) $first['timeline'];
    $more = $first['more'] ?? null;
    $partQueries = [];
    $partMost = 0;
    $parts = 0;
    while ($more && $parts < 200) {
        $r = pm_cp_measure($older(intval($more['before'])), 1);
        $j = json_decode($r['body'], true);
        if (!is_array($j) || empty($j['ok'])) {
            ok(false, 'an earlier part is read', $r['body']);
            break;
        }
        $partQueries[] = $r['queries'];
        $paged = array_merge((array) $j['timeline'], $paged);
        $partMost = max($partMost, count($cmts((array) $j['timeline'])));
        $more = $j['more'] ?? null;
        $parts++;
    }
    $sigAll = array_map('pm_cp_sig', $allTimeline);
    $sigPaged = array_map('pm_cp_sig', $paged);
    ok($cmts($paged) === $ids, 'the parts put one before the other: every comment once, in order (' . $parts . ' parts)', count($cmts($paged)) . ' of ' . count($ids));
    ok($sigPaged === $sigAll, 'and the whole timeline (changes, attachments, the issue made) as all of it read at once (' . count($sigAll) . ' lines)',
        json_encode(array_slice(array_values(array_diff_assoc($sigPaged, $sigAll)), 0, 3), JSON_UNESCAPED_UNICODE));
    ok($partMost === 50, 'a part holds 50 comments at most', strval($partMost));
    ok(max($partQueries) - min($partQueries) <= PM_CP_SLACK, 'the queries of a part do not grow as it goes back (' . min($partQueries) . '..' . max($partQueries) . ')',
        min($partQueries) . '..' . max($partQueries) . ' (+' . PM_CP_SLACK . ' allowed): ' . json_encode($partQueries));

    // ---- a link to an old comment: down to it
    $target = $ids[9];
    $r = pm_cp_measure($older(intval($first['more']['before']), $target), 1);
    $j = json_decode($r['body'], true);
    $got = $cmts((array) ($j['timeline'] ?? []));
    ok(!empty($got) && $got[0] === $target && $got === array_slice($ids, 9, $small - 50 - 9), 'a link to an old comment: the comments down to it', json_encode(array_slice($got, 0, 2)) . ' ' . count($got));
    ok(intval(array_get($j, 'more.n')) === 9 && intval(array_get($j, 'more.before')) === $target, 'and the 9 before it are left to read', json_encode($j['more'] ?? null));
    printf("     the part down to the 10th comment: %.1f ms  %d queries  %d bytes\n", $r['ms'], $r['queries'], $r['bytes']);
    // the screen names the first three it had read: the first of them still there is the one read down to
    $r = pm_cp_measure($ask(['before' => $first['more']['before'], 'to' => '999999999,' . $target . ',' . $ids[10]]), 1);
    $got = $cmts((array) (json_decode($r['body'], true)['timeline'] ?? []));
    ok(!empty($got) && $got[0] === $target, 'down to a comment: the first of the ones named that is still there', json_encode(array_slice($got, 0, 2)));

    // ---- CP-2: a link to a comment far back: that comment with 25 on each side, at once
    $t = $ids[1000];
    $r = pm_cp_measure($ask(['around' => $t, 'before' => $first['more']['before']]));
    $j = json_decode($r['body'], true);
    $aroundQ = $r['queries'];
    printf("     a link to the 1,001st comment of %d (around): %.1f ms  %d queries  %d bytes\n", $small, $r['ms'], $r['queries'], $r['bytes']);
    ok($cmts((array) ($j['timeline'] ?? [])) === array_slice($ids, 975, 51), 'a link to the 1,001st comment: it with 25 on each side', json_encode(array_slice($cmts((array) ($j['timeline'] ?? [])), 0, 3)));
    ok(intval($j['older'] ?? -1) === 975 && intval($j['newer'] ?? -1) === $small - 50 - 1026 && intval($j['first']) === $ids[975] && intval($j['last']) === $ids[1025],
        'and the gaps it leaves: 975 before it, ' . ($small - 50 - 1026) . ' up to the latest', json_encode([$j['older'] ?? null, $j['newer'] ?? null]));
    $r = pm_cp_measure($ask(['around' => $t, 'before' => $ids[500]]), 1);
    ok(!empty(json_decode($r['body'], true)['out']), 'a comment not in the gap asked: out');
    $r = pm_cp_measure($ask(['around' => 999999999, 'before' => $first['more']['before']]), 1);
    ok($r['status'] === 409, 'a link to a comment that is gone: 409 (the screen says so)', strval($r['status']));
    // the gaps filled from both sides (the top one from below, the one between from above): the whole timeline
    $tl = array_merge([['tp' => 'gap', 'after' => null, 'before' => intval($first['more']['before'])]], (array) $first['timeline']);
    $tl = $splice($tl, 0, $j);
    $asks = 0;
    for (; $asks < 200; $asks++) {
        $at = null;
        foreach ($tl as $k => $line) {
            if (($line['tp'] ?? '') === 'gap') {
                $at = $k;
                break;
            }
        }
        if ($at === null) {
            break;
        }
        $q = $tl[$at]['after'] ? ['after' => $tl[$at]['after'], 'before' => $tl[$at]['before']] : ['before' => $tl[$at]['before']];
        $one = json_decode(strval(($ask($q))()->getContent()), true);
        if (empty($one['ok'])) {
            ok(false, 'a gap is filled', json_encode($one));
            break;
        }
        $tl = $splice($tl, $at, $one);
    }
    ok($cmts($tl) === $ids, 'the gaps filled 50 at a time (' . $asks . ' parts): every comment once, in order', count($cmts($tl)) . ' of ' . count($ids));
    ok(array_map('pm_cp_sig', $tl) === $sigAll, 'and the whole timeline as all of it read at once');

    // ---- the rights and the bad addresses
    $r = pm_cp_measure($older($ids[100], 0, intval($other->id)), 1);
    ok($r['status'] === 409, 'a comment of another issue is not a place to read from (409)', strval($r['status']) . ' ' . substr($r['body'], 0, 120));
    $r = pm_cp_measure($older(0), 1);
    ok($r['status'] === 400, 'no "before": 400', strval($r['status']));
    $project2 = $projectTable->getValueModel();
    $project2->setValue(['name' => 'paging 2', 'project_code' => 'CQ' . strtoupper(substr(md5(microtime()), 0, 6)), 'manager' => 1, 'members' => [1], 'archived' => 0]);
    $project2->save();
    try {
        $status = pm_cp_controller()->issueComments(\Illuminate\Http\Request::create('/comments', 'GET', ['before' => strval($ids[100])]), $project2->id, $issueId)->getStatusCode();
    } catch (\Symfony\Component\HttpKernel\Exception\HttpException $e) {
        $status = $e->getStatusCode();
    }
    ok($status === 404, 'the issue through another project: 404 (the rights of the issue)', strval($status));

    // ---- read receipts
    $readMarks = function () use ($issueTable, $issueId) {
        return \DB::table('exment_stars')->where('star_type', 'read')->where('target_type', $issueTable->table_name)->where('target_id', strval($issueId))->count();
    };
    \DB::table('exment_stars')->where('star_type', 'read')->where('target_type', $issueTable->table_name)->where('target_id', strval($issueId))->delete();
    pm_cp_measure($older(intval($first['more']['before'])), 1);
    ok($readMarks() === 0, 'reading earlier comments marks nothing as read', strval($readMarks()));
    Star::markRead($issueTable->table_name, $issueId, 1, true);
    $reads = (array) ($detailOf(pm_cp_measure($details(), 1))['reads'] ?? []);
    ok(count($reads) === 1 && empty($reads[0]['old']), 'a reader after the newest comment: not old', json_encode($reads));
    // a comment after the reading (by another user): the reader has not seen the latest (old), paged or not
    $late = \Carbon\Carbon::now()->addHour()->format('Y-m-d H:i:s');
    $tpl3 = new $commentModel();
    $tpl3->parent_type = $issueTable->table_name;
    $tpl3->parent_id = $issueId;
    $tpl3->setValue('comment_detail', 'the newest');
    $tpl3->save();
    \DB::table(getDBTableName($commentTable))->where('id', $tpl3->id)->update(['created_at' => $late, 'created_user_id' => 2]);
    $one = $detailOf(pm_cp_measure($details(), 1));
    $reads = (array) ($one['reads'] ?? []);
    ok(count($reads) === 1 && !empty($reads[0]['old']), 'a comment after the reading: the reader is old (the newest comment is in the page)', json_encode($reads));
    ok(intval($one['cmt_n'] ?? 0) === $small + 1 && end($one['timeline'])['cid'] == $tpl3->id, 'the newest comment is the last of the page, counted', json_encode($one['cmt_n'] ?? null));

    // ---- a confirmation asked of the reader on an earlier comment (not sent)
    Star::askReview('comment', $ids[5], [1]);
    $one = $detailOf(pm_cp_measure($details(), 1));
    ok(!empty(array_get($one, 'more.rv')), 'a confirmation asked on an earlier comment is said (more.rv)', json_encode($one['more'] ?? null));

    // ---- the big issue: $big comments
    pm_cp_copy($commentTable, intval($tpl3->id), $small + 1, $big, $makeComment);
    $n = \DB::table(getDBTableName($commentTable))->where('parent_type', $issueTable->table_name)->where('parent_id', $issueId)->count();
    echo "     the issue now: {$n} comments\n";
    config(['exment.pmportal.comments_page' => 0]);
    $allBig = pm_cp_measure($details(), 1);
    $allBigPart = pm_cp_measure($part, 1);
    config(['exment.pmportal.comments_page' => 50]);
    $pageBig = pm_cp_measure($details());
    $pageBigPart = pm_cp_measure($part);
    $print("details, {$n} comments, all (before)", $allBig);
    $print("details, {$n} comments, a page (50)", $pageBig);
    $print("light page's inside, {$n} comments, all (before)", $allBigPart);
    $print("light page's inside, {$n} comments, a page", $pageBigPart);
    $firstBig = $detailOf($pageBig);
    ok(count($cmts((array) $firstBig['timeline'])) === 50 && intval($firstBig['cmt_n']) === $n, "{$n} comments: 50 sent, all counted", count($cmts((array) $firstBig['timeline'])) . ' / ' . ($firstBig['cmt_n'] ?? ''));
    ok($pageBig['queries'] <= $q200['queries'] + PM_CP_SLACK, "{$n} comments: the queries as for 200 ({$pageBig['queries']} for {$n}, {$q200['queries']} for 200)",
        "{$pageBig['queries']} for {$n} against {$q200['queries']} for 200 (+" . PM_CP_SLACK . ' allowed)');
    ok($pageBig['bytes'] * 20 < $allBig['bytes'], "{$n} comments: the answer a small part of all of them (" . $pageBig['bytes'] . ' against ' . $allBig['bytes'] . ' bytes)');
    // CP-2: a link 10,000 comments back: one page, the queries of one at 1,001 back of 2,000
    $far = intval(\DB::table(getDBTableName($commentTable))->where('parent_type', $issueTable->table_name)->where('parent_id', $issueId)
        ->orderBy('created_at', 'desc')->orderBy('id', 'desc')->skip(10000)->value('id'));
    $r = pm_cp_measure($ask(['around' => $far, 'before' => $firstBig['more']['before']]));
    $print("a link 10,000 back (around), {$n} comments", $r);
    $j = json_decode($r['body'], true);
    $got = $cmts((array) ($j['timeline'] ?? []));
    ok(count($got) === 51 && $got[25] === $far, "a link 10,000 back of {$n}: that comment with 25 on each side", count($got) . ' ' . json_encode($got[25] ?? null));
    ok($r['queries'] <= $aroundQ + PM_CP_SLACK, "a link 10,000 back: the queries of one 1,001 back of {$small} ({$r['queries']}, {$aroundQ})",
        "{$r['queries']} 10,000 back against {$aroundQ} 1,001 back (+" . PM_CP_SLACK . ' allowed)');
    ok($r['bytes'] < 100000, 'a link 10,000 back: one page of bytes (' . $r['bytes'] . ')', strval($r['bytes']));
    $r = pm_cp_measure($older(intval($firstBig['more']['before'])));
    $print("an earlier part (50), {$n} comments", $r);
    ok($r['queries'] <= max($partQueries) + PM_CP_SLACK, "an earlier part of {$n} comments: the queries as for {$small} ({$r['queries']} for {$n}, at most " . max($partQueries) . " for {$small})",
        "{$r['queries']} for {$n} against at most " . max($partQueries) . " for {$small} (+" . PM_CP_SLACK . ' allowed)');
} catch (\Throwable $e) {
    ok(false, 'the check ran', get_class($e) . ': ' . $e->getMessage() . ' @ ' . $e->getFile() . ':' . $e->getLine());
} finally {
    \DB::rollBack();
}

echo $fail ? "FAILED: {$fail}\n" : "all ok\n";
exit($fail ? 1 : 0);
