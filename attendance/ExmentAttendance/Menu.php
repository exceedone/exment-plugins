<?php

namespace App\Plugins\ExmentAttendance;

use Exceedone\Exment\Model\Plugin as PluginModel;
use Exceedone\Exment\Model\System;

/**
 * The entry 「勤務表」 in the left menu, in the group 「人事」 of Exment when there is one that
 * everyone sees. It is made once, when an administrator opens the app or makes the tables; a name
 * or a place an administrator gives it later stays, and so does its deletion. Exment shows the
 * entry of a plugin only to those who may use the plugin.
 */
class Menu
{
    const MENU_NAME = 'exment_attendance';

    const ICON = 'fa-clock-o';

    const GROUP = 'hr';

    /** The option of the plugin that says so: the entry was made. */
    const MADE = 'menu_made';

    /** @return bool whether it was made now */
    public static function ensure(): bool
    {
        $plugin = Att::plugin();
        if (!isset($plugin) || !hasTable('admin_menu')) {
            return false;
        }
        $entry = \DB::table('admin_menu')->where('menu_type', 'plugin')->where('menu_name', static::MENU_NAME)->orderBy('id')->first();
        if (isset($entry)) {
            // the plugin was deleted and installed again: it has another id, and the entry leads nowhere
            if (strval($entry->menu_target) !== strval($plugin->id)) {
                \DB::table('admin_menu')->where('id', $entry->id)->update(['menu_target' => strval($plugin->id), 'updated_at' => now()]);
                System::clearCache();
            }
            static::made($plugin);

            return false;
        }
        if (boolval($plugin->getOption(static::MADE))) {
            // an administrator deleted it
            return false;
        }
        $group = static::group();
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
        static::made($plugin);
        System::clearCache();

        return true;
    }

    /** The group 人事; null when Exment has none, or shows it to some role groups only: the others would not find the entry in it. */
    protected static function group(): ?int
    {
        $menu = \Exceedone\Exment\Model\Menu::class;
        $id = method_exists($menu, 'groupParentId') ? $menu::groupParentId(static::GROUP) : null;
        if (!isset($id)) {
            return null;
        }
        $options = json_decode(strval(\DB::table('admin_menu')->where('id', $id)->value('options')), true);

        return empty(is_array($options) ? ($options['visible_role_groups'] ?? null) : null) ? $id : null;
    }

    protected static function made(PluginModel $plugin): void
    {
        if (!boolval($plugin->getOption(static::MADE))) {
            $plugin->setOption(static::MADE, '1');
            $plugin->save();
        }
    }
}
