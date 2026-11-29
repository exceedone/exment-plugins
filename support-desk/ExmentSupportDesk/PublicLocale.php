<?php

namespace App\Plugins\ExmentSupportDesk;

use Closure;
use Illuminate\Http\Request;

/**
 * The language of the pages without login (/support/...): the visitor has no Exment user, so
 * Exment's own choice of the user's language does not run there.
 *
 * In order: the language link of the page (?lang=en, kept in a cookie for a year), the cookie
 * of that link, the cookie of the language chosen on Exment's login page, the browser's
 * languages (Accept-Language), and else the language of the site (APP_LOCALE).
 * Only the languages the screens are written in (SCREEN_LOCALES) are chosen this way; any
 * other language is the site's.
 */
class PublicLocale
{
    /** the languages of the screens (resources/lang/<locale>/sd.php has every screen line) */
    const SCREEN_LOCALES = ['ja', 'en'];

    /** the cookie of the language link */
    const COOKIE = 'sd_locale';

    /** the cookie of the language chosen on Exment's login page */
    const EXMENT_COOKIE = 'exment_locale';

    /**
     * @param Request $request
     * @param Closure $next
     * @return mixed
     */
    public function handle($request, Closure $next)
    {
        $default = static::siteDefault();
        $query = $request->query('lang');
        $query = is_string($query) ? $query : null;
        $locale = static::choose(
            $query,
            static::cookie($request, static::COOKIE),
            static::cookie($request, static::EXMENT_COOKIE),
            $request->header('Accept-Language'),
            $default
        );
        app()->setLocale($locale);

        $response = $next($request);

        // the language link: remembered for this browser
        $picked = static::match($query);
        if ($picked !== null && is_object($response) && property_exists($response, 'headers')) {
            $response->headers->setCookie(cookie(static::COOKIE, $picked, 60 * 24 * 365, null, null, $request->isSecure(), true, false, 'lax'));
        }

        return $response;
    }

    /**
     * The language of a request (without Laravel: the tests call it).
     *
     * @param string|null $query ?lang= of the language link
     * @param string|null $cookie the cookie of the language link
     * @param string|null $exmentCookie the cookie of Exment's login page
     * @param string|null $accept Accept-Language
     */
    public static function choose(?string $query, ?string $cookie, ?string $exmentCookie, ?string $accept, string $default): string
    {
        foreach ([$query, $cookie, $exmentCookie] as $name) {
            if (($locale = static::match($name)) !== null) {
                return $locale;
            }
        }
        if (($locale = static::fromAcceptLanguage($accept)) !== null) {
            return $locale;
        }

        return $default;
    }

    /**
     * A language of the screens for a name (ja, en, en-US, EN_gb ...), or null.
     */
    public static function match(?string $name): ?string
    {
        if ($name === null) {
            return null;
        }
        $name = strtolower(str_replace('_', '-', trim($name)));
        if ($name === '' || preg_match('/^[a-z]{1,8}(-[a-z0-9]{1,8})*$/', $name) !== 1) {
            return null;
        }
        $primary = explode('-', $name)[0];

        return in_array($primary, static::SCREEN_LOCALES, true) ? $primary : null;
    }

    /**
     * The first language of the screens in Accept-Language, by its q values, or null.
     */
    public static function fromAcceptLanguage(?string $header): ?string
    {
        if ($header === null || trim($header) === '') {
            return null;
        }
        $items = [];
        foreach (explode(',', $header) as $i => $part) {
            $bits = explode(';', trim($part));
            $tag = trim($bits[0]);
            $q = 1.0;
            foreach (array_slice($bits, 1) as $bit) {
                if (preg_match('/^\s*q\s*=\s*([0-9.]+)\s*$/i', $bit, $m) === 1) {
                    $q = floatval($m[1]);
                }
            }
            if ($tag === '' || $tag === '*' || $q <= 0) {
                continue;
            }
            $items[] = [$tag, $q, $i];
        }
        // the highest q first; the same q in the order of the header
        usort($items, function ($a, $b) {
            return $a[1] === $b[1] ? $a[2] <=> $b[2] : ($a[1] < $b[1] ? 1 : -1);
        });
        foreach ($items as $item) {
            if (($locale = static::match($item[0])) !== null) {
                return $locale;
            }
        }

        return null;
    }

    /**
     * The language of the site (APP_LOCALE).
     */
    public static function siteDefault(): string
    {
        $locale = '';
        try {
            $locale = strval(config('exment.locale') ?: config('app.locale'));
        } catch (\Throwable $e) {
            $locale = '';
        }

        return $locale !== '' ? $locale : 'ja';
    }

    /**
     * A cookie as it was set: Laravel decrypts the cookies of the "adminweb" group; the chat
     * window and the call page have no such group, so their cookie is decrypted here.
     */
    protected static function cookie(Request $request, string $name): ?string
    {
        $value = $request->cookie($name);
        if (!is_string($value) || $value === '') {
            return null;
        }
        if (static::match($value) !== null) {
            return $value;
        }
        try {
            $plain = app('encrypter')->decrypt($value, false);
            if (is_string($plain) && class_exists(\Illuminate\Cookie\CookieValuePrefix::class)) {
                $plain = \Illuminate\Cookie\CookieValuePrefix::remove($plain);
            }

            return is_string($plain) ? $plain : null;
        } catch (\Throwable $e) {
            return null;
        }
    }

    /**
     * The value of <html lang> for the language of the page.
     */
    public static function htmlLang(): string
    {
        return str_replace('_', '-', strval(app()->getLocale())) ?: 'ja';
    }

    /**
     * The links of the language switch: [locale => [label, url, current]].
     *
     * @return array<string, array{0: string, 1: string, 2: bool}>
     */
    public static function links(Request $request): array
    {
        $labels = ['ja' => '日本語', 'en' => 'English'];
        $current = strval(app()->getLocale());
        $out = [];
        foreach (static::SCREEN_LOCALES as $locale) {
            $out[$locale] = [$labels[$locale] ?? $locale, $request->fullUrlWithQuery(['lang' => $locale]), $current === $locale];
        }

        return $out;
    }
}
