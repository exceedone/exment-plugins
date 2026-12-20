<?php

namespace App\Plugins\ExmentCRM;

use Exceedone\Exment\Model\CustomTable;
use Exceedone\Exment\Model\Plugin;
use Exceedone\Exment\Model\System;

/**
 * What the screens, the batch and the schema share: the plugin row, its state, the addresses,
 * the names of its views and words, and the tables of the sales pack.
 */
class Crm
{
    const PLUGIN_NAME = 'ExmentCRM';

    /** The namespace of the words (Exment: "exment_" + snake_case of the plugin name). */
    const LANG = 'exment_exment_c_r_m::crm.';

    /** Where the plugin keeps its own state, in the options of its row. */
    const STATE_KEY = 'crm_state';

    /** The tables of Exment's sales pack (7.3.0) the app works on. */
    const T_CUSTOMER = 'sales_customer';
    const T_CONTACT = 'sales_customer_contact';
    const T_DEAL = 'sales_deal';
    const T_QUOTE = 'sales_quote';
    const T_QUOTE_DETAIL = 'sales_quote_detail';
    const T_CONTRACT = 'sales_contract';
    const T_ACTIVITY = 'sales_activity';

    /** The plugin's own table: the targets of the plan against the results. */
    const T_TARGET = 'crm_target';

    /** The role group of the sales pack. */
    const ROLE_SALES = 'sales_member_group';

    /** @var Plugin|false|null */
    protected static $plugin = false;

    public static function plugin(): ?Plugin
    {
        if (static::$plugin === false) {
            static::$plugin = Plugin::where('plugin_name', static::PLUGIN_NAME)->first();
        }

        return static::$plugin ?: null;
    }

    public static function forget(): void
    {
        static::$plugin = false;
        System::clearCache();
    }

    /**
     * @return array<string, mixed>
     */
    public static function state(): array
    {
        $plugin = static::plugin();
        $state = isset($plugin) ? array_get((array) $plugin->options, static::STATE_KEY, []) : [];

        return is_array($state) ? $state : [];
    }

    /**
     * @param array<string, mixed> $values
     */
    public static function patchState(array $values): void
    {
        $plugin = static::plugin();
        if (!isset($plugin)) {
            return;
        }
        $options = (array) $plugin->options;
        $options[static::STATE_KEY] = array_merge(static::state(), $values);
        $plugin->options = $options;
        $plugin->save();
        static::forget();
    }

    public static function isInstalled(): bool
    {
        return boolval(array_get(static::state(), 'installed')) && static::table(static::T_TARGET) !== null;
    }

    /** Whether the sales pack is there (Feature management → Sales (CRM / SFA) installs it). */
    public static function salesPackInstalled(): bool
    {
        return static::table(static::T_DEAL) !== null && static::table(static::T_CUSTOMER) !== null;
    }

    /**
     * The key to filter $column of $table by. Exment 8.0: ValueKey::of (the typed column of a
     * table without the JSON copy of the single-valued columns); an Exment without it: the JSON
     * path, as before.
     */
    public static function key(string $table, string $column): string
    {
        if (class_exists(\Exceedone\Exment\Services\Storage\ValueKey::class)) {
            return \Exceedone\Exment\Services\Storage\ValueKey::of($table, $column);
        }

        return 'value->' . $column;
    }

    /**
     * The value a row was loaded with (before the changes of this save). Exment 8.0's
     * loadedValue() completes it from the typed columns on a table without the JSON copy of
     * the single-valued columns; an Exment without it: the original `value`, as before.
     *
     * @return array<string, mixed>
     */
    public static function loadedValue(\Exceedone\Exment\Model\CustomValue $row): array
    {
        if (method_exists($row, 'loadedValue')) {
            return (array) ($row->loadedValue() ?? []);
        }
        $original = $row->getOriginal('value');

        return is_string($original) ? (array) json_decode($original, true) : (array) ($original ?? []);
    }

    public static function table(string $name): ?CustomTable
    {
        $table = CustomTable::getEloquent($name);

        return $table instanceof CustomTable ? $table : null;
    }

    public static function url(string ...$parts): string
    {
        $plugin = static::plugin();
        if (!isset($plugin)) {
            return admin_url(implode('/', array_merge(['plugins', 'exment_crm'], $parts)));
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
    public static function trans(string $key, array $replace = []): string
    {
        return strval(trans(static::LANG . $key, $replace));
    }

    public static function isAdmin(): bool
    {
        $user = \Exment::user();

        return isset($user) && $user->isAdministrator();
    }
}
