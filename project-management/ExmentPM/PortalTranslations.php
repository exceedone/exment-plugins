<?php

namespace App\Plugins\ExmentPM;

/**
 * The names a site gives in its settings (a priority, a reason to close, a custom attribute and its
 * choices), in other languages. One mechanism for every such name, and the one place that answers
 * "the label for this reader" (pick() / label()).
 *
 * - The name is stored once, as it is typed (Japanese on most sites: BASE_LOCALE). An issue keeps
 *   what it keeps today (the id of a row, or the text of a choice), so the lists, the filters, the
 *   addresses (?st=...), the saved conditions and the Excel / CSV files stay as they are.
 * - Beside it, one translation per language, each optional, for any language Exment has
 *   (locales(): the languages of Exment itself, UserLocale::installed(); a language Exment adds
 *   is offered at once, with no new column). A row of an Exment table keeps them as one JSON text
 *   {"de": "...", "en": "...", "zh_CN": "..."} in the column <base>_i18n (schema 35: name_i18n,
 *   decode() / encode()); a JSON definition keeps the same object (clean()). Schema 34 kept en and
 *   vi in columns of their own (name_en, name_vi: LEGACY_LOCALES): they are still read, under the
 *   JSON one (fromValues()), and the upgrade to 35 copies them into it.
 * - On the screen, a reader whose language has a translation reads it; else the name as before
 *   (PortalI18n::text(): the line of the lang file for a name ExmentPM wrote, else as stored).
 * - Which languages the settings screens offer a field for is the site's choice (「このサイトで使う
 *   言葉」, siteLocales()). A translation of a language left out is kept, and still shown to a
 *   reader of that language.
 * - The rows ExmentPM itself makes (the priorities and the reasons to close) come with their
 *   translations, from the lang files (builtIns(), seedMissing()).
 *
 * To give another list the same (the states, the kinds and the categories of a project): add the
 * column with PortalSchema::translationColumn() (a new schema version), the role name_i18n to its
 * map in PortalSchema::COLUMNS, and its table role to PortalI18n::MASTER_ROLES (the states and
 * the kinds are there already). The screens that show its rows through PortalI18n::rowLabel() /
 * labelOf() then show the translations.
 */
class PortalTranslations
{
    /** The language the names are stored in (PortalDefinition::LANG_LOCALE): never a translation. */
    const BASE_LOCALE = 'ja';

    /** Schema 34: the languages that had a column of their own (name_en, name_vi). */
    const LEGACY_LOCALES = ['en', 'vi'];

    /** The key of the JSON column in a map of columns (fromValues()). */
    const JSON_ROLE = 'i18n';

    /** The longest translation kept (the names they stand beside are shorter). */
    const MAX_LENGTH = 100;

    /** The most languages one name keeps. */
    const MAX_LOCALES = 50;

    /** The key of the site's choice of languages in the plugin's state (PortalSetup). */
    const STATE_KEY = 'translation_locales';

    /** Exment's languages of a user (the language each user chooses; an older Exment has no such class). */
    const USER_LOCALE = 'Exceedone\Exment\Services\UserLocale';

    /** The kinds of rows ExmentPM makes, with their names in the lang files (schema.values.<kind>). */
    const BUILT_IN_KINDS = ['priority', 'resolution'];

    /** @var array<int, string>|null the languages, for the tests (useLocales()) */
    protected static $locales = null;

    /** @var array<string, array<string, array<string, string>>> kind => stored name => translations */
    protected static $builtIns = [];

    /**
     * The languages a name can be given in, besides BASE_LOCALE: Exment's own list (the folders of
     * its resources/lang, and EXMENT_SYSTEM_LOCALE_OPTIONS), so a language Exment adds is offered
     * too. An older Exment without it: SystemLocale's list, else the lang folders of ExmentPM.
     *
     * @return array<int, string>
     */
    public static function locales(): array
    {
        $list = static::$locales;
        if ($list === null) {
            $list = [];
            try {
                // by name: an Exment before UserLocale does not have the class
                $userLocale = static::USER_LOCALE;
                $systemLocale = 'Exceedone\Exment\Enums\SystemLocale';
                if (class_exists($userLocale) && method_exists($userLocale, 'installed')) {
                    $list = (array) call_user_func([$userLocale, 'installed']);
                } elseif (class_exists($systemLocale) && method_exists($systemLocale, 'getLocaleOptions')) {
                    $list = array_keys((array) call_user_func([$systemLocale, 'getLocaleOptions']));
                }
            } catch (\Throwable $e) {
                $list = [];
            }
            if ($list === []) {
                $list = static::pluginLocales();
            }
        }
        $out = [];
        foreach ($list as $locale) {
            $l = static::canonical(strval($locale));
            if ($l !== null && $l !== static::BASE_LOCALE && !in_array($l, $out, true)) {
                $out[] = $l;
            }
        }

        return $out;
    }

    /**
     * For the tests: the list of Exment's languages (null: ask Exment again).
     *
     * @param array<int, string>|null $locales
     */
    public static function useLocales(?array $locales): void
    {
        static::$locales = $locales;
    }

    /**
     * The languages ExmentPM has lang files for (resources/lang/<locale>/pmportal.php).
     *
     * @return array<int, string>
     */
    public static function pluginLocales(): array
    {
        $out = [];
        foreach (glob(__DIR__ . '/resources/lang/*/pmportal.php') ?: [] as $file) {
            $l = static::canonical(basename(dirname($file)));
            if ($l !== null) {
                $out[] = $l;
            }
        }
        sort($out);

        return $out;
    }

    /**
     * A locale as Exment names its folders: en, zh_CN, pt_BR, zh_Hant; null for what is not one.
     */
    public static function canonical(?string $locale): ?string
    {
        $l = str_replace('-', '_', trim(strval($locale)));
        if (!preg_match('/^([A-Za-z]{2,3})(?:_([A-Za-z0-9]{2,8}))?$/', $l, $m)) {
            return null;
        }
        $lang = strtolower($m[1]);
        if (!isset($m[2]) || $m[2] === '') {
            return $lang;
        }
        $region = $m[2];
        if (strlen($region) === 2 && ctype_alpha($region)) {
            $region = strtoupper($region);
        } elseif (strlen($region) === 4 && ctype_alpha($region)) {
            $region = ucfirst(strtolower($region));
        }

        return $lang . '_' . $region;
    }

    /** The column (or key) of a schema 34 translation of $base: name -> name_en. */
    public static function key(string $base, string $locale): string
    {
        return $base . '_' . $locale;
    }

    /** The JSON column of the translations of $base: name -> name_i18n. */
    public static function jsonKey(string $base): string
    {
        return $base . '_' . static::JSON_ROLE;
    }

    /**
     * The language among $among a reader's locale reads its translations in, as Exment matches a
     * language (UserLocale::match()): the same one (zh_CN), else that of its language (en_US,
     * en-GB -> en), else one of the same language (zh -> zh_CN); null for none (ja, a language
     * with no translation).
     *
     * @param array<int, string>|null $among null: locales()
     */
    public static function localeOf(?string $locale, ?array $among = null): ?string
    {
        $l = static::canonical($locale);
        if ($l === null || $l === static::BASE_LOCALE) {
            return null;
        }
        $among = $among ?? static::locales();
        $norm = function ($x) {
            return strtolower(str_replace('-', '_', strval($x)));
        };
        foreach ($among as $a) {
            if ($norm($a) === strtolower($l)) {
                return strval($a);
            }
        }
        $lang = explode('_', strtolower($l))[0];
        foreach ($among as $a) {
            if ($norm($a) === $lang) {
                return strval($a);
            }
        }
        foreach ($among as $a) {
            if (explode('_', $norm($a))[0] === $lang) {
                return strval($a);
            }
        }

        return null;
    }

    /**
     * The translations as typed, kept: any language (BASE_LOCALE aside), named as Exment names it
     * (canonical()), trimmed, one line, cut to $max; an empty one is left out (it means "as
     * stored").
     *
     * @param mixed $input {"en": "...", "de": "..."}
     * @return array<string, string>
     */
    public static function clean($input, int $max = self::MAX_LENGTH): array
    {
        $out = [];
        if (!is_array($input)) {
            return $out;
        }
        foreach ($input as $locale => $v) {
            $locale = static::canonical(strval($locale));
            if ($locale === null || $locale === static::BASE_LOCALE || isset($out[$locale])) {
                continue;
            }
            if (!is_scalar($v) || is_bool($v)) {
                continue;
            }
            $v = trim(preg_replace('/\s+/u', ' ', strval($v)) ?? '');
            if ($v === '') {
                continue;
            }
            $out[$locale] = mb_substr($v, 0, $max);
            if (count($out) >= static::MAX_LOCALES) {
                break;
            }
        }
        ksort($out);

        return $out;
    }

    /**
     * The translations a JSON column keeps (a text, or already decoded).
     *
     * @param mixed $stored
     * @return array<string, string>
     */
    public static function decode($stored, int $max = self::MAX_LENGTH): array
    {
        if (is_string($stored)) {
            $stored = trim($stored) === '' ? [] : json_decode($stored, true);
        } elseif (is_object($stored)) {
            $stored = (array) $stored;
        }

        return static::clean($stored, $max);
    }

    /**
     * The text a JSON column keeps; null for none.
     *
     * @param array<string, string> $translations
     */
    public static function encode(array $translations): ?string
    {
        $t = static::clean($translations);

        return $t === [] ? null : strval(json_encode($t, JSON_UNESCAPED_UNICODE));
    }

    /**
     * The translations kept beside a value of a row: the JSON column (name_i18n) and, under it,
     * the columns of schema 34 (name_en, name_vi: a site before the upgrade reads them as today).
     *
     * @param array<string, mixed> $values the row's values
     * @param array<string, string>|null $columns where they are: [JSON_ROLE => the JSON column,
     *     locale => a schema 34 column]; null: jsonKey($base) and key($base, LEGACY_LOCALES)
     * @return array<string, string>
     */
    public static function fromValues(array $values, string $base, ?array $columns = null): array
    {
        if ($columns === null) {
            $columns = [static::JSON_ROLE => static::jsonKey($base)];
            foreach (static::LEGACY_LOCALES as $locale) {
                $columns[$locale] = static::key($base, $locale);
            }
        }
        $legacy = [];
        $json = [];
        foreach ($columns as $role => $column) {
            if (!is_string($column) || $column === '' || !array_key_exists($column, $values)) {
                continue;
            }
            if ($role === static::JSON_ROLE) {
                $json = static::decode($values[$column]);
            } else {
                $legacy[$role] = $values[$column];
            }
        }
        $out = $json + static::clean($legacy);
        ksort($out);

        return $out;
    }

    /**
     * $old with the edits of a settings screen: a language typed, a language emptied (taken off);
     * the languages the screen did not show are kept.
     *
     * @param array<string, string> $old
     * @param array<string, mixed> $edits locale => text ('' takes it off)
     * @return array<string, string>
     */
    public static function merge(array $old, array $edits): array
    {
        $out = static::clean($old);
        foreach ($edits as $locale => $text) {
            $l = static::canonical(strval($locale));
            if ($l === null) {
                continue;
            }
            unset($out[$l]);
            $out += static::clean([$l => $text]);
        }
        ksort($out);

        return $out;
    }

    /**
     * The translation for a reader's locale, or null (none for that language, or empty). A
     * language not on the site's list is still read: what was typed stays shown.
     *
     * @param array<string, string> $translations
     */
    public static function pick(array $translations, ?string $locale): ?string
    {
        $l = static::localeOf($locale, array_keys($translations));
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

    // ---- the languages of the site -------------------------------------------------------------

    /**
     * The languages the settings screens give a field to (「このサイトで使う言葉」), among
     * $available (locales()), in its order.
     *
     * Saved: as saved (those still available). Never saved: the language of the site, the
     * languages people chose for themselves, and those a translation was typed in (so what a site
     * typed before, en and vi, stays on screen).
     *
     * @param array<int, string>|null $saved the site's choice; null: never saved
     * @param array<int, string> $available
     * @param string|null $siteDefault the language of the site (APP_LOCALE)
     * @param array<int, string> $userLocales the languages the users chose
     * @param array<int, string> $typed the languages a translation was typed in
     * @return array<int, string>
     */
    public static function siteLocales(?array $saved, array $available, ?string $siteDefault, array $userLocales = [], array $typed = []): array
    {
        $want = [];
        $wanted = $saved ?? array_merge([$siteDefault], $userLocales, $typed);
        foreach ($wanted as $locale) {
            $l = static::localeOf(is_scalar($locale) ? strval($locale) : null, $available);
            if ($l !== null) {
                $want[$l] = true;
            }
        }

        return array_values(array_filter($available, function ($l) use ($want) {
            return isset($want[$l]);
        }));
    }

    /**
     * The site's choice, as saved (null: never saved).
     *
     * @param array<string, mixed> $state PortalSetup::state()
     * @return array<int, string>|null
     */
    public static function savedLocales(array $state): ?array
    {
        $saved = $state[static::STATE_KEY] ?? null;
        if (!is_array($saved)) {
            return null;
        }
        $out = [];
        foreach ($saved as $locale) {
            $l = is_scalar($locale) ? static::canonical(strval($locale)) : null;
            if ($l !== null && $l !== static::BASE_LOCALE && !in_array($l, $out, true)) {
                $out[] = $l;
            }
        }

        return $out;
    }

    /**
     * The name of a language in that language (Exment's, else intl's, else the code).
     */
    public static function languageName(string $locale): string
    {
        try {
            if (class_exists(static::USER_LOCALE) && method_exists(static::USER_LOCALE, 'label')) {
                return strval(call_user_func([static::USER_LOCALE, 'label'], $locale));
            }
        } catch (\Throwable $e) {
            // below
        }
        if (class_exists(\Locale::class)) {
            $name = \Locale::getDisplayName(str_replace('_', '-', $locale), str_replace('_', '-', $locale));
            if (is_string($name) && $name !== '') {
                return $name;
            }
        }

        return $locale;
    }

    // ---- the rows ExmentPM makes ---------------------------------------------------------------

    /**
     * The names ExmentPM gives the rows of a kind (schema.values.<kind> of the lang files): the
     * stored (BASE_LOCALE) name => its translations, read from the files themselves (no Laravel).
     *
     * @return array<string, array<string, string>>
     */
    public static function builtIns(string $kind): array
    {
        if (isset(static::$builtIns[$kind])) {
            return static::$builtIns[$kind];
        }
        $read = function (string $locale) use ($kind) {
            $file = __DIR__ . '/resources/lang/' . $locale . '/pmportal.php';
            if (!is_file($file)) {
                return [];
            }
            $lines = include $file;
            $values = is_array($lines) ? ($lines['schema']['values'][$kind] ?? []) : [];

            return is_array($values) ? $values : [];
        };
        $base = $read(static::BASE_LOCALE);
        $out = [];
        foreach (static::pluginLocales() as $locale) {
            if ($locale === static::BASE_LOCALE) {
                continue;
            }
            foreach ($read($locale) as $key => $text) {
                $stored = $base[$key] ?? null;
                if (is_string($stored) && $stored !== '' && is_string($text) && trim($text) !== '') {
                    $out[$stored][$locale] = $text;
                }
            }
        }
        foreach ($out as $stored => $t) {
            $out[$stored] = static::clean($t);
        }

        return static::$builtIns[$kind] = $out;
    }

    /**
     * The translations of a row with those of ExmentPM's name put in where a language has none,
     * when the row still has the name ExmentPM gave it. A row the site renamed, and a language
     * someone typed, are left as they are.
     *
     * @param array<string, string> $current the row's translations
     * @param array<string, array<string, string>> $builtIns builtIns()
     * @return array<string, string>
     */
    public static function seedMissing(array $current, string $stored, array $builtIns): array
    {
        $seed = $builtIns[$stored] ?? null;
        if (!is_array($seed)) {
            return $current;
        }
        $out = $current + $seed;
        ksort($out);

        return $out;
    }

    /**
     * Schema 35, a row of a list: the JSON text its column of translations is to hold - the
     * translations of schema 34 (name_en, name_vi) copied in where it has none, and ExmentPM's own
     * for a row that still has ExmentPM's name, where a language has none -, or null when it holds
     * that already (nothing to write).
     *
     * @param array<string, mixed> $values the row's values
     * @param string $nameColumn the column of the stored name
     * @param array<string, string> $columns as fromValues(), with JSON_ROLE
     * @param array<string, array<string, string>> $builtIns builtIns()
     */
    public static function upgraded(array $values, string $nameColumn, array $columns, array $builtIns): ?string
    {
        $json = $columns[static::JSON_ROLE] ?? null;
        if (!is_string($json) || $json === '') {
            return null;
        }
        $current = static::decode($values[$json] ?? null);
        $wanted = static::seedMissing(static::fromValues($values, 'name', $columns), strval($values[$nameColumn] ?? ''), $builtIns);

        return $wanted === $current ? null : static::encode($wanted);
    }

    /**
     * The languages a translation was typed in on the rows given: those that are not just
     * ExmentPM's own (seedMissing()) for a row with ExmentPM's name.
     *
     * @param array<int, array{0: string, 1: array<string, string>}> $rows [stored name, translations]
     * @param array<string, array<string, string>> $builtIns
     * @return array<int, string>
     */
    public static function typedLocales(array $rows, array $builtIns): array
    {
        $out = [];
        foreach ($rows as [$stored, $translations]) {
            foreach ($translations as $locale => $text) {
                if (($builtIns[$stored][$locale] ?? null) === $text) {
                    continue;
                }
                $out[$locale] = true;
            }
        }
        $out = array_keys($out);
        sort($out);

        return $out;
    }
}
