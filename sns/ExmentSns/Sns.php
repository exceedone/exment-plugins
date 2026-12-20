<?php

namespace App\Plugins\ExmentSns;

use App\Plugins\ExmentSns\Providers\Providers;
use Exceedone\Exment\Model\CustomTable;
use Exceedone\Exment\Model\Plugin;
use Exceedone\Exment\Model\System;

/**
 * What the screens, the batch, the webhook and the schema share: the plugin row and its state,
 * the names of the tables and role groups, the addresses, who may do what, and the context of the
 * site (the store, the providers, the clock, whether sending is allowed).
 */
class Sns
{
    const PLUGIN_NAME = 'ExmentSns';
    const PLUGIN_URI = 'exment_sns';

    /** The namespace of the words for Exment (feature management): "exment_" + snake_case of the name. */
    const LANG = 'exment_exment_sns::sns.';

    const STATE_KEY = 'sns_state';

    const T_ACCOUNT = 'sns_account';
    const T_FRIEND = 'sns_friend';
    const T_TAG = 'sns_tag';
    const T_TEMPLATE = 'sns_template';
    const T_SCENARIO = 'sns_scenario';
    const T_STEP = 'sns_scenario_step';
    const T_BROADCAST = 'sns_broadcast';
    const T_CONSENT = 'sns_consent';

    /** SNS admins: the accounts and their secrets, everything else. */
    const ROLE_ADMIN = 'sns_admin_group';
    /** SNS staff: friends, tags, templates, scenarios, drafts of broadcasts. */
    const ROLE_STAFF = 'sns_staff_group';
    /** SNS senders: send and schedule broadcasts, a message to one friend. */
    const ROLE_SENDER = 'sns_sender_group';

    /** Exment's classes this plugin needs (Exment 7.3.3 or later: all are in 7.3.3, 7.3.9 and 8.0). */
    const SECRETS = '\\Exceedone\\Exment\\Services\\Encryption\\Secrets';
    const DEMO = '\\Exceedone\\Exment\\Services\\DemoMode';

    /** @var Plugin|false|null */
    protected static $plugin = false;

    /** @var Context|null */
    protected static $context;

    public static function plugin(): ?Plugin
    {
        if (static::$plugin === false) {
            static::$plugin = Plugin::where('plugin_name', static::PLUGIN_NAME)->first();
        }

        return static::$plugin ?: null;
    }

    public static function forget(): void
    {
        static::$plugin = false;
        System::clearCache();
    }

    /** Whether this Exment has what the plugin needs (7.3.3 or later: Secrets, Features). */
    public static function coreReady(): bool
    {
        return class_exists(static::SECRETS) && Feature::available();
    }

    /** @return array<string, mixed> */
    public static function state(): array
    {
        $plugin = static::plugin();
        $state = isset($plugin) ? array_get((array) $plugin->options, static::STATE_KEY, []) : [];

        return is_array($state) ? $state : [];
    }

    /** @param array<string, mixed> $values */
    public static function patchState(array $values): void
    {
        $plugin = static::plugin();
        if (!isset($plugin)) {
            return;
        }
        $options = (array) $plugin->options;
        $options[static::STATE_KEY] = array_merge(static::state(), $values);
        $plugin->options = $options;
        $plugin->save();
        static::forget();
    }

    public static function isInstalled(): bool
    {
        return boolval(array_get(static::state(), 'installed')) && static::table(static::T_FRIEND) !== null && hasTable('sns_messages');
    }

    /**
     * The value a row was loaded with (before the changes of this save). Exment 8.0's
     * loadedValue() completes it from the typed columns on a table without the JSON copy of
     * the single-valued columns; an Exment without it: the original `value`, as before.
     *
     * @return array<string, mixed>
     */
    public static function loadedValue(\Exceedone\Exment\Model\CustomValue $row): array
    {
        if (method_exists($row, 'loadedValue')) {
            return (array) ($row->loadedValue() ?? []);
        }
        $original = $row->getOriginal('value');

        return is_string($original) ? (array) json_decode($original, true) : (array) ($original ?? []);
    }

    public static function table(string $name): ?CustomTable
    {
        $table = CustomTable::getEloquent($name);

        return $table instanceof CustomTable ? $table : null;
    }

    public static function url(string ...$parts): string
    {
        $plugin = static::plugin();
        if (!isset($plugin)) {
            return admin_url(implode('/', array_merge(['plugins', static::PLUGIN_URI], $parts)));
        }

        return admin_url($plugin->getRouteUri(implode('/', $parts)));
    }

    /** The page of a table of Exment (its list, or a record). */
    public static function dataUrl(string $table, ?int $id = null, ?string $suffix = null): string
    {
        // the parts not given (null) are left out: strlen(null) is deprecated since PHP 8.1
        $parts = ['data', $table];
        if ($id !== null) {
            $parts[] = strval($id);
        }
        if ($suffix !== null && $suffix !== '') {
            $parts[] = $suffix;
        }

        return admin_url(implode('/', $parts));
    }

    public static function view(string $name): string
    {
        return 'exment_' . snake_case(static::PLUGIN_NAME) . '::' . $name;
    }

    /** The address the SNS of the account sends its events to (one per account). */
    public static function webhookUrl(string $provider, string $key): string
    {
        return url(PublicRoutes::PREFIX . '/webhook/' . $provider . '/' . $key);
    }

    // ---- who may do what ---------------------------------------------

    /** @param string[] $groups */
    protected static function inGroups(array $groups): bool
    {
        $user = \Exment::user();
        if (!isset($user)) {
            return false;
        }
        if ($user->isAdministrator()) {
            return true;
        }
        $base = $user->base_user;
        if (!isset($base) || !method_exists($base, 'belong_role_groups_all')) {
            return false;
        }

        return collect($base->belong_role_groups_all())->contains(function ($group) use ($groups) {
            return in_array(strval($group->role_group_name), $groups, true);
        });
    }

    /** The accounts and their secrets, the setup: a system administrator or an SNS admin. */
    public static function isAdmin(): bool
    {
        return static::inGroups([static::ROLE_ADMIN]);
    }

    /** Sending (a broadcast, a message to one friend). */
    public static function canSend(): bool
    {
        return static::inGroups([static::ROLE_ADMIN, static::ROLE_SENDER]);
    }

    /** The screens of the plugin. */
    public static function canUse(): bool
    {
        return static::inGroups([static::ROLE_ADMIN, static::ROLE_STAFF, static::ROLE_SENDER]);
    }

    // ---- secrets -------------------------------------------------------

    /** @throws \RuntimeException the keys of the site cannot be read now */
    public static function encrypt(string $plain): string
    {
        $secrets = static::SECRETS;

        return $secrets::encrypt($plain);
    }

    public static function decrypt(?string $stored): ?string
    {
        if ($stored === null || $stored === '') {
            return null;
        }
        $secrets = static::SECRETS;
        try {
            return $secrets::decrypt($stored);
        } catch (\Throwable $e) {
            return null;
        }
    }

    // ---- the context of the site ---------------------------------------

    public static function context(): Context
    {
        if (isset(static::$context)) {
            return static::$context;
        }
        $gate = null;
        $gateAt = 0;

        return static::$context = new Context(
            new DbStore(),
            Providers::make(),
            new CacheTokenCache(),
            function () {
                return time();
            },
            // asked often (each friend of a multicast): kept for 30 seconds
            function () use (&$gate, &$gateAt) {
                if ($gateAt < time() - 30) {
                    $gate = static::sendGate();
                    $gateAt = time();
                }

                return $gate;
            },
            function (string $level, string $message) {
                \Log::log($level, $message);
            }
        );
    }

    /** Why nothing is sent now: the feature "send" off, a demo site; else null. */
    public static function sendGate(): ?string
    {
        if (!Feature::on(Feature::SEND)) {
            return 'send_off';
        }
        $demo = static::DEMO;
        if (class_exists($demo) && method_exists($demo, 'allowsOutboundMessage') && !$demo::allowsOutboundMessage('LINE')) {
            return 'demo';
        }

        return null;
    }
}
