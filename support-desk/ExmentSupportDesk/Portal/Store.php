<?php

namespace App\Plugins\ExmentSupportDesk\Portal;

use App\Plugins\ExmentSupportDesk\Its;
use App\Plugins\ExmentSupportDesk\Tickets;
use Exceedone\Exment\Model\CustomValue;
use Exceedone\Exment\Model\CustomValueModelScope;
use Illuminate\Support\Facades\Cache;

/**
 * Reading and writing the tables of the portal. The public pages have no user, so the
 * scope of the permissions is left out here; who may come this far is asked before
 * (PortalController::door, Manage::door).
 */
class Store
{
    public static function ready(): bool
    {
        foreach ([Its::T_PRODUCT, Its::T_QUOTE, Its::T_LICENSE, Its::T_MAINTENANCE] as $name) {
            if (Its::table($name) === null) {
                return false;
            }
        }

        return hasTable(Links::TABLE);
    }

    public static function query(string $table)
    {
        return Its::table($table)->getValueModel()->query()->withoutGlobalScope(CustomValueModelScope::class);
    }

    public static function find(string $table, $id): ?CustomValue
    {
        $row = ctype_digit(strval($id)) ? static::query($table)->find(intval($id)) : null;

        return $row instanceof CustomValue ? $row : null;
    }

    /** @param array<string, mixed> $values */
    public static function create(string $table, array $values): CustomValue
    {
        $row = Its::table($table)->getValueModel();
        $row->setValue($values);
        $row->save();

        return static::find($table, $row->id) ?? $row;
    }

    /** @param array<string, mixed> $values */
    public static function update(CustomValue $row, array $values): void
    {
        $row->setValue($values);
        $row->save();
    }

    /**
     * The products in use, in their order: id => values.
     *
     * @param string|null $for for_inquiry | for_quote | for_trial | for_maintenance
     * @return array<int, array<string, mixed>>
     */
    public static function products(?string $for = null): array
    {
        $out = [];
        foreach (static::query(Its::T_PRODUCT)->orderBy('id')->limit(500)->get() as $row) {
            $v = (array) $row->value;
            if (!boolval($v['active'] ?? '1') || ($for !== null && !boolval($v[$for] ?? '0'))) {
                continue;
            }
            $out[intval($row->id)] = $v;
        }
        uasort($out, function ($a, $b) {
            return intval($a['display_order'] ?? 0) <=> intval($b['display_order'] ?? 0);
        });

        return $out;
    }

    /**
     * Run $fn alone with the next number of a column, as "Q202612-0001". $fn saves it, so
     * two requests at the same moment do not get the same one.
     *
     * @template T
     * @param callable(string): T $fn
     * @return T
     */
    public static function withNumber(string $table, string $column, string $prefix, callable $fn)
    {
        return Cache::lock('sd_portal_no_' . $prefix, 30)->block(10, function () use ($table, $column, $prefix, $fn) {
            $head = $prefix . date('Ym') . '-';
            // trashed rows too: a number is not given twice
            $last = static::query($table)->withTrashed()->where(Its::key($table, $column), 'like', $head . '%')->get(Its::valueSelect($table, ['value']))
                ->map(function ($row) use ($column, $head) {
                    return intval(substr(strval(array_get($row->value, $column)), strlen($head)));
                })->max();

            return $fn($head . sprintf('%04d', intval($last) + 1));
        });
    }

    /** The first box of a kind (Queue::KINDS), for the tickets of the public pages. */
    public static function box(string $kind): ?string
    {
        foreach (Tickets::boxes() as $id => $box) {
            if (($box['kind'] ?? '') === $kind) {
                return strval($id);
            }
        }

        return null;
    }

    /** @return array<int, array<string, mixed>> */
    public static function lines(CustomValue $quote): array
    {
        $lines = json_decode(strval(array_get($quote->value, 'lines')), true);

        return is_array($lines) ? $lines : [];
    }
}
