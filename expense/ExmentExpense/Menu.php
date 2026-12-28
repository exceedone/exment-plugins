<?php

namespace App\Plugins\ExmentExpense;

use Exceedone\Exment\Model\Menu as MenuModel;
use Exceedone\Exment\Model\System;

/**
 * The entry of the plugin in the left menu: one entry in the group 申請・承認 (the group "request",
 * where the request pack puts its tables). It is made once; a title or a place an administrator
 * gave it stays, and so does its deletion, until the button of the setup makes it again. Before the setup only the administrators see it (Setup::openToAll).
 */
class Menu
{
    public const MENU_NAME = 'exment_expense';
    public const GROUP = 'request';
    public const ICON = 'fa-jpy';

    /** The option of the plugin that says so: the entry was made. */
    public const MADE = 'menu_made';

    /** Raise it with every change of ensure() that an entry made before needs. */
    public const REVISION = 1;

    /** The setup and the entry are made by one request at a time. */
    public const LOCK = 'exment_expense_setup';

    /**
     * ensure(), asked once for an installation of the plugin instead of on every request: Exment
     * builds the page class of every plugin on every request. The first two requests at the same
     * moment both found no entry and made one each: only one of them looks, the other goes on.
     *
     * @param \Exceedone\Exment\Model\Plugin $plugin
     */
    public static function ensureOnce($plugin): void
    {
        try {
            $key = static::MENU_NAME . '_menu:' . md5(implode('|', [\DB::connection()->getDatabaseName(), $plugin->id, $plugin->version,
                static::REVISION, strval($plugin->updated_at), strval($plugin->active_flg)]));
            if (\Cache::get($key)) {
                return;
            }
            $lock = \Cache::lock(static::LOCK, 30);
        } catch (\Throwable $e) {
            // no working cache: looked at every time
            static::ensure($plugin);
            return;
        }
        $lock->get(function () use ($plugin, $key) {
            if (static::ensure($plugin)) {
                \Cache::put($key, 1, now()->addDay());
            }
        });
    }

    /**
     * @param \Exceedone\Exment\Model\Plugin $plugin
     * @param bool $again also when the site has deleted it
     * @return bool whether nothing is left to do
     */
    public static function ensure($plugin, bool $again = false): bool
    {
        if (!hasTable('admin_menu')) {
            return false;
        }
        static::relink($plugin);
        if (!$again && boolval($plugin->getOption(static::MADE)) && is_null(static::entry())) {
            return true;
        }
        if (!static::make($plugin)) {
            return false;
        }
        if (!boolval($plugin->getOption(static::MADE))) {
            $plugin->setOption(static::MADE, '1');
            $plugin->save();
        }
        return true;
    }

    /** @param \Exceedone\Exment\Model\Plugin $plugin */
    protected static function make($plugin): bool
    {
        $names = static::names();
        // the title in each language is kept by Exment
        $core = '\\Exceedone\\Exment\\Services\\Plugin\\PluginMenuNames';
        if (class_exists($core)) {
            return $core::ensure($plugin, static::MENU_NAME, $names, ['group' => static::GROUP, 'icon' => static::ICON]) !== null;
        }
        if (is_null(static::entry())) {
            $options = [];
            foreach ($names as $locale => $name) {
                $options['name_locale_' . $locale] = $name;
            }
            \DB::table('admin_menu')->insert([
                'parent_id' => MenuModel::groupParentId(static::GROUP) ?? 0, 'order' => 1,
                'title' => $names['ja'], 'icon' => static::ICON, 'uri' => '',
                'menu_type' => 'plugin', 'menu_name' => static::MENU_NAME, 'menu_target' => strval($plugin->id),
                'options' => json_encode($options, JSON_UNESCAPED_UNICODE), 'created_at' => now(), 'updated_at' => now(),
            ]);
            System::clearCache();
        }
        return true;
    }

    /**
     * The entry stays in the menu when the plugin is deleted. Installed again, the plugin has another id: the entry, with the
     * title and the place it had, leads to the new one.
     *
     * @param \Exceedone\Exment\Model\Plugin $plugin
     */
    protected static function relink($plugin): void
    {
        $changed = \DB::table('admin_menu')->where('menu_type', 'plugin')->where('menu_name', static::MENU_NAME)
            ->where('menu_target', '<>', strval($plugin->id))->update(['menu_target' => strval($plugin->id), 'updated_at' => now()]);
        if ($changed > 0) {
            System::clearCache();
        }
    }

    public static function entry(): ?MenuModel
    {
        return MenuModel::query()->where('menu_type', 'plugin')->where('menu_name', static::MENU_NAME)->first();
    }

    /**
     * menu_title of each language. Read from the files: this runs while Exment builds the plugin,
     * before it reads the words of the plugin.
     *
     * @return array<string, string> locale => title
     */
    protected static function names(): array
    {
        $names = [];
        foreach (glob(__DIR__ . '/resources/lang/*/expense.php') ?: [] as $file) {
            $words = require $file;
            $names[basename(dirname($file))] = strval($words['menu_title']);
        }
        return $names;
    }
}
