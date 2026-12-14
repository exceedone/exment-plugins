<?php

namespace App\Plugins\ExmentSns\Providers;

use App\Plugins\ExmentSns\Lang;
use App\Plugins\ExmentSns\Providers\Line\LineApi;
use App\Plugins\ExmentSns\Providers\Line\LineProvider;

/**
 * The SNS the plugin knows, in the order of the lists: LINE (available), and Meta (Facebook /
 * Instagram), X and Google (coming soon). The keys are the values of the column "provider" of
 * sns_account (and of the rows copied from it); a key is never renamed once stored.
 *
 * A provider made later replaces its ComingSoon entry here with its own class.
 */
class Providers
{
    const LINE = 'line';
    const META = 'meta';
    const X = 'x';
    const GOOGLE = 'google';

    /** Every key, in the order of the lists. */
    const KEYS = [self::LINE, self::META, self::X, self::GOOGLE];

    /** The default of an account (the only one available now). */
    const DEFAULT = self::LINE;

    /** The icons of the ones coming soon (Font Awesome 4). */
    const SOON_ICONS = [
        self::META => 'fa-facebook-official',
        self::X => 'fa-twitter',
        self::GOOGLE => 'fa-google',
    ];

    /** @var array<string, Provider>|null the ones of the site, made once */
    protected static $made;

    /**
     * Every provider, key => instance. $line is the LINE client to use (the tests give one with a
     * fake LINE); null: the site's own (made by LineProvider when first needed).
     *
     * @return array<string, Provider>
     */
    public static function make(?LineApi $line = null): array
    {
        $out = [static::LINE => new LineProvider($line)];
        foreach (static::SOON_ICONS as $key => $icon) {
            $out[$key] = new ComingSoon($key, $icon);
        }

        return $out;
    }

    /** The provider of a key; an unknown key is one coming soon (never sends). */
    public static function get(string $key): Provider
    {
        if (!isset(static::$made)) {
            static::$made = static::make();
        }

        return static::$made[$key] ?? new ComingSoon($key);
    }

    public static function known(string $key): bool
    {
        return in_array($key, static::KEYS, true);
    }

    /** @return string[] the keys an account can use now */
    public static function availableKeys(): array
    {
        return array_values(array_filter(static::KEYS, function ($key) {
            return static::get($key)->available();
        }));
    }

    /**
     * The lists of the screens: key, label, icon, available, and the word "coming soon".
     *
     * @return array<int, array{key: string, label: string, icon: string, available: bool, note: ?string}>
     */
    public static function listing(): array
    {
        $out = [];
        foreach (static::KEYS as $key) {
            $provider = static::get($key);
            $out[] = [
                'key' => $key,
                'label' => $provider->label(),
                'icon' => $provider->icon(),
                'available' => $provider->available(),
                'note' => $provider->available() ? null : Lang::t('provider.coming_soon'),
            ];
        }

        return $out;
    }
}
