<?php
// ExmentPM: PmPortalController::takeSorted() gives the same rows in the same order whichever way the
// ids that match reach its second step - a derived table (the default on MySQL / MariaDB) or a list of
// ids in an IN (...) as before ($sortSubquery false). Sorts with NULLs and ties, a CASE with bindings,
// a LIKE over a field of value, a JSON list of assignees, pages from the first to past the last, no match; Eloquent and base
// query builders. And how long each takes.
//
// Run inside a test Exment that has ExmentPM set up (docker-exment):
//   cd /path/to/exment && php /path/to/project-management/tools/test-pm-sorted-db.php
//   PM_ISSUES=3000 ...   the number of issues made (default 1500)
//   PM_SQL=/tmp/sorted.json ...   also writes the SQL of each second step, both ways, with the values in
//                                 (to run the same on another database, MariaDB for one)
// The issues are written straight into the table inside a transaction (copies of one saved through
// Exment, with other values) and rolled back.
require getcwd() . '/vendor/autoload.php';
$app = require getcwd() . '/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
\Exceedone\Exment\Middleware\Morph::defineMorphMap();

use App\Plugins\ExmentPM\PmPortalController;
use App\Plugins\ExmentPM\PortalDefinition;
use Exceedone\Exment\Model\CustomColumn;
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

\Auth::guard('admin')->login(LoginUser::where('base_user_id', 1)->first());
$count = max(100, intval(getenv('PM_ISSUES') ?: 1500));
$def = PortalDefinition::config();
$is = $def['issue'];
$issueTable = CustomTable::getEloquent(strval(array_get($def, 'issue_table')));
$projectTable = CustomTable::getEloquent(strval(array_get($def, 'project_table')));
$table = getDBTableName($issueTable);
$key = function (string $name) use ($issueTable, $is) {
    $col = CustomColumn::getEloquent(strval(array_get($is, $name)), $issueTable);
    return $col ? $col->getQueryKey() : null;
};
$due = $key('due');
$subject = $key('subject');
$priority = $key('priority');
$driver = \DB::connection()->getDriverName();
echo "     {$driver} " . \DB::selectOne('select version() v')->v . "\n";

$sqls = [];
\DB::beginTransaction();
try {
    $project = $projectTable->getValueModel();
    $project->setValue(['name' => 'sorted test', 'project_code' => 'ST' . strtoupper(substr(md5(microtime()), 0, 6)), 'manager' => 1, 'members' => [1], 'archived' => 0]);
    $project->save();
    $first = $issueTable->getValueModel();
    $first->parent_type = $projectTable->table_name;
    $first->parent_id = $project->id;
    $first->setValue([array_get($is, 'subject') => 'issue 0']);
    $first->save();
    $row = (array) \DB::table($table)->where('id', $first->id)->first();
    $value = json_decode($row['value'], true);
    unset($row['id']);
    // the index columns (column_*) are made by the database from value
    foreach (array_keys($row) as $c) {
        if (strpos($c, 'column_') === 0) {
            unset($row[$c]);
        }
    }
    $rows = [];
    for ($i = 1; $i < $count; $i++) {
        $v = $value;
        $v[array_get($is, 'subject')] = ($i % 5 === 0 ? 'alpha ' : 'beta ') . $i;
        // a third with no due date, many on the same day (ties broken by the id)
        $v[array_get($is, 'due')] = ($i % 3 === 0) ? null : sprintf('2026-%02d-%02d', 1 + $i % 12, 1 + $i % 5);
        $v[array_get($is, 'priority')] = strval(1 + $i % 4);
        // two in three assigned to the user (a JSON list that has no index: the dashboard's "assigned")
        $v[array_get($is, 'assignees')] = ($i % 3 === 1) ? [] : [1];
        $r = $row;
        $r['value'] = json_encode($v, JSON_UNESCAPED_UNICODE);
        $r['updated_at'] = sprintf('2026-11-%02d 10:00:00', 1 + $i % 20);
        $rows[] = $r;
        if (count($rows) === 500) {
            \DB::table($table)->insert($rows);
            $rows = [];
        }
    }
    if ($rows) {
        \DB::table($table)->insert($rows);
    }

    $base = function () use ($table, $projectTable, $project) {
        return \DB::table($table)->whereNull('deleted_at')->where('parent_type', $projectTable->table_name)->where('parent_id', $project->id);
    };
    $eloquent = function () use ($issueTable, $projectTable, $project) {
        return $issueTable->getValueModel()->query()->where('parent_type', $projectTable->table_name)->where('parent_id', $project->id);
    };
    $orders = [
        'due' => function ($q) use ($due) {
            return $q->orderByRaw("CASE WHEN $due IS NULL OR $due = '' THEN 1 ELSE 0 END, $due asc")->orderBy('id', 'desc');
        },
        'due desc' => function ($q) use ($due) {
            return $q->orderByRaw("CASE WHEN $due IS NULL OR $due = '' THEN 1 ELSE 0 END, $due desc")->orderBy('id', 'desc');
        },
        'priority (CASE with values)' => function ($q) use ($priority) {
            return $q->orderByRaw("CASE WHEN $priority IN (?, ?) THEN 0 WHEN $priority IN (?) THEN 1 ELSE 2 END asc", ['1', '2', '3'])->orderBy('id', 'desc');
        },
        'updated' => function ($q) {
            return $q->orderBy('updated_at', 'desc')->orderBy('id', 'desc');
        },
        'id' => function ($q) {
            return $q->orderBy('id', 'asc');
        },
    ];
    $filters = [
        'all' => function ($q) {
            return $q;
        },
        'a LIKE over value' => function ($q) use ($subject) {
            return $q->where($subject, 'like', '%alpha%');
        },
        'assigned (a JSON list)' => function ($q) use ($is) {
            return $q->whereInArrayString('value->' . array_get($is, 'assignees'), 1);
        },
        'no match' => function ($q) use ($subject) {
            return $q->where($subject, 'like', '%no such words%');
        },
    ];
    $pages = [[50, 0], [50, 50], [50, $count - 30], [50, $count + 100]];

    $run = function (bool $derived, $make, $take, $skip, ?array &$caught = null) {
        PmPortalController::$sortSubquery = $derived;
        $caught = [];
        $listen = true;
        \DB::listen(function ($q) use (&$caught, &$listen) {
            if ($listen) {
                $caught[] = [$q->sql, $q->bindings];
            }
        });
        $t = hrtime(true);
        $rows = PmPortalController::takeSorted($make(), $take, $skip);
        $ms = (hrtime(true) - $t) / 1e6;
        $listen = false;
        PmPortalController::$sortSubquery = true;
        return [array_map(function ($r) {
            return intval(is_object($r) ? $r->id : $r['id']);
        }, is_array($rows) ? $rows : $rows->all()), $ms];
    };

    $times = [0, 0];
    $cases = 0;
    foreach (['base' => $base, 'eloquent' => $eloquent] as $kind => $builder) {
        foreach ($orders as $oName => $order) {
            foreach ($filters as $fName => $filter) {
                foreach ($pages as [$take, $skip]) {
                    $make = function () use ($builder, $order, $filter) {
                        return $order($filter($builder()));
                    };
                    [$old, $oldMs] = $run(false, $make, $take, $skip, $oldSql);
                    [$new, $newMs] = $run(true, $make, $take, $skip, $newSql);
                    $times[0] += $oldMs;
                    $times[1] += $newMs;
                    $cases++;
                    $label = "$kind / $oName / $fName / take $take skip $skip";
                    ok($old === $new, $label . ' (' . count($new) . ' rows)', json_encode(array_slice($old, 0, 5)) . ' vs ' . json_encode(array_slice($new, 0, 5)));
                    if ($fName === 'no match' || $skip > $count) {
                        ok($new === [], $label . ': nothing');
                    }
                    // the second step of each way, for another database (the step that reads only the ids, with a LIMIT)
                    $pick = function ($caught) {
                        foreach ($caught as [$sql, $bindings]) {
                            if (stripos($sql, ' limit ') !== false && stripos($sql, 'pm_sorted_match') !== false) {
                                return [$sql, $bindings];
                            }
                        }
                        foreach ($caught as [$sql, $bindings]) {
                            if (stripos($sql, ' limit ') !== false && count($bindings) > 20) {
                                return [$sql, $bindings];
                            }
                        }
                        return null;
                    };
                    $grammar = \DB::connection()->getQueryGrammar();
                    $o = $pick($oldSql);
                    $n = $pick($newSql);
                    // before, the first step too (it read the ids that match, sent back in the second)
                    $first = null;
                    foreach ($oldSql as [$sql, $bindings]) {
                        if (stripos($sql, 'limit ' . PmPortalController::SORT_MATCH_CAP) !== false) {
                            $first = [$sql, $bindings];
                            break;
                        }
                    }
                    $raw = function ($q) use ($grammar) {
                        return $grammar->substituteBindingsIntoRawSql($q[0], \DB::connection()->prepareBindings($q[1]));
                    };
                    if ($o && $n && $first) {
                        $sqls[] = ['case' => $label, 'old' => $raw($o), 'new' => $raw($n), 'old_first' => $raw($first)];
                    }
                }
            }
        }
    }
    printf("     %d cases: before %.0f ms, now %.0f ms in all\n", $cases, $times[0], $times[1]);
    ok($times[1] < $times[0], 'faster in all');

    // the same rows the page reads (the columns too), on one case
    PmPortalController::$sortSubquery = false;
    $a = PmPortalController::takeSorted($orders['due']($eloquent()), 50, 50)->map->toArray()->all();
    PmPortalController::$sortSubquery = true;
    $b = PmPortalController::takeSorted($orders['due']($eloquent()), 50, 50)->map->toArray()->all();
    ok(json_encode($a) === json_encode($b), 'the same models, values and all');

    if (getenv('PM_SQL')) {
        // the issue table at this point (with the made issues), for the other database
        $dump = [];
        foreach (\DB::table($table)->where('parent_id', $project->id)->get() as $r) {
            $dump[] = (array) $r;
        }
        file_put_contents(getenv('PM_SQL'), json_encode(['table' => $table, 'columns' => \array_values((array) DB::select("show create table `$table`")[0])[1], 'rows' => $dump, 'sqls' => $sqls], JSON_UNESCAPED_UNICODE));
        echo '     wrote ' . count($sqls) . ' pairs of SQL and ' . count($dump) . ' rows to ' . getenv('PM_SQL') . "\n";
    }
} finally {
    \DB::rollBack();
}

echo $fail ? "\n{$fail} FAILED\n" : "\nall ok\n";
exit($fail ? 1 : 0);
