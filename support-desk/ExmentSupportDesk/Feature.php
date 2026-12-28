<?php

namespace App\Plugins\ExmentSupportDesk;

/**
 * The Support Desk in Exment's feature management (Admin setting → Feature
 * management, in the Exment versions that have it). Two doors:
 *
 * - desk:   the agents' screens (inbox, dashboard, settings, setup), the
 *           batch (mail, SLA, reminders, closing, assets) and the ticket
 *           rules on save. Who may use it is chosen there.
 * - portal: the ways in for customers: /support (no login), the links in
 *           the mails, the mailbox and /support/intake/mail, the alerts
 *           (/support/intake/alert), and "my requests" inside Exment. It
 *           needs the desk: nobody would answer.
 *
 * A feature is the door; the switches in this plugin's settings (receive
 * mail, use the customer pages, ...) are the details behind it, and both
 * must be on.
 *
 * /support is outside the admin pages, so Exment cannot stop it by its path;
 * PublicController asks on() itself. In Exment versions without feature
 * management every door counts as open, as before.
 */
class Feature
{
    const DESK = 'exment_support_desk.desk';
    const PORTAL = 'exment_support_desk.portal';
    /** 「ExmentPM の課題にする」: new, off at first. */
    const PM_LINK = 'exment_support_desk.pm_link';
    /** The website forms of the 受付箱: new, off at first. */
    const WEB_FORM = 'exment_support_desk.web_form';
    /** The chat window of a box on a website: new, off at first. */
    const WEB_CHAT = 'exment_support_desk.web_chat';
    /** Calls with a customer by a link from a ticket: new, off at first. */
    const GUEST_CALL = 'exment_support_desk.guest_call';
    /** The quote of the sales pack and the trial key of a ticket: new, off at first. */
    const SALES_LINK = 'exment_support_desk.sales_link';

    /** The public pages of the products (question, quote, trial key) and the management pages: new, off at first. */
    const SALES_PORTAL = 'exment_support_desk.sales_portal';

    const CORE = '\\Exceedone\\Exment\\Services\\Features';

    public static function available(): bool
    {
        return class_exists(static::CORE);
    }

    /**
     * Called from PluginPage's constructor. The names are keys of
     * resources/lang, translated when Exment shows them.
     *
     * @param \Exceedone\Exment\Model\Plugin $plugin
     */
    public static function register($plugin): void
    {
        if (!static::available()) {
            return;
        }
        $core = static::CORE;
        $base = $plugin->getRouteUri();
        $lang = 'exment_' . snake_case($plugin->plugin_name) . '::sd.feature.';
        // existing: false for all: the plugin is new under this name, so every feature starts off.
        $core::register(static::PORTAL, [
            'label' => $lang . 'portal',
            'description' => $lang . 'portal_help',
            'endpoints' => [$base . '/my'],
            'plugin' => $plugin->plugin_name,
            'requires' => static::DESK,
            'who' => false,
            'existing' => false,
        ]);
        $core::register(static::SALES_LINK, [
            'label' => $lang . 'sales_link',
            'description' => $lang . 'sales_link_help',
            'endpoints' => [],
            'plugin' => $plugin->plugin_name,
            'requires' => static::DESK,
            'existing' => false,
        ]);
        $core::register(static::SALES_PORTAL, [
            'label' => $lang . 'sales_portal',
            'description' => $lang . 'sales_portal_help',
            'endpoints' => [$base . '/manage', $base . '/manage/*'],
            'plugin' => $plugin->plugin_name,
            'requires' => static::DESK,
            'existing' => false,
        ]);
        $core::register(static::PM_LINK, [
            'label' => $lang . 'pm_link',
            'description' => $lang . 'pm_link_help',
            'endpoints' => [],
            'plugin' => $plugin->plugin_name,
            'requires' => static::DESK,
            'existing' => false,
        ]);
        $core::register(static::GUEST_CALL, [
            'label' => $lang . 'guest_call',
            'description' => $lang . 'guest_call_help',
            'endpoints' => [],
            'plugin' => $plugin->plugin_name,
            'requires' => static::DESK,
            'existing' => false,
        ]);
        $core::register(static::WEB_CHAT, [
            'label' => $lang . 'web_chat',
            'description' => $lang . 'web_chat_help',
            'endpoints' => [],
            'plugin' => $plugin->plugin_name,
            'requires' => static::DESK,
            'existing' => false,
        ]);
        $core::register(static::WEB_FORM, [
            'label' => $lang . 'web_form',
            'description' => $lang . 'web_form_help',
            // none: the boxes page says why there is no button, and the POST answers 404 itself
            'endpoints' => [],
            'plugin' => $plugin->plugin_name,
            'requires' => static::DESK,
            'existing' => false,
        ]);
        $core::register(static::DESK, [
            'label' => $lang . 'desk',
            'description' => $lang . 'desk_help',
            // every page under the plugin ("*" is one part of the path, and what is under it), and
            // not the first page itself: while the desk is off, the first page (the menu's link)
            // says so and where to turn it on (PluginPage::index, deskClosed()) instead of the 404
            // of Exment. The other pages, the API and the ajax answer as Exment does.
            'endpoints' => [$base . '/*'],
            'plugin' => $plugin->plugin_name,
            'existing' => false,
        ]);
    }

    /** Whether the door is open on the site (the portal needs the desk). */
    public static function on(string $key): bool
    {
        if (!static::available()) {
            return true;
        }
        $core = static::CORE;
        if (in_array($key, [static::PM_LINK, static::WEB_FORM, static::SALES_LINK, static::WEB_CHAT, static::GUEST_CALL], true) && !$core::enabled(static::DESK)) {
            return false;
        }
        if ($key === static::PORTAL && !$core::enabled(static::DESK)) {
            return false;
        }

        return $core::enabled($key);
    }

    /**
     * Whether the login user may use the door: it is open, and Exment's
     * feature management lets the user (its "who"). Without feature
     * management: true.
     */
    public static function allowed(string $key): bool
    {
        if (!static::on($key)) {
            return false;
        }
        $core = static::CORE;
        if (!static::available() || !method_exists($core, 'allowed')) {
            return true;
        }

        return (bool) $core::allowed($key);
    }

    /** @var bool the rule of the menu is added once */
    protected static $menuRuleAdded = false;

    /**
     * The left menu: the entries of this plugin are hidden while the user may
     * not use the desk (Exment hides a menu by the pages of its feature; the
     * first page of the plugin is not one of them, see register()).
     *
     * @param \Exceedone\Exment\Model\Plugin $plugin
     */
    public static function hideMenuWhenClosed($plugin): void
    {
        $visibility = '\\Exceedone\\Exment\\Services\\MenuVisibility';
        if (static::$menuRuleAdded || !static::available() || !class_exists($visibility) || !method_exists($visibility, 'addHideRule')) {
            return;
        }
        static::$menuRuleAdded = true;
        $id = strval($plugin->id);
        $name = strval($plugin->plugin_name);
        $visibility::addHideRule(function ($item) use ($id, $name) {
            return static::hidesMenu((array) $item, $id, $name);
        });
    }

    /**
     * Whether a menu entry is one of this plugin's that the login user may
     * not open now.
     *
     * @param array<string, mixed> $item a row of the menu
     */
    public static function hidesMenu(array $item, string $pluginId, string $pluginName): bool
    {
        if (strval($item['menu_type'] ?? '') !== 'plugin') {
            return false;
        }
        $mine = ($pluginId !== '' && strval($item['menu_target'] ?? '') === $pluginId)
            || ($pluginName !== '' && strval($item['plugin_name'] ?? '') === $pluginName);

        return $mine && !static::allowed(static::DESK);
    }

    /** The page of Exment's feature management (null: none). */
    public static function manageUrl(): ?string
    {
        return static::available() ? admin_url('feature') : null;
    }
}
