<?php

namespace App\Plugins\ExmentGroupware;

/**
 * A text of the plugin's language files (resources/lang/<locale>/groupware.php), in the
 * language of the user: GwText::get('mail.sent'), GwText::get('mail.folder_missing', ['name' => $n]).
 *
 * Through Laravel's translator when Exment has added the plugin's lang files, else read
 * from the files here (early in a request, in a batch, and in the plain PHP tests): asked
 * before Exment has added them, the translator keeps an empty group for the request.
 * A line missing in the user's language reads English, then Japanese.
 * ":name" in the text is replaced with $args['name'].
 */
class GwText
{
    const NS = 'exment_exment_groupware';

    /** @var array<string, array<string, mixed>> */
    protected static $files = [];

    /**
     * @param array<string, mixed> $args
     */
    public static function get(string $key, array $args = []): string
    {
        $text = static::fromTranslator($key);
        if ($text === null) {
            $text = static::fromFiles($key);
        }
        if ($text === null) {
            return $key;
        }
        if (count($args) > 0) {
            $pairs = [];
            foreach ($args as $name => $value) {
                $pairs[':' . $name] = strval($value);
            }
            // the longer names first (":names" before ":name")
            uksort($pairs, function ($a, $b) {
                return strlen($b) - strlen($a);
            });
            $text = strtr($text, $pairs);
        }
        return $text;
    }

    /**
     * The lines of one group (for a page's script): the user's language, with English and
     * then Japanese for a line it does not have.
     *
     * @return array<string, mixed>
     */
    public static function group(string $group): array
    {
        $locale = static::locale();
        $lines = [];
        // the user's language last, so it wins (array_unique would drop it when it is ja)
        foreach (['ja', 'en', $locale] as $loc) {
            $words = static::file($loc)[$group] ?? [];
            if (is_array($words)) {
                $lines = array_replace($lines, $words);
            }
        }
        return $lines;
    }

    protected static function locale(): string
    {
        if (function_exists('app')) {
            try {
                return strval(app()->getLocale()) ?: 'ja';
            } catch (\Throwable $e) {
                return 'ja';
            }
        }
        return 'ja';
    }

    protected static function fromTranslator(string $key): ?string
    {
        if (!function_exists('trans')) {
            return null;
        }
        if (function_exists('app')) {
            try {
                $namespaces = app('translator')->getLoader()->namespaces();
                if (!array_key_exists(static::NS, $namespaces)) {
                    return null;
                }
            } catch (\Throwable $e) {
                return null;
            }
        }
        $line = static::NS . '::groupware.' . $key;
        try {
            $v = trans($line);
        } catch (\Throwable $e) {
            return null;
        }
        return is_string($v) && $v !== $line ? $v : null;
    }

    protected static function fromFiles(string $key): ?string
    {
        foreach (array_unique([static::locale(), 'en', 'ja']) as $loc) {
            $words = static::file($loc);
            foreach (explode('.', $key) as $part) {
                if (!is_array($words) || !array_key_exists($part, $words)) {
                    $words = null;
                    break;
                }
                $words = $words[$part];
            }
            if (is_string($words)) {
                return $words;
            }
        }
        return null;
    }

    /** @return array<string, mixed> */
    protected static function file(string $locale): array
    {
        if (!array_key_exists($locale, static::$files)) {
            $path = __DIR__ . '/resources/lang/' . basename($locale) . '/groupware.php';
            $words = is_file($path) ? require $path : [];
            static::$files[$locale] = is_array($words) ? $words : [];
        }
        return static::$files[$locale];
    }
}
