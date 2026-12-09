<?php

namespace App\Plugins\ExmentPM;

/**
 * Exment 7.4's hybrid storage: a value table may keep plain (typed) columns beside its JSON
 * `value`, named pcol_<suuid>, with value_original. Exment writes them together when a row is
 * saved through its model, so ExmentPM never edits such a row's JSON with SQL, and leaves its
 * reading of such a row to Exment.
 */
class PlainColumns
{
    /**
     * Whether a value table has plain columns, from its column names.
     *
     * @param array<int, string> $columns
     */
    public static function has(array $columns): bool
    {
        foreach ($columns as $c) {
            if ($c === 'value_original' || strpos(strval($c), 'pcol_') === 0) {
                return true;
            }
        }

        return false;
    }
}
