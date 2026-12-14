<?php

namespace App\Plugins\ExmentAssets;

/**
 * The asset app in Exment's feature management (Admin setting → Feature management).
 *
 * - app: the screens of the plugin (the home, lending and returning, the page of an asset).
 *   Off at first. The tables come from Exment's asset pack (a template of Exment 7.3.0 and later).
 *
 * Who may use it is not chosen on the row ("who" false): the app shows what the tables of the
 * asset pack let each person see and change, so the permissions of those tables (the role groups
 * of the pack, 資産管理者 and 資産の利用者) decide.
 */
class Feature
{
    const APP = 'exment_assets.app';

    const CORE = '\\Exceedone\\Exment\\Services\\Features';

    public static function available(): bool
    {
        return class_exists(static::CORE);
    }

    /**
     * Called from the constructor of the page. The names are keys of resources/lang, translated
     * when Exment shows them.
     *
     * @param \Exceedone\Exment\Model\Plugin $plugin
     */
    public static function register($plugin): void
    {
        if (!static::available()) {
            return;
        }
        $core = static::CORE;
        $lang = Assets::LANG . 'feature.';
        // existing: false: the plugin is new, so the feature starts off
        $core::register(static::APP, [
            'label' => $lang . 'app',
            'description' => $lang . 'app_help',
            'endpoints' => [$plugin->getRouteUri()],
            'plugin' => $plugin->plugin_name,
            'who' => false,
            'existing' => false,
        ]);
    }

    public static function on(): bool
    {
        if (!static::available()) {
            return true;
        }
        $core = static::CORE;

        return $core::enabled(static::APP);
    }
}
