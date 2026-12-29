<?php

namespace App\Plugins\ExmentAttendance;

use Exceedone\Exment\Model\System;
use Exceedone\Exment\Services\TemplateImportExport\TemplateImporter;
use Illuminate\Support\Facades\Log;

/**
 * The two tables of the app, written once as data, and made by an administrator from the page of
 * the app. A table that is there is left as it is (the importer only adds the columns it lacks),
 * so install() can run any number of times. They are ordinary Exment custom tables: an
 * administrator can add views or columns to them.
 *
 * A new table gets its names in the language of the site, and beside them the names of the other
 * languages, as the templates of Exment do. Nothing of a table that is there is renamed.
 */
class Schema
{
    const LOCALES = ['ja', 'en', 'de', 'es', 'ko', 'vi', 'zh_CN'];

    const KINDS = ['work' => '出勤', 'off' => '休み', 'paid' => '有給', 'absent' => '欠勤', 'holiday_work' => '休日出勤', 'transfer_off' => '振替休日', 'comp_off' => '代休'];

    const STATUSES = ['draft' => '入力中', 'applied' => '申請中', 'approved' => '承認ずみ', 'returned' => '差し戻し'];

    /**
     * Each column is [name, label, type, options]; 'valtext' is a shorthand for select_item_valtext.
     *
     * @return array<string, array<string, mixed>>
     */
    public static function tables(): array
    {
        return [
            Att::T_DAY => [
                'label' => '勤怠（日）',
                'icon' => 'fa-clock-o',
                'description' => '1 人 1 日に 1 行。出勤・退勤・休憩・中抜けと、そこから計算した実働・時間外・深夜・休日の時間（分）。勤怠のアプリから入れます。',
                'columns' => [
                    ['user', '社員', 'user', ['required' => '1', 'index_enabled' => '1']],
                    ['work_date', '日付', 'date', ['required' => '1', 'index_enabled' => '1']],
                    ['kind', '区分', 'select_valtext', ['valtext' => static::KINDS, 'index_enabled' => '1']],
                    ['start_time', '出勤', 'time', []],
                    ['end_time', '退勤', 'time', []],
                    ['end_next_day', '退勤は翌日', 'yesno', []],
                    ['break_minutes', '休憩（分）', 'integer', []],
                    ['break_auto', '休憩は自動', 'yesno', []],
                    ['away_minutes', '中抜け（分）', 'integer', []],
                    ['night_break_minutes', '休憩のうち深夜（分）', 'integer', []],
                    ['night_away_minutes', '中抜けのうち深夜（分）', 'integer', []],
                    ['work_minutes', '実働（分）', 'integer', []],
                    ['overtime_minutes', '時間外（分）', 'integer', []],
                    ['night_minutes', '深夜（分）', 'integer', []],
                    ['holiday_minutes', '休日（分）', 'integer', []],
                    ['punch_in', '打刻（出勤）', 'time', []],
                    ['punch_out', '打刻（退勤）', 'time', []],
                    ['punch_ip', '打刻した IP', 'text', []],
                    ['punch_in_lat', '出勤の場所（緯度）', 'decimal', ['decimal_digit' => '7']],
                    ['punch_in_lng', '出勤の場所（経度）', 'decimal', ['decimal_digit' => '7']],
                    ['punch_in_accuracy', '出勤の場所の誤差（m）', 'integer', []],
                    ['punch_out_lat', '退勤の場所（緯度）', 'decimal', ['decimal_digit' => '7']],
                    ['punch_out_lng', '退勤の場所（経度）', 'decimal', ['decimal_digit' => '7']],
                    ['punch_out_accuracy', '退勤の場所の誤差（m）', 'integer', []],
                    ['punch_in_area', '出勤の打刻の場所', 'text', []],
                    ['punch_out_area', '退勤の打刻の場所', 'text', []],
                    ['punch_in_address', '出勤の打刻の住所', 'text', []],
                    ['punch_out_address', '退勤の打刻の住所', 'text', []],
                    ['note', '備考', 'text', []],
                ],
            ],
            Att::T_PERIOD => [
                'label' => '勤怠（締め）',
                'icon' => 'fa-calendar-check-o',
                'description' => '1 人 1 締めに 1 行。期間と状態（入力中・申請中・承認ずみ・差し戻し）。申請中と承認ずみの期間は直せません。状態は勤怠のアプリだけが変えます。',
                'columns' => [
                    ['user', '社員', 'user', ['required' => '1', 'index_enabled' => '1']],
                    ['period_from', '期間の初め', 'date', ['required' => '1', 'index_enabled' => '1']],
                    ['period_to', '期間の終わり', 'date', ['required' => '1']],
                    ['status', '状態', 'select_valtext', ['valtext' => static::STATUSES, 'index_enabled' => '1', 'default' => 'draft']],
                    ['applied_at', '申請した日時', 'datetime', []],
                    ['checked_by', '承認・差し戻しした人', 'user', []],
                    ['checked_at', '承認・差し戻しした日時', 'datetime', []],
                    ['return_reason', '差し戻しの理由', 'text', []],
                ],
            ],
            Att::T_PLACE => [
                'label' => '打刻の場所',
                'icon' => 'fa-map-marker',
                'description' => '打刻してよい場所（会社・現場）。中心の緯度・経度と半径（m）。スマホで打刻したとき、この範囲の外なら勤務表と承認の画面に「範囲外」と出ます（位置を取れなかった打刻は「位置なし」）。',
                'columns' => [
                    ['place_name', '場所の名前', 'text', ['required' => '1']],
                    ['latitude', '緯度', 'decimal', ['required' => '1', 'decimal_digit' => '7']],
                    ['longitude', '経度', 'decimal', ['required' => '1', 'decimal_digit' => '7']],
                    ['radius_m', '半径（m）', 'integer', ['required' => '1']],
                    ['note', 'メモ', 'text', []],
                ],
            ],
            Att::T_HOLIDAY => [
                'label' => '会社の休み',
                'icon' => 'fa-calendar-times-o',
                'description' => '会社だけの休み（年末年始・夏季休暇・創立記念日など）。1 日 1 行。部署を入れると、その部署と下の部署だけの休み。種類を「出勤日」にすると、休みの日（毎週の休み・全社の休み・祝日）をその部署では出勤日にする。勤務表では、祝日と同じように初めから「休み」になります。勤怠のアプリの「会社の休み」から入れます。',
                'columns' => [
                    ['off_date', '日付', 'date', ['required' => '1', 'index_enabled' => '1']],
                    ['off_name', '休みの名前', 'text', ['required' => '1']],
                    ['off_org', '部署（空なら全社）', 'organization', ['index_enabled' => '1']],
                    ['off_kind', '種類', 'select_valtext', ['valtext' => ['off' => '休み', 'work' => '出勤日'], 'default' => 'off']],
                ],
            ],
            Att::T_SETTING => [
                'label' => '勤怠の設定',
                'icon' => 'fa-cog',
                'description' => '勤怠のアプリの設定。1 つの設定に 1 行（毎週の休みの曜日、締めの単位、承認する人など）。勤怠のアプリの「会社の休み」と「設定」から変えます。',
                'columns' => [
                    ['setting_key', '設定', 'text', ['required' => '1', 'index_enabled' => '1']],
                    ['setting_value', '値', 'text', []],
                ],
            ],
        ];
    }

    /** The language the names themselves are stored in: the one of the site. */
    public static function siteLocale(): string
    {
        $locale = \Exceedone\Exment\Services\UserLocale::siteDefault();

        return in_array($locale, static::LOCALES, true) ? $locale : 'en';
    }

    /**
     * tables() in a language. The words are read from the files of the plugin: Schema is also used
     * outside of a page, where trans() may not know them.
     *
     * @return array<string, array<string, mixed>>
     */
    public static function tablesIn(string $locale): array
    {
        $tables = static::tables();
        if ($locale === 'ja') {
            return $tables;
        }
        $names = require __DIR__ . '/resources/lang/' . $locale . '/tables.php';
        $words = require __DIR__ . '/resources/lang/' . $locale . '/att.php';
        $choices = [
            Att::T_DAY => ['kind' => $words['kind']],
            Att::T_PERIOD => ['status' => $words['status']],
            Att::T_HOLIDAY => ['off_kind' => ['off' => $words['ho']['kind_off'], 'work' => $words['ho']['kind_work']]],
        ];
        foreach ($tables as $name => $table) {
            $tables[$name]['label'] = $names[$name]['label'];
            $tables[$name]['description'] = $names[$name]['description'];
            foreach ($table['columns'] as $i => $column) {
                $tables[$name]['columns'][$i][1] = $names[$name]['columns'][$column[0]];
                foreach (array_keys($column[3]['valtext'] ?? []) as $key) {
                    $tables[$name]['columns'][$i][3]['valtext'][$key] = $choices[$name][$column[0]][$key];
                }
            }
        }

        return $tables;
    }

    /** @param array<string, string> $choices */
    protected static function valtext(array $choices): string
    {
        return implode("\n", array_map(function ($key, $label) {
            return $key . ',' . $label;
        }, array_keys($choices), $choices));
    }

    /** @return array<string, mixed> */
    public static function template(): array
    {
        $site = static::siteLocale();
        // not the language of the site: its name is the name itself, which an administrator may change
        $others = [];
        foreach (array_diff(static::LOCALES, [$site]) as $locale) {
            $others[$locale] = static::tablesIn($locale);
        }
        $tables = [];
        foreach (static::tablesIn($site) as $name => $table) {
            $columns = [];
            $order = 1;
            foreach ($table['columns'] as $i => [$column, $label, $type, $options]) {
                if (isset($options['valtext'])) {
                    $options['select_item_valtext'] = static::valtext($options['valtext']);
                    unset($options['valtext']);
                }
                foreach ($others as $locale => $other) {
                    $options['name_locale_' . $locale] = $other[$name]['columns'][$i][1];
                    if (isset($options['select_item_valtext'])) {
                        $options['select_item_valtext_locale_' . $locale] = static::valtext($other[$name]['columns'][$i][3]['valtext']);
                    }
                }
                $columns[] = [
                    'column_name' => $column,
                    'column_view_name' => $label,
                    'column_type' => $type,
                    'description' => null,
                    'system_flg' => '0',
                    'order' => strval($order++),
                    'options' => $options,
                ];
            }
            $names = [];
            foreach ($others as $locale => $other) {
                $names['name_locale_' . $locale] = $other[$name]['label'];
                $names['description_locale_' . $locale] = $other[$name]['description'];
            }
            $tables[] = [
                'table_name' => $name,
                'table_view_name' => $table['label'],
                'description' => $table['description'],
                'system_flg' => '0',
                'showlist_flg' => '1',
                'order' => '0',
                'options' => ['icon' => $table['icon'], 'search_enabled' => '0', 'revision_flg' => '1'] + $names,
                'custom_columns' => $columns,
                'custom_column_multisettings' => [],
            ];
        }

        return ['custom_tables' => $tables];
    }

    /** Whether a table or a column of tables() is missing (a newer version of the plugin). */
    public static function needsUpgrade(): bool
    {
        foreach (static::tables() as $name => $table) {
            $model = Att::table($name);
            if (!isset($model)) {
                return true;
            }
            $have = \Exceedone\Exment\Model\CustomColumn::query()->where('custom_table_id', $model->id)->pluck('column_name')->all();
            foreach ($table['columns'] as $column) {
                if (!in_array($column[0], $have, true)) {
                    return true;
                }
            }
        }

        return count(static::staleOptions()) > 0;
    }

    /**
     * The select columns that lack a choice of tables() (a newer version added one, such as 振替休日
     * and 代休), and what to write. The importer leaves a column that is there as it is. Only the
     * lacking choices are added: the words a site gave the others stay.
     *
     * @return array<int, array{0: \Exceedone\Exment\Model\CustomColumn, 1: array<string, string>}>
     */
    protected static function staleOptions(): array
    {
        $stale = [];
        foreach (static::tables() as $name => $table) {
            $model = Att::table($name);
            if (!isset($model)) {
                continue;
            }
            foreach ($table['columns'] as $i => $column) {
                if (!isset($column[3]['valtext'])) {
                    continue;
                }
                $col = \Exceedone\Exment\Model\CustomColumn::query()->where('custom_table_id', $model->id)->where('column_name', $column[0])->first();
                if (!isset($col)) {
                    continue;
                }
                $stored = strval($col->getOption('select_item_valtext'));
                if (static::withChoices($stored, $column[3]['valtext']) === null) {
                    continue;
                }
                $new = static::withChoices($stored, static::tablesIn(static::choicesLocale($stored, $name, $i))[$name]['columns'][$i][3]['valtext']);
                $options = ['select_item_valtext' => strval($new)];
                foreach (static::LOCALES as $locale) {
                    // a table made before the names of the languages has none, and gets none
                    $text = strval($col->getOption('select_item_valtext_locale_' . $locale));
                    $text = $text === '' ? null : static::withChoices($text, static::tablesIn($locale)[$name]['columns'][$i][3]['valtext']);
                    if ($text !== null) {
                        $options['select_item_valtext_locale_' . $locale] = $text;
                    }
                }
                $stale[] = [$col, $options];
            }
        }

        return $stale;
    }

    /**
     * The choices as stored with those they lack at the end; null when they lack none.
     *
     * @param array<string, string> $choices
     */
    public static function withChoices(string $stored, array $choices): ?string
    {
        $lines = array_filter(preg_split('/\r\n|\r|\n/', $stored) ?: [], function ($line) {
            return trim($line) !== '';
        });
        foreach ($lines as $line) {
            unset($choices[trim(explode(',', $line, 2)[0])]);
        }

        return $choices === [] ? null : implode("\n", array_merge($lines, [static::valtext($choices)]));
    }

    /** The language the stored choices are in (the one most of them are the words of), else that of the site. */
    protected static function choicesLocale(string $stored, string $table, int $column): string
    {
        $lines = array_map('trim', preg_split('/\r\n|\r|\n/', $stored) ?: []);
        $best = static::siteLocale();
        $most = 0;
        foreach (static::LOCALES as $locale) {
            $same = count(array_intersect($lines, explode("\n", static::valtext(static::tablesIn($locale)[$table]['columns'][$column][3]['valtext']))));
            if ($same > $most) {
                [$best, $most] = [$locale, $same];
            }
        }

        return $best;
    }

    /** @return array{ok: bool, message: string} */
    public static function install(): array
    {
        try {
            (new TemplateImporter())->import(static::template(), false, true);
            foreach (static::staleOptions() as [$col, $options]) {
                foreach ($options as $key => $value) {
                    $col->setOption($key, $value);
                }
                $col->save();
            }
            System::clearCache();
            Att::forget();

            return ['ok' => Att::installed(), 'message' => Att::trans(Att::installed() ? 'setup.done' : 'setup.failed', ['ref' => '-'])];
        } catch (\Throwable $e) {
            $ref = substr(sha1(uniqid('', true)), 0, 8);
            Log::error('ExmentAttendance setup failed [' . $ref . ']: ' . $e->getMessage(), ['exception' => $e]);

            return ['ok' => false, 'message' => Att::trans('setup.failed', ['ref' => $ref])];
        }
    }
}
