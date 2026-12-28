<?php

namespace App\Plugins\ExmentExpense;

/**
 * The plugin in Exment's feature management (Admin setting → Feature management): off at first,
 * turned on by an administrator. While it is off the screens cannot be opened and the events do
 * nothing.
 *
 * Who may use it is not chosen on the row ("who" false): the tables of the request pack and the
 * workflow decide what each person sees and does.
 */
class Feature
{
    public const APP = 'exment_expense.app';

    public const CORE = '\\Exceedone\\Exment\\Services\\Features';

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
        $lang = Pack::LANG . 'feature.';
        $core::register(static::APP, [
            'label' => $lang . 'app',
            'description' => $lang . 'app_help',
            'endpoints' => [$plugin->getRouteUri()],
            // the setup, on the row of the feature. While it is off Exment stops that page too
            'action' => $core::setting(static::APP)['enabled'] ? ['label' => $lang . 'setup', 'url' => $plugin->getFullUrl('setup')] : null,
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
