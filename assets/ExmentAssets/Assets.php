<?php

namespace App\Plugins\ExmentAssets;

use Exceedone\Exment\Model\CustomColumn;
use Exceedone\Exment\Model\CustomTable;
use Exceedone\Exment\Model\Plugin;

/**
 * What the screens share: the plugin row, the addresses, the names of its views and words, and
 * the tables of Exment's asset pack (7.3.0 and later).
 */
class Assets
{
    const PLUGIN_NAME = 'ExmentAssets';

    /** The namespace of the words (Exment: "exment_" + snake_case of the plugin name). */
    const LANG = 'exment_exment_assets::assets.';

    /** The tables of the asset pack the app works on. */
    const T_ITEM = 'asset_item';
    const T_LENDING = 'asset_lending';
    const T_REQUEST = 'asset_request';
    const T_STOCKTAKE = 'asset_stocktake';
    const T_STOCKTAKE_DETAIL = 'asset_stocktake_detail';

    /** @var Plugin|false|null */
    protected static $plugin = false;

    public static function plugin(): ?Plugin
    {
        if (static::$plugin === false) {
            static::$plugin = Plugin::where('plugin_name', static::PLUGIN_NAME)->first();
        }

        return static::$plugin ?: null;
    }

    /** Whether the asset pack is there (the assets and the lendings). */
    public static function packInstalled(): bool
    {
        return static::table(static::T_ITEM) !== null && static::table(static::T_LENDING) !== null;
    }

    public static function table(string $name): ?CustomTable
    {
        $table = CustomTable::getEloquent($name);

        return $table instanceof CustomTable ? $table : null;
    }

    public static function column(string $tableName, string $column): ?CustomColumn
    {
        $table = static::table($tableName);
        $model = isset($table) ? CustomColumn::getEloquent($column, $table) : null;

        return $model instanceof CustomColumn ? $model : null;
    }

    /**
     * The choices of a select column (value => label), from "value,label" lines.
     *
     * @return array<string, string>
     */
    public static function labels(string $tableName, string $column): array
    {
        $model = static::column($tableName, $column);
        $text = isset($model) ? $model->getOption('select_item_valtext') : null;
        $out = [];
        foreach (preg_split('/\r\n|\r|\n/', is_array($text) ? implode("\n", $text) : strval($text)) ?: [] as $line) {
            $parts = explode(',', $line, 2);
            $value = trim($parts[0]);
            if ($value !== '') {
                $out[$value] = trim($parts[1] ?? $value);
            }
        }

        return $out;
    }

    public static function url(string ...$parts): string
    {
        $plugin = static::plugin();
        if (!isset($plugin)) {
            return admin_url(implode('/', array_merge(['plugins', 'exment_assets'], $parts)));
        }

        return admin_url($plugin->getRouteUri(...$parts));
    }

    public static function view(string $name): string
    {
        return 'exment_' . snake_case(static::PLUGIN_NAME) . '::' . $name;
    }

    /**
     * A word of the plugin.
     *
     * @param array<string, mixed> $replace
     */
    public static function trans(string $key, array $replace = [], ?string $locale = null): string
    {
        return strval(trans(static::LANG . $key, $replace, $locale));
    }

    public static function today(): string
    {
        return now()->format('Y-m-d');
    }
}
