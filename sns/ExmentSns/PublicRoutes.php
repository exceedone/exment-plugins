<?php

namespace App\Plugins\ExmentSns;

use Illuminate\Support\Facades\Route;

/**
 * The address an SNS sends the events of an account to: POST /exment-sns/webhook/{provider}/{key}
 * (LINE: /exment-sns/webhook/line/{key}). The provider in the address lets a later SNS have a
 * webhook of its own shape; the key finds the account (and must be of an account of that SNS).
 *
 * Exment gives the routes of a plugin the admin login; an SNS has none, so this route is added
 * here, from PluginPage's constructor (which Exment runs while it boots), outside the admin pages,
 * the same way ExmentSupportDesk adds its pages for customers. No session and no CSRF (an SNS sends
 * neither): the signature of the body is what protects it (WebhookController). The key in the
 * address only finds the account; it is not a secret.
 */
class PublicRoutes
{
    const PREFIX = 'exment-sns';

    /** @var bool */
    protected static $registered = false;

    public static function register(): void
    {
        if (static::$registered || app()->routesAreCached()) {
            return;
        }
        static::$registered = true;
        Route::post(static::PREFIX . '/webhook/{provider}/{key}', WebhookController::class . '@handle')
            ->where('provider', '[a-z]{1,16}')
            ->where('key', '[A-Za-z0-9]{24}');
    }
}
