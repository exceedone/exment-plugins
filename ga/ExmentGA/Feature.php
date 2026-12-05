<?php

namespace App\Plugins\ExmentGA;

/**
 * The general affairs app in Exment's feature management (Admin setting → Feature management).
 *
 * - app: the home of general affairs: the deadlines of the contracts and documents, the
 *   inspections (the general affairs pack of Exment 7.4) and the maintenance of the assets (the
 *   asset pack), with links to the other apps. Off at first.
 *
 * Who may use it is not chosen on the row ("who" false): the app shows what the tables let each
 * person see (the general affairs pack: 総務 sees everything, staff what they are in charge of).
 */
class Feature
{
    const APP = 'exment_ga.app';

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
        $lang = GA::LANG . 'feature.';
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
