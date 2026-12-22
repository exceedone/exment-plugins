<?php

namespace App\Plugins\ExmentPM;

/**
 * The names ExmentPM wrote into a site, shown in the language of the person who reads them.
 *
 * The tables, the columns, their help, the choices and the master rows (states, kinds,
 * priorities...) are stored once, in LANG_LOCALE (Japanese): they are data, the same for
 * everyone. On the screen, a name is shown in the reader's language when:
 * - the site gave it a name in that language (Exment 7.3: the option name_locale_<locale> of a
 *   table or a column), or
 * - it is still the name ExmentPM wrote (the same text as ExmentPM's Japanese line): then the
 *   line of the reader's language is shown.
 * A name the site changed is the site's own: it is shown as it is.
 *
 * A row of a master table may also carry the site's own name in other languages (the priorities
 * and the reasons to close: the column name_i18n, and name_en / name_vi of schema 34,
 * PortalTranslations). That comes first
 * for a reader of that language (rowLabel(), labelOf() with the row's values, masterNames()).
 */
class PortalI18n
{
    /** the groups of the lang file whose Japanese lines may be stored in a site */
    const GROUPS = ['schema', 'template'];

    /** @var array<string, string>|null the stored (Japanese) text => the key of its line */
    protected static $keys = null;

    /** @var array<string, string> the text shown, by locale and stored text */
    protected static $cache = [];

    public static function locale(): string
    {
        try {
            return strval(app()->getLocale());
        } catch (\Throwable $e) {
            return PortalDefinition::LANG_LOCALE;
        }
    }

    /**
     * A stored name in the reader's language, when it is one ExmentPM wrote.
     *
     * @param mixed $stored
     */
    public static function text($stored): string
    {
        if (!is_string($stored) || $stored === '') {
            return is_scalar($stored) ? strval($stored) : '';
        }
        $locale = static::locale();
        if ($locale === PortalDefinition::LANG_LOCALE) {
            return $stored;
        }
        $cacheKey = $locale . "\n" . $stored;
        if (array_key_exists($cacheKey, static::$cache)) {
            return static::$cache[$cacheKey];
        }
        $shown = $stored;
        $key = static::keys()[static::normalize($stored)] ?? null;
        if (isset($key)) {
            $shown = static::line($key, $locale) ?? static::line($key, PortalDefinition::LANG_FALLBACK) ?? $stored;
        }
        return static::$cache[$cacheKey] = $shown;
    }

    /**
     * The name of a column: the site's name in the reader's language, else the stored one.
     *
     * @param mixed $column a CustomColumn
     */
    public static function column($column): string
    {
        $own = static::ownName($column);
        return $own ?? static::text(strval($column->column_view_name ?? ''));
    }

    /**
     * The name of a table, the same way.
     *
     * @param mixed $table a CustomTable
     */
    public static function table($table): string
    {
        $own = static::ownName($table);
        return $own ?? static::text(strval($table->table_view_name ?? ''));
    }

    /**
     * The help of a column.
     *
     * @param mixed $column a CustomColumn
     */
    public static function help($column): ?string
    {
        $help = $column->options['help'] ?? null;
        return is_string($help) && $help !== '' ? static::text($help) : null;
    }

    /** the roles of the master tables whose rows ExmentPM names (states, kinds, priorities...) */
    const MASTER_ROLES = ['status_table', 'issue_type_table', 'priority_table', 'resolution_table'];

    /** the map of the columns of each master table (PortalDefinition::config()), by its role */
    const ROW_MAPS = [
        'status_table' => 'status_row',
        'issue_type_table' => 'issue_type_row',
        'priority_table' => 'priority_row',
        'resolution_table' => 'resolution_row',
    ];

    /**
     * The label of a row: in the reader's language when it is a row of a master table (a state,
     * a kind, a priority, a reason to close): the name the site gave it in that language
     * (PortalTranslations: the column name_i18n, and name_en / name_vi of schema 34), else the line of the lang file when
     * ExmentPM named it, else as stored. Other rows (issues, projects, users...) are people's own
     * words: as they are.
     *
     * @param mixed $row a CustomValue
     */
    public static function rowLabel($row): string
    {
        $label = strval($row->getLabel());
        $table = $row->custom_table ?? null;
        $name = is_object($table) ? strval($table->table_name ?? '') : '';
        if ($name === '' || !static::isMaster($name)) {
            return $label;
        }
        $values = $row->value ?? null;

        return static::shown($name, $label, is_array($values) ? $values : (is_object($values) ? (array) $values : []));
    }

    /**
     * A label of a row of the table $tableName (when only the name of the table is at hand), and
     * the row's values when they are (for the names the site gave it in other languages).
     *
     * @param array<string, mixed>|null $values
     */
    public static function labelOf(string $tableName, string $label, ?array $values = null): string
    {
        if (!static::isMaster($tableName)) {
            return $label;
        }

        return $values === null ? static::text($label) : static::shown($tableName, $label, $values);
    }

    /**
     * The name of a row of a master table as the reader reads it: the site's translation for the
     * reader's language, else text() (the name as it was shown before there were translations).
     *
     * @param array<string, mixed> $values the row's values
     */
    public static function shown(string $tableName, string $stored, array $values): string
    {
        $own = PortalTranslations::pick(static::translationsOf($tableName, $values), static::locale());

        return $own ?? static::text($stored);
    }

    /**
     * The translations a row of a master table keeps (name_i18n, name_en, name_vi of its map; none
     * for a table whose map has none, as the states and the kinds now).
     *
     * @param array<string, mixed> $values
     * @return array<string, string>
     */
    public static function translationsOf(string $tableName, array $values): array
    {
        $columns = static::translationColumns($tableName);

        return $columns === [] ? [] : PortalTranslations::fromValues($values, 'name', $columns);
    }

    /**
     * The columns of the translations of a master table's name: PortalTranslations::JSON_ROLE => the
     * JSON column (schema 35), locale => a column of schema 34.
     *
     * @return array<string, string>
     */
    public static function translationColumns(string $tableName): array
    {
        $roles = PortalDefinition::tableRoles();
        foreach (static::ROW_MAPS as $role => $key) {
            if (!isset($roles[$role]) || $roles[$role] !== $tableName) {
                continue;
            }
            $map = (array) array_get(PortalDefinition::config(), $key, []);
            $out = [];
            // schema 35: one JSON column, any language
            $json = $map[PortalTranslations::jsonKey('name')] ?? null;
            if (is_string($json) && $json !== '') {
                $out[PortalTranslations::JSON_ROLE] = $json;
            }
            // schema 34: a column per language, read under it
            foreach (PortalTranslations::LEGACY_LOCALES as $locale) {
                $column = $map[PortalTranslations::key('name', $locale)] ?? null;
                if (is_string($column) && $column !== '') {
                    $out[$locale] = $column;
                }
            }
            return $out;
        }
        return [];
    }

    public static function isMaster(string $tableName): bool
    {
        $roles = PortalDefinition::tableRoles();
        foreach (static::MASTER_ROLES as $role) {
            if (isset($roles[$role]) && $roles[$role] === $tableName) {
                return true;
            }
        }
        return false;
    }

    /**
     * The choices of a column "key,text" per line, with the texts in the reader's language.
     *
     * @return array<string, string> key => text
     */
    public static function choices(?string $raw): array
    {
        $out = [];
        foreach (preg_split('/\r?\n/', strval($raw)) ?: [] as $line) {
            $line = trim($line);
            if ($line === '') {
                continue;
            }
            $parts = explode(',', $line, 2);
            $key = trim($parts[0]);
            $out[$key] = static::text(trim($parts[1] ?? $parts[0]));
        }
        return $out;
    }

    /**
     * Exment's own views put inside the portal (the board, the Gantt chart) print the choices of
     * a column as they are stored. For this request only, the choices ExmentPM named are put in
     * the reader's language on the columns of the table (in memory: nothing is saved).
     *
     * @param mixed $table a CustomTable
     */
    public static function localizeChoices($table): void
    {
        if (!is_object($table) || static::locale() === PortalDefinition::LANG_LOCALE) {
            return;
        }
        $columns = [];
        foreach ($table->custom_columns ?? [] as $column) {
            $columns[] = $column;
            try {
                $cached = \Exceedone\Exment\Model\CustomColumn::getEloquent($column->id);
                if (is_object($cached) && $cached !== $column) {
                    $columns[] = $cached;
                }
            } catch (\Throwable $e) {
                // the column itself is enough
            }
        }
        foreach ($columns as $column) {
            if (strval($column->column_type) !== 'select_valtext') {
                continue;
            }
            $raw = $column->getOption('select_item_valtext');
            if (!is_string($raw) || $raw === '') {
                continue;
            }
            $lines = [];
            foreach (static::choices($raw) as $key => $text) {
                $lines[] = $key . ',' . $text;
            }
            $column->setOption('select_item_valtext', implode("
", $lines));
        }
    }

    /**
     * Exment's own views put inside the portal print the names of the master rows (states,
     * kinds, priorities) as they are stored. In the HTML of such a view, the names ExmentPM gave
     * are put in the reader's language where they stand alone: as the text of an element, as the
     * value of an attribute, or as a string of the JSON of the page. Anything else is left.
     */
    public static function localizeHtml(string $html): string
    {
        if ($html === '' || static::locale() === PortalDefinition::LANG_LOCALE) {
            return $html;
        }
        $replace = [];
        foreach (static::masterNames() as $stored => $shown) {
            $e = htmlspecialchars($stored, ENT_QUOTES, 'UTF-8');
            $es = htmlspecialchars($shown, ENT_QUOTES, 'UTF-8');
            $replace['>' . $e . '<'] = '>' . $es . '<';
            $replace['"' . $e . '"'] = '"' . $es . '"';
            $j = substr(strval(json_encode($stored)), 1, -1);
            $js = substr(strval(json_encode($shown)), 1, -1);
            $replace['"' . $j . '"'] = '"' . $js . '"';
            $replace['\"' . $j . '\"'] = '\"' . $js . '\"';
            // the text of an element with spaces around it
            $html = strval(preg_replace_callback('/>(\s*)' . preg_quote($e, '/') . '(\s*)</u', function ($m) use ($es) {
                return '>' . $m[1] . $es . $m[2] . '<';
            }, $html));
        }
        return $replace === [] ? $html : strtr($html, $replace);
    }

    /**
     * The names of the rows of the master tables and of the columns of the issues ExmentPM gave,
     * stored => shown (only those that are shown differently).
     *
     * @return array<string, string>
     */
    public static function masterNames(): array
    {
        // Kept for a short time for each reader and language (the page of every project asks
        // for them, and reading every row of four master tables and the issues' columns took
        // longer than any other part of drawing the page). The key holds the number of rows
        // and the newest change of each of those tables, so a renamed state is seen at once.
        // A reader's own copy: the rows are read through that reader's rights.
        try {
            // with the numbers of the saves of the lists' rows and of the columns, which never go back (a row
            // deleted for good takes the count and the newest change back to what they were before)
            $stamp = [strval(\Exment::getUserId()), static::locale(), PortalIssueGen::named(PortalIssueGen::PORTAL), PortalIssueGen::named(PortalIssueGen::SCHEMA)];
            $roles = PortalDefinition::tableRoles();
            // the master tables in one query (UNION ALL; four before), the issues' columns in one (two before):
            // the light page of an issue draws these names each time it is opened
            $union = null;
            $masters = [];
            $columnsOf = null;
            foreach (array_merge(static::MASTER_ROLES, ['issue_table']) as $role) {
                $table = isset($roles[$role]) ? \Exceedone\Exment\Model\CustomTable::getEloquent($roles[$role]) : null;
                if (!is_object($table)) {
                    continue;
                }
                if ($role === 'issue_table') {
                    $columnsOf = $table;
                    continue;
                }
                $query = \Illuminate\Support\Facades\DB::table(getDBTableName($table))
                    ->selectRaw(count($masters) . ' as pm_i, count(*) as pm_n, max(updated_at) as pm_at, max(deleted_at) as pm_del');
                $union = $union === null ? $query : $union->unionAll($query);
                $masters[] = $role;
            }
            $rows = [];
            foreach ($union === null ? [] : $union->get() as $row) {
                $rows[intval($row->pm_i)] = $row;
            }
            foreach ($masters as $i => $role) {
                $row = $rows[$i] ?? null;
                $stamp[] = $role . ':' . intval($row->pm_n ?? 0) . '/' . strval($row->pm_at ?? '') . '/' . strval($row->pm_del ?? '');
            }
            if ($columnsOf !== null) {
                $row = \Exceedone\Exment\Model\CustomColumn::where('custom_table_id', $columnsOf->id)->toBase()
                    ->selectRaw('count(*) as pm_n, max(updated_at) as pm_at')->first();
                $stamp[] = 'c' . strval($row->pm_at ?? '') . '/' . intval($row->pm_n ?? 0);
            }
            $cacheKey = 'pmportal_names:' . md5(\Illuminate\Support\Facades\DB::connection()->getDatabaseName() . '|' . implode('|', $stamp));
            $kept = \Illuminate\Support\Facades\Cache::get($cacheKey);
            if (is_array($kept)) {
                return $kept;
            }
            $out = static::readMasterNames();
            \Illuminate\Support\Facades\Cache::put($cacheKey, $out, now()->addMinutes(10));

            return $out;
        } catch (\Throwable $e) {
            return static::readMasterNames();
        }
    }

    /**
     * @return array<string, string>
     */
    protected static function readMasterNames(): array
    {
        $out = [];
        $roles = PortalDefinition::tableRoles();
        foreach (static::MASTER_ROLES as $role) {
            if (!isset($roles[$role])) {
                continue;
            }
            try {
                $table = \Exceedone\Exment\Model\CustomTable::getEloquent($roles[$role]);
                if (!is_object($table)) {
                    continue;
                }
                foreach ($table->getValueModel()->query()->get() as $row) {
                    $stored = strval($row->getLabel());
                    // the site's translation first (PortalTranslations), then the lang file
                    $shown = static::rowLabel($row);
                    if ($stored !== '' && $shown !== $stored) {
                        $out[$stored] = $shown;
                    }
                }
            } catch (\Throwable $e) {
                continue;
            }
        }
        // the names of the columns of the issues (the Gantt chart groups by one and prints it)
        try {
            $issues = isset($roles['issue_table']) ? \Exceedone\Exment\Model\CustomTable::getEloquent($roles['issue_table']) : null;
            foreach (is_object($issues) ? $issues->custom_columns : [] as $column) {
                $stored = strval($column->column_view_name);
                $shown = static::column($column);
                if ($stored !== '' && $shown !== $stored && !isset($out[$stored])) {
                    $out[$stored] = $shown;
                }
            }
        } catch (\Throwable $e) {
            // the rows are enough
        }
        return $out;
    }

    /**
     * The name the site gave a table or a column in the reader's language (Exment 7.3).
     *
     * @param mixed $model
     */
    protected static function ownName($model): ?string
    {
        if (!is_object($model)) {
            return null;
        }
        $options = $model->options ?? null;
        $name = is_array($options) ? ($options['name_locale_' . static::locale()] ?? null) : null;
        return is_string($name) && trim($name) !== '' ? $name : null;
    }

    /**
     * @return array<string, string>
     */
    protected static function keys(): array
    {
        if (isset(static::$keys)) {
            return static::$keys;
        }
        $keys = [];
        foreach (static::GROUPS as $group) {
            $lines = static::lines($group, PortalDefinition::LANG_LOCALE);
            foreach (static::flatten($lines, $group . '.') as $key => $text) {
                $text = static::normalize($text);
                // the first wins: the same word has the same translation
                if ($text !== '' && !isset($keys[$text])) {
                    $keys[$text] = $key;
                }
            }
        }
        return static::$keys = $keys;
    }

    /**
     * @return array<string, mixed>
     */
    protected static function lines(string $group, string $locale): array
    {
        try {
            PortalDefinition::trans('common.close'); // makes sure the namespace is there
            $lines = app('translator')->get(static::full($group), [], $locale, false);
            return is_array($lines) ? $lines : [];
        } catch (\Throwable $e) {
            return [];
        }
    }

    protected static function line(string $key, string $locale): ?string
    {
        try {
            $translator = app('translator');
            $full = static::full($key);
            if (!$translator->hasForLocale($full, $locale)) {
                return null;
            }
            $line = $translator->get($full, [], $locale, false);
            return is_string($line) && $line !== '' ? $line : null;
        } catch (\Throwable $e) {
            return null;
        }
    }

    protected static function full(string $key): string
    {
        return PortalDefinition::viewNamespace() . '::' . PortalDefinition::LANG_FILE . '.' . $key;
    }

    /**
     * @param array<mixed> $lines
     * @return array<string, string>
     */
    protected static function flatten(array $lines, string $prefix): array
    {
        $out = [];
        foreach ($lines as $key => $value) {
            if (is_array($value)) {
                $out += static::flatten($value, $prefix . $key . '.');
            } elseif (is_string($value)) {
                $out[$prefix . $key] = $value;
            }
        }
        return $out;
    }

    protected static function normalize(string $text): string
    {
        return trim(preg_replace('/\s+/u', ' ', $text) ?? $text);
    }

    /** For the tests: read the lang files again. */
    public static function reset(): void
    {
        static::$keys = null;
        static::$cache = [];
    }
}
