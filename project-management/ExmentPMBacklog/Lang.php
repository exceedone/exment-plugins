<?php

namespace App\Plugins\ExmentPMBacklog;

/**
 * The words of the screen, the log, and what is written into the issues and the wiki:
 * resources/lang/<language>/pmbl.php (ja, en, de, es, ko, vi, zh_CN), English for every other language.
 */
class Lang
{
    /**
     * What is kept (the pages of the pull requests, the comments on an issue) or sent to all
     * administrators is in the language of the site, whoever runs the sync: a page would otherwise
     * be written again each time a user of another language presses "Sync now".
     */
    const OF_THE_SITE = '/\A(pr_|comment_|notice_)/';

    /** @var array<string, array<string, string>> the words read, by language */
    protected static $words = [];

    /**
     * @param array<string, mixed> $replace
     */
    public static function t(string $key, array $replace = []): string
    {
        $locale = preg_match(static::OF_THE_SITE, $key) === 1 ? static::siteLocale() : strval(app()->getLocale());
        $s = static::words($locale)[$key] ?? $key;
        foreach ($replace as $k => $v) {
            $s = str_replace(':' . $k, strval($v), $s);
        }

        return $s;
    }

    /**
     * All the words, for the screen.
     *
     * @return array<string, string>
     */
    public static function all(): array
    {
        return static::words(strval(app()->getLocale()));
    }

    /** The language of the site (APP_LOCALE), not the one of the user. */
    protected static function siteLocale(): string
    {
        $locale = config('exment.locale');

        return is_string($locale) && $locale !== '' ? $locale : strval(app()->getLocale());
    }

    /**
     * @return array<string, string>
     */
    protected static function words(string $locale): array
    {
        if (!isset(static::$words[$locale])) {
            $file = __DIR__ . '/resources/lang/' . $locale . '/pmbl.php';
            if (preg_match('/\A[A-Za-z_]{2,10}\z/', $locale) !== 1 || !is_file($file)) {
                $file = __DIR__ . '/resources/lang/en/pmbl.php';
            }
            static::$words[$locale] = require $file;
        }

        return static::$words[$locale];
    }
}
