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
        if (\DB::table('admin_menu')->where('menu_type', 'plugin')->where('menu_name', static::MENU_NAME)->exists()) {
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
}
