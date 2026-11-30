<?php

namespace App\Plugins\ExmentPM;

/**
 * The names the portal gives a site (its tables, their columns and choices, its menus) in the other
 * languages, where Exment shows them.
 *
 * They are stored in Japanese ("schema." and the template's config.json): they are data, the same
 * for everyone. Exment 7.3 shows a name in the language of each user when it has one in its
 * options: name_locale_<locale> (tables, columns, menus), description_locale_<locale> (the
 * descriptions of tables) and select_item_valtext_locale_<locale> (the choices). The lines come
 * from the lang files (pmportal.php: "template." for the tables of the template, "schema." for the
 * tables and the menus the portal adds). A site that renamed something keeps its name: only what is
 * still as the portal made it gets the other languages, and a language already there stays. An
 * older Exment ignores these options. The same as the support desk's SdNames and the groupware's
 * add_gw_menu_name_locales.
 */
class PortalNames
{
    /** the languages the names are given in (Japanese is the stored one) */
    const LOCALES = ['en', 'de', 'es', 'ko', 'vi', 'zh_CN'];

    /** the version of the names given to a site set up before (in the setup state of the plugin) */
    const VERSION = 2;     // 2: also the views of the template and the choices of the columns the portal adds

    /** key of that version in the setup state (PortalSetup::state()) */
    const STATE_KEY = 'portal_names_version';

    /**
     * The line of the lang file in one language, or null when that language has none.
     */
    public static function line(string $locale, string $key): ?string
    {
        try {
            $line = PortalDefinition::viewNamespace() . '::' . PortalDefinition::LANG_FILE . '.' . $key;
            $translator = app('translator');
            if (!$translator->has($line, $locale, false)) {
                return null;
            }
            $text = $translator->get($line, [], $locale, false);
            return is_string($text) && trim($text) !== '' ? $text : null;
        } catch (\Throwable $e) {
            return null;
        }
    }

    /**
     * The line of each language under $prefix<locale>, where there is none yet.
     *
     * @param array<string, mixed>|null $options
     * @return array<string, mixed>
     */
    public static function add(?array $options, string $prefix, string $key): array
    {
        $options = $options ?? [];
        foreach (static::LOCALES as $locale) {
            if (isset($options[$prefix . $locale]) && trim(strval($options[$prefix . $locale])) !== '') {
                continue;
            }
            $line = static::line($locale, $key);
            if (isset($line)) {
                $options[$prefix . $locale] = $line;
            }
        }
        return $options;
    }

    /**
     * The template of the setup (templates/pm_portal/config.json, tables not yet prefixed) with the
     * names of its tables, columns and choices in the other languages.
     *
     * @param array<string, mixed> $json
     * @return array<string, mixed>
     */
    public static function localizeTemplate(array $json): array
    {
        foreach ((array) ($json['custom_tables'] ?? []) as $t => $table) {
            $name = strval($table['table_name'] ?? '');
            if ($name === '') {
                continue;
            }
            $json['custom_tables'][$t]['options'] = static::add((array) ($table['options'] ?? []), 'name_locale_', "template.table.$name");
            foreach ((array) ($table['custom_columns'] ?? []) as $c => $column) {
                $columnName = strval($column['column_name'] ?? '');
                $options = static::add((array) ($column['options'] ?? []), 'name_locale_', "template.column.$name.$columnName");
                $json['custom_tables'][$t]['custom_columns'][$c]['options'] = static::choices($options, "template.option.$name.$columnName");
            }
        }
        foreach ((array) ($json['custom_views'] ?? []) as $v => $view) {
            $suuid = strval($view['suuid'] ?? '');
            $table = strval($view['table_name'] ?? '');
            if ($suuid === '' || $table === '') {
                continue;
            }
            $json['custom_views'][$v]['options'] = static::add((array) ($view['options'] ?? []), 'name_locale_', "template.view.$table.$suuid");
        }
        return $json;
    }

    /**
     * The choices "value,text" in each language, when every value has a line in that language.
     *
     * @param array<string, mixed> $options
     * @return array<string, mixed>
     */
    public static function choices(array $options, string $key): array
    {
        $made = strval($options['select_item_valtext'] ?? '');
        if ($made === '') {
            return $options;
        }
        foreach (static::LOCALES as $locale) {
            $optionKey = 'select_item_valtext_locale_' . $locale;
            if (isset($options[$optionKey]) && trim(strval($options[$optionKey])) !== '') {
                continue;
            }
            $lines = [];
            foreach (preg_split('/\r\n|\r|\n/', $made) ?: [] as $row) {
                if (trim($row) === '') {
                    continue;
                }
                $value = trim(explode(',', $row, 2)[0]);
                $text = static::line($locale, "$key.$value");
                if (!isset($text)) {
                    $lines = null;
                    break;
                }
                $lines[] = $value . ',' . $text;
            }
            if (!empty($lines)) {
                $options[$optionKey] = implode("\n", $lines);
            }
        }
        return $options;
    }

    /**
     * A site set up (or waiting for the setup) before this version: the names of the other
     * languages, once. Never fails the page.
     */
    public static function ensure(): void
    {
        try {
            if (intval(array_get(PortalSetup::state(), self::STATE_KEY, 0)) >= self::VERSION) {
                return;
            }
            static::backfill();
            PortalSetup::patchState([self::STATE_KEY => self::VERSION]);
        } catch (\Throwable $e) {
            \Log::warning('ExmentPM could not give the names in the other languages: ' . $e->getMessage());
        }
    }

    /**
     * The tables, columns, choices and menus still as the portal made them get the other
     * languages. What a site changed, and a language already there, are left.
     *
     * @return int how many tables, columns and menus got something
     */
    public static function backfill(): int
    {
        $count = static::menus();
        if (!PortalSetup::isInstalled() || !hasTable('custom_tables')) {
            return $count;
        }
        $prefix = PortalSetup::prefix();
        $tables = [];
        $path = PortalSetup::templateConfigPath();
        $template = is_file($path) ? json_decode(strval(file_get_contents($path)), true) : null;
        if (is_array($template)) {
            $template = PortalSetup::applyPrefix(static::localizeTemplate($template), $prefix);
            $tables = array_merge($tables, (array) ($template['custom_tables'] ?? []));
            $count += static::views((array) ($template['custom_views'] ?? []));
        }
        $tables = array_merge($tables, (array) (PortalSchema::template(PortalUpgrade::names(), $prefix)['custom_tables'] ?? []));
        foreach ($tables as $table) {
            $count += static::table((array) $table);
        }
        if ($count > 0) {
            static::clearCache();
        }
        return $count;
    }

    /**
     * One table and its columns from the definition (names in Japanese, the others in its options).
     *
     * @param array<string, mixed> $table
     */
    protected static function table(array $table): int
    {
        $count = 0;
        $row = \DB::table('custom_tables')->where('table_name', strval($table['table_name'] ?? ''))->first();
        if (!isset($row)) {
            return 0;
        }
        $made = (array) ($table['options'] ?? []);
        $options = static::decode($row->options);
        $new = $options;
        if (strval($row->table_view_name) === strval($table['table_view_name'] ?? '')) {
            $new = static::copy($new, $made, 'name_locale_');
        }
        if (strval($row->description ?? '') === strval($table['description'] ?? '')) {
            $new = static::copy($new, $made, 'description_locale_');
        }
        if ($new !== $options) {
            \DB::table('custom_tables')->where('id', $row->id)->update(['options' => json_encode($new, JSON_UNESCAPED_UNICODE)]);
            $count++;
        }
        foreach ((array) ($table['custom_columns'] ?? []) as $column) {
            $columnRow = \DB::table('custom_columns')->where('custom_table_id', $row->id)->where('column_name', strval($column['column_name'] ?? ''))->first();
            if (!isset($columnRow)) {
                continue;
            }
            $made = (array) ($column['options'] ?? []);
            $options = static::decode($columnRow->options);
            $new = $options;
            if (strval($columnRow->column_view_name) === strval($column['column_view_name'] ?? '')) {
                $new = static::copy($new, $made, 'name_locale_');
            }
            $choices = strval($made['select_item_valtext'] ?? '');
            if ($choices !== '' && static::flat(strval($options['select_item_valtext'] ?? '')) === static::flat($choices)) {
                $new = static::copy($new, $made, 'select_item_valtext_locale_');
            }
            if ($new !== $options) {
                \DB::table('custom_columns')->where('id', $columnRow->id)->update(['options' => json_encode($new, JSON_UNESCAPED_UNICODE)]);
                $count++;
            }
        }
        return $count;
    }

    /**
     * The views of the template (by suuid), while their name is still the one the portal gave.
     *
     * @param array<int, mixed> $views
     */
    protected static function views(array $views): int
    {
        if (!hasTable('custom_views')) {
            return 0;
        }
        $count = 0;
        foreach ($views as $view) {
            $view = (array) $view;
            $suuid = strval($view['suuid'] ?? '');
            $row = $suuid === '' ? null : \DB::table('custom_views')->where('suuid', $suuid)->first();
            if (!isset($row) || strval($row->view_view_name) !== strval($view['view_view_name'] ?? '')) {
                continue;
            }
            $options = static::decode($row->options);
            $new = static::copy($options, (array) ($view['options'] ?? []), 'name_locale_');
            if ($new !== $options) {
                \DB::table('custom_views')->where('id', $row->id)->update(['options' => json_encode($new, JSON_UNESCAPED_UNICODE)]);
                $count++;
            }
        }
        return $count;
    }

    /**
     * The menus of the portal: the one before the setup and the one of the setup
     * ("プロジェクト管理"), while their title is still the one the portal gave.
     */
    public static function menus(): int
    {
        if (!hasTable('admin_menu')) {
            return 0;
        }
        $title = PortalDefinition::trans('schema.menu.single');
        $names = [PortalSetup::PRESETUP_MENU, PortalSetup::prefix() . PortalSchema::MENU_PAGE, PortalSchema::MENU_PAGE];
        $count = 0;
        foreach (\DB::table('admin_menu')->whereIn('menu_name', array_unique($names))->get() as $row) {
            if (strval($row->title) !== strval($title)) {
                continue;
            }
            $options = static::decode($row->options);
            $new = static::add($options, 'name_locale_', 'schema.menu.single');
            if ($new !== $options) {
                \DB::table('admin_menu')->where('id', $row->id)->update(['options' => json_encode($new, JSON_UNESCAPED_UNICODE)]);
                $count++;
            }
        }
        if ($count > 0) {
            static::clearCache();
        }
        return $count;
    }

    /**
     * The options of the languages ($prefix<locale>) from $made, where $options has none.
     *
     * @param array<string, mixed> $options
     * @param array<string, mixed> $made
     * @return array<string, mixed>
     */
    protected static function copy(array $options, array $made, string $prefix): array
    {
        foreach (static::LOCALES as $locale) {
            $key = $prefix . $locale;
            if (isset($made[$key]) && (!isset($options[$key]) || trim(strval($options[$key])) === '')) {
                $options[$key] = $made[$key];
            }
        }
        return $options;
    }

    /**
     * @param mixed $options
     * @return array<string, mixed>
     */
    protected static function decode($options): array
    {
        if (is_array($options)) {
            return $options;
        }
        $decoded = json_decode(strval($options ?? ''), true);
        return is_array($decoded) ? $decoded : [];
    }

    /** the choices with the line breaks and the spaces around them set aside */
    protected static function flat(string $text): string
    {
        return implode("\n", array_filter(array_map('trim', preg_split('/\r\n|\r|\n/', $text) ?: []), 'strlen'));
    }

    protected static function clearCache(): void
    {
        try {
            \Exceedone\Exment\Model\System::clearCache();
        } catch (\Throwable $e) {
            // the names show after the next change of the cache
        }
    }
}
