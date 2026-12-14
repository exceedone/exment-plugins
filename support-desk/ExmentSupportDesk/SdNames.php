<?php

namespace App\Plugins\ExmentSupportDesk;

/**
 * The names the support desk gives a site (its tables, their columns and descriptions, the
 * choices of its columns, its menu) in the other languages, where Exment shows them.
 *
 * They are stored in Japanese (Schema::tables()): they are data, the same for everyone. Exment
 * 7.3 shows a name in the language of each user when it has one in its options:
 * name_locale_<locale> (tables, columns, menus), description_locale_<locale> and
 * select_item_valtext_locale_<locale> (the descriptions and the choices, 7.3.0). The lines come
 * from the lang files (sd.php, group "names"). A site that renamed something keeps its name: only
 * what is still as the support desk made it gets the other languages. An older Exment ignores
 * these options.
 */
class SdNames
{
    /** the languages the names are given in (Japanese is the stored one) */
    const LOCALES = ['en', 'de', 'es', 'ko', 'vi', 'zh_CN'];

    /**
     * The template (Schema::template()) with the names in the other languages.
     *
     * @param array<string, mixed> $template
     * @return array<string, mixed>
     */
    public static function localize(array $template): array
    {
        foreach ((array) ($template['custom_views'] ?? []) as $v => $view) {
            $suuid = strval($view['suuid'] ?? '');
            $template['custom_views'][$v]['options'] = static::names((array) ($view['options'] ?? []), 'name_locale_', "names.view.$suuid");
        }
        foreach ((array) ($template['custom_tables'] ?? []) as $t => $table) {
            $name = strval($table['table_name'] ?? '');
            $template['custom_tables'][$t]['options'] = static::tableOptions($name, (array) ($table['options'] ?? []));
            foreach ((array) ($table['custom_columns'] ?? []) as $c => $column) {
                $template['custom_tables'][$t]['custom_columns'][$c]['options'] =
                    static::columnOptions($name, strval($column['column_name'] ?? ''), (array) ($column['options'] ?? []));
            }
        }
        return $template;
    }

    /**
     * A site set up before: the tables, columns and menu still as the support desk made them get
     * the other languages. What a site changed, and a language already there, are left.
     *
     * @return int how many tables, columns and menus got something
     */
    public static function backfill(): int
    {
        $count = 0;
        $defaults = [];
        foreach (Schema::tables() as $name => $def) {
            $defaults[$name] = $def;
        }
        foreach (Schema::template()['custom_tables'] as $table) {
            $name = strval($table['table_name']);
            $row = \DB::table('custom_tables')->where('table_name', $name)->first();
            if (!isset($row)) {
                continue;
            }
            $options = static::decode($row->options);
            $new = $options;
            if (strval($row->table_view_name) === strval($table['table_view_name'])) {
                $new = static::names($new, 'name_locale_', "names.table.$name");
            }
            if (strval($row->description) === strval($table['description'])) {
                $new = static::names($new, 'description_locale_', "names.description.$name");
            }
            if ($new !== $options) {
                \DB::table('custom_tables')->where('id', $row->id)->update(['options' => json_encode($new, JSON_UNESCAPED_UNICODE)]);
                $count++;
            }
            foreach ($table['custom_columns'] as $column) {
                $columnName = strval($column['column_name']);
                $columnRow = \DB::table('custom_columns')->where('custom_table_id', $row->id)->where('column_name', $columnName)->first();
                if (!isset($columnRow)) {
                    continue;
                }
                $options = static::decode($columnRow->options);
                $new = $options;
                if (strval($columnRow->column_view_name) === strval($column['column_view_name'])) {
                    $new = static::names($new, 'name_locale_', "names.column.$name.$columnName");
                }
                $made = strval($column['options']['select_item_valtext'] ?? '');
                if ($made !== '' && static::flat(strval($options['select_item_valtext'] ?? '')) === static::flat($made)) {
                    $new = static::choices($new, $name, $columnName, $made);
                }
                if ($new !== $options) {
                    \DB::table('custom_columns')->where('id', $columnRow->id)->update(['options' => json_encode($new, JSON_UNESCAPED_UNICODE)]);
                    $count++;
                }
            }
        }
        foreach ((array) (Schema::template()['custom_views'] ?? []) as $view) {
            $suuid = strval($view['suuid'] ?? '');
            $row = $suuid === '' ? null : \DB::table('custom_views')->where('suuid', $suuid)->first();
            if (!isset($row) || strval($row->view_view_name) !== strval($view['view_view_name'])) {
                continue;
            }
            $options = static::decode($row->options);
            $new = static::names($options, 'name_locale_', "names.view.$suuid");
            if ($new !== $options) {
                \DB::table('custom_views')->where('id', $row->id)->update(['options' => json_encode($new, JSON_UNESCAPED_UNICODE)]);
                $count++;
            }
        }
        $count += static::menu();
        return $count;
    }

    /**
     * The menu of the plugin in the other languages, when its title is still the one the support
     * desk gave: the group "サポートデスク" (and the entry of the desk at the top of the menu), and
     * the entry of the desk in the group, 「チケット」 (Schema::DESK_TITLE).
     *
     * The entry of the desk in the group it_support had the name of the group before (schema 17):
     * while it still has it, it gets DESK_TITLE, and its names in the other languages that are
     * still the ones of the group get the ones of the tickets (a name the site gave stays).
     */
    public static function menu(): int
    {
        if (!hasTable('admin_menu')) {
            return 0;
        }
        $count = 0;
        $group = \DB::table('admin_menu')->where('menu_type', 'parent_node')->where('menu_name', 'it_support')->value('id');
        if (isset($group)) {
            $desk = \DB::table('admin_menu')->where('menu_type', 'plugin')->where('menu_name', 'sd_desk')
                ->where('parent_id', $group)->where('title', Schema::MENU_TITLE)->first();
            if (isset($desk)) {
                $options = static::decode($desk->options);
                foreach (static::LOCALES as $locale) {
                    $key = 'name_locale_' . $locale;
                    $old = Lang::in($locale, 'v_nav.support_desk');
                    if (isset($options[$key]) && isset($old) && strval($options[$key]) === $old) {
                        unset($options[$key]);
                    }
                }
                \DB::table('admin_menu')->where('id', $desk->id)->update([
                    'title' => Schema::DESK_TITLE,
                    'options' => json_encode(static::names($options, 'name_locale_', 'v_nav.desk_menu'), JSON_UNESCAPED_UNICODE),
                    'updated_at' => now(),
                ]);
                $count++;
            }
        }
        $rows = \DB::table('admin_menu')->whereIn('title', [Schema::MENU_TITLE, Schema::DESK_TITLE])
            ->where(function ($q) {
                $q->where(function ($q) {
                    $q->where('menu_type', 'plugin')->where('menu_name', 'sd_desk');
                })->orWhere('menu_type', 'parent_node');
            })->get();
        foreach ($rows as $row) {
            // a group named チケット is not one of the support desk
            if ($row->menu_type !== 'plugin' && $row->title !== Schema::MENU_TITLE) {
                continue;
            }
            $options = static::decode($row->options);
            $new = static::names($options, 'name_locale_', $row->title === Schema::DESK_TITLE ? 'v_nav.desk_menu' : 'v_nav.support_desk');
            if ($new !== $options) {
                \DB::table('admin_menu')->where('id', $row->id)->update(['options' => json_encode($new, JSON_UNESCAPED_UNICODE)]);
                $count++;
            }
        }
        return $count;
    }

    /**
     * @param array<string, mixed> $options
     * @return array<string, mixed>
     */
    protected static function tableOptions(string $table, array $options): array
    {
        $options = static::names($options, 'name_locale_', "names.table.$table");
        return static::names($options, 'description_locale_', "names.description.$table");
    }

    /**
     * @param array<string, mixed> $options
     * @return array<string, mixed>
     */
    protected static function columnOptions(string $table, string $column, array $options): array
    {
        $options = static::names($options, 'name_locale_', "names.column.$table.$column");
        $made = strval($options['select_item_valtext'] ?? '');
        return $made === '' ? $options : static::choices($options, $table, $column, $made);
    }

    /**
     * The line of each language under $prefix<locale>, where there is none yet.
     *
     * @param array<string, mixed> $options
     * @return array<string, mixed>
     */
    protected static function names(array $options, string $prefix, string $key): array
    {
        foreach (static::LOCALES as $locale) {
            $line = Lang::in($locale, $key);
            if (isset($line) && !isset($options[$prefix . $locale])) {
                $options[$prefix . $locale] = $line;
            }
        }
        return $options;
    }

    /**
     * The choices "value,text" in each language, when every text of that language is there.
     *
     * @param array<string, mixed> $options
     * @return array<string, mixed>
     */
    protected static function choices(array $options, string $table, string $column, string $made): array
    {
        foreach (static::LOCALES as $locale) {
            $key = 'select_item_valtext_locale_' . $locale;
            if (isset($options[$key])) {
                continue;
            }
            $lines = [];
            foreach (preg_split('/\r\n|\r|\n/', $made) ?: [] as $line) {
                if (trim($line) === '') {
                    continue;
                }
                $value = trim(explode(',', $line, 2)[0]);
                $text = Lang::in($locale, "names.option.$table.$column.$value");
                if (!isset($text)) {
                    $lines = null;
                    break;
                }
                $lines[] = $value . ',' . $text;
            }
            if (!empty($lines)) {
                $options[$key] = implode("\n", $lines);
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
        $decoded = is_string($options) ? json_decode($options, true) : null;
        return is_array($decoded) ? $decoded : [];
    }

    protected static function flat(string $text): string
    {
        return trim(str_replace(["\r\n", "\r"], "\n", $text));
    }
}
