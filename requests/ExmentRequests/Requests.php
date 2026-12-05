<?php

namespace App\Plugins\ExmentRequests;

use Exceedone\Exment\Model\CustomTable;
use Exceedone\Exment\Model\Plugin;

/**
 * What the screens share: the plugin row, the addresses, the names of its views and words, and
 * the tables of Exment's request pack (7.3.0 and later).
 */
class Requests
{
    const PLUGIN_NAME = 'ExmentRequests';

    /** The namespace of the words (Exment: "exment_" + snake_case of the plugin name). */
    const LANG = 'exment_exment_requests::requests.';

    /** The kinds of requests of the pack (the tables the workflow of the pack is on), with an icon. */
    const KINDS = [
        'request_ringi' => 'fa-file-text-o',
        'request_expense' => 'fa-jpy',
        'request_trip' => 'fa-plane',
        'request_payment' => 'fa-credit-card',
        'request_leave' => 'fa-calendar',
    ];

    const T_EXPENSE = 'request_expense';

    /** The name of the status "approved" in the workflow of the pack. */
    const APPROVED = '承認済み';

    /** @var Plugin|false|null */
    protected static $plugin = false;

    public static function plugin(): ?Plugin
    {
        if (static::$plugin === false) {
            static::$plugin = Plugin::where('plugin_name', static::PLUGIN_NAME)->first();
        }

        return static::$plugin ?: null;
    }

    /** Whether the request pack is there (at least the expense claims and one other kind). */
    public static function packInstalled(): bool
    {
        return static::table(static::T_EXPENSE) !== null && static::table('request_ringi') !== null;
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
            return admin_url(implode('/', array_merge(['plugins', 'exment_requests'], $parts)));
        }

        return admin_url($plugin->getRouteUri(...$parts));
    }

    public static function view(string $name): string
    {
        return 'exment_' . snake_case(static::PLUGIN_NAME) . '::' . $name;
    }

    /**
     * A word of the plugin.
     *
     * @param array<string, mixed> $replace
     */
    public static function trans(string $key, array $replace = []): string
    {
        return strval(trans(static::LANG . $key, $replace));
    }

    public static function today(): string
    {
        return now()->format('Y-m-d');
    }
}
