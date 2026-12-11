<?php

namespace App\Plugins\ExmentLine;

use Exceedone\Exment\Model\System;

/**
 * The entry of the plugin in the left menu: one entry, LINE, in the group 「営業・顧客」 of Exment's
 * feature map (the group "sales"), made once (by the setup, or on the first request with the app
 * on). A name or a place an administrator gave it stays. Only those who may use the plugin see it.
 */
class Menu
{
    const MENU_NAME = 'exment_line';

    const GROUP = 'sales';

    /**
     * The icon of the entry: one no other menu has (the menu folded shows only the icons).
     * fa-comments is the chat of Groupware; fa-comment is a single bubble, also in Exment's Lucide set.
     */
    const ICON = 'fa-comment';

    /** The icon the entry had before ICON: an entry that still has it gets ICON (one an administrator chose stays). */
    const OLD_ICON = 'fa-comments';

    /**
     * ensure(), asked once for an installation of the plugin instead of on every request (Exment
     * builds the page class of every plugin on every request). The answer is kept a day under a key
     * of the plugin's row.
     *
     * @param \Exceedone\Exment\Model\Plugin $plugin
     */
    public static function ensureOnce($plugin): void
    {
        $key = null;
        try {
            $key = static::MENU_NAME . '_menu:' . md5(\DB::connection()->getDatabaseName() . '|' . $plugin->id . '|' . $plugin->version
                . '|' . strval($plugin->updated_at) . '|' . strval($plugin->active_flg));
            if (\Cache::get($key)) {
                return;
            }
        } catch (\Throwable $e) {
            $key = null;
        }
        if (static::ensure() && $key !== null) {
            try {
                \Cache::put($key, 1, now()->addDay());
            } catch (\Throwable $e) {
                // looked at again on the next request
            }
        }
    }

    /** @return bool whether the entry is there now */
    public static function ensure(): bool
    {
        $plugin = Line::plugin();
        if (!isset($plugin) || !hasTable('admin_menu')) {
            return false;
        }
        $entry = \DB::table('admin_menu')->where('menu_type', 'plugin')->where('menu_name', static::MENU_NAME);
        if ($entry->exists()) {
            // the icon given before, not one an administrator chose: the new one
            $changed = (clone $entry)->where('icon', static::OLD_ICON)->update(['icon' => static::ICON, 'updated_at' => now()]);
            if ($changed > 0) {
                System::clearCache();
            }

            return true;
        }
        // the groups of the feature map (Exment 7.2.1 and later)
        $menuClass = '\Exceedone\Exment\Model\Menu';
        $group = method_exists($menuClass, 'groupParentId') ? call_user_func([$menuClass, 'groupParentId'], static::GROUP) : null;
        $options = [];
        foreach (Schema::LOCALES as $locale) {
            $line = Lang::in($locale, 'menu_title');
            if ($line !== null) {
                $options['name_locale_' . $locale] = $line;
            }
        }
        $now = now();
        \DB::table('admin_menu')->insert([
            'parent_id' => $group ?? 0,
            'order' => isset($group) ? 20 : 40,
            'title' => Lang::in('ja', 'menu_title') ?? 'LINE',
            'icon' => static::ICON,
            'uri' => '',
            'menu_type' => 'plugin',
            'menu_name' => static::MENU_NAME,
            'menu_target' => $plugin->id,
            'options' => count($options) > 0 ? json_encode($options, JSON_UNESCAPED_UNICODE) : null,
            'created_at' => $now,
            'updated_at' => $now,
        ]);
        System::clearCache();

        return true;
    }
}
