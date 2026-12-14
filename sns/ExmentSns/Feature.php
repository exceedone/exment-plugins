<?php

namespace App\Plugins\ExmentSns;

/**
 * The plugin in Exment's feature management (Admin setting → Feature management). Three rows, all
 * off until an administrator turns them on:
 *
 * - app:     the screens of the plugin (/admin/plugins/exment_sns ...), the batch, the dashboard box
 * - send:    any message sent to an SNS (steps, broadcasts, a message to one friend, replies); needs app
 * - webhook: the public addresses the SNS send their events to (/exment-sns/webhook/{provider}/{key});
 *            needs app
 *
 * The webhook is outside the admin pages, so Exment cannot stop it by its path: the controller
 * asks on() itself and answers 404 while it is off. The screens are stopped by Exment (their path)
 * and ask again themselves.
 */
class Feature
{
    const APP = 'exment_sns.app';
    const SEND = 'exment_sns.send';
    const WEBHOOK = 'exment_sns.webhook';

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
        $lang = Sns::LANG . 'feature.';
        $base = $plugin->getRouteUri();
        // existing: false: the plugin is new, every row starts off
        $core::register(static::APP, [
            'label' => $lang . 'app',
            'description' => $lang . 'app_help',
            'endpoints' => [$base],
            'plugin' => $plugin->plugin_name,
            'existing' => false,
        ]);
        $core::register(static::SEND, [
            'label' => $lang . 'send',
            'description' => $lang . 'send_help',
            // the pages that send answer 404 themselves while it is off; the rest of the app stays
            'endpoints' => [],
            'plugin' => $plugin->plugin_name,
            'requires' => static::APP,
            'who' => false,
            'existing' => false,
        ]);
        $core::register(static::WEBHOOK, [
            'label' => $lang . 'webhook',
            'description' => $lang . 'webhook_help',
            'endpoints' => [],
            'plugin' => $plugin->plugin_name,
            'requires' => static::APP,
            'who' => false,
            'existing' => false,
        ]);
    }

    /**
     * Whether the row is on (send and webhook need the app). Without feature management (an
     * Exment before 7.3) nothing is on: the plugin needs 7.3.3.
     */
    public static function on(string $key = self::APP): bool
    {
        if (!static::available()) {
            return false;
        }
        $core = static::CORE;
        if ($key !== static::APP && !$core::enabled(static::APP)) {
            return false;
        }

        return $core::enabled($key);
    }

    /** The page of Exment's feature management (null: none). */
    public static function manageUrl(): ?string
    {
        return static::available() ? admin_url('feature') : null;
    }
}
