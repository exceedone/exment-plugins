<?php

namespace App\Plugins\ExmentGA;

use Exceedone\Exment\Model\CustomColumn;
use Exceedone\Exment\Model\CustomTable;
use Exceedone\Exment\Model\Plugin;

/**
 * What the screens share: the plugin row, the addresses, the names of its views and words, and
 * the tables the home reads (each only when it is there).
 */
class GA
{
    const PLUGIN_NAME = 'ExmentGA';

    /** The namespace of the words (Exment: "exment_" + snake_case of the plugin name). */
    const LANG = 'exment_exment_g_a::ga.';

    /** The contract pack (Exment 7.4) */
    const T_CONTRACT = 'legal_contract';

    /** The general affairs pack (Exment 7.4, Feature management): inspections, filings and renewals */
    const T_INSPECTION = 'general_inspection';
    const T_FILING = 'general_filing';

    /** The asset pack: the next maintenance (Exment 7.4), or the column ExmentAssets adds on 7.3 */
    const T_ASSET = 'asset_item';
    const ASSET_MAINTENANCE = 'next_maintenance';
    const ASSET_MAINTENANCE_OLD = 'maintenance_date';

    /** The column of the maintenance date of the assets that is there (null: none). */
    public static function assetMaintenanceColumn(): ?string
    {
        foreach ([static::ASSET_MAINTENANCE, static::ASSET_MAINTENANCE_OLD] as $name) {
            if (static::column(static::T_ASSET, $name) !== null) {
                return $name;
            }
        }

        return null;
    }

    /** @var Plugin|false|null */
    protected static $plugin = false;

    public static function plugin(): ?Plugin
    {
        if (static::$plugin === false) {
            static::$plugin = Plugin::where('plugin_name', static::PLUGIN_NAME)->first();
        }

        return static::$plugin ?: null;
    }

    public static function table(string $name): ?CustomTable
    {
        $table = CustomTable::getEloquent($name);

        return $table instanceof CustomTable ? $table : null;
    }

    public static function column(string $table, string $column): ?CustomColumn
    {
        $t = static::table($table);
        $c = isset($t) ? CustomColumn::getEloquent($column, $t) : null;

        return $c instanceof CustomColumn ? $c : null;
    }

    /** Whether another plugin is installed and active. */
    public static function pluginActive(string $name): bool
    {
        return Plugin::where('plugin_name', $name)->where('active_flg', 1)->exists();
    }

    public static function url(string ...$parts): string
    {
        $plugin = static::plugin();
        if (!isset($plugin)) {
            return admin_url(implode('/', array_merge(['plugins', 'exment_ga'], $parts)));
        }

        return admin_url($plugin->getRouteUri(...$parts));
    }

    public static function view(string $name): string
    {
        return 'exment_' . snake_case(static::PLUGIN_NAME) . '::' . $name;
    }

    /**
     * @param array<string, mixed> $replace
     */
    public static function trans(string $key, array $replace = []): string
    {
        return strval(trans(static::LANG . $key, $replace));
    }

    public static function today(): string
    {
        return now()->format('Y-m-d');
    }
}
