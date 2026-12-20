<?php

/**
 * ExmentPM: the data migration writes the same data into JSON tables and into tables on typed columns.
 *
 * Run from the root of an installed Exment where ExmentPM is installed and set up (install-smoke, after
 * smoke.php). It changes the site: the data of the portal is removed and imported again, and the tables of
 * the portal end on typed columns. It refuses to run without PM_MIGRATE_TEST=1.
 *
 *   php pm-migrate.php prepare <dir>       a project with issues and a comment, exported to a bundle; what
 *                                          Exment reads of every row is kept as the expected result
 *   php pm-migrate.php json <dir>          the data removed, the bundle imported into the JSON tables
 *   php pm-migrate.php check <dir>         Exment reads the same as before (and on typed columns: every typed
 *                                          column holds what Exment's projection makes of the JSON)
 *   php pm-migrate.php physical <dir>      the data removed, the empty tables put on typed columns, the bundle
 *                                          imported again (skipped on an Exment without typed columns)
 *   php pm-migrate.php timing <dir>        3,000 rows of an issue: the time of Exment's projection row by row and of
 *                                          the importer's, and of their INSERT with and without the typed columns
 *                                          (printed, not checked; everything is rolled back)
 *   php pm-migrate.php shared <dir>        a comment, an attachment and their history on a table that is not the
 *                                          portal's (the comment with the id of the bundle's): the import still works,
 *                                          renumbers the bundle's comment, and leaves the other table's rows alone
 *   php pm-migrate.php links <dir>         rewrite-old-links.php (next to this file) rewrites an old link in an issue
 *                                          and puts it back: the JSON, the typed column and what Exment reads
 *
 * Each phase runs in a PHP process of its own, so that no table is read from a cache of before.
 */

if (PHP_SAPI !== 'cli') {
    exit(1);
}
if (getenv('PM_MIGRATE_TEST') !== '1') {
    fwrite(STDERR, "this check removes the data of ExmentPM: set PM_MIGRATE_TEST=1 to run it\n");
    exit(2);
}
$phase = strval($argv[1] ?? '');
$dir = rtrim(strval($argv[2] ?? ''), '/');
if (!in_array($phase, ['prepare', 'json', 'check', 'physical', 'links', 'timing', 'shared'], true) || $dir === '') {
    fwrite(STDERR, "usage: php pm-migrate.php prepare|json|check|physical|links|timing|shared <dir>\n");
    exit(2);
}
if (!is_dir($dir)) {
    mkdir($dir, 0777, true);
}

require 'vendor/autoload.php';
$app = require 'bootstrap/app.php';
$app->make(\Illuminate\Contracts\Console\Kernel::class)->bootstrap();
\Exceedone\Exment\Middleware\Morph::defineMorphMap();

use App\Plugins\ExmentPM\Migrate\Exporter;
use App\Plugins\ExmentPM\Migrate\Importer;
use App\Plugins\ExmentPM\Migrate\MigrateSchema;
use Exceedone\Exment\Model\CustomTable;
use Exceedone\Exment\Model\CustomValue;
use Exceedone\Exment\Model\LoginUser;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

$fail = 0;
function ok($cond, string $label, string $detail = ''): void
{
    global $fail;
    echo ($cond ? 'ok   ' : 'FAIL ') . $label . ($cond ? '' : '  -> ' . $detail) . "\n";
    if (!$cond) {
        $fail++;
    }
}

$guard = strval(config('admin.auth.guard') ?: 'admin');
\Illuminate\Support\Facades\Auth::guard($guard)->setUser(LoginUser::find(1));
\Illuminate\Support\Facades\Auth::shouldUse($guard);

/** @return array<int, string> the tables of the portal */
function pm_role_names(): array
{
    return array_values(MigrateSchema::roles());
}

/** @return array<int, string> the tables the migration writes rows into */
function pm_value_names(): array
{
    return array_merge(pm_role_names(), [MigrateSchema::COMMENT_TABLE, MigrateSchema::DOCUMENT_TABLE]);
}

function pm_storage_installed(): bool
{
    $storage = '\\Exceedone\\Exment\\Services\\Storage\\TableStorage';

    return class_exists($storage) && $storage::installed();
}

/**
 * Whether the rows of the table keep no JSON copy of their single-valued columns (Exment 8.0, physical-only).
 */
function pm_lacks_copy(CustomTable $table): bool
{
    $rows = '\\Exceedone\\Exment\\Services\\Storage\\ShadowFreeRows';

    return pm_storage_installed() && class_exists($rows) && $rows::lackCopy($table);
}

/**
 * Every row of the portal (and its comments, documents, history, stars, permissions, files) removed.
 *
 * @param bool $masters also the lists (status, issue type, priority, resolution) the setup seeded
 */
function pm_wipe(bool $masters = true): void
{
    $roles = pm_role_names();
    $owned = pm_value_names();
    $masterNames = array_values(array_intersect_key(MigrateSchema::roles(), array_flip(MigrateSchema::MASTER_ROLES)));
    foreach ($roles as $name) {
        if (!$masters && in_array($name, $masterNames, true)) {
            continue;
        }
        DB::table(getDBTableName(CustomTable::getEloquent($name)))->delete();
    }
    foreach ([MigrateSchema::COMMENT_TABLE, MigrateSchema::DOCUMENT_TABLE] as $name) {
        DB::table(getDBTableName(CustomTable::getEloquent($name)))->whereIn('parent_type', $roles)->delete();
    }
    DB::table('revisions')->whereIn('revisionable_type', $owned)->delete();
    if (Schema::hasTable(MigrateSchema::STARS_TABLE)) {
        DB::table(MigrateSchema::STARS_TABLE)->whereIn('target_type', $owned)->delete();
    }
    DB::table(MigrateSchema::authoritableTable())->whereIn('parent_type', $owned)->delete();
    DB::table('files')->whereIn('parent_type', $owned)->delete();
}

/**
 * @param mixed $value
 * @return mixed
 */
function pm_norm($value)
{
    if ($value instanceof CustomValue) {
        return 'value:' . $value->id;
    }
    if ($value instanceof \Illuminate\Support\Collection) {
        $value = $value->all();
    }
    if ($value instanceof \DateTimeInterface) {
        return $value->format('Y-m-d H:i:s');
    }
    if (is_array($value)) {
        $out = [];
        foreach ($value as $k => $v) {
            $out[$k] = pm_norm($v);
        }
        ksort($out);

        return $out;
    }
    if (is_object($value)) {
        return method_exists($value, '__toString') ? strval($value) : get_class($value);
    }

    return $value === null ? null : strval($value);
}

/**
 * What Exment reads of every row of the portal: the JSON, and the value of each column through the model
 * (on typed columns, the model reads the typed columns).
 *
 * @return array<string, array<string, mixed>>
 */
function pm_snapshot(): array
{
    $roles = pm_role_names();
    $out = [];
    foreach (pm_value_names() as $name) {
        $table = CustomTable::getEloquent($name);
        $query = DB::table(getDBTableName($table))->orderBy('id');
        if (!in_array($name, $roles, true)) {
            $query->whereIn('parent_type', $roles);
        }
        foreach ($query->get(['id', 'value', 'parent_id', 'parent_type', 'created_at', 'updated_at', 'deleted_at', 'created_user_id']) as $row) {
            $model = $table->getValueModel()->newQueryWithoutScopes()->find($row->id);
            $cells = [];
            foreach ($table->custom_columns_cache as $column) {
                $cells[$column->column_name] = $model ? pm_norm($model->getValue($column->column_name)) : '(no model)';
            }
            $out[$name][strval($row->id)] = [
                'value' => pm_norm(json_decode(strval($row->value), true)),
                'cells' => $cells,
                'parent' => strval($row->parent_type) . ':' . strval($row->parent_id),
                'stamps' => [strval($row->created_at), strval($row->updated_at), strval($row->deleted_at), strval($row->created_user_id)],
            ];
        }
    }

    return $out;
}

/** @return string the user_code of the administrator of the test data */
function pm_admin_code(): string
{
    $user = CustomTable::getEloquent('user')->getValueModel()->newQueryWithoutScopes()->find(1);

    return strval($user->getValue('user_code'));
}

/**
 * @return array<string, mixed>
 */
function pm_import(string $zip, bool $execute): array
{
    return Importer::run($zip, ['*' => pm_admin_code()], Importer::MASTER_REPLACE, $execute);
}

function pm_report(array $result): string
{
    return json_encode(['errors' => $result['errors'] ?? [], 'warnings' => $result['warnings'] ?? []], JSON_UNESCAPED_UNICODE);
}

// ---- the phases ------------------------------------------------------------------------------------------

if ($phase === 'prepare') {
    // the lists the setup seeded stay: the issues name them
    pm_wipe(false);
    $issueName = MigrateSchema::roles()['issue_table'];
    $projectTable = CustomTable::getEloquent(MigrateSchema::roles()['project_table']);
    $project = $projectTable->getValueModel();
    $project->setValue(['name' => 'migrate check', 'project_code' => 'MIG', 'manager' => 1, 'members' => [1], 'archived' => 0, 'subtasking' => 1]);
    $project->save();
    ok(!empty($project->id), 'a project is saved');
    if (pm_storage_installed()) {
        $storageClass = '\\Exceedone\\Exment\\Services\\Storage\\TableStorage';
        foreach (pm_role_names() as $name) {
            echo "  $name: " . ($storageClass::fresh(CustomTable::getEloquent($name))->isJson() ? 'JSON' : 'typed columns') . " after the setup\n";
        }
    }

    $own = function (string $role) use ($project) {
        $name = MigrateSchema::roles()[$role] ?? null;
        $table = $name ? CustomTable::getEloquent($name) : null;
        $row = $table ? $table->getValueModel()->newQueryWithoutScopes()->where('parent_type', 'project')->where('parent_id', $project->id)->orderBy('id')->first() : null;
        if ($row === null && $table) {
            $row = $table->getValueModel()->newQueryWithoutScopes()->orderBy('id')->first();
        }

        return $row ? $row->id : null;
    };
    $issueTable = CustomTable::getEloquent($issueName);
    // the columns of the issue a value is given to: one of each simple type, when the table has it
    $sample = ['date' => '2026-12-01', 'integer' => 7, 'decimal' => '1.25', 'currency' => '1200', 'text' => 'abc', 'textarea' => "line 1\nline 2", 'yesno' => 1, 'boolean' => 1];
    $issues = [];
    foreach (['first issue', 'second issue', 'third issue'] as $i => $subject) {
        $issue = $issueTable->getValueModel();
        $issue->parent_type = 'project';
        $issue->parent_id = $project->id;
        $values = array_filter(['status' => $own('status_table'), 'issue_type' => $own('issue_type_table'), 'priority' => $own('priority_table')]);
        $values['subject'] = $subject;
        $extra = [];
        foreach ($issueTable->custom_columns_cache as $column) {
            $type = strval($column->column_type);
            if (!array_key_exists($column->column_name, $values) && array_key_exists($type, $sample) && !boolval(array_get($column->options, 'multiple_enabled'))) {
                $extra[$column->column_name] = $sample[$type];
            }
        }
        try {
            $issue->setValue(array_merge($values, $extra))->save();
        } catch (\Throwable $e) {
            // a rule of the portal refused a sample value: the issue with its subject only
            echo "  (issue $subject without the sample values: " . $e->getMessage() . ")\n";
            $issue = $issueTable->getValueModel();
            $issue->parent_type = 'project';
            $issue->parent_id = $project->id;
            $issue->setValue($values)->save();
        }
        $issues[] = $issue;
    }
    ok(count(array_filter($issues, fn ($i) => !empty($i->id))) === 3, 'three issues are saved');

    $comment = CustomTable::getEloquent(MigrateSchema::COMMENT_TABLE)->getValueModel();
    $comment->parent_type = $issueName;
    $comment->parent_id = $issues[0]->id;
    $comment->setValue(['comment_detail' => 'a comment'])->save();
    ok(!empty($comment->id), 'a comment is saved');

    $zip = Exporter::run([intval($project->id)]);
    copy($zip, "$dir/bundle.zip");
    @unlink($zip);
    // the rows the bundle carries (the lists of other projects are not in it)
    $zipArchive = new \ZipArchive();
    ok($zipArchive->open("$dir/bundle.zip") === true, 'the bundle opens');
    $zipArchive->extractTo("$dir/bundle");
    $zipArchive->close();
    $bundle = new \App\Plugins\ExmentPM\Migrate\Bundle("$dir/bundle");
    $expected = pm_snapshot();
    foreach ($expected as $name => $rows) {
        $dataset = array_search($name, MigrateSchema::roles(), true);
        $ids = [];
        foreach ($bundle->rows($dataset === false ? $name : strval($dataset)) as $row) {
            $ids[strval($row['id'])] = true;
        }
        $expected[$name] = array_intersect_key($rows, $ids);
        ok(count($expected[$name]) === count($ids), "$name: every row of the bundle is on the site", json_encode([count($ids), count($expected[$name])]));
    }
    file_put_contents("$dir/expected.json", json_encode($expected, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT));
    ok(count($expected[$issueName] ?? []) === 3, 'the expected result has the three issues', json_encode(array_keys($expected)));
    $cells = $expected[$issueName][strval($issues[0]->id)]['cells'] ?? [];
    echo '  issue columns with a value: ' . implode(', ', array_keys(array_filter($cells, fn ($v) => $v !== null && $v !== ''))) . "\n";
}

if ($phase === 'json' || $phase === 'physical') {
    $zip = "$dir/bundle.zip";
    ok(is_file($zip), 'the bundle of "prepare" is there');
    if ($phase === 'physical' && !pm_storage_installed()) {
        echo "skip: this Exment has no typed columns\n";
        exit(0);
    }
    pm_wipe();

    if ($phase === 'physical') {
        // the switches of the typed columns on (the server's: on before 8.0 makes it the default of MySQL), and
        // every (empty) table of the portal put on them
        config(['exment.storage_conversion_enabled' => true]);
        \Exceedone\Exment\Services\Features::save([\Exceedone\Exment\Services\Storage\ConversionSwitch::FEATURE => ['enabled' => true, 'role_groups' => null]]);
        $initializer = app(\Exceedone\Exment\Services\Storage\PhysicalTableInitializer::class);
        ok($initializer->isOffered(), 'the typed columns are offered');
        $storageClass = '\\Exceedone\\Exment\\Services\\Storage\\TableStorage';
        foreach (pm_role_names() as $name) {
            $table = CustomTable::getEloquent($name);
            if (!$storageClass::fresh($table)->isJson()) {
                // the setup already made it on typed columns (a plugin ready for them, the site's default)
                ok(true, "$name is on typed columns (since the setup)");
                continue;
            }
            try {
                $storage = $initializer->initialize($table, 1);
                ok(!$storage->isJson(), "$name is on typed columns");
            } catch (\Throwable $e) {
                ok(false, "$name is put on typed columns", get_class($e) . ': ' . $e->getMessage());
            }
        }
    }

    $dry = pm_import($zip, false);
    ok(!empty($dry['ok']), "$phase: the dry run finds nothing wrong", pm_report($dry));
    $run = pm_import($zip, true);
    ok(!empty($run['ok']) && !empty($run['executed']), "$phase: the import is written", pm_report($run));
    ok(($run['counts'] ?? null) == ($dry['counts'] ?? null), "$phase: it wrote what the dry run counted", json_encode([$dry['counts'] ?? null, $run['counts'] ?? null]));
}

if ($phase === 'check') {
    $expected = json_decode(strval(@file_get_contents("$dir/expected.json")), true);
    ok(is_array($expected), 'the expected result of "prepare" is there');
    $actual = pm_snapshot();
    $typed = 0;
    foreach ((array) $expected as $name => $rows) {
        foreach ($rows as $id => $row) {
            $got = $actual[$name][$id] ?? null;
            ok($got !== null, "$name #$id is there");
            if ($got === null) {
                continue;
            }
            ok($got['value'] == $row['value'], "$name #$id: the same JSON", json_encode([$row['value'], $got['value']], JSON_UNESCAPED_UNICODE));
            ok($got['cells'] == $row['cells'], "$name #$id: Exment reads the same values", json_encode(['expected' => $row['cells'], 'got' => $got['cells']], JSON_UNESCAPED_UNICODE));
            ok($got['parent'] === $row['parent'] && $got['stamps'] == $row['stamps'], "$name #$id: the same parent, times and users", json_encode([$row['parent'], $got['parent'], $row['stamps'], $got['stamps']]));
        }
        ok(count($actual[$name] ?? []) === count($rows), "$name: no other row", strval(count($actual[$name] ?? [])));
    }

    // on typed columns: every typed column and value_original is what Exment's projection makes of the JSON
    if (pm_storage_installed()) {
        $projection = '\\Exceedone\\Exment\\Services\\Storage\\Projection';
        $storage = '\\Exceedone\\Exment\\Services\\Storage\\TableStorage';
        foreach (pm_role_names() as $name) {
            $table = CustomTable::getEloquent($name);
            if ($storage::fresh($table)->isJson()) {
                continue;
            }
            if (pm_lacks_copy($table)) {
                // no JSON copy (physical-only): the JSON keeps none of the columns with a typed column (what Exment
                // reads is compared above)
                $typedNames = array_map(fn ($cell) => strval($cell[1]), $projection::plan($table));
                foreach (DB::table(getDBTableName($table))->orderBy('id')->get(['id', 'value']) as $row) {
                    $kept = array_intersect(array_keys((array) $projection::decode($row->value)), $typedNames);
                    ok(empty($kept), "$name #{$row->id}: no single value in the JSON (physical-only)", json_encode(array_values($kept)));
                }
                continue;
            }
            foreach (DB::table(getDBTableName($table))->orderBy('id')->get() as $row) {
                $row = (array) $row;
                $cells = $projection::of($table, $projection::decode($row['value']));
                foreach ($cells->typed() as $column => $want) {
                    $have = $row[$column] ?? null;
                    $same = ($want === null && $have === null) || ($want !== null && $have !== null && pm_same_cell($want, $have));
                    ok($same, "$name #{$row['id']}: $column", json_encode([$want, $have]));
                    if ($have !== null) {
                        $typed++;
                    }
                }
                $original = $cells->original();
                ok(json_decode(strval($row['value_original'] ?? 'null'), true) == (empty($original) ? null : $original), "$name #{$row['id']}: value_original", json_encode([$original, $row['value_original'] ?? null]));
            }
        }
        echo "  typed cells with a value: $typed\n";
    }
}

if ($phase === 'links') {
    $tool = __DIR__ . '/rewrite-old-links.php';
    ok(is_file($tool), 'rewrite-old-links.php is there');
    $issueName = MigrateSchema::roles()['issue_table'];
    $issueTable = CustomTable::getEloquent($issueName);
    $typedTable = pm_storage_installed() && !(\Exceedone\Exment\Services\Storage\TableStorage::fresh($issueTable))->isJson();
    // a text column of the issue (with a typed column, on typed columns)
    $textColumn = null;
    foreach ($issueTable->custom_columns_cache as $column) {
        if (in_array(strval($column->column_type), ['textarea', 'editor', 'text'], true) && !boolval(array_get($column->options, 'multiple_enabled'))
            && (!$typedTable || \Exceedone\Exment\Services\Storage\PhysicalColumnType::of($column) !== null)) {
            $textColumn = $column;
            break;
        }
    }
    ok($textColumn !== null, 'the issue has a text column', $issueName);
    $base = rtrim(admin_url(''), '/');
    $old = "see $base/plugins/pm_portal/MIG#issue-1 and " . strval(parse_url($base, PHP_URL_PATH)) . '/plugins/pm_portal';
    $new = "see $base/plugins/exment_pm/MIG#issue-1 and " . strval(parse_url($base, PHP_URL_PATH)) . '/plugins/exment_pm';
    $issue = $issueTable->getValueModel()->newQueryWithoutScopes()->orderBy('id')->first();
    ok($issue !== null, 'an issue is there');
    $issue->setValue($textColumn->column_name, $old)->save();

    $run = function (string $args) use ($tool): string {
        $out = [];
        exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg($tool) . ' --exment=' . escapeshellarg(getcwd()) . ' --tables=' . escapeshellarg(MigrateSchema::roles()['issue_table']) . ' ' . $args . ' 2>&1', $out, $code);
        $text = implode("\n", $out);
        echo '  > ' . str_replace("\n", "\n  > ", $text) . "\n";

        return $code . ':' . $text;
    };
    $read = function () use ($issueName, $issue, $textColumn): array {
        $table = CustomTable::getEloquent($issueName);
        $db = getDBTableName($table);
        $row = (array) DB::table($db)->where('id', $issue->id)->first();
        $json = json_decode(strval($row['value']), true);
        $typed = null;
        $projected = null;
        if (pm_storage_installed() && !(\Exceedone\Exment\Services\Storage\TableStorage::fresh($table))->isJson()) {
            $pcol = \Exceedone\Exment\Services\Storage\PhysicalNaming::stagingColumn($textColumn);
            $typed = $row[$pcol] ?? null;
            $projected = \Exceedone\Exment\Services\Storage\Projection::ofColumn($textColumn, $json)->typed()[$pcol] ?? null;
            if (pm_lacks_copy($table)) {
                // no JSON copy (physical-only): the text is only in its typed column, the JSON has no key for it
                ok(!is_array($json) || !array_key_exists($textColumn->column_name, $json), 'no copy of the text in the JSON (physical-only)', json_encode($json));
                $json = [$textColumn->column_name => $typed];
                $projected = $typed;
            }
        }
        $model = $table->getValueModel()->newQueryWithoutScopes()->where('id', $issue->id)->first();

        return ['json' => $json[$textColumn->column_name] ?? null, 'typed' => $typed, 'projected' => $projected, 'read' => $model ? strval($model->getValue($textColumn->column_name)) : null];
    };

    $count = $run('--base=' . escapeshellarg($base));
    ok(strpos($count, 'total: 1 text(s)') !== false, 'the count finds the old link', $count);
    ok(!$typedTable || strpos($count, 'on typed columns') !== false, 'and says the table is on typed columns', $count);
    $backup = "$dir/links-backup-" . getmypid() . '.json';
    $apply = $run('--base=' . escapeshellarg($base) . ' --apply --backup=' . escapeshellarg($backup));
    ok(strpos($apply, 'rewrote 1 of 1') !== false, 'the link is rewritten', $apply);
    \Exceedone\Exment\Model\System::clearCache();
    $after = $read();
    ok($after['json'] === $new, 'the JSON has the new link', json_encode($after));
    ok(!$typedTable || ($after['typed'] === $after['projected'] && $after['typed'] !== null && strpos(strval($after['typed']), 'exment_pm') !== false), 'the typed column has it too', json_encode($after));
    ok($after['read'] === $new, 'Exment reads the new link', json_encode($after));

    $back = $run('--rollback=' . escapeshellarg($backup));
    ok(strpos($back, 'restored 1 of 1') !== false, 'the rollback puts it back', $back);
    \Exceedone\Exment\Model\System::clearCache();
    $restored = $read();
    ok($restored['json'] === $old && $restored['read'] === $old, 'the old text is back', json_encode($restored));
    ok(!$typedTable || $restored['typed'] === $restored['projected'], 'in the typed column too', json_encode($restored));
    echo '  the issue table is ' . ($typedTable ? 'on typed columns' : 'JSON') . "\n";
}

if ($phase === 'timing') {
    if (!pm_storage_installed()) {
        echo "skip: this Exment has no typed columns\n";
        exit(0);
    }
    $issueTable = CustomTable::getEloquent(MigrateSchema::roles()['issue_table']);
    if ((\Exceedone\Exment\Services\Storage\TableStorage::fresh($issueTable))->isJson()) {
        echo "skip: the issue table is JSON\n";
        exit(0);
    }
    if (pm_lacks_copy($issueTable)) {
        echo "skip: the issue table keeps no JSON copy (physical-only); the timing is of tables with it\n";
        exit(0);
    }
    $db = getDBTableName($issueTable);
    $sample = (array) DB::table($db)->orderBy('id')->first(['value', 'parent_id', 'parent_type', 'created_at', 'updated_at', 'created_user_id', 'updated_user_id']);
    $rows = [];
    for ($i = 0; $i < 3000; $i++) {
        $rows[] = ['id' => 50000000 + $i] + $sample;
    }
    $projection = '\\Exceedone\\Exment\\Services\\Storage\\Projection';
    $byRow = function (array $row) use ($projection, $issueTable): array {
        $cells = $projection::of($issueTable, $projection::decode($row['value']));
        foreach ($cells->typed() as $column => $typed) {
            $row[$column] = $typed;
        }
        $original = $cells->original();
        $row['value_original'] = empty($original) ? null : json_encode($original);

        return $row;
    };
    $insert = function (array $rows) use ($db): float {
        $start = microtime(true);
        foreach (array_chunk($rows, 200) as $chunk) {
            DB::table($db)->insert($chunk);
        }

        return microtime(true) - $start;
    };
    $ms = function (float $seconds): string {
        return number_format($seconds * 1000, 0) . ' ms';
    };

    DB::beginTransaction();
    try {
        $start = microtime(true);
        $old = array_map($byRow, $rows);
        $tOld = microtime(true) - $start;

        $project = MigrateSchema::storageProjector(intval($issueTable->id));
        ok($project !== null, 'the importer projects the issue table');
        $start = microtime(true);
        $new = array_map($project, $rows);
        $tNew = microtime(true) - $start;
        ok($new == $old, "the importer's projection is Exment's, row for row", json_encode([$old[0], $new[0]]));

        $tJsonOnly = $insert($rows);
        DB::rollBack();
        DB::beginTransaction();
        $tTyped = $insert($new);
    } finally {
        DB::rollBack();
    }
    echo '  3,000 rows of an issue (' . count(array_filter(array_keys($new[0]), fn ($k) => strpos($k, 'pcol_') === 0)) . " typed columns)\n";
    echo '  projection, Projection::of row by row:  ' . $ms($tOld) . "\n";
    echo '  projection, the importer (compiled):    ' . $ms($tNew) . "\n";
    echo '  INSERT, the JSON only:                  ' . $ms($tJsonOnly) . "\n";
    echo '  INSERT, with the typed columns:         ' . $ms($tTyped) . "\n";
}

if ($phase === 'shared') {
    $zip = "$dir/bundle.zip";
    ok(is_file($zip), 'the bundle of "prepare" is there');
    pm_wipe();
    $bundle = new \App\Plugins\ExmentPM\Migrate\Bundle("$dir/bundle");
    $bundleComments = iterator_to_array($bundle->rows(MigrateSchema::COMMENT_TABLE), false);
    ok(count($bundleComments) > 0, 'the bundle has a comment');
    $roles = pm_role_names();

    // a table that is not the portal's, with a row
    $other = null;
    $otherRow = null;
    foreach (CustomTable::allRecords() as $table) {
        if (in_array($table->table_name, $roles, true) || boolval($table->system_flg)) {
            continue;
        }
        $row = $table->getValueModel()->newQueryWithoutScopes()->whereNull('deleted_at')->orderBy('id')->first();
        if ($row) {
            $other = $table;
            $otherRow = $row;
            break;
        }
    }
    ok($other !== null, 'a table that is not the portal\'s, with a row');

    $commentTable = CustomTable::getEloquent(MigrateSchema::COMMENT_TABLE);
    $documentTable = CustomTable::getEloquent(MigrateSchema::DOCUMENT_TABLE);
    $collide = intval($bundleComments[0]['id']);
    $made = [];
    // the comment of the other table takes the id of the bundle's comment
    if (!DB::table(getDBTableName($commentTable))->where('id', $collide)->exists()) {
        $comment = $commentTable->getValueModel();
        $comment->id = $collide;
        $comment->parent_type = $other->table_name;
        $comment->parent_id = $otherRow->id;
        $comment->setValue(['comment_detail' => 'a comment of another table'])->save();
        $made[] = $comment;
    }
    try {
        $document = $documentTable->getValueModel();
        $document->parent_type = $other->table_name;
        $document->parent_id = $otherRow->id;
        $document->setValue(['document_name' => 'other.txt'])->save();
        $made[] = $document;
        // its history, as an attachment replaced on another table leaves it
        $document->setValue(['document_name' => 'other-2.txt'])->save();
    } catch (\Throwable $e) {
        echo '  (no document: ' . $e->getMessage() . ")\n";
    }
    $otherRows = function () use ($commentTable, $documentTable, $roles): array {
        $out = [];
        foreach ([$commentTable, $documentTable] as $table) {
            foreach (DB::table(getDBTableName($table))->whereNotIn('parent_type', $roles)->orderBy('id')->get(['id', 'value', 'parent_type', 'parent_id']) as $row) {
                $out[$table->table_name][$row->id] = [pm_norm(json_decode(strval($row->value), true)), $row->parent_type, $row->parent_id];
            }
        }
        $out['revisions'] = DB::table('revisions')->whereIn('revisionable_type', [MigrateSchema::COMMENT_TABLE, MigrateSchema::DOCUMENT_TABLE])->count();

        return $out;
    };
    $before = $otherRows();
    echo '  other tables: ' . count($before[MigrateSchema::COMMENT_TABLE] ?? []) . ' comments, ' . count($before[MigrateSchema::DOCUMENT_TABLE] ?? []) . ' documents, ' . $before['revisions'] . " revisions of comments and documents\n";

    $dry = pm_import($zip, false);
    ok(!empty($dry['ok']), 'shared: the dry run finds nothing wrong', pm_report($dry));
    $run = pm_import($zip, true);
    ok(!empty($run['ok']) && !empty($run['executed']), 'shared: the import is written', pm_report($run));
    ok(strpos(json_encode($run['info'] ?? [], JSON_UNESCAPED_UNICODE), strval(\App\Plugins\ExmentPM\PortalDefinition::trans('migrate.msg.ids_renumbered', ['name' => MigrateSchema::COMMENT_TABLE, 'count' => '1']))) !== false, 'it says the comment got a new id', json_encode($run['info'] ?? [], JSON_UNESCAPED_UNICODE));

    $after = $otherRows();
    ok(array_diff_key($after, ['revisions' => 1]) == array_diff_key($before, ['revisions' => 1]), 'the comments and documents of the other table are as they were', json_encode([$before, $after], JSON_UNESCAPED_UNICODE));
    $pmComments = DB::table(getDBTableName($commentTable))->whereIn('parent_type', $roles)->get(['id', 'value']);
    ok(count($pmComments) === count($bundleComments), 'the comments of the portal are imported', strval(count($pmComments)));
    $texts = array_map(fn ($r) => (json_decode(strval($r->value), true) ?? [])['comment_detail'] ?? null, $pmComments->all());
    ok(in_array($bundleComments[0]['value'] ? (json_decode(strval($bundleComments[0]['value']), true)['comment_detail'] ?? null) : null, $texts, true), 'the renumbered comment has its text');
    ok(!in_array($collide, array_map('intval', $pmComments->pluck('id')->all()), true), 'with another id than the other table\'s comment');

    foreach (array_reverse($made) as $model) {
        $model->forceDelete();
    }
}

/**
 * @param mixed $want
 * @param mixed $have
 */
function pm_same_cell($want, $have): bool
{
    if (is_numeric($want) && is_numeric($have)) {
        return bccomp_safe(strval($want), strval($have));
    }

    return strval($want) === strval($have);
}

function bccomp_safe(string $a, string $b): bool
{
    // a DECIMAL comes back with its scale (1.25 -> "1.2500"): equal as numbers
    $trim = function (string $s): string {
        if (strpos($s, '.') !== false) {
            $s = rtrim(rtrim($s, '0'), '.');
        }

        return $s === '-0' ? '0' : $s;
    };

    return $trim($a) === $trim($b);
}

echo $fail === 0 ? "$phase: all ok\n" : "$phase: $fail FAILED\n";
exit($fail === 0 ? 0 : 1);
