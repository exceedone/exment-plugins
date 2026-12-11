<?php

namespace App\Plugins\ExmentSupportDesk;

/**
 * The words of the screens, from resources/lang/<locale>/line.php.
 *
 * A line is read in the user's language (Exment sets the app locale for each user), then in
 * English, then in Japanese: the first that has it. The files are read here and not through
 * Laravel's translator, so the webhook (no login, no plugin namespace yet) and the batch
 * read them the same way.
 */
class Lang
{
    /** @var array<string, array<mixed>> */
    protected static $files = [];

    /** The locales a line is looked up in, in order. */
    public static function locales(): array
    {
        $current = '';
        try {
            $current = strval(app()->getLocale());
        } catch (\Throwable $e) {
            $current = '';
        }
        return array_values(array_unique(array_filter([$current, 'en', 'ja'], 'strlen')));
    }

    /**
     * One lang file, read once.
     *
     * @return array<mixed>
     */
    protected static function file(string $locale): array
    {
        if (!array_key_exists($locale, static::$files)) {
            $path = __DIR__ . '/resources/lang/' . $locale . '/line.php';
            $lines = [];
            if (preg_match('/^[A-Za-z_]+$/', $locale) === 1 && is_file($path)) {
                $read = require $path;
                $lines = is_array($read) ? $read : [];
            }
            static::$files[$locale] = $lines;
        }
        return static::$files[$locale];
    }

    /**
     * A value of a lang file by its dotted key, or null.
     *
     * @return mixed
     */
    protected static function find(string $locale, string $key)
    {
        $value = static::file($locale);
        foreach (explode('.', $key) as $part) {
            if (!is_array($value) || !array_key_exists($part, $value)) {
                return null;
            }
            $value = $value[$part];
        }
        return $value;
    }

    /** The line of one language, or null (the names of the tables in every language). */
    public static function in(string $locale, string $key): ?string
    {
        $value = static::find($locale, $key);
        return is_string($value) && $value !== '' ? $value : null;
    }

    /** Whether some locale has the line. */
    public static function has(string $key): bool
    {
        foreach (static::locales() as $locale) {
            if (static::find($locale, $key) !== null) {
                return true;
            }
        }
        return false;
    }

    /**
     * The line in the user's language. :name in the line is replaced with $replace['name'].
     *
     * @param array<string, mixed> $replace
     */
    public static function t(string $key, array $replace = []): string
    {
        foreach (static::locales() as $locale) {
            $value = static::find($locale, $key);
            if (is_string($value)) {
                return static::replace($value, $replace);
            }
        }
        return $key;
    }

    /**
     * A group of lines (for a script): each line in the first language that has it.
     *
     * @return array<string, mixed>
     */
    public static function group(string $key): array
    {
        $out = [];
        foreach (array_reverse(static::locales()) as $locale) {
            $value = static::find($locale, $key);
            if (is_array($value)) {
                $out = array_replace($out, $value);
            }
        }
        return $out;
    }

    /**
     * The labels of a word list: each label of $words (key => label) in the user's language
     * when the lang files have $group.key, else as given.
     *
     * @param array<string|int, string> $words
     * @return array<string|int, string>
     */
    public static function labels(string $group, array $words): array
    {
        $out = [];
        foreach ($words as $key => $label) {
            $out[$key] = static::has($group . '.' . $key) ? static::t($group . '.' . $key) : $label;
        }
        return $out;
    }

    /**
     * @param array<string, mixed> $replace
     */
    protected static function replace(string $line, array $replace): string
    {
        if (count($replace) === 0) {
            return $line;
        }
        $map = [];
        foreach ($replace as $name => $value) {
            $map[':' . $name] = strval($value);
        }
        return strtr($line, $map);
    }
}
