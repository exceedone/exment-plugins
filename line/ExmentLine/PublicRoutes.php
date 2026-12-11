<?php

namespace App\Plugins\ExmentLine;

use Illuminate\Support\Facades\Route;

/**
 * The address LINE sends the events of a channel to: POST /exment-line/webhook/{key}.
 *
 * Exment gives the routes of a plugin the admin login; LINE has none, so this route is added here,
 * from PluginPage's constructor (which Exment runs while it boots), outside the admin pages, the
 * same way ExmentSupportDesk adds its pages for customers. No session and no CSRF (LINE sends
 * neither): the signature of the body is what protects it (WebhookController). The key in the
 * address only finds the channel; it is not a secret.
 */
class PublicRoutes
{
    const PREFIX = 'exment-line';

    /** @var bool */
    protected static $registered = false;

    public static function register(): void
    {
        if (static::$registered || app()->routesAreCached()) {
            return;
        }
        static::$registered = true;
        Route::post(static::PREFIX . '/webhook/{key}', WebhookController::class . '@handle')->where('key', '[A-Za-z0-9]{24}');
    }
}
