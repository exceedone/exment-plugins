<?php

namespace App\Plugins\ExmentAttendance;

use Exceedone\Exment\Model\Plugin as PluginModel;
use Exceedone\Exment\Model\System;

/**
 * The entry 「勤務表」 in the left menu, in the group 「人事」 of Exment when there is one that
 * everyone sees. It is made once, when the app is turned on in Feature management; a name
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
        if (boolval($plugin->getOption(static::MADE))) {
            $entry = static::entry();
            if (!isset($entry) || strval($entry->menu_target) === strval($plugin->id)) {
                // it is there, or an administrator deleted it
                return false;
            }
        }
        // several requests at the same moment: they take turns at the row of the plugin, and each looks again
        $made = \DB::transaction(function () use ($plugin) {
            $row = PluginModel::query()->where('id', $plugin->id)->lockForUpdate()->first();

            return isset($row) && static::make($row);
        });
        $plugin->setOption(static::MADE, '1');
        System::clearCache();

        return $made;
    }

    protected static function entry(): ?object
    {
        return \DB::table('admin_menu')->where('menu_type', 'plugin')->where('menu_name', static::MENU_NAME)->orderBy('id')->first();
    }

    /** With the row of the plugin locked. */
    protected static function make(PluginModel $plugin): bool
    {
        $entry = static::entry();
        if (isset($entry)) {
            // the plugin was deleted and installed again: it has another id, and the entry leads nowhere
            if (strval($entry->menu_target) !== strval($plugin->id)) {
                \DB::table('admin_menu')->where('id', $entry->id)->update(['menu_target' => strval($plugin->id), 'updated_at' => now()]);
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
        $names = static::names();
        \DB::table('admin_menu')->insert([
            'parent_id' => $group ?? 0,
            'order' => isset($group) ? 2 : 30,
            'title' => $names[app()->getLocale()] ?? $names['en'] ?? 'Timesheet',
            'icon' => static::ICON,
            'uri' => '',
            'menu_type' => 'plugin',
            'menu_name' => static::MENU_NAME,
            'menu_target' => $plugin->id,
            'options' => json_encode(array_combine(array_map(function ($locale) {
                return 'name_locale_' . $locale;
            }, array_keys($names)), $names), JSON_UNESCAPED_UNICODE),
            'created_at' => $now,
            'updated_at' => $now,
        ]);
        static::made($plugin);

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

    /**
     * The name of the entry in each language of the plugin. Read from the files: Exment reads the
     * words of a plugin after it builds the plugin, and the entry is made while it is built.
     *
     * @return array<string, string> locale => name
     */
    protected static function names(): array
    {
        $names = [];
        foreach (glob(__DIR__ . '/resources/lang/*/att.php') ?: [] as $file) {
            $words = require $file;
            if (is_array($words) && is_string($words['title'] ?? null)) {
                $names[basename(dirname($file))] = $words['title'];
            }
        }

        return $names;
    }

    protected static function made(PluginModel $plugin): void
    {
        if (!boolval($plugin->getOption(static::MADE))) {
            $plugin->setOption(static::MADE, '1');
            $plugin->save();
        }
    }
}
