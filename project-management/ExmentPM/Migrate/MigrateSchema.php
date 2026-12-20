<?php

namespace App\Plugins\ExmentPM\Migrate;

use App\Plugins\ExmentPM\PortalDefinition;
use Exceedone\Exment\Model\CustomValueAuthoritable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Data migration, originally written by TTM as the separate PmMigrate plugin
 * and folded into PmPortal in 1.2.0.
 *
 * What the two ends of a migration must agree on: which Exment tables the
 * portal uses, which of their columns hold user ids, and which columns can be
 * written to.
 *
 * Reads Exment's own metadata tables with plain queries; only the table names
 * come from the portal itself (PortalDefinition::config()).
 */
class MigrateSchema
{
    /**
     * The roles a bundle carries, with the names the template ships. The
     * names an install really uses (they gain a prefix when a table of that
     * name already existed) come from PortalDefinition::config().
     */
    const ROLE_DEFAULTS = [
        'project_table' => 'project',
        'issue_table' => 'pm_issue',
        'wiki_table' => 'pm_wiki',
        'milestone_table' => 'task_milestone',
        'category_table' => 'task_category',
        'status_table' => 'pm_status',
        'issue_type_table' => 'pm_issue_type',
        'priority_table' => 'pm_priority',
        'resolution_table' => 'pm_resolution',
        'related_table' => 'pm_related_issue',
    ];

    /** Roles whose rows are exported whole or per project and shared by projects. */
    const MASTER_ROLES = ['status_table', 'issue_type_table', 'priority_table', 'resolution_table'];

    const COMMENT_TABLE = 'comment';
    const DOCUMENT_TABLE = 'document';
    const USER_TABLE = 'user';
    const ORGANIZATION_TABLE = 'organization';

    const STARS_TABLE = 'exment_stars';

    /** @var array<string, array<string, mixed>> */
    private static $described = [];

    /**
     * @return void
     */
    public static function forget(): void
    {
        static::$described = [];
    }

    /**
     * @throws MigrateException when the connection is neither MySQL nor MariaDB
     */
    public static function assertSupportedDriver(): void
    {
        // Rows are inserted with their own ids and read back as JSON text: both are
        // done the MySQL way, and the generated index columns are told apart by
        // Exment's MySQL schema helper. Exment runs a MariaDB install under its own
        // "mariadb" driver name, with the same SQL.
        $driver = DB::connection()->getDriverName();
        if (!in_array($driver, ['mysql', 'mariadb'], true)) {
            throw new MigrateException(PortalDefinition::trans('migrate.msg.mysql_only', ['driver' => strval($driver)]));
        }
    }

    /**
     * Columns of a value table that Exment's storage keeps from the JSON "value" (Exment 8.0: the typed
     * column of each column, pcol_<suuid>, and value_original). They are named after the column ids of the
     * site, so they are neither exported nor read from a bundle: the import fills them from the JSON.
     */
    const STORAGE_COLUMN_PREFIX = 'pcol_';
    const STORAGE_VALUE_ORIGINAL = 'value_original';

    /**
     * Why the rows of a table cannot be written now (Exment 8.0: its storage is being converted), or null.
     * A table on JSON or on typed columns can be written. Null on an Exment without the typed columns.
     *
     * @param int $tableId
     * @return string|null the storage mode and state of the table
     */
    public static function storageRefusal(int $tableId): ?string
    {
        $storage = '\\Exceedone\\Exment\\Services\\Storage\\TableStorage';
        $gate = '\\Exceedone\\Exment\\Services\\Storage\\StorageWriteGate';
        if (!class_exists($storage) || !class_exists($gate) || !$storage::installed()) {
            return null;
        }
        $table = \Exceedone\Exment\Model\CustomTable::getEloquent($tableId);
        if ($table === null) {
            return null;
        }
        $fresh = $storage::fresh($tableId);
        try {
            $gate::classify($fresh, $table);
        } catch (\Throwable $e) {
            // StorageConversionException: a write is refused in this state
            return $fresh->mode() . ' / ' . $fresh->state();
        }

        return null;
    }

    /**
     * How the rows written into a table get their typed columns, for a write inside the current transaction.
     *
     * The import writes the JSON "value" of each row straight into the table. On a table whose values are
     * also kept in typed columns (Exment 8.0), the typed columns and value_original of each row are made
     * from that JSON by Exment's own projection, the one a save and the conversion of a table use, and
     * written in the same INSERT. The storage row of the table is locked as every write of Exment locks it,
     * so its storage cannot change before the transaction ends.
     *
     * @param int $tableId
     * @return \Closure|null (array $row): array the row with its typed columns; null: a JSON table (or an
     *                       Exment without the typed columns), the row is written as it is
     * @throws \Throwable when the table is being converted (the write is refused, the transaction undone)
     */
    public static function storageProjector(int $tableId): ?\Closure
    {
        $gate = '\\Exceedone\\Exment\\Services\\Storage\\StorageWriteGate';
        $storage = '\\Exceedone\\Exment\\Services\\Storage\\TableStorage';
        $converter = '\\Exceedone\\Exment\\Services\\Storage\\CellConverter';
        if (!class_exists($gate) || !class_exists($storage) || !class_exists($converter) || !$storage::installed()) {
            return null;
        }
        $table = \Exceedone\Exment\Model\CustomTable::getEloquent($tableId);
        if ($table === null) {
            return null;
        }
        // StorageWriteGate::DUAL_WRITE: the typed columns are written with the JSON;
        // StorageWriteGate::SHADOW_FREE: the typed columns are written and the JSON keeps no copy of them
        $mode = $gate::classify($gate::lock($table), $table);
        if ($mode === 'shadow_free') {
            return static::shadowFreeProjector($table);
        }
        if ($mode !== 'dual_write') {
            return null;
        }

        return static::compiledProjector($table);
    }

    /**
     * The row as Exment writes it into a table whose JSON "value" keeps no copy of the single-valued columns (Exment
     * 8.0, physical-only: StorageBulkWrite::insertRows): the typed columns and value_original made by Exment's own
     * projection, and the JSON without the single-valued columns that have a typed column. Written as the JSON of the
     * bundle, every value of such a row would be left out of its typed columns, and the reads of Exment (which read
     * the typed columns of such a table) would see the row empty.
     *
     * Projection::of for each row (not the compiled projector): on a table without the copy the typed columns are the
     * only place of a value, so each cell goes through exactly what a save of Exment does with it (a text whose JSON is
     * null included).
     *
     * @param \Exceedone\Exment\Model\CustomTable $table
     * @return \Closure (array $row): array
     */
    protected static function shadowFreeProjector($table): \Closure
    {
        $projection = '\\Exceedone\\Exment\\Services\\Storage\\Projection';
        if (!class_exists($projection) || !method_exists($projection, 'withoutTyped') || !method_exists($projection, 'encodeObject')) {
            // an Exment that writes rows without the copy has these; without them nothing could be written right
            throw new MigrateException('The table ' . strval($table->table_name) . ' keeps no JSON copy of its values and this Exment cannot write such rows.');
        }

        return function (array $row) use ($table, $projection): array {
            $json = $projection::decode($row['value'] ?? null);
            $projected = $projection::of($table, $json);
            foreach ($projected->typed() as $pcol => $typed) {
                $row[$pcol] = $typed;
            }
            $original = $projected->original();
            $row[static::STORAGE_VALUE_ORIGINAL] = empty($original) ? null : json_encode($original);
            $row['value'] = $projection::encodeObject($projection::withoutTyped($table, $json));

            return $row;
        };
    }

    /**
     * Whether the rows of a table may have no JSON copy of the single-valued columns (Exment 8.0: a table on typed
     * columns only, or one whose copy is being taken out). Their "value" then has to be completed from the typed
     * columns before it is read (completeRow). False on an Exment without the typed columns.
     *
     * @param int $tableId
     * @return bool
     */
    public static function lacksCopy(int $tableId): bool
    {
        $rows = '\\Exceedone\\Exment\\Services\\Storage\\ShadowFreeRows';
        if (!class_exists($rows) || !method_exists($rows, 'lackCopy')) {
            return false;
        }
        $table = \Exceedone\Exment\Model\CustomTable::getEloquent($tableId);

        return $table !== null && $rows::lackCopy($table);
    }

    /**
     * A row read with the readColumns (or valueColumns) of describe(), as it would be on a table that keeps the JSON
     * copy: on a table without the copy its "value" completed from its typed columns and value_original (in their
     * stored form: an encrypted column stays encrypted, as in the copy), and those columns taken out of the row (they
     * are made again by the import, from the JSON, on the site it goes to). Every other row as it is.
     *
     * @param array<string, mixed> $desc describe()
     * @param array<string, mixed>|object $row
     * @return array<string, mixed>
     */
    public static function completeRow(array $desc, $row): array
    {
        $row = (array)$row;
        if (empty($desc['lacksCopy'])) {
            return $row;
        }
        $rows = '\\Exceedone\\Exment\\Services\\Storage\\ShadowFreeRows';
        $table = \Exceedone\Exment\Model\CustomTable::getEloquent(intval($desc['id']));
        if ($table !== null && array_key_exists(static::STORAGE_VALUE_ORIGINAL, $row)) {
            $value = $rows::storedValue($table, $row);
            $row['value'] = $value === null ? null : json_encode($value, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        }
        foreach (array_keys($row) as $column) {
            if (static::isStorageColumn(strtolower(strval($column)))) {
                unset($row[$column]);
            }
        }

        return $row;
    }

    /**
     * The key of one column of a table in a query on its value table (DB::table(...)->where($key, ...)): Exment's
     * ValueKey where there is one (the typed column on a table without the JSON copy, the JSON path otherwise), the JSON
     * path on an older Exment.
     *
     * @param string $tableName
     * @param string $column
     * @return string|\Illuminate\Database\Query\Expression
     */
    public static function valueKey(string $tableName, string $column)
    {
        $valueKey = '\\Exceedone\\Exment\\Services\\Storage\\ValueKey';
        if (class_exists($valueKey)) {
            return $valueKey::of($tableName, $column);
        }

        return DB::raw("json_unquote(json_extract(`value`, '$.\"" . str_replace(['\\', '"', "'"], '', $column) . "\"'))");
    }

    /**
     * Exment's projection of a row (Projection::of: for each single-valued column with a typed column, the typed value
     * of the JSON, and value_original for the cells the typed column cannot hold as they are), with what depends on
     * the table only worked out once: which columns have a typed column, its name and its type. Projection::of works
     * it out again for each row (the options of every column decoded, the name checked), which made an import of
     * thousands of rows half again as slow as into a JSON table. Each cell is still converted by Exment
     * (CellConverter::convertAs), so the values are the same; install-smoke compares them with Projection::of.
     *
     * @param \Exceedone\Exment\Model\CustomTable $table
     * @return \Closure (array $row): array
     */
    protected static function compiledProjector($table): \Closure
    {
        $typeClass = '\\Exceedone\\Exment\\Services\\Storage\\PhysicalColumnType';
        $naming = '\\Exceedone\\Exment\\Services\\Storage\\PhysicalNaming';
        $converter = '\\Exceedone\\Exment\\Services\\Storage\\CellConverter';
        $cells = [];
        foreach ($table->custom_columns_cache as $column) {
            $type = $typeClass::of($column);
            if ($type !== null) {
                $cells[] = [$naming::stagingColumn($column), strval($column->column_name), strval($type)];
            }
        }

        return function (array $row) use ($cells, $converter): array {
            $json = json_decode(strval($row['value'] ?? ''), true);
            $json = is_array($json) ? $json : [];
            $original = [];
            foreach ($cells as [$pcol, $name, $type]) {
                $value = $json[$name] ?? null;
                if ($value === null) {
                    $row[$pcol] = null;
                    continue;
                }
                $cell = $converter::convertAs($type, $value);
                $row[$pcol] = $cell->typed();
                if (!$cell->isLossless()) {
                    $original[$name] = $value;
                }
            }
            $row[static::STORAGE_VALUE_ORIGINAL] = empty($original) ? null : json_encode($original);

            return $row;
        };
    }

    /**
     * Whether a column of a value table is kept by Exment's storage from the JSON (see STORAGE_COLUMN_PREFIX).
     *
     * @param string $column lower case
     * @return bool
     */
    public static function isStorageColumn(string $column): bool
    {
        return $column === static::STORAGE_VALUE_ORIGINAL || strpos($column, static::STORAGE_COLUMN_PREFIX) === 0;
    }

    /**
     * role => the table_name this install uses.
     *
     * @return array<string, string>
     */
    public static function roles(): array
    {
        // Now that this code runs inside the portal it asks the portal: the
        // same answer the separate plugin read out of the plugin row, plus a
        // deployment override in config('exment.pmportal') that the plugin
        // row never saw, so both ends name the tables the screens really use.
        $config = PortalDefinition::config();

        $roles = [];
        foreach (static::ROLE_DEFAULTS as $role => $default) {
            $name = $config[$role] ?? null;
            $roles[$role] = is_string($name) && $name !== '' ? $name : $default;
        }

        return $roles;
    }

    /**
     * Everything the migration needs to know about one custom table.
     *
     * @param string $tableName
     * @return array<string, mixed>
     * @throws MigrateException when the table is not defined here
     */
    public static function describe(string $tableName): array
    {
        if (isset(static::$described[$tableName])) {
            return static::$described[$tableName];
        }

        $table = DB::table('custom_tables')->where('table_name', $tableName)->first();
        if (!$table) {
            throw new MigrateException(PortalDefinition::trans('migrate.msg.table_missing', ['table' => strval($tableName)]));
        }

        $physical = 'exm__' . $table->suuid;
        if (!Schema::hasTable($physical)) {
            throw new MigrateException(PortalDefinition::trans('migrate.msg.data_table_missing', ['table' => strval($tableName)]));
        }

        $userTableId = DB::table('custom_tables')->where('table_name', static::USER_TABLE)->value('id');
        $orgTableId = DB::table('custom_tables')->where('table_name', static::ORGANIZATION_TABLE)->value('id');

        $columns = [];
        $userColumns = [];
        $orgColumns = [];
        $selectColumns = [];
        foreach (DB::table('custom_columns')->where('custom_table_id', $table->id)->orderBy('id')->get() as $column) {
            $options = json_decode(strval($column->options), true);
            $options = is_array($options) ? $options : [];
            $target = $options['select_target_table'] ?? null;
            $columns[] = $column->column_name;

            if ($column->column_type === 'user' || ($column->column_type === 'select_table' && static::sameId($target, $userTableId))) {
                $userColumns[] = $column->column_name;
            } elseif ($column->column_type === 'organization' || ($column->column_type === 'select_table' && static::sameId($target, $orgTableId))) {
                $orgColumns[] = $column->column_name;
            } elseif ($column->column_type === 'select_table' && $target !== null && $target !== '') {
                $selectColumns[$column->column_name] = intval($target);
            }
        }

        // columns that can be written: the generated index columns cannot, and the typed columns of
        // Exment 8.0 are made from the JSON by the import (storageProjector)
        $dataColumns = [];
        foreach (Schema::getColumnDefinitions($physical) as $definition) {
            $name = strtolower($definition['column_name']);
            if (!boolval($definition['virtual']) && !static::isStorageColumn($name)) {
                $dataColumns[] = $name;
            }
        }

        // what is read with "value": on a table without the JSON copy of the single-valued columns (Exment 8.0) also
        // its typed columns and value_original, from which completeRow() makes the whole "value" again
        $lacksCopy = static::lacksCopy(intval($table->id));
        $valueColumns = ['value'];
        if ($lacksCopy) {
            $rows = '\\Exceedone\\Exment\\Services\\Storage\\ShadowFreeRows';
            $valueColumns = $rows::valueColumns(\Exceedone\Exment\Model\CustomTable::getEloquent(intval($table->id)), $physical);
        }
        $readColumns = array_values(array_unique(array_merge($dataColumns, array_diff($valueColumns, ['value']))));

        return static::$described[$tableName] = [
            'id' => intval($table->id),
            'table_name' => $tableName,
            'suuid' => $table->suuid,
            'physical' => $physical,
            'columns' => $columns,
            'dataColumns' => $dataColumns,
            // the columns to read a whole row with (dataColumns, and the typed columns when the table lacks the copy),
            // and those to read its "value" with; the rows read go through completeRow()
            'lacksCopy' => $lacksCopy,
            'readColumns' => $readColumns,
            'valueColumns' => $valueColumns,
            'userColumns' => $userColumns,
            'orgColumns' => $orgColumns,
            // column_name => id of the table it points to
            'selectColumns' => $selectColumns,
        ];
    }

    /**
     * Tables that hold the parent side of a one-to-many relation to this one.
     *
     * @param int $childTableId
     * @return array<int, int> parent table ids
     */
    public static function parentTableIds(int $childTableId): array
    {
        return DB::table('custom_relations')
            ->where('child_custom_table_id', $childTableId)
            ->pluck('parent_custom_table_id')
            ->map(function ($id) {
                return intval($id);
            })->all();
    }

    /**
     * column id => [table_name, column_name], for every custom column.
     *
     * @return array<int, array{0: string, 1: string}>
     */
    public static function columnRefs(): array
    {
        $refs = [];
        $rows = DB::table('custom_columns')
            ->join('custom_tables', 'custom_tables.id', '=', 'custom_columns.custom_table_id')
            ->get(['custom_columns.id as id', 'custom_tables.table_name as table_name', 'custom_columns.column_name as column_name']);
        foreach ($rows as $row) {
            $refs[intval($row->id)] = [$row->table_name, $row->column_name];
        }

        return $refs;
    }

    /**
     * @return string the table of the per-record permissions
     */
    public static function authoritableTable(): string
    {
        return CustomValueAuthoritable::getTableName();
    }

    /**
     * @param mixed $a
     * @param mixed $b
     * @return bool
     */
    private static function sameId($a, $b): bool
    {
        return $a !== null && $a !== '' && $b !== null && strval($a) === strval($b);
    }
}
