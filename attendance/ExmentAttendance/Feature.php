<?php

namespace App\Plugins\ExmentAttendance;

/**
 * The app in Exment's feature management (Admin setting → Feature management). Off at first: no
 * page and no entry in the left menu until an administrator turns it on.
 *
 * Off hides the screens only. The days of a period applied for stay locked on the other screens
 * (Guard), so turning it off is not a way around an approval.
 *
 * Who may use it is not chosen on the row ("who" false): the permission of the plugin's page
 * decides that, and the settings of the app who approves.
 */
class Feature
{
    const APP = 'exment_attendance.app';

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
        $core::register(static::APP, [
            'label' => Att::LANG . 'feature.app',
            'description' => Att::LANG . 'feature.app_help',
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
