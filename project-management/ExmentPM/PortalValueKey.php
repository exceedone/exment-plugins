<?php

namespace App\Plugins\ExmentPM;

use Exceedone\Exment\Model\CustomColumn;
use Exceedone\Exment\Model\CustomTable;

/**
 * Where ExmentPM reads one value of a column in SQL.
 *
 * Exment 8.0 may keep a table without the JSON copy of its single-valued columns (physical-only): their values are
 * only in the typed columns pcol_<suuid>, and `value-><column>`, JSON_EXTRACT(value, ...) and the search index
 * column column_<suuid> (made from the JSON) are NULL for every row. Exment tells the key to use (ValueKey,
 * ShadowlessQuery); on a table with the copy, and on an Exment without these classes, the keys are the ones
 * ExmentPM wrote before (`value-><column>`, the JSON path).
 */
class PortalValueKey
{
    const VALUE_KEY = '\\Exceedone\\Exment\\Services\\Storage\\ValueKey';
    const SHADOWLESS = '\\Exceedone\\Exment\\Services\\Storage\\ShadowlessQuery';

    /**
     * The key of a column's value for the query builder (where / whereIn / orderBy): `value-><column>`, or the typed
     * column on a table without the JSON copy.
     *
     * @param CustomTable|string|null $table the table or its name
     * @param string $column the column name (a key of the JSON that is not a column stays `value-><key>`)
     * @param string|null $qualifier the table name or alias written in front
     */
    public static function key($table, string $column, ?string $qualifier = null): string
    {
        $custom_column = static::column($table, $column);
        $class = static::VALUE_KEY;
        if (isset($custom_column) && class_exists($class)) {
            try {
                // ValueKey::VALUE ('value'): the stored value, as the JSON path reads it
                return $class::of($custom_column->custom_table_cache ?? $table, $custom_column, 'value', $qualifier);
            } catch (\Throwable $e) {
                // an Exment whose ValueKey takes other arguments: the JSON path, as before
            }
        }

        return (isset($qualifier) ? $qualifier . '.' : '') . 'value->' . $column;
    }

    /**
     * The value of a column as an SQL expression (for selectRaw / whereRaw / orderByRaw): the unquoted JSON text,
     * or the typed column on a table without the JSON copy.
     *
     * @param CustomTable|string|null $table
     * @param string $column the column name: letters, digits and _ only (null for any other)
     * @param string|null $qualifier the table name or alias written in front
     * @param bool $unquote false: JSON_EXTRACT without JSON_UNQUOTE (the JSON value; the typed column is the same)
     */
    public static function sql($table, string $column, ?string $qualifier = null, bool $unquote = true): ?string
    {
        if (preg_match('/^[A-Za-z0-9_]+$/', $column) !== 1) {
            return null;
        }
        $typed = static::typed($table, $column);
        if ($typed !== null) {
            return static::wrap($typed, $qualifier);
        }
        $json = 'JSON_EXTRACT(' . static::wrap('value', $qualifier) . ", '$.\"" . $column . "\"')";

        return $unquote ? 'JSON_UNQUOTE(' . $json . ')' : $json;
    }

    /**
     * The typed column of a column on a table without the JSON copy (pcol_<suuid>, maybe with a COLLATE suffix), or
     * null: a table with the copy, a multi-valued column, not a column, or an Exment without physical-only tables.
     *
     * @param CustomTable|string|null $table
     */
    public static function typed($table, string $column): ?string
    {
        $class = static::SHADOWLESS;
        if (!class_exists($class)) {
            return null;
        }
        $custom_column = static::column($table, $column);
        if (!isset($custom_column)) {
            return null;
        }
        try {
            return $class::key($custom_column);
        } catch (\Throwable $e) {
            return null;
        }
    }

    /**
     * Whether the rows of the table keep no JSON copy of their single-valued columns.
     *
     * @param CustomTable|string|null $table
     */
    public static function lacksCopy($table): bool
    {
        $class = static::SHADOWLESS;
        $custom_table = $table instanceof CustomTable ? $table : (is_string($table) && $table !== '' ? CustomTable::getEloquent($table) : null);
        if (!class_exists($class) || !isset($custom_table)) {
            return false;
        }
        try {
            return (bool) $class::appliesTo($custom_table);
        } catch (\Throwable $e) {
            return false;
        }
    }

    /**
     * The columns to select with `value` so that the model reads every value of a partial select (['id', 'value']):
     * on a table without the JSON copy the typed columns and value_original too; else none.
     *
     * @param CustomTable|string|null $table
     * @param string|null $qualifier
     * @return array<int, string>
     */
    public static function valueSelect($table, ?string $qualifier = null): array
    {
        $class = static::SHADOWLESS;
        $custom_table = $table instanceof CustomTable ? $table : (is_string($table) && $table !== '' ? CustomTable::getEloquent($table) : null);
        if (!class_exists($class) || !isset($custom_table) || !method_exists($class, 'valueSelectColumns')) {
            return [];
        }

        return $class::valueSelectColumns($custom_table, $qualifier);
    }

    /**
     * The value a row holds in the database (its original), as opposed to the one about to be written, during the
     * saving and saved events. On a table without the JSON copy (Exment 8.0) the single-valued columns are taken
     * from the typed columns the row was loaded with (in their stored form, as the JSON copy holds them).
     *
     * @return array<string, mixed>
     */
    public static function originalValue(\Exceedone\Exment\Model\CustomValue $model): array
    {
        if (!static::lacksCopy($model->custom_table)) {
            // a table with the JSON copy: as Exment reads the original
            $original = $model->getOriginal('value');
            $original = is_string($original) ? json_decode($original, true) : $original;

            return is_array($original) ? $original : [];
        }
        $raw = $model->getRawOriginal('value');
        $json = is_array($raw) ? $raw : json_decode(strval($raw), true);
        $json = is_array($json) ? $json : [];
        $class = '\\Exceedone\\Exment\\Services\\Storage\\PublicValueResolver';
        if (class_exists($class) && method_exists($class, 'withLoadedTyped')) {
            try {
                $completed = $class::withLoadedTyped($model, $json);
                if (is_array($completed)) {
                    return $completed;
                }
            } catch (\Throwable $e) {
                // as stored
            }
        }

        return $json;
    }

    /**
     * The key of a column for a query on its search index column, or null when it has none: its index column on a
     * table with the JSON copy, its typed column on a table without it (where the index column is NULL).
     */
    public static function indexKey(CustomColumn $column): ?string
    {
        if (!$column->index_enabled) {
            return null;
        }
        // getQueryKey: the index column, or the typed column on a table without the JSON copy (Exment 8.0)
        $key = $column->getQueryKey();

        return is_string($key) && $key !== '' ? $key : null;
    }

    /**
     * Whether a key is a typed column (pcol_<suuid>, Exment 8.0): a date or a number there is never '' (MySQL refuses
     * to compare a DATE with '' in strict mode, 1525), only NULL.
     */
    public static function isTypedKey(string $key): bool
    {
        return preg_match('/^(?:[`A-Za-z0-9_]+\.)?`?pcol_/', $key) === 1;
    }

    /**
     * SQL that a key holds no value: NULL or '' (a typed column: NULL only).
     */
    public static function emptySql(string $key): string
    {
        return static::isTypedKey($key) ? "($key IS NULL)" : "($key IS NULL OR $key = '')";
    }

    /**
     * The rows whose key holds a value: not NULL, and not '' (a typed column: not NULL only, see isTypedKey).
     *
     * @param \Illuminate\Database\Eloquent\Builder|\Illuminate\Database\Query\Builder $query
     * @return mixed the query
     */
    public static function whereFilled($query, string $key)
    {
        $query->whereNotNull($key);

        return static::isTypedKey($key) ? $query : $query->where($key, '<>', '');
    }

    /**
     * The rows whose key holds no value: NULL or '' (a typed column: NULL only).
     *
     * @param \Illuminate\Database\Eloquent\Builder|\Illuminate\Database\Query\Builder $query
     * @return mixed the query
     */
    public static function whereBlank($query, string $key)
    {
        return $query->where(function ($w) use ($key) {
            $w->whereNull($key);
            if (!static::isTypedKey($key)) {
                $w->orWhere($key, '');
            }
        });
    }

    /**
     * @param CustomTable|string|null $table
     */
    protected static function column($table, string $column): ?CustomColumn
    {
        if ($table === null || $table === '' || $column === '') {
            return null;
        }
        try {
            $custom_column = CustomColumn::getEloquent($column, $table);
        } catch (\Throwable $e) {
            return null;
        }

        return $custom_column instanceof CustomColumn ? $custom_column : null;
    }

    /**
     * A column name (maybe with a COLLATE suffix) quoted for raw SQL, with its qualifier.
     */
    public static function wrap(string $key, ?string $qualifier = null): string
    {
        $suffix = '';
        $at = stripos($key, ' COLLATE ');
        if ($at !== false) {
            $suffix = substr($key, $at);
            $key = substr($key, 0, $at);
        }
        $quote = function ($name) {
            return '`' . str_replace('`', '``', $name) . '`';
        };

        return (isset($qualifier) ? $quote($qualifier) . '.' : '') . $quote($key) . $suffix;
    }
}
