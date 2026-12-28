<?php

namespace App\Plugins\ExmentSales;

/**
 * The screens of the documents in Exment's feature management (Admin setting → Feature management).
 *
 * - app: the screens of the documents and their entry in the left menu. Off at first. The tables
 *   come from Exment's sales pack; without them the pages of the app say so.
 *
 * Who may use it is not chosen on the row ("who" false): the permissions of the tables of the
 * sales pack decide who makes and changes a document.
 */
class Feature
{
    const APP = 'exment_sales.app';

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
        $lang = 'exment_exment_sales::sales.feature.';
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
