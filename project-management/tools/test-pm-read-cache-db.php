<?php
// ExmentPM: a reading of an issue keeps everybody else's kept copy of the project's page (PortalPayloadCache).
//
// The whole project's data (PmPortalController::wholePayload) is kept for each person while nothing it shows
// changed. A first reading of an issue by anybody used to end everybody's copy of that project: on a busy
// project nearly every opening built it again. The list of a person carries their own "unread" marks only,
// so a reading now ends the reader's own copy only (everybody's when the page carries issue screens:
// exment.pmportal.embed_details). Checked here, with the Server-Timing note the page sends (pm-cache):
//   - another person's first reading: this person's copy is still used (hit)
//   - this person's own reading, and marking unread: their copy is built again, and its unread mark follows
//   - a comment still ends everybody's copy
//   - with embed_details, another person's first reading ends it, as before
// The times of a build and of a copy used are printed.
//
// Run inside a test Exment that has ExmentPM set up (install-smoke, docker-exment):
//   cd /path/to/exment && php /path/to/project-management/tools/test-pm-read-cache-db.php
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

config(['cache.default' => 'array', 'exment.pmportal.server_timing' => true, 'exment.pmportal.payload_cache_seconds' => 600,
    'exment.pmportal.embed_details' => 0]);
$guard = strval(config('admin.auth.guard') ?: 'admin');
$login = LoginUser::where('base_user_id', 1)->first();
\Illuminate\Support\Facades\Auth::guard($guard)->setUser($login);
\Illuminate\Support\Facades\Auth::shouldUse($guard);

$def = PortalDefinition::config();
$is = $def['issue'];
$issueTable = CustomTable::getEloquent(strval(array_get($def, 'issue_table')));
$projectTable = CustomTable::getEloquent(strval(array_get($def, 'project_table', 'project')));
$me = 1;
// another person: only the id of their mark matters here
$other = 2;

/**
 * The project's page data as the page reads it: [the Server-Timing note pm-cache, ms, the row of the issue].
 */
function pm_rc_page($project, int $issueId): array
{
    \Exceedone\Exment\Model\System::clearCache();
    PortalTiming::start();
    $start = microtime(true);
    $controller = app(\App\Plugins\ExmentPM\PmPortalController::class);
    list($payload) = (function ($project) {
        return $this->wholePayload($project);
    })->call($controller, $project);
    $ms = (microtime(true) - $start) * 1000;
    $header = PortalTiming::header();
    $note = preg_match('/pm-cache;desc="([^"]*)"/', $header, $m) ? $m[1] : '';
    $row = null;
    foreach ((array) array_get($payload, 'issues', []) as $r) {
        if (intval(array_get((array) $r, 'id')) === $issueId) {
            $row = (array) $r;
        }
    }

    return [$note, $ms, $row];
}

\DB::beginTransaction();
try {
    \Illuminate\Support\Facades\Cache::flush();
    $project = $projectTable->getValueModel();
    $project->setValue(['name' => 'read cache', 'project_code' => 'RC' . strtoupper(substr(md5(microtime()), 0, 6)), 'manager' => $me,
        'members' => [$me], 'archived' => 0]);
    $project->save();
    $ids = [];
    for ($n = 1; $n <= 30; $n++) {
        $issue = $issueTable->getValueModel();
        $issue->parent_type = $projectTable->table_name;
        $issue->parent_id = $project->id;
        $issue->setValue([array_get($is, 'subject') => 'issue ' . $n, array_get($is, 'description') => 'text ' . $n]);
        $issue->save();
        $ids[] = intval($issue->id);
    }
    $issueId = $ids[0];
    $table = $issueTable->table_name;

    list($note, $msBuild) = pm_rc_page($project, $issueId);
    ok(strpos($note, 'miss') === 0, 'the first page: built (' . $note . ')', $note);
    list($note, $msKept) = pm_rc_page($project, $issueId);
    ok($note === 'hit', 'the same page again: the copy (hit)', $note);
    printf("     built: %7.1f ms   copy used: %7.1f ms\n", $msBuild, $msKept);

    // another person reads an issue for the first time
    $before = \DB::table('exment_stars')->where('star_type', 'read')->where('target_type', $table)->where('target_id', strval($issueId))->where('user_id', $other)->count();
    Star::markRead($table, $issueId, $other, true);
    ok($before === 0, 'the other person had not read the issue');
    list($note, $msAfter) = pm_rc_page($project, $issueId);
    ok($note === 'hit', 'another person\'s first reading: this person\'s copy is still used (hit; was a miss before)', $note);
    printf("     after another person's first reading: %7.1f ms (%s)\n", $msAfter, $note);
    Star::markReadMany($table, array_slice($ids, 1, 5), $other, true);
    list($note) = pm_rc_page($project, $issueId);
    ok($note === 'hit', 'another person\'s "mark all read": still the copy (hit)', $note);
    Star::markRead($table, $issueId, $other, false);
    list($note) = pm_rc_page($project, $issueId);
    ok($note === 'hit', 'another person marking it unread: still the copy (hit)', $note);

    // this person: their own unread mark follows
    Star::markRead($table, $issueId, $me, false);
    list($note, , $row) = pm_rc_page($project, $issueId);
    ok(strpos($note, 'miss') === 0 && !empty($row['unread']), 'this person marks it unread: built again, and the row is unread (' . $note . ')', $note . ' ' . json_encode($row));
    list($note, , $row) = pm_rc_page($project, $issueId);
    ok($note === 'hit' && !empty($row['unread']), 'and kept as unread', $note);
    Star::markRead($table, $issueId, $me, true);
    list($note, , $row) = pm_rc_page($project, $issueId);
    ok(strpos($note, 'miss') === 0 && empty($row['unread']), 'this person reads it: built again, and the row is read (' . $note . ')', $note . ' ' . json_encode($row));

    // a comment still ends everybody's copy
    pm_rc_page($project, $issueId);
    $commentModel = getModelName(SystemTableName::COMMENT);
    $c = new $commentModel();
    $c->parent_type = $table;
    $c->parent_id = $issueId;
    $c->setValue('comment_detail', 'a comment');
    $c->save();
    list($note) = pm_rc_page($project, $issueId);
    ok(strpos($note, 'miss') === 0, 'a comment: built again (' . $note . ')', $note);

    // the page carries issue screens (embed_details): who has read is on it, a first reading is everybody's
    config(['exment.pmportal.embed_details' => 10]);
    pm_rc_page($project, $issueId);
    list($note) = pm_rc_page($project, $issueId);
    ok($note === 'hit', 'with embed_details: kept', $note);
    Star::markRead($table, $ids[1], 3, true);
    list($note) = pm_rc_page($project, $issueId);
    ok($note === 'miss:key-changed:marks', 'with embed_details: another person\'s first reading ends the copy, as before (' . $note . ')', $note);
    config(['exment.pmportal.embed_details' => 0]);

    // the number of saves of a project's issues (PortalIssueGen): a number never raised was missed by every
    // read of every request (a dozen a page: its project and each other project it shows issues of). The first
    // reading puts it in the store; the numbers of several projects are read together; once a request.
    $missed = [];
    \Illuminate\Support\Facades\Event::listen(\Illuminate\Cache\Events\CacheMissed::class, function ($e) use (&$missed) {
        if (strpos(strval($e->key), 'pmportal_issue_gen:') === 0) {
            $missed[] = strval($e->key);
        }
    });
    $newRequest = function () {
        app()->instance('request', \Illuminate\Http\Request::create('/'));
    };
    $gen = \App\Plugins\ExmentPM\PortalIssueGen::class;
    $none = [990001, 990002, 990003];
    $newRequest();
    $missed = [];
    $first = $gen::many($none);
    $gen::get(990001);
    // (a store without an add of its own - the array store here - reads once more before it adds)
    $stored = [];
    foreach ($none as $id) {
        $stored[$id] = intval(\Illuminate\Support\Facades\Cache::get('pmportal_issue_gen:' . \DB::connection()->getDatabaseName() . ':' . $id));
    }
    ok($first === $stored && min($first) > 1000000 && count(array_unique($missed)) === 3,
        'numbers never raised: put in the store from the time (not 0), missed in their first reading', json_encode([$first, $missed]));
    $newRequest();
    $missed = [];
    $gen::many($none);
    ok($missed === [], 'the next request finds them (0 missed; every request missed them before)', json_encode($missed));
    $newRequest();
    $missed = [];
    pm_rc_page($project, $issueId);
    pm_rc_page($project, $issueId);
    ok($missed === [], 'a project\'s page: no number of saves missed', json_encode($missed));

    // the names of the master rows (the light page draws them each time): their stamp in two queries, not six
    \App\Plugins\ExmentPM\PortalI18n::masterNames();
    $queries = 0;
    \DB::listen(function () use (&$queries) {
        $queries++;
    });
    $queries = 0;
    $names = \App\Plugins\ExmentPM\PortalI18n::masterNames();
    $stampQueries = $queries;
    $readNames = new \ReflectionMethod(\App\Plugins\ExmentPM\PortalI18n::class, 'readMasterNames');
    $readNames->setAccessible(true);
    $read = $readNames->invoke(null);
    ok($stampQueries <= 2, 'the master names, kept: ' . $stampQueries . ' queries (6 before)', strval($stampQueries));
    ok($names === $read, 'and the same names as read from the rows', json_encode([$names, $read]));

    // a project's page built afresh (a reading): what it asks more than once is read once - Exment Plugin
    // Groupware (asked three times), the projects the reader may see (the shares, then the top bar), the
    // lists of a select column (the done states, then the page's lists)
    $seen = [];
    $listening = true;
    \DB::listen(function ($q) use (&$seen, &$listening) {
        if ($listening) {
            $key = $q->sql . '|' . json_encode($q->bindings);
            $seen[$key] = ($seen[$key] ?? 0) + 1;
        }
    });
    \Illuminate\Support\Facades\Cache::flush();
    \Exceedone\Exment\Model\System::clearRequestSession();
    $controller = app(\App\Plugins\ExmentPM\PmPortalController::class);
    (function ($project) {
        $this->wholePayload($project, true);
        $this->topbarData(strval($project->id));
    })->call($controller, $project);
    $listening = false;
    $groupware = 0;
    $projectsRead = 0;
    $again = [];
    $projectSql = 'select * from `' . getDBTableName($projectTable) . '` where `' . getDBTableName($projectTable) . '`.`deleted_at` is null';
    foreach ($seen as $key => $n) {
        list($sql) = explode('|', $key, 2);
        if (strpos($sql, '`plugins`') !== false && strpos($key, 'ExmentGroupware') !== false) {
            $groupware += $n;
        }
        if ($sql === $projectSql) {
            $projectsRead += $n;
        }
        if ($n > 1 && strpos($sql, '(`parent_id` = ? or `parent_id` is null)') !== false) {
            $again[] = $sql;
        }
    }
    ok($groupware <= 1, 'a page built afresh: Exment Plugin Groupware looked up once (' . $groupware . '; 3 before)', strval($groupware));
    ok($projectsRead <= 1, 'the projects the reader may see read once, for the shares and the top bar (' . $projectsRead . '; 2 before)', strval($projectsRead));
    ok($again === [], 'the list of a select column read once', json_encode($again));
} catch (\Throwable $e) {
    ok(false, 'the check ran', get_class($e) . ': ' . $e->getMessage() . ' @ ' . $e->getFile() . ':' . $e->getLine());
} finally {
    \DB::rollBack();
}

echo $fail ? "FAILED: {$fail}\n" : "all ok\n";
exit($fail ? 1 : 0);
