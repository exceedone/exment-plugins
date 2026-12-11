<?php

namespace App\Plugins\ExmentPM;

/**
 * The names a site gives in its settings (a priority, a reason to close, a custom attribute and its
 * choices), in other languages. One mechanism for every such name (no database: the CI checks it).
 *
 * - The name is stored once, as it is typed (Japanese on most sites). An issue keeps what it keeps
 *   today (the id of a row, or the text of a choice), so the lists, the filters, the addresses
 *   (?st=...), the saved conditions and the Excel / CSV files stay as they are.
 * - Beside it, one translation per language of LOCALES, each optional. A row of an Exment table
 *   keeps them in columns of their own named <column>_<locale> (name_en, name_vi: key()); a JSON
 *   definition keeps them as {"<locale>": "<text>"} (clean()).
 * - On the screen, a reader whose language has a translation reads it; else the name as before
 *   (PortalI18n::text(): the line of the lang file for a name ExmentPM wrote, else as stored).
 *
 * To give another list the same (the states, the kinds and the categories of a project): add the
 * columns with PortalSchema::translationColumns() (a new schema version), the roles name_<locale>
 * to its map in PortalSchema::COLUMNS, and its table role to PortalI18n::MASTER_ROLES (the states
 * and the kinds are there already). The screens that show its rows through PortalI18n::rowLabel()
 * / labelOf() then show the translations; the settings that edit it add one text field per
 * language (settings.blade.php: the fields name_<locale>).
 */
class PortalTranslations
{
    /** The languages a name can be given in, besides the one it is stored in. */
    const LOCALES = ['en', 'vi'];

    /** The longest translation kept (the names they stand beside are shorter). */
    const MAX_LENGTH = 100;

    /** @return array<int, string> */
    public static function locales(): array
    {
        return static::LOCALES;
    }

    /** The column (or key) of the translation of $base: name -> name_en. */
    public static function key(string $base, string $locale): string
    {
        return $base . '_' . $locale;
    }

    /**
     * The language of LOCALES a reader's locale reads its translations in: its own (en, vi), else
     * that of its language (en_US, en-GB -> en); null for a language that has none (ja, zh_CN...).
     */
    public static function localeOf(?string $locale): ?string
    {
        $l = strtolower(str_replace('-', '_', trim(strval($locale))));
        if ($l === '') {
            return null;
        }
        if (in_array($l, static::LOCALES, true)) {
            return $l;
        }
        $lang = explode('_', $l)[0];

        return in_array($lang, static::LOCALES, true) ? $lang : null;
    }

    /**
     * The translations as typed, kept: the languages of LOCALES only, trimmed, one line, cut to
     * $max; an empty one is left out (it means "as stored").
     *
     * @param mixed $input {"en": "...", "vi": "..."}
     * @return array<string, string>
     */
    public static function clean($input, int $max = self::MAX_LENGTH): array
    {
        $out = [];
        if (!is_array($input)) {
            return $out;
        }
        foreach (static::LOCALES as $locale) {
            $v = $input[$locale] ?? null;
            if (!is_scalar($v) || is_bool($v)) {
                continue;
            }
            $v = trim(preg_replace('/\s+/u', ' ', strval($v)) ?? '');
            if ($v === '') {
                continue;
            }
            $out[$locale] = mb_substr($v, 0, $max);
        }

        return $out;
    }

    /**
     * The translations kept beside a value of a row: name_en, name_vi... of $values.
     *
     * @param array<string, mixed> $values the row's values
     * @param array<string, string>|null $columns locale => column, when the columns are not
     *     named by key() (a site that renamed them); null: key($base, locale)
     * @return array<string, string>
     */
    public static function fromValues(array $values, string $base, ?array $columns = null): array
    {
        $input = [];
        foreach (static::LOCALES as $locale) {
            $column = $columns === null ? static::key($base, $locale) : ($columns[$locale] ?? null);
            if (is_string($column) && $column !== '' && array_key_exists($column, $values)) {
                $input[$locale] = $values[$column];
            }
        }

        return static::clean($input);
    }

    /**
     * The translation for a reader's locale, or null (none for that language, or empty).
     *
     * @param array<string, string> $translations
     */
    public static function pick(array $translations, ?string $locale): ?string
    {
        $l = static::localeOf($locale);
        if ($l === null) {
            return null;
        }
        $t = $translations[$l] ?? null;

        return is_string($t) && trim($t) !== '' ? $t : null;
    }

    /**
     * The name a reader reads: the translation for their locale, else $fallback (the name as it
     * was shown before there were translations), else the stored name.
     *
     * @param array<string, string> $translations
     * @param string|null $fallback
     */
    public static function label(string $stored, array $translations, ?string $locale, ?string $fallback = null): string
    {
        return static::pick($translations, $locale) ?? $fallback ?? $stored;
    }
}
