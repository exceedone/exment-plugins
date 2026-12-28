<?php

namespace App\Plugins\ExmentAttendance;

use Exceedone\Exment\Model\System;

/**
 * The entry 「勤務表」 in the left menu, in the group 「人事」 of Exment when there is one. It is
 * made once, when an administrator opens the app or makes the tables; a name or a place an
 * administrator gives it later stays. Exment shows the entry of a plugin only to those who may
 * use the plugin.
 */
class Menu
{
    const MENU_NAME = 'exment_attendance';

    const ICON = 'fa-clock-o';

    const GROUP = 'hr';

    /** @return bool whether it was made now */
    public static function ensure(): bool
    {
        $plugin = Att::plugin();
        if (!isset($plugin) || !hasTable('admin_menu')) {
            return false;
        }
        if (\DB::table('admin_menu')->where('menu_type', 'plugin')->where('menu_name', static::MENU_NAME)->exists()) {
            return false;
        }
        $group = method_exists(\Exceedone\Exment\Model\Menu::class, 'groupParentId')
            ? \Exceedone\Exment\Model\Menu::groupParentId(static::GROUP) : null;
        $now = now();
        \DB::table('admin_menu')->insert([
            'parent_id' => $group ?? 0,
            'order' => isset($group) ? 2 : 30,
            'title' => Att::trans('title'),
            'icon' => static::ICON,
            'uri' => '',
            'menu_type' => 'plugin',
            'menu_name' => static::MENU_NAME,
            'menu_target' => $plugin->id,
            'options' => json_encode(['name_locale_en' => 'Timesheet'], JSON_UNESCAPED_UNICODE),
            'created_at' => $now,
            'updated_at' => $now,
        ]);
        System::clearCache();

        return true;
    }
}
