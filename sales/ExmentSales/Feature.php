<?php

namespace App\Plugins\ExmentSales;

/**
 * The screens of the documents in Exment's feature management (Admin setting → Feature management).
 *
 * - app: the screens of the documents and their entry in the left menu. Off at first. The tables
 *   come from Exment's sales pack; without them the pages of the app say so. A site that had the
 *   plugin before it had this row keeps its screens (keepOn()).
 *
 * Who may use it is not chosen on the row ("who" false): the permissions of the tables of the
 * sales pack decide who makes and changes a document.
 */
class Feature
{
    const APP = 'exment_sales.app';

    const CORE = '\\Exceedone\\Exment\\Services\\Features';

    /**
     * Before this day the plugin had no row in Feature management: its screens were always there.
     * Set it to the day of the first release with the row.
     */
    const ROW_SINCE = '2026-12-30';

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
        // existing: false: off at first; a site that had the plugin before the row is seen to by
        // keepOn() (what Exment calls existing goes by the day the site got Feature management)
        $core::register(static::APP, [
            'label' => $lang . 'app',
            'description' => $lang . 'app_help',
            'endpoints' => [$plugin->getRouteUri()],
            'plugin' => $plugin->plugin_name,
            'who' => false,
            'existing' => false,
        ]);
    }

    /**
     * A site that had the plugin in use before it had a row in Feature management: the row is written
     * once, as on, so that an update takes no screen away. A row that is there is never written:
     * what an administrator chose stays, whatever is installed later. A plugin that is not active
     * does not come here.
     *
     * @param \Exceedone\Exment\Model\Plugin $plugin
     */
    public static function keepOn($plugin): void
    {
        if (!static::available()) {
            return;
        }
        // a date as a text has the form the site chose for its dates (2026年12月10日)
        $created = $plugin->created_at instanceof \DateTimeInterface
            ? $plugin->created_at->format('Y-m-d') : substr(strval($plugin->created_at ?? ''), 0, 10);
        $core = static::CORE;
        if ($created === '' || $created >= static::ROW_SINCE || array_key_exists(static::APP, $core::settings())) {
            return;
        }
        $core::save([static::APP => ['enabled' => true, 'role_groups' => null, 'menu' => true]]);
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
