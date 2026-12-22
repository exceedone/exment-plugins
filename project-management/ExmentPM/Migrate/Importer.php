<?php

namespace App\Plugins\ExmentPM\Migrate;

use App\Plugins\ExmentPM\PortalDefinition;
use Exceedone\Exment\Model\Define;
use Exceedone\Exment\Services\ZipService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;

/**
 * Data migration, originally written by TTM as the separate PmMigrate plugin
 * and folded into PmPortal in 1.2.0.
 *
 * Writes a bundle into this Exment.
 *
 * Rows are inserted with the ids they had, straight into the tables, so no
 * Eloquent event, plugin validator, notification or auto number runs and every
 * created_at, revision and comment stays as it was. On a table whose values are
 * also kept in typed columns (Exment 8.0), each row gets them from its JSON
 * through Exment's own projection, in the same INSERT (MigrateSchema::storageProjector); on a table that keeps no
 * JSON copy of its single-valued columns (Exment 8.0, physical-only) they are then left out of the JSON written,
 * as Exment writes such a row. That only works on tables
 * that are empty, which is checked first; the one exception is the master
 * lists (status, issue type, priority, resolution), which the portal may have
 * seeded and which are compared with the bundle instead.
 *
 * Every run is a dry run unless told otherwise: the same checks and the same
 * row-by-row mapping happen, but nothing is written. An execute run stops
 * before the first write if the dry run found an error, writes inside one
 * transaction, and removes the files it copied if that transaction fails.
 */
class Importer
{
    const CHUNK = 200;

    const MASTER_ABORT = 'abort';
    const MASTER_REPLACE = 'replace';

    /** Revision keys the user mapping is known to cover. */
    const KNOWN_REVISION_KEYS = ['value', 'deleted_at'];

    /** @var Bundle */
    protected $bundle;

    /** @var array<string, mixed> */
    protected $manifest = [];

    /** @var array<string, string> role => table_name here */
    protected $roles = [];

    /** @var array<string, array<string, mixed>> table_name here => description */
    protected $descs = [];

    /** @var array<string, string> table_name in the bundle => table_name here */
    protected $tableMap = [];

    /** @var array<string, int> source user id => user id here */
    protected $userMap = [];

    /** @var array<string, string> source user id => user_code here, for the report */
    protected $userTargetCodes = [];

    /** @var int|null */
    protected $defaultUserId = null;

    /**
     * Set when the checks have already found an error: the run cannot write, so a user
     * without a target is counted instead of stopping the pass at its first row.
     *
     * @var bool
     */
    protected $lenientUsers = false;

    /** @var array<string, string> role => insert|merge|replace, for the master roles */
    protected $masterPlan = [];

    /** @var array<string, array<int|string, bool>> role => ids already identical here */
    protected $masterSkip = [];

    /** @var array<int, string> */
    protected $errors = [];

    /** @var array<int, string> */
    protected $warnings = [];

    /** @var array<int, string> */
    protected $info = [];

    /** @var array<string, int> */
    protected $counts = [];

    /** @var array<string, bool> */
    protected $unknownKeys = [];

    /** @var array<string, array<int, string>> */
    protected $tableColumns = [];

    /** @var array<int, string> old user codes whose @mention would be left as text */
    protected $mentionCodes = [];

    /** @var int */
    protected $mentionRows = 0;

    /** @var array<string, array<string, bool>> dataset => keys already kept */
    protected $seen = [];

    /** @var array<string, int> */
    protected $dropped = [];

    /** @var array<string, int> */
    protected $columnIds = [];

    /** @var array<int, string> */
    protected $copiedPaths = [];

    /**
     * Comments and documents of the bundle whose id is already used here by a row of another table (they are
     * shared by every table of the site): dataset => [id in the bundle => new id here].
     *
     * @var array<string, array<string, int>>
     */
    protected $idMap = [];

    /**
     * @param string $zipPath uploaded bundle
     * @param array<string, string> $userSpec old user_code => new user_code, "*" the fallback
     * @param string $masterMode MASTER_ABORT|MASTER_REPLACE
     * @param bool $execute false: check and report only
     * @return array<string, mixed>
     */
    public static function run(string $zipPath, array $userSpec, string $masterMode, bool $execute): array
    {
        $dir = Bundle::makeTempDir();
        try {
            $self = new static();

            return $self->process($zipPath, new Bundle($dir), $userSpec, $masterMode, $execute);
        } finally {
            Bundle::removeDir($dir);
        }
    }

    /**
     * @param string $zipPath
     * @param Bundle $bundle
     * @param array<string, string> $userSpec
     * @param string $masterMode
     * @param bool $execute
     * @return array<string, mixed>
     */
    protected function process(string $zipPath, Bundle $bundle, array $userSpec, string $masterMode, bool $execute): array
    {
        MigrateSchema::assertSupportedDriver();
        MigrateSchema::forget();
        $this->bundle = $bundle;

        try {
            $this->extract($zipPath);
            $this->manifest = $bundle->manifest();
            $this->checkManifest();
            $this->resolveTables();
            $this->checkTargetEmpty($masterMode);
            $this->planSharedIds();
            $this->resolveUsers($userSpec);
            $this->checkFiles();

            // the mapping pass: every row is read and rewritten, none is written
            $this->lenientUsers = !empty($this->errors);
            $this->pass(false);
        } catch (MigrateException $e) {
            $this->errors[] = $e->getMessage();
        }

        $this->addPassWarnings();

        if ($execute && empty($this->errors)) {
            $this->write();
            // the rows were written past Exment's models (no event raises the numbers the portal's kept
            // lists are keyed on): every one of them moves now, so nothing kept before is used again
            foreach ([\App\Plugins\ExmentPM\PortalIssueGen::PORTAL, \App\Plugins\ExmentPM\PortalIssueGen::COMMENTS,
                \App\Plugins\ExmentPM\PortalIssueGen::RIGHTS, \App\Plugins\ExmentPM\PortalIssueGen::SCHEMA] as $name) {
                \App\Plugins\ExmentPM\PortalIssueGen::raise($name);
            }
            \App\Plugins\ExmentPM\PortalIssueGen::raiseIssues();
        }

        return $this->report($execute);
    }

    // ---- reading the bundle ---------------------------------------------

    /**
     * @param string $zipPath
     * @return void
     * @throws MigrateException
     */
    protected function extract(string $zipPath): void
    {
        $zip = new \ZipArchive();
        if ($zip->open($zipPath) !== true) {
            throw new MigrateException(PortalDefinition::trans('migrate.msg.zip_open'));
        }

        $entryError = ZipService::validateZipEntries($zip);
        if ($entryError !== null) {
            $zip->close();
            throw new MigrateException($entryError);
        }

        $zip->extractTo($this->bundle->dir());
        $zip->close();
    }

    /**
     * @return void
     * @throws MigrateException
     */
    protected function checkManifest(): void
    {
        if (intval($this->manifest['format'] ?? 0) !== Exporter::FORMAT) {
            throw new MigrateException(PortalDefinition::trans('migrate.msg.format'));
        }

        $here = $this->exmentVersion();
        $there = $this->manifest['exment_version'] ?? null;
        if ($here !== null && $there !== null && $here !== $there) {
            $this->warnings[] = PortalDefinition::trans('migrate.msg.version', ['there' => strval($there), 'here' => strval($here)]);
        }

        foreach (($this->manifest['warnings'] ?? []) as $warning) {
            $this->warnings[] = PortalDefinition::trans('migrate.msg.export_warning', ['text' => strval($warning)]);
        }
        if (!empty($this->manifest['missing_files'])) {
            $this->warnings[] = PortalDefinition::trans('migrate.msg.missing_files', ['count' => strval(count($this->manifest['missing_files']))]);
        }
        if (!empty($this->manifest['org_values']) || !empty($this->manifest['org_authorities'])) {
            $this->warnings[] = PortalDefinition::trans('migrate.msg.org_values');
        }
    }

    /**
     * @return void
     * @throws MigrateException
     */
    protected function resolveTables(): void
    {
        $this->roles = MigrateSchema::roles();

        foreach ((array)($this->manifest['roles'] ?? []) as $role => $spec) {
            if (!isset($this->roles[$role])) {
                throw new MigrateException(PortalDefinition::trans('migrate.msg.role_missing', ['role' => strval($role)]));
            }
            $this->tableMap[$spec['table_name']] = $this->roles[$role];
        }

        foreach ($this->roles as $name) {
            $this->descs[$name] = MigrateSchema::describe($name);
        }
        foreach ([MigrateSchema::COMMENT_TABLE, MigrateSchema::DOCUMENT_TABLE, MigrateSchema::USER_TABLE] as $name) {
            $this->descs[$name] = MigrateSchema::describe($name);
            $this->tableMap[$name] = $name;
        }

        // a table whose storage is being converted (Exment 8.0) takes no row until the conversion is done;
        // a table on JSON or on typed columns does
        foreach (array_merge(array_values($this->roles), [MigrateSchema::COMMENT_TABLE, MigrateSchema::DOCUMENT_TABLE]) as $name) {
            $refusal = MigrateSchema::storageRefusal(intval($this->descs[$name]['id']));
            if ($refusal !== null) {
                $this->errors[] = PortalDefinition::trans('migrate.msg.storage_busy', ['table' => strval($name), 'state' => $refusal]);
            }
        }

        // the two ends must define the same columns, or values would be dropped or left blank
        foreach ((array)$this->manifest['roles'] as $role => $spec) {
            $desc = $this->descs[$this->roles[$role]];
            $missing = array_diff($spec['columns'], $desc['columns']);
            if (!empty($missing)) {
                $this->errors[] = PortalDefinition::trans('migrate.msg.cols_missing', ['table' => strval($desc['table_name']), 'list' => implode(', ', $missing)]);
            }
            $extra = array_diff($desc['columns'], $spec['columns']);
            if (!empty($extra)) {
                $this->warnings[] = PortalDefinition::trans('migrate.msg.cols_extra', ['table' => strval($desc['table_name']), 'list' => implode(', ', $extra)]);
            }
            $missingData = array_diff($spec['data_columns'], $desc['dataColumns']);
            if (!empty($missingData)) {
                $this->errors[] = PortalDefinition::trans('migrate.msg.data_cols', ['table' => strval($desc['table_name']), 'list' => implode(', ', $missingData)]);
            }
        }
    }

    // ---- what is already here ---------------------------------------------

    /**
     * Ids are kept, so nothing the bundle brings may already exist here.
     *
     * @param string $masterMode
     * @return void
     */
    protected function checkTargetEmpty(string $masterMode): void
    {
        // The master lists are left out: when the portal seeded them it also wrote their
        // history and permission rows, and planMaster() decides what happens to those.
        $masterNames = [];
        foreach (MigrateSchema::MASTER_ROLES as $role) {
            if (isset($this->roles[$role])) {
                $masterNames[] = $this->roles[$role];
            }
        }
        $names = array_values(array_diff($this->roles, $masterNames));

        foreach ((array)$this->manifest['roles'] as $role => $spec) {
            $desc = $this->descs[$this->roles[$role]];
            if (!empty($spec['master'])) {
                $this->planMaster($role, $desc, $masterMode);
                continue;
            }
            $count = DB::table($desc['physical'])->count();
            if ($count > 0) {
                $this->errors[] = PortalDefinition::trans('migrate.msg.not_empty', ['table' => strval($desc['table_name']), 'count' => strval($count)]);
            }
        }

        foreach ([MigrateSchema::COMMENT_TABLE, MigrateSchema::DOCUMENT_TABLE] as $name) {
            $count = DB::table($this->descs[$name]['physical'])->whereIn('parent_type', $names)->count();
            if ($count > 0) {
                $this->errors[] = PortalDefinition::trans('migrate.msg.linked_rows', ['name' => strval($name), 'count' => strval($count)]);
            }
        }

        // The comments and documents of the portal were checked above (linked_rows): their history goes with them.
        // The comment and document tables are shared by every table of the site, so their history is not counted
        // here as a whole: the comments and attachments of other tables are none of the migration's business.
        $count = DB::table('revisions')->whereIn('revisionable_type', $names)->count();
        if ($count > 0) {
            $this->errors[] = PortalDefinition::trans('migrate.msg.revision_rows', ['count' => strval($count)]);
        }

        $table = MigrateSchema::authoritableTable();
        if (Schema::hasTable($table) && DB::table($table)->whereIn('parent_type', $names)->count() > 0) {
            $this->errors[] = PortalDefinition::trans('migrate.msg.authority_rows', ['table' => strval($table)]);
        }

        if ($this->bundle->has('stars')) {
            if (!Schema::hasTable(MigrateSchema::STARS_TABLE)) {
                $this->errors[] = PortalDefinition::trans('migrate.msg.stars_table', ['table' => MigrateSchema::STARS_TABLE, 'action' => strval(PortalDefinition::trans('upgrade.title'))]);
            } elseif (DB::table(MigrateSchema::STARS_TABLE)->whereIn('target_type', $names)->count() > 0) {
                $this->errors[] = PortalDefinition::trans('migrate.msg.stars_rows');
            }
        }
    }

    /**
     * The comments and documents keep the ids they had, but those tables are shared by every table of the site: a
     * comment or an attachment of another table may already use an id of the bundle. Such rows of the bundle get a
     * new id above every id there is, and their history, stars and permissions follow (mapSharedId()).
     *
     * @return void
     */
    protected function planSharedIds(): void
    {
        $this->idMap = [];
        foreach ([MigrateSchema::COMMENT_TABLE, MigrateSchema::DOCUMENT_TABLE] as $name) {
            $ids = [];
            foreach ($this->bundle->rows($name) as $row) {
                $ids[] = intval($row['id']);
            }
            if (empty($ids)) {
                continue;
            }
            $physical = $this->descs[$name]['physical'];
            $taken = [];
            foreach (array_chunk($ids, static::CHUNK) as $chunk) {
                foreach (DB::table($physical)->whereIn('id', $chunk)->pluck('id') as $id) {
                    $taken[] = intval($id);
                }
            }
            if (empty($taken)) {
                continue;
            }
            sort($taken);
            $next = max(intval(DB::table($physical)->max('id')), max($ids)) + 1;
            foreach ($taken as $id) {
                $this->idMap[$name][strval($id)] = $next++;
            }
            $this->info[] = PortalDefinition::trans('migrate.msg.ids_renumbered', ['name' => strval($name), 'count' => strval(count($taken))]);
        }
    }

    /**
     * The id here of a row of the bundle (a comment or a document renumbered by planSharedIds()).
     *
     * @param string $tableName table_name here
     * @param mixed $id
     * @return mixed
     */
    protected function mapSharedId(string $tableName, $id)
    {
        return $this->idMap[$tableName][strval($id)] ?? $id;
    }

    /**
     * Decide what to do with a master list the portal may already have seeded.
     *
     * @param string $role
     * @param array<string, mixed> $desc
     * @param string $masterMode
     * @return void
     */
    protected function planMaster(string $role, array $desc, string $masterMode): void
    {
        $name = $desc['table_name'];
        // read as a table with the JSON copy reads (a table on typed columns only: its "value" completed)
        $here = DB::table($desc['physical'])->select($desc['readColumns'])->get()->map(function ($row) use ($desc) {
            return (object)MigrateSchema::completeRow($desc, $row);
        });
        if ($here->isEmpty()) {
            $this->masterPlan[$role] = 'insert';

            return;
        }

        $bundleRows = [];
        foreach ($this->bundle->rows($role) as $row) {
            $bundleRows[strval($row['id'])] = $row;
        }

        $identical = [];
        $conflict = 0;
        foreach ($here as $row) {
            $row = (array)$row;
            $theirs = $bundleRows[strval($row['id'])] ?? null;
            if ($theirs !== null && $this->sameMasterRow($row, $theirs)) {
                $identical[$row['id']] = true;
            } else {
                $conflict++;
            }
        }

        if ($conflict === 0) {
            $this->masterPlan[$role] = 'merge';
            $this->masterSkip[$role] = $identical;
            $this->info[] = PortalDefinition::trans('migrate.msg.master_identical', ['name' => strval($name), 'count' => strval(count($identical))]);

            return;
        }

        if ($masterMode === static::MASTER_REPLACE) {
            $this->masterPlan[$role] = 'replace';
            $this->warnings[] = PortalDefinition::trans('migrate.msg.master_replacing', ['name' => strval($name), 'count' => strval($here->count())]);

            return;
        }

        $this->errors[] = PortalDefinition::trans('migrate.msg.master_conflict', ['name' => strval($name), 'count' => strval($conflict), 'option' => strval(PortalDefinition::trans('migrate.master_replace'))]);
    }

    /**
     * @param array<string, mixed> $here
     * @param array<string, mixed> $theirs
     * @return bool
     */
    protected function sameMasterRow(array $here, array $theirs): bool
    {
        $theirType = $theirs['parent_type'] ?? null;
        $theirType = $theirType === null ? null : ($this->tableMap[$theirType] ?? $theirType);

        return json_decode(strval($here['value'] ?? ''), true) == json_decode(strval($theirs['value'] ?? ''), true)
            && strval($here['parent_id'] ?? '') === strval($theirs['parent_id'] ?? '')
            && strval($here['parent_type'] ?? '') === strval($theirType ?? '');
    }

    // ---- users ------------------------------------------------------------

    /**
     * @param array<string, string> $spec
     * @return void
     */
    protected function resolveUsers(array $spec): void
    {
        $users = (array)($this->manifest['users'] ?? []);
        $desc = $this->descs[MigrateSchema::USER_TABLE];

        $codes = array_values(array_unique(array_values($spec)));
        $found = [];
        foreach (array_chunk($codes, static::CHUNK) as $chunk) {
            $rows = DB::table($desc['physical'])
                ->whereNull('deleted_at')
                ->whereIn(MigrateSchema::valueKey(MigrateSchema::USER_TABLE, 'user_code'), $chunk)
                ->get(array_merge(['id'], $desc['valueColumns']));
            foreach ($rows as $row) {
                $value = json_decode(strval(MigrateSchema::completeRow($desc, $row)['value'] ?? ''), true);
                if (is_array($value) && isset($value['user_code'])) {
                    $found[strval($value['user_code'])] = intval($row->id);
                }
            }
        }
        foreach ($codes as $code) {
            if (!isset($found[$code])) {
                $this->errors[] = PortalDefinition::trans('migrate.msg.user_missing', ['code' => strval($code)]);
            }
        }

        if (isset($spec['*']) && isset($found[$spec['*']])) {
            $this->defaultUserId = $found[$spec['*']];
        }

        foreach ($users as $id => $info) {
            $code = $info['user_code'] ?? null;
            $target = ($code !== null && isset($spec[$code])) ? $spec[$code] : ($spec['*'] ?? null);
            if ($target === null) {
                $label = $code ?? strval(PortalDefinition::trans('migrate.msg.user_deleted', ['id' => strval($id)]));
                $this->errors[] = PortalDefinition::trans('migrate.msg.user_unmapped', ['label' => strval($label)]);
                continue;
            }
            if (isset($found[$target])) {
                $this->userMap[strval($id)] = $found[$target];
                $this->userTargetCodes[strval($id)] = $target;
            }
            if ($code !== null && $target !== $code) {
                $this->mentionCodes[] = $code;
            }
        }
    }

    /**
     * @param mixed $id
     * @return int|string
     * @throws MigrateException
     */
    protected function mapUser($id)
    {
        if (isset($this->userMap[strval($id)])) {
            return $this->userMap[strval($id)];
        }
        if ($this->defaultUserId !== null) {
            return $this->defaultUserId;
        }
        if ($this->lenientUsers) {
            return 0;
        }

        throw new MigrateException(PortalDefinition::trans('migrate.msg.user_undecided', ['id' => strval($id)]));
    }

    /**
     * @param mixed $id
     * @return mixed
     */
    protected function mapUserOrNull($id)
    {
        if ($id === null || $id === '' || $id === 0 || $id === '0') {
            return $id;
        }

        return $this->mapUser($id);
    }

    // ---- files --------------------------------------------------------

    protected function checkFiles(): void
    {
        $disk = $this->disk();
        $uuids = [];
        $clash = 0;
        $bad = 0;
        foreach ($this->bundle->rows('files') as $row) {
            $path = Bundle::diskPath($row);
            if ($path === null || !$this->diskPathAllowed($path)) {
                $bad++;
                continue;
            }
            $uuids[] = $row['uuid'];
            if ($this->bundle->fileSource($row['uuid']) !== null && $disk->exists($path)) {
                $clash++;
            }
        }

        if ($bad > 0) {
            $this->errors[] = PortalDefinition::trans('migrate.msg.bad_file_rows', ['count' => strval($bad)]);
        }
        if ($clash > 0) {
            $this->errors[] = PortalDefinition::trans('migrate.msg.file_clash', ['count' => strval($clash)]);
        }
        foreach (array_chunk($uuids, static::CHUNK) as $chunk) {
            $count = DB::table('files')->whereIn('uuid', $chunk)->count();
            if ($count > 0) {
                $this->errors[] = PortalDefinition::trans('migrate.msg.uuid_clash', ['count' => strval($count)]);
            }
        }
    }

    /**
     * On a local upload disk, the path must stay inside the disk's folder (links resolved).
     * Other disks (S3 and the like) have keys, not folders: the checks of Bundle::diskPath.
     */
    protected function diskPathAllowed(string $path): bool
    {
        $name = config('admin.upload.disk', Define::DISKNAME_ADMIN);
        if (config('filesystems.disks.' . $name . '.driver') !== 'local') {
            return true;
        }
        $root = strval(config('filesystems.disks.' . $name . '.root'));

        return $root !== '' && Bundle::inside($root, rtrim($root, '/\\') . DIRECTORY_SEPARATOR . $path);
    }

    /**
     * @return \Illuminate\Contracts\Filesystem\Filesystem
     */
    protected function disk()
    {
        return Storage::disk(config('admin.upload.disk', Define::DISKNAME_ADMIN));
    }

    // ---- the mapping pass ---------------------------------------------------

    /**
     * Read every dataset, rewrite each row, and either count or insert it.
     *
     * @param bool $write
     * @return void
     * @throws MigrateException
     */
    protected function pass(bool $write): void
    {
        $this->counts = [];
        $this->seen = [];
        $this->dropped = [];
        $this->mentionRows = 0;

        foreach (array_keys((array)$this->manifest['roles']) as $role) {
            $desc = $this->descs[$this->roles[$role]];
            $plan = $this->masterPlan[$role] ?? 'insert';
            $skip = $this->masterSkip[$role] ?? [];
            // first: the storage row of the table is locked before its rows are touched
            $project = $write ? MigrateSchema::storageProjector(intval($desc['id'])) : null;
            if ($write && $plan === 'replace') {
                DB::table($desc['physical'])->delete();
                $this->deleteSatellites($desc['table_name']);
            }
            $this->insertAll($role, $desc['physical'], $this->valueRows($role, $desc, $skip), $write, false, $project);
        }

        foreach ([MigrateSchema::COMMENT_TABLE, MigrateSchema::DOCUMENT_TABLE] as $name) {
            $desc = $this->descs[$name];
            $project = $write ? MigrateSchema::storageProjector(intval($desc['id'])) : null;
            $this->insertAll($name, $desc['physical'], $this->valueRows($name, $desc, []), $write, false, $project);
        }

        $this->insertAll('files', 'files', $this->fileRows(), $write);
        $this->insertAll('revisions', 'revisions', $this->revisionRows(), $write);
        $this->insertAll('stars', MigrateSchema::STARS_TABLE, $this->starRows(), $write, true);
        $this->insertAll('authorities', MigrateSchema::authoritableTable(), $this->authorityRows(), $write);
    }

    /**
     * Whether a history, star or permission row hangs off a master row that is
     * already here and identical: the copy that is here keeps its own.
     *
     * @param string $tableName table_name here
     * @param mixed $id
     * @return bool
     */
    protected function isSkippedParent(string $tableName, $id): bool
    {
        $role = array_search($tableName, $this->roles, true);

        return $role !== false && isset($this->masterSkip[$role][$id]);
    }

    /**
     * The history, stars and permissions of master rows that are about to be replaced.
     *
     * @param string $tableName
     * @return void
     */
    protected function deleteSatellites(string $tableName): void
    {
        DB::table('revisions')->where('revisionable_type', $tableName)->delete();
        if (Schema::hasTable(MigrateSchema::STARS_TABLE)) {
            DB::table(MigrateSchema::STARS_TABLE)->where('target_type', $tableName)->delete();
        }
        if (Schema::hasTable(MigrateSchema::authoritableTable())) {
            DB::table(MigrateSchema::authoritableTable())->where('parent_type', $tableName)->delete();
        }
    }

    /**
     * @param string $dataset
     * @param string $table
     * @param \Generator $rows
     * @param bool $write
     * @param bool $ignoreDuplicates
     * @param \Closure|null $project adds the typed columns of a row (MigrateSchema::storageProjector)
     * @return void
     */
    protected function insertAll(string $dataset, string $table, \Generator $rows, bool $write, bool $ignoreDuplicates = false, ?\Closure $project = null): void
    {
        $this->counts[$dataset] = 0;
        $chunk = [];
        foreach ($rows as $row) {
            $this->counts[$dataset]++;
            if (!$write) {
                continue;
            }
            $chunk[] = $project === null ? $row : $project($row);
            if (count($chunk) >= static::CHUNK) {
                $ignoreDuplicates ? DB::table($table)->insertOrIgnore($chunk) : DB::table($table)->insert($chunk);
                $chunk = [];
            }
        }
        if ($write && !empty($chunk)) {
            $ignoreDuplicates ? DB::table($table)->insertOrIgnore($chunk) : DB::table($table)->insert($chunk);
        }
    }

    /**
     * @param string $dataset
     * @param array<string, mixed> $desc
     * @param array<int|string, bool> $skip ids already here and identical
     * @return \Generator<int, array<string, mixed>>
     */
    protected function valueRows(string $dataset, array $desc, array $skip): \Generator
    {
        $map = function ($id) {
            return $this->mapUser($id);
        };

        foreach ($this->bundle->rows($dataset) as $row) {
            if (isset($skip[$row['id']])) {
                continue;
            }

            foreach (['created_user_id', 'updated_user_id', 'deleted_user_id'] as $column) {
                if (array_key_exists($column, $row)) {
                    $row[$column] = $this->mapUserOrNull($row[$column]);
                }
            }
            if (!empty($row['parent_type'])) {
                $row['parent_type'] = $this->tableMap[$row['parent_type']] ?? $row['parent_type'];
            }
            if ($dataset === MigrateSchema::COMMENT_TABLE) {
                $this->noteMention($row);
            }
            $row['value'] = UserMap::rewriteValueJson($row['value'] ?? null, $desc['userColumns'], $map);
            $row['id'] = $this->mapSharedId($dataset, $row['id']);

            yield $this->only($dataset, $row, $desc['dataColumns']);
        }
    }

    /**
     * @return \Generator<int, array<string, mixed>>
     */
    protected function fileRows(): \Generator
    {
        foreach ($this->bundle->rows('files') as $row) {
            $ref = $row['_column_ref'] ?? null;
            unset($row['_column_ref']);

            $row['custom_column_id'] = null;
            if (is_array($ref) && count($ref) === 2) {
                $row['custom_column_id'] = $this->columnId($this->tableMap[$ref[0]] ?? $ref[0], $ref[1]);
            }
            if (!empty($row['parent_type'])) {
                $row['parent_type'] = $this->tableMap[$row['parent_type']] ?? $row['parent_type'];
            }
            foreach (['created_user_id', 'updated_user_id'] as $column) {
                if (array_key_exists($column, $row)) {
                    $row[$column] = $this->mapUserOrNull($row[$column]);
                }
            }

            yield $this->only('files', $row, $this->columnsOf('files'));
        }
    }

    /**
     * @return \Generator<int, array<string, mixed>>
     */
    protected function revisionRows(): \Generator
    {
        $map = function ($id) {
            return $this->mapUser($id);
        };
        $valid = array_keys($this->descs);

        foreach ($this->bundle->rows('revisions') as $row) {
            unset($row['id']);

            $type = $this->tableMap[$row['revisionable_type']] ?? $row['revisionable_type'];
            if (!in_array($type, $valid, true)) {
                throw new MigrateException(PortalDefinition::trans('migrate.msg.revision_table', ['table' => strval($row['revisionable_type'])]));
            }
            $row['revisionable_type'] = $type;
            if ($this->isSkippedParent($type, $row['revisionable_id'])) {
                continue;
            }
            $row['revisionable_id'] = $this->mapSharedId($type, $row['revisionable_id']);

            foreach (['create_user_id', 'delete_user_id'] as $column) {
                if (array_key_exists($column, $row)) {
                    $row[$column] = $this->mapUserOrNull($row[$column]);
                }
            }
            if (($row['key'] ?? null) === 'value') {
                $columns = $this->descs[$type]['userColumns'];
                $row['old_value'] = UserMap::rewriteValueJson($row['old_value'] ?? null, $columns, $map);
                $row['new_value'] = UserMap::rewriteValueJson($row['new_value'] ?? null, $columns, $map);
            }

            yield $this->only('revisions', $row, $this->columnsOf('revisions'));
        }
    }

    /**
     * Stars are unique per (type, target, user). When several users map to one,
     * only the first row is kept.
     *
     * @return \Generator<int, array<string, mixed>>
     */
    protected function starRows(): \Generator
    {
        foreach ($this->bundle->rows('stars') as $row) {
            unset($row['id']);
            $row['target_type'] = $this->tableMap[$row['target_type']] ?? $row['target_type'];
            if ($this->isSkippedParent($row['target_type'], $row['target_id'])) {
                continue;
            }
            $row['target_id'] = $this->mapSharedId($row['target_type'], $row['target_id']);
            foreach (['user_id', 'created_user_id', 'updated_user_id'] as $column) {
                if (array_key_exists($column, $row)) {
                    $row[$column] = $this->mapUserOrNull($row[$column]);
                }
            }

            $key = implode('|', [$row['star_type'], $row['target_type'], $row['target_id'], $row['user_id']]);
            if (isset($this->seen['stars'][$key])) {
                $this->dropped['stars'] = ($this->dropped['stars'] ?? 0) + 1;
                continue;
            }
            $this->seen['stars'][$key] = true;

            yield $this->only('stars', $row, $this->columnsOf(MigrateSchema::STARS_TABLE));
        }
    }

    /**
     * Per-record permissions. A user row is mapped (and deduplicated when users
     * merge); an organization row is not carried over.
     *
     * @return \Generator<int, array<string, mixed>>
     */
    protected function authorityRows(): \Generator
    {
        foreach ($this->bundle->rows('authorities') as $row) {
            unset($row['id']);
            if (($row['authoritable_user_org_type'] ?? null) !== MigrateSchema::USER_TABLE) {
                $this->dropped['authorities_org'] = ($this->dropped['authorities_org'] ?? 0) + 1;
                continue;
            }

            $row['parent_type'] = $this->tableMap[$row['parent_type']] ?? $row['parent_type'];
            if ($this->isSkippedParent($row['parent_type'], $row['parent_id'])) {
                continue;
            }
            $row['parent_id'] = $this->mapSharedId($row['parent_type'], $row['parent_id']);
            $row['authoritable_target_id'] = $this->mapUser($row['authoritable_target_id']);
            foreach (['created_user_id', 'updated_user_id'] as $column) {
                if (array_key_exists($column, $row)) {
                    $row[$column] = $this->mapUserOrNull($row[$column]);
                }
            }

            $key = implode('|', [$row['parent_type'], $row['parent_id'], $row['authoritable_type'], $row['authoritable_user_org_type'], $row['authoritable_target_id']]);
            if (isset($this->seen['authorities'][$key])) {
                $this->dropped['authorities'] = ($this->dropped['authorities'] ?? 0) + 1;
                continue;
            }
            $this->seen['authorities'][$key] = true;

            yield $this->only('authorities', $row, $this->columnsOf(MigrateSchema::authoritableTable()));
        }
    }

    /**
     * Keep only the columns the target table has. A column the bundle has and
     * the table has not is an error: dropping it would lose data silently.
     *
     * @param string $dataset
     * @param array<string, mixed> $row
     * @param array<int, string> $columns
     * @return array<string, mixed>
     */
    protected function only(string $dataset, array $row, array $columns): array
    {
        $unknown = array_diff(array_keys($row), $columns);
        if (!empty($unknown) && !isset($this->unknownKeys[$dataset])) {
            $this->unknownKeys[$dataset] = true;
            $this->errors[] = PortalDefinition::trans('migrate.msg.cols_unknown', ['dataset' => strval($dataset), 'list' => implode(', ', $unknown)]);
        }

        return array_intersect_key($row, array_flip($columns));
    }

    /**
     * @param string $table
     * @return array<int, string>
     */
    protected function columnsOf(string $table): array
    {
        return $this->tableColumns[$table] = $this->tableColumns[$table] ?? array_map('strtolower', Schema::getColumnListing($table));
    }

    /**
     * @param string $tableName
     * @param string $columnName
     * @return int
     * @throws MigrateException
     */
    protected function columnId(string $tableName, string $columnName): int
    {
        $key = $tableName . '.' . $columnName;
        if (!isset($this->columnIds[$key])) {
            $id = DB::table('custom_columns')
                ->join('custom_tables', 'custom_tables.id', '=', 'custom_columns.custom_table_id')
                ->where('custom_tables.table_name', $tableName)
                ->where('custom_columns.column_name', $columnName)
                ->value('custom_columns.id');
            if ($id === null) {
                throw new MigrateException(PortalDefinition::trans('migrate.msg.file_col', ['key' => strval($key)]));
            }
            $this->columnIds[$key] = intval($id);
        }

        return $this->columnIds[$key];
    }

    /**
     * @param array<string, mixed> $row a comment row
     * @return void
     */
    protected function noteMention(array $row): void
    {
        if (empty($this->mentionCodes)) {
            return;
        }
        $value = json_decode(strval($row['value'] ?? ''), true);
        $text = is_array($value) ? strval($value['comment_detail'] ?? '') : '';
        foreach ($this->mentionCodes as $code) {
            if (strpos($text, '@' . $code) !== false) {
                $this->mentionRows++;

                return;
            }
        }
    }

    // ---- writing --------------------------------------------------------

    /**
     * @return void
     */
    protected function write(): void
    {
        $this->errors = [];
        $this->copiedPaths = [];

        try {
            DB::transaction(function () {
                $this->pass(true);
                $this->copyFiles();
            });
        } catch (\Throwable $e) {
            $this->removeCopiedFiles();
            if ($e instanceof MigrateException) {
                $this->errors[] = $e->getMessage();
            } else {
                Log::error('pm_portal migrate import failed: ' . $e->getMessage(), ['exception' => $e]);
                $this->errors[] = PortalDefinition::trans('migrate.msg.rolled_back');
            }
        }

        // a failed run left nothing behind: report it as not executed
        if (!empty($this->errors)) {
            $this->counts = [];
        }
    }

    /**
     * @return void
     */
    protected function copyFiles(): void
    {
        $disk = $this->disk();
        foreach ($this->bundle->rows('files') as $row) {
            $path = Bundle::diskPath($row);
            if ($path === null || !$this->diskPathAllowed($path)) {
                throw new MigrateException(PortalDefinition::trans('migrate.msg.bad_file_rows', ['count' => '1']));
            }
            $source = $this->bundle->fileSource($row['uuid']);
            if ($source === null) {
                continue;
            }
            $stream = fopen($source, 'rb');
            try {
                $disk->writeStream($path, $stream);
                $this->copiedPaths[] = $path;
            } finally {
                if (is_resource($stream)) {
                    fclose($stream);
                }
            }
        }
    }

    protected function removeCopiedFiles(): void
    {
        $disk = $this->disk();
        foreach ($this->copiedPaths as $path) {
            try {
                $disk->delete($path);
            } catch (\Throwable $e) {
                Log::warning('pm_portal migrate could not remove a copied file: ' . $path);
            }
        }
        $this->copiedPaths = [];
    }

    // ---- the report -------------------------------------------------------

    /**
     * @return void
     */
    protected function addPassWarnings(): void
    {
        if ($this->mentionRows > 0) {
            $this->warnings[] = PortalDefinition::trans('migrate.msg.mentions', ['count' => strval($this->mentionRows)]);
        }
        if (!empty($this->dropped['stars'])) {
            $this->info[] = PortalDefinition::trans('migrate.msg.stars_dropped', ['count' => strval($this->dropped['stars'])]);
        }
        if (!empty($this->dropped['authorities'])) {
            $this->info[] = PortalDefinition::trans('migrate.msg.authorities_dropped', ['count' => strval($this->dropped['authorities'])]);
        }
        if (!empty($this->dropped['authorities_org'])) {
            $this->warnings[] = PortalDefinition::trans('migrate.msg.authorities_org', ['count' => strval($this->dropped['authorities_org'])]);
        }

        $odd = [];
        foreach ((array)($this->manifest['revision_keys'] ?? []) as $key => $count) {
            if (!in_array($key, static::KNOWN_REVISION_KEYS, true)) {
                $odd[] = "{$key}({$count})";
            }
        }
        if (!empty($odd)) {
            $this->warnings[] = PortalDefinition::trans('migrate.msg.revisions_odd', ['list' => implode(', ', $odd)]);
        }
    }

    /**
     * @param bool $execute
     * @return array<string, mixed>
     */
    protected function report(bool $execute): array
    {
        $users = [];
        foreach ((array)($this->manifest['users'] ?? []) as $id => $info) {
            $users[] = [
                'id' => strval($id),
                'user_code' => $info['user_code'] ?? null,
                'user_name' => $info['user_name'] ?? null,
                'mapped' => $this->userTargetCodes[strval($id)] ?? null,
            ];
        }

        $ok = empty($this->errors);

        return [
            'ok' => $ok,
            'executed' => $execute && $ok,
            'errors' => $this->errors,
            'warnings' => $this->warnings,
            'info' => $this->info,
            'counts' => $this->counts,
            'users' => $users,
            'projects' => (array)($this->manifest['projects'] ?? []),
        ];
    }

    protected function exmentVersion(): ?string
    {
        try {
            return strval(\Exment::getExmentCurrentVersion());
        } catch (\Throwable $e) {
            return null;
        }
    }
}
