<?php

namespace App\Plugins\ExmentCRM;

/**
 * The sales app in Exment's feature management (Admin setting → Feature management).
 *
 * - app: the screens of the plugin (the home, and the setup) and its batch. It needs the row
 *   "Sales (CRM / SFA)" of Exment (key "sales"), which installs the sales pack: the customers,
 *   deals, quotes, contracts and activities the app works on. Off at first.
 *
 * Who may use it is not chosen on the row ("who" false): the app shows what the tables of the
 * sales pack let each person see, so the permissions of those tables (the role group of the
 * pack, 営業) decide.
 */
class Feature
{
    const APP = 'exment_crm.app';

    /** The row of Exment that installs the sales pack. */
    const SALES = 'sales';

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
            'requires' => static::SALES,
            'who' => false,
            'existing' => false,
        ]);
    }

    /** Whether the app is on (with the sales row it needs). */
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
