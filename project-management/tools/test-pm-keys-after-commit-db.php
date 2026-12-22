<?php
// ExmentPM: the numbers the kept lists are keyed on are raised again after the commit.
//
// A model's events fire inside the transaction of its save or delete (Exment 8.0 saves every row in one;
// the API, the trash and the purge delete in one). A reader who comes between the raise and the commit reads
// the rows of before - on another connection, the delete is not committed yet - and keeps them under the
// new key. Raised once more after the commit, the key moves past that copy.
//
// With two connections: somebody else wrote c0 and c1 on an issue; the reader has opened the home and the
// project's feed. c0 (not the newest) is deleted for good in an open transaction; the reader reads on the
// other connection (c0 still there for them); the transaction commits; the reader reads again: c0 is gone
// from the home's feed and from the project's ({id}/feed).
//
// Run inside a test Exment that has ExmentPM set up (install-smoke, docker-exment):
//   cd /path/to/exment && php /path/to/project-management/tools/test-pm-keys-after-commit-db.php
// The rows are committed (a second connection cannot see an open transaction) and deleted for good at
// the end.
require getcwd() . '/vendor/autoload.php';
$app = require getcwd() . '/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
\Exceedone\Exment\Middleware\Morph::defineMorphMap();

use App\Plugins\ExmentPM\PortalDefinition;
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

config(['cache.default' => 'array', 'exment.pmportal.server_timing' => false]);
$guard = strval(config('admin.auth.guard') ?: 'admin');
$main = strval(config('database.default'));
// the reader's own connection to the same database
config(['database.connections.pm_reader' => config('database.connections.' . $main)]);

$def = PortalDefinition::config();
$is = $def['issue'];
$issueTable = CustomTable::getEloquent(strval(array_get($def, 'issue_table')));
$projectTable = CustomTable::getEloquent(strval(array_get($def, 'project_table', 'project')));
$commentModel = getModelName(SystemTableName::COMMENT);
$reader = LoginUser::where('base_user_id', 1)->first();
$writer = LoginUser::where('base_user_id', '<>', 1)->orderBy('base_user_id')->first();
if ($writer === null) {
    echo "skip: no second user with a login in this test data\n";
    exit(0);
}
$as = function ($login) use ($guard) {
    \Illuminate\Support\Facades\Auth::guard($guard)->setUser($login);
    \Illuminate\Support\Facades\Auth::shouldUse($guard);
    \Exceedone\Exment\Model\System::clearRequestSession();
};
$on = function (string $connection) {
    \DB::setDefaultConnection($connection);
    \Exceedone\Exment\Model\System::clearRequestSession();
};
$tag = 'aftc' . substr(md5(microtime()), 0, 6);
// the reader's home feed and the project's feed: which of the comments they show
$shown = function ($project) use ($tag) {
    \Exceedone\Exment\Model\System::clearRequestSession();
    $controller = app(\App\Plugins\ExmentPM\PmPortalController::class);
    $home = (function () {
        $cards = [];
        foreach ($this->project_table->getValueModel()->get() as $p) {
            $cards[strval($p->id)] = ['id' => $p->id, 'name' => strval($p->getLabel()), 'key' => '', 'url' => '', 'archived' => false];
        }
        return $this->buildDashboard($cards);
    })->call($controller);
    $text = json_encode($home['feed'] ?? []) . '|';
    $request = \Illuminate\Http\Request::create('/feed', 'GET', ['limit' => 30]);
    $feed = strval(app(\App\Plugins\ExmentPM\PmPortalController::class)->projectFeed($request, $project->id)->getContent());
    $out = [];
    foreach (['home' => $text, 'project' => $feed] as $where => $t) {
        preg_match_all('/' . $tag . '-(c\d)/', $t, $m);
        $tags = array_values(array_unique($m[1]));
        sort($tags);
        $out[$where] = $tags;
    }

    return $out;
};

$project = null;
try {
    $as($reader);
    $project = $projectTable->getValueModel();
    $project->setValue(['name' => 'after commit', 'project_code' => 'AC' . strtoupper(substr(md5(microtime()), 0, 6)), 'manager' => 1,
        'members' => [1, intval($writer->base_user_id)], 'archived' => 0]);
    $project->save();
    $issue = $issueTable->getValueModel();
    $issue->parent_type = $projectTable->table_name;
    $issue->parent_id = $project->id;
    $issue->setValue([array_get($is, 'subject') => 'after commit']);
    $issue->save();
    $ids = [];
    foreach (['c0', 'c1'] as $name) {
        $as($writer);
        $c = new $commentModel();
        $c->parent_type = $issueTable->table_name;
        $c->parent_id = $issue->id;
        $c->setValue('comment_detail', $tag . '-' . $name);
        $c->save();
        $ids[$name] = intval($c->id);
    }
    $as($reader);
    $first = $shown($project);
    ok($first === ['home' => ['c0', 'c1'], 'project' => ['c0', 'c1']], 'the reader sees c0 and c1', json_encode($first));

    // c0 (not the newest) deleted for good in a transaction that is still open
    $as($writer);
    \DB::beginTransaction();
    $commentModel::withTrashed()->find($ids['c0'])->forceDelete();
    // the reader on the other connection, before the commit: c0 is still there for them
    $on('pm_reader');
    $as($reader);
    $between = $shown($project);
    $on($main);
    \DB::commit();
    ok($between['home'] === ['c0', 'c1'], 'before the commit, the reader (another connection) still reads c0', json_encode($between));
    // after the commit
    $as($reader);
    $after = $shown($project);
    ok($after === ['home' => ['c1'], 'project' => ['c1']], 'after the commit: c0 gone from the home\'s feed and the project\'s at once (raised again after the commit)', json_encode($after));

    // a rolled back transaction raises nothing after; the next one still raises after its commit
    $as($writer);
    \DB::beginTransaction();
    $c = new $commentModel();
    $c->parent_type = $issueTable->table_name;
    $c->parent_id = $issue->id;
    $c->setValue('comment_detail', $tag . '-c2');
    $c->save();
    \DB::rollBack();
    $as($writer);
    \DB::beginTransaction();
    $commentModel::withTrashed()->find($ids['c1'])->forceDelete();
    $on('pm_reader');
    $as($reader);
    $shown($project);
    $on($main);
    \DB::commit();
    $as($reader);
    $last = $shown($project);
    ok($last === ['home' => [], 'project' => []], 'after a rolled back transaction, the next one: c1 gone at once after its commit', json_encode($last));

    // ---- the raise after the commit, case by case (A16's list): how often the number of the portal moves
    $gen = \App\Plugins\ExmentPM\PortalIssueGen::class;
    $n = function () use ($gen) {
        return $gen::named($gen::PORTAL);
    };
    $raise = function ($model = null) use ($gen) {
        $gen::raise($gen::PORTAL, $model);
    };
    $at = $n();
    // 4. no transaction: once, at once
    $raise();
    ok($n() === $at + 1, 'no transaction: raised once, at once (' . ($n() - $at) . ')');
    // 1. rolled back: the raise at once does no harm, nothing after; the next transaction reserves again
    $at = $n();
    \DB::beginTransaction();
    $raise();
    $raise();
    \DB::rollBack();
    $mid = $n();
    \DB::beginTransaction();
    $raise();
    $inside = $n();
    \DB::commit();
    ok($mid === $at + 2 && $inside === $at + 3 && $n() === $at + 4,
        'rolled back: raised at once only; the next transaction raises again after its commit (' . json_encode([$mid - $at, $inside - $at, $n() - $at]) . ')');
    // 2. nested transactions (savepoints): the raise after comes after the OUTERMOST commit
    $at = $n();
    \DB::beginTransaction();
    \DB::beginTransaction();
    $raise();
    \DB::commit();
    $afterInner = $n();
    \DB::commit();
    ok($afterInner === $at + 1 && $n() === $at + 2, 'inner commit, outer commit: nothing at the inner commit, once after the outer (' . json_encode([$afterInner - $at, $n() - $at]) . ')');
    $at = $n();
    \DB::beginTransaction();
    $raise();
    \DB::beginTransaction();
    $raise();
    \DB::rollBack();
    $afterInner = $n();
    \DB::commit();
    ok($afterInner === $at + 2 && $n() >= $at + 3, 'a raise in the outer, inner rolled back, outer commit: raised after the outer commit (' . json_encode([$afterInner - $at, $n() - $at]) . ')');
    $at = $n();
    \DB::beginTransaction();
    \DB::beginTransaction();
    $raise();
    \DB::commit();
    \DB::rollBack();
    ok($n() === $at + 1, 'inner commit, outer rolled back: raised at once only (' . ($n() - $at) . ')');
    // a real save through Exment in nested transactions (its events): after the outermost commit only
    $at = $n();
    \DB::beginTransaction();
    \DB::beginTransaction();
    $as($writer);
    $c = new $commentModel();
    $c->parent_type = $issueTable->table_name;
    $c->parent_id = $issue->id;
    $c->setValue('comment_detail', $tag . '-nested');
    $c->save();
    $as($reader);
    \DB::commit();
    $afterInner = $n();
    \DB::commit();
    ok($afterInner > $at && $n() === $afterInner + 1, 'a comment saved in nested transactions: raised at once, and once more after the outermost commit only (' . json_encode([$afterInner - $at, $n() - $afterInner]) . ')');
    // 3. a worker: a job dies inside a transaction (its connection opened again, no rollback told of); the
    // next job's transaction still raises after its commit. What the dead job had asked for depends on the
    // framework: Laravel 12 (Exment 7.3) keeps its transaction in the transactions manager after the connection
    // is opened again (DB::purge, a reconnect), and runs its afterCommit at the next commit of the same
    // connection - one raise more, never one less; Laravel 13 (Exment 8.0) drops it with the connection.
    $at = $n();
    \DB::beginTransaction();
    $raise();
    \DB::purge($main);
    \DB::setDefaultConnection($main);
    $kept = 0;
    try {
        $kept = (function () use ($main) {
            return $this->pendingTransactions->filter(function ($t) use ($main) {
                return $t->connection === $main;
            })->count();
        })->call(app('db.transactions'));
    } catch (\Throwable $e) {
        $kept = 0;
    }
    \DB::beginTransaction();
    $raise();
    $beforeCommit = $n();
    \DB::commit();
    $expected = $at + 3 + ($kept > 0 ? 1 : 0);
    ok($beforeCommit === $at + 2 && $n() === $expected,
        'a job died inside a transaction (connection opened again): the next job raises after its commit (' . ($n() - $at)
        . ($kept > 0 ? '; the dead job\'s transaction kept by the framework raises at that commit too' : '') . ')', json_encode([$beforeCommit - $at, $n() - $at, $kept]));
    $at = $n();
    try {
        \DB::transaction(function () use ($raise) {
            $raise();
            throw new \RuntimeException('the job fails');
        });
    } catch (\RuntimeException $e) {
        // the job failed: its transaction rolled back
    }
    \DB::beginTransaction();
    $raise();
    \DB::commit();
    ok($n() === $at + 3, 'a job failed inside DB::transaction (rolled back): the next job raises after its commit (' . ($n() - $at) . ')');
    // 5. two connections: the raise after belongs to the connection of the model
    config(['database.connections.pm_other' => config('database.connections.' . $main)]);
    $other = new $commentModel();
    $other->setConnection('pm_other');
    $mine = new $commentModel();
    $at = $n();
    \DB::connection('pm_other')->beginTransaction();
    $raise($other);
    $raise($mine);
    $before = $n();
    \DB::beginTransaction();
    \DB::commit();
    $afterMain = $n();
    \DB::connection('pm_other')->commit();
    ok($before === $at + 2 && $afterMain === $at + 2 && $n() === $at + 3,
        'a transaction of another connection: its model raised again after that connection commits, not the default\'s (' . json_encode([$before - $at, $afterMain - $at, $n() - $at]) . ')');
} catch (\Throwable $e) {
    \DB::setDefaultConnection($main);
    while (\DB::transactionLevel() > 0) {
        \DB::rollBack();
    }
    ok(false, 'the check ran', get_class($e) . ': ' . $e->getMessage() . ' @ ' . $e->getFile() . ':' . $e->getLine());
} finally {
    \DB::setDefaultConnection($main);
    $as($reader);
    try {
        if ($project !== null && $project->exists) {
            $issueClass = get_class($issueTable->getValueModel());
            $projectClass = get_class($projectTable->getValueModel());
            foreach ($issueClass::withTrashed()->withoutGlobalScopes()->where('parent_id', $project->id)->get() as $row) {
                foreach ($commentModel::withTrashed()->where('parent_type', $issueTable->table_name)->where('parent_id', $row->id)->get() as $c) {
                    $c->forceDelete();
                }
                $row->forceDelete();
            }
            $projectClass::withTrashed()->withoutGlobalScopes()->find($project->id)->forceDelete();
        }
    } catch (\Throwable $e) {
        echo '     (clean up: ' . $e->getMessage() . ")\n";
    }
}

echo $fail ? "FAILED: {$fail}\n" : "all ok\n";
exit($fail ? 1 : 0);
