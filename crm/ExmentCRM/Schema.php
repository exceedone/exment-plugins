<?php

namespace App\Plugins\ExmentCRM;

use Exceedone\Exment\Enums\Permission;
use Exceedone\Exment\Enums\RoleType;
use Exceedone\Exment\Model\CustomColumn;
use Exceedone\Exment\Model\CustomForm;
use Exceedone\Exment\Model\CustomFormBlock;
use Exceedone\Exment\Model\CustomFormColumn;
use Exceedone\Exment\Model\CustomRelation;
use Exceedone\Exment\Model\CustomTable;
use Exceedone\Exment\Model\RoleGroup;
use Exceedone\Exment\Model\RoleGroupPermission;
use Exceedone\Exment\Model\System;
use Exceedone\Exment\Services\TemplateImportExport\TemplateImporter;
use Illuminate\Support\Facades\Log;

/**
 * The tables and columns the sales app needs, written once as data.
 *
 * - its own table: crm_target (the targets of the plan against the results)
 * - the columns of the sales pack of Exment 7.3.1 (the date a deal was won, why it was lost,
 *   the next action, where a customer or a deal came from, the status of an activity and whom
 *   it was with, the tax rate of a quote line). A site of Exment 7.3.0 has the pack without
 *   them: the plugin adds the ones a table lacks, with the same names and types as Exment, so
 *   Exment 7.3.1 later finds them there and makes nothing twice.
 *
 * The rule of the columns of the pack: a column is made only when the table has no column of
 * that name. A column that is there (made by Exment, by the site, or by an earlier run) is never
 * changed, whatever its type; a table of the pack that is not there is not made (Exment's
 * feature "Sales (CRM / SFA)" installs the pack). install() can run any number of times.
 *
 * The tables are ordinary Exment custom tables: an administrator can add columns, views, forms
 * or workflows to them. Adding a column in a later version is adding a line here and bumping
 * VERSION.
 */
class Schema
{
    /**
     * Bumped whenever this file gains something an install has to apply.
     *
     * 1: crm_target; the columns of the sales pack of 7.3.1.
     * 2: the event plugin on the deals (target_tables, saving and saved).
     * 3: the copy settings deal → quote and deal → contract (Copies), made once.
     */
    const VERSION = 3;

    /** The choices of where a customer or a deal came from (the same keys as Exment's pack). */
    const SOURCES = ['inquiry' => '問い合わせ', 'referral' => '紹介', 'event' => '展示会', 'web' => 'Web', 'other' => 'その他'];

    const LOST_REASONS = ['price' => '価格', 'feature' => '機能', 'timing' => '時期', 'competitor' => '他社', 'other' => 'その他'];

    const ACTIVITY_STATUSES = ['planned' => '予定', 'done' => '済み'];

    const TAX_RATES = ['10' => '10%', '8' => '8%（軽減税率）', '0' => '0%（対象外）'];

    /**
     * The plugin's own tables, in creation order. Each column is [name, label, type, options];
     * 'valtext' is a shorthand for select_item_valtext.
     *
     * @return array<string, array<string, mixed>>
     */
    public static function tables(): array
    {
        return [
            Crm::T_TARGET => [
                'label' => '営業の目標',
                'icon' => 'fa-bullseye',
                'description' => '月ごとの受注の目標。担当者か組織のどちらかに入れます。予実の画面で、受注（実績）と見込みと比べます。',
                'columns' => [
                    ['target_month', '月', 'date', ['required' => '1', 'index_enabled' => '1', 'help' => 'その月の 1 日を入れます（例：2026-04-01）。']],
                    ['owner', '担当者', 'user', ['index_enabled' => '1']],
                    ['organization', '組織', 'organization', ['index_enabled' => '1']],
                    ['amount', '目標の金額', 'currency', ['required' => '1', 'number_format' => '1', 'currency_symbol' => 'JPY1']],
                    ['note', 'メモ', 'textarea', []],
                ],
            ],
        ];
    }

    /**
     * The columns of the sales pack of Exment 7.3.1, by table: the same names, types and keys
     * of the choices as templates/sales_pack of Exment (tools/test-schema.php compares them).
     *
     * @return array<string, array<int, array{0: string, 1: string, 2: string, 3: array<string, mixed>}>>
     */
    public static function salesColumns(): array
    {
        return [
            Crm::T_CUSTOMER => [
                ['source', '流入元', 'select_valtext', ['valtext' => static::SOURCES, 'index_enabled' => '1']],
            ],
            Crm::T_DEAL => [
                ['won_date', '受注日', 'date', ['index_enabled' => '1']],
                ['lost_reason', '失注の理由', 'select_valtext', ['valtext' => static::LOST_REASONS, 'index_enabled' => '1']],
                ['next_action_date', '次のアクション日', 'date', ['index_enabled' => '1']],
                ['source', '流入元', 'select_valtext', ['valtext' => static::SOURCES, 'index_enabled' => '1']],
            ],
            Crm::T_QUOTE_DETAIL => [
                ['tax_rate', '税率', 'select_valtext', ['valtext' => static::TAX_RATES, 'default' => '10']],
            ],
            Crm::T_ACTIVITY => [
                ['status', '状態', 'select_valtext', ['valtext' => static::ACTIVITY_STATUSES, 'index_enabled' => '1', 'default' => 'done']],
                ['contact', '相手の担当者', 'select_table', ['select_target_table_name' => Crm::T_CONTACT, 'index_enabled' => '1']],
            ],
        ];
    }

    /** The languages of Exment's sales pack (resources/lang/<locale>/sales_pack.php). */
    const LOCALES = ['ja', 'en', 'de', 'es', 'ko', 'vi', 'zh_CN'];

    /** The prefix of a name in another language in the options of a column (Exment 7.3, NameLocales). */
    const NAME_LOCALE_PREFIX = 'name_locale_';

    /**
     * The language the columns of the pack are named in: the default language of the site
     * (APP_LOCALE), as Exment's pack; a language the pack does not have: en.
     */
    public static function siteLocale(): string
    {
        $locale = '';
        if (method_exists(\Exceedone\Exment\Model\Menu::class, 'siteLocale')) {
            $locale = strval(\Exceedone\Exment\Model\Menu::siteLocale());
        } elseif (function_exists('config')) {
            $locale = strval(config('exment.locale') ?: config('app.locale'));
        }

        return static::localeOf($locale);
    }

    public static function localeOf(string $locale): string
    {
        return in_array($locale, static::LOCALES, true) ? $locale : 'en';
    }

    /**
     * The names of the columns of the pack (and of their choices) in a language, copied from
     * Exment's sales pack. Plain PHP.
     *
     * @return array<string, array<string, array{name: string, choices?: array<string, string>}>>
     */
    public static function names(string $locale): array
    {
        $file = __DIR__ . '/resources/lang/' . static::localeOf($locale) . '/sales_pack.php';
        $names = is_file($file) ? require $file : [];

        return is_array($names) ? $names : [];
    }

    /**
     * The columns named as Exment's pack names them: the name and the choices in the language
     * of the site, and the names in the other languages of the pack (as Exment's import of the
     * pack writes them). Plain PHP.
     *
     * @param array<string, array<int, array{0: string, 1: string, 2: string, 3: array<string, mixed>}>> $columns
     * @return array<string, array<int, array{0: string, 1: string, 2: string, 3: array<string, mixed>}>>
     */
    public static function localize(array $columns, string $locale): array
    {
        $locale = static::localeOf($locale);
        $names = static::names($locale);
        $others = [];
        foreach (static::LOCALES as $other) {
            if ($other !== $locale) {
                $others[$other] = static::names($other);
            }
        }
        foreach ($columns as $table => $list) {
            foreach ($list as $i => [$name, $label, $type, $options]) {
                $entry = $names[$table][$name] ?? null;
                if (is_array($entry)) {
                    $label = strval($entry['name'] ?? $label);
                    if (isset($options['valtext']) && is_array($entry['choices'] ?? null)) {
                        foreach (array_keys($options['valtext']) as $key) {
                            $options['valtext'][$key] = strval($entry['choices'][strval($key)] ?? $options['valtext'][$key]);
                        }
                    }
                }
                foreach ($others as $other => $otherNames) {
                    $otherName = $otherNames[$table][$name]['name'] ?? null;
                    if (is_string($otherName) && $otherName !== '') {
                        $options[static::NAME_LOCALE_PREFIX . $other] = $otherName;
                    }
                }
                $columns[$table][$i] = [$name, $label, $type, $options];
            }
        }

        return $columns;
    }

    /**
     * The columns of the sales pack to make, given what the site has. Plain PHP (the rule of
     * the class): a table that is not there (null) gets nothing; a column whose name the table
     * has gets nothing; a select_table column whose target table is not there waits.
     *
     * @param array<string, string[]|null> $existing table name => the names of its columns (null: no table)
     * @return array<string, array<int, array{0: string, 1: string, 2: string, 3: array<string, mixed>}>>
     */
    public static function columnsToAdd(array $existing): array
    {
        $add = [];
        foreach (static::salesColumns() as $table => $columns) {
            $names = $existing[$table] ?? null;
            if (!is_array($names)) {
                continue;
            }
            foreach ($columns as $column) {
                if (in_array($column[0], $names, true)) {
                    continue;
                }
                $target = $column[3]['select_target_table_name'] ?? null;
                if (is_string($target) && !is_array($existing[$target] ?? null)) {
                    continue;
                }
                $add[$table][] = $column;
            }
        }

        return $add;
    }

    /**
     * The template fragment Exment's importer understands: the plugin's tables, and the tables
     * of the pack with only the columns to add.
     *
     * @param array<string, array<int, array{0: string, 1: string, 2: string, 3: array<string, mixed>}>> $salesColumns from columnsToAdd()
     * @return array<string, mixed>
     */
    public static function template(array $salesColumns = []): array
    {
        $tables = [];
        foreach (static::tables() as $name => $table) {
            $tables[] = [
                'table_name' => $name,
                'table_view_name' => $table['label'],
                'description' => $table['description'],
                'system_flg' => '0',
                'showlist_flg' => '1',
                'order' => '0',
                'options' => ['icon' => $table['icon'], 'search_enabled' => '1', 'revision_flg' => '1'],
                'custom_columns' => static::columns($table['columns']),
                'custom_column_multisettings' => [],
            ];
        }
        foreach ($salesColumns as $name => $columns) {
            // the table is there: the importer leaves it (and its labels) as it is and makes the columns
            $tables[] = [
                'table_name' => $name,
                'custom_columns' => static::columns($columns),
            ];
        }

        return ['custom_tables' => $tables];
    }

    /**
     * @param array<int, array{0: string, 1: string, 2: string, 3: array<string, mixed>}> $columns
     * @return array<int, array<string, mixed>>
     */
    protected static function columns(array $columns): array
    {
        $result = [];
        $order = 1;
        foreach ($columns as [$name, $label, $type, $options]) {
            $result[] = [
                'column_name' => $name,
                'column_view_name' => $label,
                'column_type' => $type,
                'description' => null,
                'system_flg' => '0',
                'order' => strval($order++),
                'options' => static::columnOptions($options),
            ];
        }

        return $result;
    }

    /**
     * @param array<string, mixed> $options
     * @return array<string, mixed>
     */
    public static function columnOptions(array $options): array
    {
        if (isset($options['valtext'])) {
            $options['select_item_valtext'] = implode("\n", array_map(function ($k, $v) {
                return $k . ',' . $v;
            }, array_keys($options['valtext']), $options['valtext']));
            unset($options['valtext']);
        }

        return $options;
    }

    // ---- install / upgrade ---------------------------------------------

    /**
     * What the site has of the tables of the sales pack: table name => the names of its columns
     * (null: no table).
     *
     * @return array<string, string[]|null>
     */
    public static function existingSalesColumns(): array
    {
        $names = array_unique(array_merge(array_keys(static::salesColumns()), [Crm::T_CONTACT]));
        $existing = [];
        foreach ($names as $name) {
            $id = CustomTable::query()->where('table_name', $name)->value('id');
            $existing[$name] = isset($id)
                ? array_map('strval', CustomColumn::query()->where('custom_table_id', $id)->pluck('column_name')->all())
                : null;
        }

        return $existing;
    }

    /**
     * @return array{ok: bool, message: string, steps: array<int, string>}
     */
    public static function install(): array
    {
        $steps = [];
        try {
            $before = intval(array_get(Crm::state(), 'schema_version', 0));
            $add = static::localize(static::columnsToAdd(static::existingSalesColumns()), static::siteLocale());

            (new TemplateImporter())->import(static::template($add), false, true);
            System::clearCache();
            $steps[] = Crm::trans('setup.step_tables');

            $made = static::addToForms($add);
            foreach ($add as $table => $columns) {
                $steps[] = Crm::trans('setup.step_columns', ['table' => $table, 'columns' => implode(', ', array_column($columns, 0))]);
            }
            if (!Crm::salesPackInstalled()) {
                $steps[] = Crm::trans('setup.step_no_pack');
            }
            if ($made > 0) {
                $steps[] = Crm::trans('setup.step_forms', ['count' => $made]);
            }
            if (static::grantRoles() > 0) {
                $steps[] = Crm::trans('setup.step_roles');
            }
            Menu::ensure();
            static::registerPluginRow();
            // the copy settings, once (one an administrator removed later does not come back);
            // also later when the pack was not there at the first setup
            if ($before < 3 || !boolval(array_get(Crm::state(), 'copies_done'))) {
                if (CopiesData::ensure() > 0) {
                    $steps[] = Crm::trans('setup.step_copies');
                }
                if (Crm::salesPackInstalled()) {
                    Crm::patchState(['copies_done' => true]);
                }
            }

            Crm::patchState(['installed' => true, 'schema_version' => static::VERSION, 'installed_at' => now()->toDateTimeString()]);

            return ['ok' => true, 'message' => Crm::trans('setup.done'), 'steps' => $steps];
        } catch (\Throwable $e) {
            $ref = substr(sha1(uniqid('', true)), 0, 8);
            Log::error('ExmentCRM setup failed [' . $ref . ']: ' . $e->getMessage(), ['exception' => $e]);

            return ['ok' => false, 'message' => Crm::trans('setup.failed', ['ref' => $ref]), 'steps' => $steps];
        }
    }

    public static function needsUpgrade(): bool
    {
        if (!Crm::isInstalled()) {
            return false;
        }
        if (intval(array_get(Crm::state(), 'schema_version', 0)) < static::VERSION) {
            return true;
        }
        // the sales pack installed after the setup: its missing columns
        return count(static::columnsToAdd(static::existingSalesColumns())) > 0;
    }

    /**
     * Apply a newer schema by itself (the batch, and the home of the app), so a forgotten setup
     * after an update cannot leave the app reading columns that are not there.
     */
    public static function ensureCurrent(): void
    {
        if (!static::needsUpgrade() || \Illuminate\Support\Facades\Cache::has('crm_schema_upgrade_failed')) {
            return;
        }
        $lock = \Illuminate\Support\Facades\Cache::lock('crm_schema_upgrade', 300);
        if (!$lock->get()) {
            return;
        }
        try {
            Crm::forget();
            if (static::needsUpgrade() && !static::install()['ok']) {
                \Illuminate\Support\Facades\Cache::put('crm_schema_upgrade_failed', true, 900);
            }
        } finally {
            $lock->release();
        }
    }

    /**
     * The columns made now go at the end of the form of their table: the block of the table in
     * its default form (or its first one), and the block of the lines in the form of the parent
     * (the lines of a quote). A block that has the column already is left as it is.
     *
     * @param array<string, array<int, array{0: string, 1: string, 2: string, 3: array<string, mixed>}>> $columns
     * @return int the columns put in a form
     */
    protected static function addToForms(array $columns): int
    {
        $count = 0;
        foreach ($columns as $tableName => $defs) {
            $table = CustomTable::query()->where('table_name', $tableName)->first();
            if (!isset($table)) {
                continue;
            }
            $owners = array_merge([$table->id], CustomRelation::query()->where('child_custom_table_id', $table->id)->pluck('parent_custom_table_id')->all());
            foreach ($owners as $ownerId) {
                $form = CustomForm::query()->where('custom_table_id', $ownerId)->orderByDesc('default_flg')->orderBy('id')->first();
                $block = isset($form) ? CustomFormBlock::query()->where('custom_form_id', $form->id)->where('form_block_target_table_id', $table->id)->orderBy('id')->first() : null;
                if (!isset($block)) {
                    continue;
                }
                foreach ($defs as $def) {
                    $column = CustomColumn::query()->where('custom_table_id', $table->id)->where('column_name', $def[0])->first();
                    if (!isset($column) || CustomFormColumn::query()->where('custom_form_block_id', $block->id)
                        ->where('form_column_type', '0')->where('form_column_target_id', $column->id)->exists()) {
                        continue;
                    }
                    // the last of the block
                    $maxOrder = CustomFormColumn::query()->where('custom_form_block_id', $block->id)->max('order');
                    $last = isset($maxOrder) ? CustomFormColumn::query()->where('custom_form_block_id', $block->id)->where('order', $maxOrder)->orderByDesc('id')->first() : null;
                    $formColumn = new CustomFormColumn();
                    $formColumn->custom_form_block_id = $block->id;
                    $formColumn->form_column_type = '0';
                    $formColumn->form_column_target_id = $column->id;
                    $formColumn->row_no = isset($last) ? $last->row_no : 1;
                    $formColumn->column_no = isset($last) ? $last->column_no : 1;
                    $formColumn->width = isset($last) ? $last->width : 2;
                    $formColumn->order = isset($last) ? intval($last->order) + 1 : 1;
                    $formColumn->save();
                    $count++;
                }
            }
        }
        System::clearCache();

        return $count;
    }

    /**
     * Exment calls an event plugin only for the tables in its options.target_tables, so the deals
     * are put there, with the triggers saving and saved; anything an administrator added stays.
     */
    public static function registerPluginRow(): void
    {
        $plugin = Crm::plugin();
        if (!isset($plugin)) {
            return;
        }
        $options = (array) $plugin->options;
        $options['target_tables'] = static::withValues(array_get($options, 'target_tables', []), [Crm::T_DEAL]);
        $options['event_triggers'] = static::withValues(array_get($options, 'event_triggers', []), ['saving', 'saved']);
        $plugin->options = $options;
        if ($plugin->isDirty()) {
            $plugin->save();
        }
        Crm::forget();
    }

    /**
     * A list (or a comma-separated string) with the values added that it lacks. Plain PHP.
     *
     * @param mixed $list
     * @param string[] $add
     * @return string[]
     */
    public static function withValues($list, array $add): array
    {
        $list = is_array($list) ? $list : explode(',', strval($list ?? ''));
        $list = array_values(array_filter(array_map(function ($v) {
            return trim(strval($v));
        }, $list), 'strlen'));
        foreach ($add as $value) {
            if (!in_array($value, $list, true)) {
                $list[] = $value;
            }
        }

        return $list;
    }

    /**
     * The role group of the sales pack (営業) may open the app and read the targets; the targets
     * are written by the administrators (or by those an administrator gives the permission).
     *
     * @return int the permissions made
     */
    protected static function grantRoles(): int
    {
        $group = RoleGroup::query()->where('role_group_name', Crm::ROLE_SALES)->first();
        if (!isset($group)) {
            return 0;
        }
        $targets = [];
        $table = Crm::table(Crm::T_TARGET);
        if (isset($table)) {
            $targets[] = [RoleType::TABLE, $table->id, [Permission::CUSTOM_VALUE_VIEW_ALL]];
        }
        $plugin = Crm::plugin();
        if (isset($plugin)) {
            $targets[] = [RoleType::PLUGIN, $plugin->id, [Permission::PLUGIN_ACCESS]];
        }
        $created = 0;
        foreach ($targets as [$type, $id, $permissions]) {
            $exists = RoleGroupPermission::query()->where('role_group_id', $group->id)
                ->where('role_group_permission_type', $type)->where('role_group_target_id', $id)->exists();
            if ($exists) {
                continue;
            }
            $permission = new RoleGroupPermission();
            $permission->role_group_id = $group->id;
            $permission->role_group_permission_type = $type;
            $permission->role_group_target_id = $id;
            $permission->permissions = $permissions;
            $permission->save();
            $created++;
        }

        return $created;
    }
}
