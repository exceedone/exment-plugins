<?php

namespace App\Plugins\ExmentHR;

/**
 * The HR app in Exment's feature management (Admin setting → Feature management).
 *
 * - app: the screens of the plugin (the home, the directory, the page of an employee). Off at
 *   first. The tables come from Exment's HR pack (a template of Exment 7.3.0 and later).
 *
 * Who may use it is not chosen on the row ("who" false): who sees which fields of an employee is the
 * app's own rule (Privacy): the directory fields to those who may use the app, the personal
 * fields to the employee, their manager and HR.
 */
class Feature
{
    const APP = 'exment_hr.app';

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
        $lang = HR::LANG . 'feature.';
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
