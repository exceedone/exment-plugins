<?php

namespace App\Plugins\ExmentGroupware;

use Illuminate\Support\Facades\DB;

/**
 * The parts of a query that MySQL / MariaDB and SQL Server do in different ways.
 */
class GwDb
{
    public static function isSqlServer(): bool
    {
        return DB::connection()->getDriverName() === 'sqlsrv';
    }

    /**
     * Insert a row, unless a unique index has it already. As insertOrIgnore(), which SQL Server does not have
     * (it throws): there an ordinary insert, and only the error of the unique index is passed over.
     *
     * @param array<string, mixed> $row
     * @return int 1 written, 0 there already
     */
    public static function insertIgnore(string $table, array $row): int
    {
        if (!static::isSqlServer()) {
            return intval(DB::table($table)->insertOrIgnore($row));
        }
        try {
            DB::table($table)->insert($row);

            return 1;
        } catch (\Illuminate\Database\QueryException $e) {
            // 2601: a unique index, 2627: a unique constraint
            if (!in_array(intval($e->errorInfo[1] ?? 0), [2601, 2627], true)) {
                throw $e;
            }

            return 0;
        }
    }

    /**
     * A list of ids in the parts one statement can take: SQL Server takes 2,100 values at most, and the others the
     * whole list at once.
     *
     * @param array<int, mixed> $ids
     * @return array<int, array<int, mixed>>
     */
    public static function parts(array $ids): array
    {
        return static::isSqlServer() ? array_chunk($ids, 1000) : [$ids];
    }

    /**
     * The order that puts the rows without a value first (0) and the ones with it after (1).
     */
    public static function withValueLast(string $column): string
    {
        return static::isSqlServer() ? 'CASE WHEN ' . $column . ' IS NULL THEN 0 ELSE 1 END' : $column . ' is not null';
    }

    /**
     * The order that puts the rows without a value after the ones with it.
     */
    public static function withoutValueLast(string $column): string
    {
        return static::isSqlServer() ? 'CASE WHEN ' . $column . ' IS NULL THEN 1 ELSE 0 END' : $column . ' is null';
    }
}
