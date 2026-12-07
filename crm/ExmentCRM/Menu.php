<?php

namespace App\Plugins\ExmentCRM;

use Exceedone\Exment\Model\System;

/**
 * The entry of the app in the left menu: one entry, 営業のアプリ, in the group 「営業・顧客」 of
 * Exment's feature map (the group "sales", where the sales pack puts its tables), first in it.
 *
 * It is made once, before the setup too (the app shows the setup until it is done), so that the
 * administrators find where to start. Once it is there, a name or a place an administrator gave
 * it stays. Only those who may use the plugin see the entry of a plugin.
 */
class Menu
{
    const MENU_NAME = 'exment_crm';

    const GROUP = 'sales';

    public static function ensure(): void
    {
        $plugin = Crm::plugin();
        if (!isset($plugin) || !hasTable('admin_menu')) {
            return;
        }
        // Exment reads the translations of the plugin after it builds the plugin, and this runs while it
        // builds it: read them here, or the title of the menu is the key of the word
        static::loadTranslations($plugin);
        $menu = \DB::table('admin_menu')->where('menu_type', 'plugin')->where('menu_name', static::MENU_NAME)->first();
        if (isset($menu)) {
            // a menu made before this was fixed has the key of the word as its title
            $title = Crm::trans('menu_title');
            if (str_contains(strval($menu->title), '::') && $title !== '' && !str_contains($title, '::')) {
                \DB::table('admin_menu')->where('id', $menu->id)->update(['title' => $title, 'updated_at' => now()]);
                System::clearCache();
            }
            return;
        }
        // the groups of the feature map (Exment 7.2.1 and later)
        $group = method_exists(\Exceedone\Exment\Model\Menu::class, 'groupParentId')
            ? \Exceedone\Exment\Model\Menu::groupParentId(static::GROUP) : null;
        $now = now();
        \DB::table('admin_menu')->insert([
            'parent_id' => $group ?? 0,
            // 1 is the first place (a menu of order 0 comes last in Exment)
            'order' => isset($group) ? 1 : 30,
            'title' => Crm::trans('menu_title'),
            'icon' => 'fa-handshake-o',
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
