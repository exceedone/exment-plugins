<?php

namespace App\Plugins\ExmentAssets;

use Exceedone\Exment\Model\System;

/**
 * The entry of the app in the left menu: one entry, 資産のアプリ, first in the group 「資産」 of
 * Exment's feature map (the group "asset", where the asset pack puts its tables).
 *
 * It is made once; a name or a place an administrator gave it then stays. Only those who may
 * use the plugin see the entry of a plugin.
 */
class Menu
{
    const MENU_NAME = 'exment_assets';

    const GROUP = 'asset';

    public static function ensure(): void
    {
        $plugin = Assets::plugin();
        if (!isset($plugin) || !hasTable('admin_menu')) {
            return;
        }
        // Exment reads the translations of the plugin after it builds the plugin, and this runs while it
        // builds it: read them here, or the title of the menu is the key of the word
        static::loadTranslations($plugin);
        $menu = \DB::table('admin_menu')->where('menu_type', 'plugin')->where('menu_name', static::MENU_NAME)->first();
        if (isset($menu)) {
            // a menu made before this was fixed has the key of the word as its title
            $title = Assets::trans('menu_title');
            if (str_contains(strval($menu->title), '::') && $title !== '' && !str_contains($title, '::')) {
                \DB::table('admin_menu')->where('id', $menu->id)->update(['title' => $title, 'updated_at' => now()]);
                System::clearCache();
            }
            return;
        }
        $group = method_exists(\Exceedone\Exment\Model\Menu::class, 'groupParentId')
            ? \Exceedone\Exment\Model\Menu::groupParentId(static::GROUP) : null;
        $now = now();
        \DB::table('admin_menu')->insert([
            'parent_id' => $group ?? 0,
            // 1 is the first place (a menu of order 0 comes last in Exment)
            'order' => isset($group) ? 1 : 30,
            'title' => Assets::trans('menu_title'),
            'icon' => 'fa-archive',
            'uri' => '',
            'menu_type' => 'plugin',
            'menu_name' => static::MENU_NAME,
            'menu_target' => $plugin->id,
            'options' => null,
            'created_at' => $now,
            'updated_at' => $now,
        ]);
        System::clearCache();
    }

    /**
     * The translations of the plugin (resources/lang) under the namespace Exment gives them, when Exment
     * has not read them yet.
     *
     * @param \Exceedone\Exment\Model\Plugin $plugin
     */
    protected static function loadTranslations($plugin): void
    {
        $namespace = 'exment_' . snake_case($plugin->plugin_name);
        $translator = app('translator');
        if (array_key_exists($namespace, $translator->getLoader()->namespaces())) {
            return;
        }
        $path = $plugin->getFullPath(path_join('resources', 'lang'));
        if (\File::exists($path)) {
            $translator->addNamespace($namespace, $path);
        }
    }
}
