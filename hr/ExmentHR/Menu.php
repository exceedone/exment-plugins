<?php

namespace App\Plugins\ExmentHR;

use Exceedone\Exment\Model\System;

/**
 * The entry of the app in the left menu: one entry, 人事, first in the group 「人事」 of
 * Exment's feature map (the group "hr", where the HR pack puts its tables).
 *
 * It is made once; a name or a place an administrator gave it then stays. Only those who may
 * use the plugin see the entry of a plugin.
 */
class Menu
{
    const MENU_NAME = 'exment_hr';

    const GROUP = 'hr';

    public static function ensure(): void
    {
        $plugin = HR::plugin();
        if (!isset($plugin) || !hasTable('admin_menu')) {
            return;
        }
        if (\DB::table('admin_menu')->where('menu_type', 'plugin')->where('menu_name', static::MENU_NAME)->exists()) {
            return;
        }
        $group = method_exists(\Exceedone\Exment\Model\Menu::class, 'groupParentId')
            ? \Exceedone\Exment\Model\Menu::groupParentId(static::GROUP) : null;
        $now = now();
        \DB::table('admin_menu')->insert([
            'parent_id' => $group ?? 0,
            // 1 is the first place (a menu of order 0 comes last in Exment)
            'order' => isset($group) ? 1 : 30,
            'title' => HR::trans('menu_title'),
            'icon' => 'fa-id-card-o',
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
