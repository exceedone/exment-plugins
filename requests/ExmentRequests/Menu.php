<?php

namespace App\Plugins\ExmentRequests;

use Exceedone\Exment\Model\System;

/**
 * The entry of the app in the left menu: one entry, 申請のアプリ, first in the group 「申請・承認」 of
 * Exment's feature map (the group "request", where the request pack puts its tables).
 *
 * It is made once; a name or a place an administrator gave it then stays, and so does its deletion
 * (MADE). Its title is stored in
 * the language of the site; the names in the other languages are in its options
 * (name_locale_<locale>), so each user reads it in their language (Exment 7.3 and later). On
 * Exment 8.0 and later Exment makes it (PluginMenuNames::ensure) with the same names.
 * Only those who may use the plugin see the entry of a plugin.
 */
class Menu
{
    const MENU_NAME = 'exment_requests';

    const ICON = 'fa-check-square-o';

    /**
     * The titles of earlier versions (locale => titles): 申請と承認 and its translations, and the
     * words of the group 「申請・承認」 of Exment, which the entry had for a while (an entry with the
     * name of its group told nothing). An entry still with one is the plugin's own: it gets the
     * title and the names of now, 申請のアプリ (renameOld).
     */
    const OLD_NAMES = [
        'ja' => ['申請と承認', '申請・承認'],
        'en' => ['Requests and approvals', 'Requests & approvals'],
        'vi' => ['Đề nghị và phê duyệt', 'Đề xuất & phê duyệt'],
        'zh_CN' => ['申请与审批'],
        'ko' => ['신청과 승인', '신청·승인'],
        'de' => ['Anträge und Genehmigungen', 'Anträge & Genehmigungen'],
        'es' => ['Solicitudes y aprobaciones'],
    ];

    const GROUP = 'request';

    /** The option of the plugin that says so: the entry was made, or was there. */
    const MADE = 'menu_made';

    /**
     * The revision of what ensure() does to an entry that is there (its names, the renaming of the
     * titles of earlier versions). It is in the key of ensureOnce(): an update of the plugin that
     * keeps its version and its row (the same version number, a row Exment does not write again)
     * would find the key the code before it kept, and its ensure() would not run until the key
     * runs out (a day). Raise it with every change of ensure() that an entry made before needs.
     */
    const REVISION = 3;

    /**
     * ensure(), asked once for an installation of the plugin instead of on every request: Exment
     * builds the page class of every plugin on every request (more than once on some versions),
     * and the look at the plugin and the menu was two queries each time. The answer is kept for
     * a day under a key that holds the plugin's row - its id, its version and when it was last
     * written - so a plugin installed, updated or switched on again is looked at afresh, and the
     * entry is still made on the first request after that. Without a working cache it is looked
     * at as before.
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
                // not kept: looked at again on the next request
            }
        }
    }

    /** @return bool whether the entry is there now (false: it could not be looked at) */
    public static function ensure(): bool
    {
        $plugin = Requests::plugin();
        if (!isset($plugin) || !hasTable('admin_menu')) {
            return false;
        }
        // Exment reads the translations of the plugin after it builds the plugin, and this runs while it
        // builds it: read them here, or the title of the menu is the key of the word
        static::loadTranslations($plugin);
        $names = static::names();
        $menu = \DB::table('admin_menu')->where('menu_type', 'plugin')->where('menu_name', static::MENU_NAME)->first();
        if (!isset($menu) && static::made($plugin)) {
            // deleted by an administrator: not made again
            return true;
        }
        if (isset($menu) && strval($menu->menu_target ?? $plugin->id) !== strval($plugin->id)) {
            // the plugin was deleted and installed again: it has another id, and the entry leads nowhere
            \DB::table('admin_menu')->where('id', $menu->id)->update(['menu_target' => strval($plugin->id), 'updated_at' => now()]);
            System::clearCache();
        }
        if (isset($menu)) {
            // a menu made before this was fixed has the key of the word as its title
            $title = Requests::trans('menu_title');
            if (str_contains(strval($menu->title), '::') && $title !== '' && !str_contains($title, '::')) {
                \DB::table('admin_menu')->where('id', $menu->id)->update(['title' => $title, 'updated_at' => now()]);
                $menu->title = $title;
                System::clearCache();
            }
            static::renameOld($menu, $names);
        }
        // Exment 8.0 and later: Exment makes the entry with the title in each language, or gives the one
        // that is there the names it lacks (and keeps the titles in the options of the plugin)
        if (count($names) > 0 && static::ensureByExment($plugin, $names)) {
            static::keepMade($plugin);
            return true;
        }
        if (isset($menu)) {
            static::addNames($menu, $names);
            static::keepMade($plugin);
            return true;
        }
        $group = method_exists(\Exceedone\Exment\Model\Menu::class, 'groupParentId')
            ? \Exceedone\Exment\Model\Menu::groupParentId(static::GROUP) : null;
        $now = now();
        \DB::table('admin_menu')->insert([
            'parent_id' => $group ?? 0,
            // 1 is the first place (a menu of order 0 comes last in Exment)
            'order' => isset($group) ? 1 : 30,
            'title' => Requests::trans('menu_title'),
            'icon' => static::ICON,
            'uri' => '',
            'menu_type' => 'plugin',
            'menu_name' => static::MENU_NAME,
            'menu_target' => $plugin->id,
            // the name in the language of each user (Exment 7.3: MenuTitle reads name_locale_<locale>)
            'options' => count($names) > 0 ? json_encode(static::localeOptions([], $names), JSON_UNESCAPED_UNICODE) : null,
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

    /**
     * The entry by Exment (PluginMenuNames::ensure of Exment 8.0 and later): made in the group with the
     * title in the language of the site and name_locale_<locale> for each language; an entry that is
     * there keeps its title and its place, and gets the names it has none in while its title is
     * still one of them. False on an Exment without it: the entry is made here, as before.
     *
     * @param \Exceedone\Exment\Model\Plugin $plugin
     * @param array<string, string> $names
     */
    protected static function ensureByExment($plugin, array $names): bool
    {
        $class = '\Exceedone\Exment\Services\Plugin\PluginMenuNames';
        if (!class_exists($class) || !method_exists($class, 'ensure')) {
            return false;
        }
        try {
            return call_user_func([$class, 'ensure'], $plugin, static::MENU_NAME, $names, ['group' => static::GROUP, 'icon' => static::ICON]) !== null;
        } catch (\Throwable $e) {
            // made here, as on an Exment without it
            return false;
        }
    }

    /**
     * The name of the entry in each language of the plugin (menu_title of resources/lang/<locale>/requests.php).
     *
     * @return array<string, string> locale => name
     */
    protected static function names(): array
    {
        $names = [];
        foreach (glob(__DIR__ . '/resources/lang/*/requests.php') ?: [] as $file) {
            $lines = require $file;
            $name = is_array($lines) ? ($lines['menu_title'] ?? null) : null;
            if (is_string($name) && trim($name) !== '') {
                $names[basename(dirname($file))] = $name;
            }
        }
        return $names;
    }

    /**
     * An entry made by an earlier version, still with its title and names (OLD_NAMES): the title
     * and the names of now. A title the site gave stays, and so does a name the site gave in a
     * language.
     *
     * @param object $menu a row of admin_menu
     * @param array<string, string> $names
     */
    protected static function renameOld($menu, array $names): void
    {
        $title = strval($menu->title);
        $locale = false;
        foreach (static::OLD_NAMES as $lang => $olds) {
            if (in_array($title, $olds, true)) {
                $locale = $lang;
                break;
            }
        }
        if ($locale === false && !in_array($title, $names, true)) {
            return;
        }
        $values = [];
        if ($locale !== false && isset($names[$locale])) {
            $values['title'] = $names[$locale];
        }
        $options = json_decode(strval($menu->options ?? ''), true);
        if (is_array($options)) {
            $new = $options;
            foreach (static::OLD_NAMES as $lang => $olds) {
                $key = 'name_locale_' . $lang;
                if (isset($new[$key], $names[$lang]) && in_array($new[$key], $olds, true)) {
                    $new[$key] = $names[$lang];
                }
            }
            if ($new !== $options) {
                $values['options'] = json_encode($new, JSON_UNESCAPED_UNICODE);
            }
        }
        if (count($values) === 0) {
            return;
        }
        \DB::table('admin_menu')->where('id', $menu->id)->update($values + ['updated_at' => now()]);
        foreach ($values as $key => $value) {
            $menu->{$key} = $value;
        }
        System::clearCache();
    }

    /**
     * The options with name_locale_<locale> for the languages that have none yet (a name the site
     * gave in a language stays).
     *
     * @param array<string, mixed> $options
     * @param array<string, string> $names
     * @return array<string, mixed>
     */
    protected static function localeOptions(array $options, array $names): array
    {
        foreach ($names as $locale => $name) {
            $key = 'name_locale_' . $locale;
            if (!isset($options[$key]) || trim(strval($options[$key])) === '') {
                $options[$key] = $name;
            }
        }
        return $options;
    }

    /**
     * The names in the languages for an entry made before it had them (its title is in the language
     * the site was in then): only while its title is still one the plugin wrote; a title the site
     * gave is the site's own and stays as it is in every language.
     *
     * @param object $menu a row of admin_menu
     * @param array<string, string> $names
     */
    protected static function addNames($menu, array $names): void
    {
        if (count($names) === 0 || !in_array(strval($menu->title), $names, true) || !property_exists($menu, 'options')) {
            return;
        }
        $options = json_decode(strval($menu->options ?? ''), true);
        $options = is_array($options) ? $options : [];
        $new = static::localeOptions($options, $names);
        if ($new === $options) {
            return;
        }
        \DB::table('admin_menu')->where('id', $menu->id)->update(['options' => json_encode($new, JSON_UNESCAPED_UNICODE), 'updated_at' => now()]);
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
        if (is_dir($path)) {
            $translator->addNamespace($namespace, $path);
        }
    }
}
