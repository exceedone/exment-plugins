<?php

namespace App\Plugins\ExmentGroupware;

/**
 * The SQL key of a single-valued column of an Exment table, for where and order by.
 *
 * Exment 8.0: the typed column when the table keeps no JSON copy of its single values
 * (physical-only), else the JSON path (ValueKey::of). Older versions: the JSON path
 * `value-><column>`, as before.
 */
class ValueKeys
{
    /**
     * @param \Exceedone\Exment\Model\CustomTable|string $table the table or its name
     */
    public static function key($table, string $column): string
    {
        if (class_exists(\Exceedone\Exment\Services\Storage\ValueKey::class)) {
            return \Exceedone\Exment\Services\Storage\ValueKey::of($table, $column);
        }

        return 'value->' . $column;
    }
}
