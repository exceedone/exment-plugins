<?php

namespace App\Plugins\ExmentCRM;

/**
 * The sales app in Exment's feature management (Admin setting → Feature management).
 *
 * - app: the screens of the plugin (the home, and the setup) and its batch. Off at first. It
 *   works on the tables of the sales pack (the customers, deals, quotes, contracts and activities),
 *   which the row "Sales (CRM / SFA)" of Exment (key "sales") installs. The app does not require
 *   that row: a site may have the tables from the template with the row off, and without the
 *   tables the pages of the app say so (Crm::salesPackInstalled). With "requires" the pages
 *   answered 404 while the row "sales" was off, even with the app turned on.
 *
 * Who may use it is not chosen on the row ("who" false): the app shows what the tables of the
 * sales pack let each person see, so the permissions of those tables (the role group of the
 * pack, 営業) decide.
 */
class Feature
{
    const APP = 'exment_crm.app';

    const CORE = '\\Exceedone\\Exment\\Services\\Features';

    public static function available(): bool
    {
        return class_exists(static::CORE);
    }

    /**
     * Called from PluginPage's constructor. The names are keys of resources/lang, translated when
     * Exment shows them.
     *
     * @param \Exceedone\Exment\Model\Plugin $plugin
     */
    public static function register($plugin): void
    {
        if (!static::available()) {
            return;
        }
        $core = static::CORE;
        $lang = Crm::LANG . 'feature.';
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

    /** Whether the app is on. */
    public static function on(string $key = self::APP): bool
    {
        if (!static::available()) {
            return true;
        }
        $core = static::CORE;

        return $core::enabled($key);
    }

    /** The page of Exment's feature management (null: none). */
    public static function manageUrl(): ?string
    {
        return static::available() ? admin_url('feature') : null;
    }
}
