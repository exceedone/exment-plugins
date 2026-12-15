<?php

namespace App\Plugins\ExmentPM;

/**
 * The LIMIT and OFFSET of a query, taken off.
 *
 * They are properties of the query builder (Illuminate\Database\Query\Builder). An Eloquent builder
 * holds one inside and has no such properties: "$eloquent->limit = null" only made a new property on
 * the Eloquent builder (deprecated since PHP 8.2) and the query kept its LIMIT and OFFSET.
 */
class PortalQueryLimit
{
    /**
     * @template T of \Illuminate\Database\Query\Builder|\Illuminate\Database\Eloquent\Builder
     * @param T $query changed in place (clone it first to keep the one given)
     * @return T
     */
    public static function clear($query)
    {
        $base = $query instanceof \Illuminate\Database\Eloquent\Builder ? $query->getQuery() : $query;
        $base->limit = null;
        $base->offset = null;

        return $query;
    }
}
