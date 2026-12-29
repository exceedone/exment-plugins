<?php

namespace App\Plugins\ExmentSns;

use Exceedone\Exment\Model\System;

/**
 * The entry of the plugin in the left menu: one entry, SNS, in the group 「営業・顧客」 of Exment's
 * feature map (the group "sales"), made once (by the setup, or on the first request with the app
 * on). A name or a place an administrator gave it stays, and so does its deletion, until the setup is
 * run again. Only those who may use the plugin see it.
 */
class Menu
{
    const MENU_NAME = 'exment_sns';

    const GROUP = 'sales';

    /** The option of the plugin that says so: the entry was made, or was there. */
    const MADE = 'menu_made';

    /**
     * The icon of the entry: one no other menu has (the menu folded shows only the icons).
     * fa-comments is the chat of Groupware; fa-comment is a single bubble, also in Exment's Lucide set.
     */
    const ICON = 'fa-comment';

    /**
     * The revision of what ensure() does to an entry that is there (its names, the renaming of the
     * titles of earlier versions). It is in the key of ensureOnce(): an update of the plugin that
     * keeps its version and its row (the same version number, a row Exment does not write again)
     * would find the key the code before it kept, and its ensure() would not run until the key
     * runs out (a day). Raise it with every change of ensure() that an entry made before needs.
     */
    const REVISION = 3;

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
            $key = static::MENU_NAME . '_menu:' . md5(\DB::connection()->getDatabaseName() . '|' . $plugin->id . '|' . $plugin->version . '|' . static::REVISION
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

    /**
     * @param bool $again also when an administrator deleted it (the setup)
     * @return bool whether nothing is left to do
     */
    public static function ensure(bool $again = false): bool
    {
        $plugin = Sns::plugin();
        if (!isset($plugin) || !hasTable('admin_menu')) {
            return false;
        }
        $menu = \DB::table('admin_menu')->where('menu_type', 'plugin')->where('menu_name', static::MENU_NAME)->first();
        if (isset($menu)) {
            if (strval($menu->menu_target) !== strval($plugin->id)) {
                // the plugin was deleted and installed again: it has another id, and the entry leads nowhere
                \DB::table('admin_menu')->where('id', $menu->id)->update(['menu_target' => strval($plugin->id), 'updated_at' => now()]);
                System::clearCache();
            }
            static::keepMade($plugin);
            return true;
        }
        if (!$again && static::made($plugin)) {
            // deleted by an administrator: not made again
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
            'title' => Lang::in('ja', 'menu_title') ?? 'SNS',
            'icon' => static::ICON,
            'uri' => '',
            'menu_type' => 'plugin',
            'menu_name' => static::MENU_NAME,
            'menu_target' => $plugin->id,
            'options' => count($options) > 0 ? json_encode($options, JSON_UNESCAPED_UNICODE) : null,
            'created_at' => $now,
            'updated_at' => $now,
        ]);
        static::keepMade($plugin);
        System::clearCache();

        return true;
    }

    /** @param \Exceedone\Exment\Model\Plugin $plugin */
    protected static function made($plugin): bool
    {
        $options = $plugin->options;

        return is_array($options) && !empty($options[static::MADE]);
    }

    /**
     * Keep that the entry was made. Written without the model: the plugin was not changed, and the
     * time it was last written is part of the key of ensureOnce().
     *
     * @param \Exceedone\Exment\Model\Plugin $plugin
     */
    protected static function keepMade($plugin): void
    {
        if (static::made($plugin)) {
            return;
        }
        $options = $plugin->options;
        $options = (is_array($options) ? $options : []) + [static::MADE => 1];
        \DB::table('plugins')->where('id', $plugin->id)->update(['options' => json_encode($options, JSON_UNESCAPED_UNICODE)]);
        $plugin->options = $options;
    }
}
