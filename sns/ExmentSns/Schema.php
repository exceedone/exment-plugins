<?php

namespace App\Plugins\ExmentSns;

use App\Plugins\ExmentSns\Providers\Providers;
use Exceedone\Exment\Enums\Permission;
use Exceedone\Exment\Enums\RoleType;
use Exceedone\Exment\Model\CustomTable;
use Exceedone\Exment\Model\RoleGroup;
use Exceedone\Exment\Model\RoleGroupPermission;
use Exceedone\Exment\Model\System;
use Exceedone\Exment\Services\TemplateImportExport\TemplateImporter;
use Illuminate\Support\Facades\Log;

/**
 * The tables people edit, written once as data, and the role groups.
 *
 * They are Exment's own custom tables: lists, views, forms, the dashboard and the API work on
 * them, and an administrator may add a column without touching the plugin. install() and the
 * upgrade are the same call (the importer with $is_update = true): what is missing is made, what
 * is there - with what an administrator changed - stays. A later version adds a line here and
 * raises VERSION; ensureCurrent() applies it the first time the plugin is used after an update.
 *
 * The names are stored in Japanese and given in the other languages (name_locale_<locale>,
 * description_locale_<locale>, select_item_valtext_locale_<locale>) from the lang files (group
 * "names"). The helps of the columns are in the language of the person who runs the setup.
 */
class Schema
{
    /**
     * 1: the first tables (account with its provider, tag, template, friend, scenario and its steps,
     *    broadcast, consent).
     */
    const VERSION = 1;

    /** The languages the names are given in besides the stored Japanese. */
    const LOCALES = ['en', 'de', 'es', 'ko', 'vi', 'zh_CN'];

    /**
     * Tables in creation order (a select_table column needs its target first): name => icon,
     * columns [name, type, options]. 'valtext' => [values] is a choice list whose texts come
     * from names.option.<table>.<column>.<value>.
     *
     * @return array<string, array{icon: string, columns: array<int, array{0: string, 1: string, 2: array<string, mixed>}>}>
     */
    public static function tables(): array
    {
        $multi = ['multiple_enabled' => '1'];

        return [
            Sns::T_TEMPLATE => [
                'icon' => 'fa-commenting-o',
                'columns' => [
                    ['name', 'text', ['required' => '1', 'use_label_flg' => '1', 'freeword_search' => '1']],
                    ['kind', 'select_valtext', ['valtext' => Templates::KINDS, 'default' => 'text', 'required' => '1']],
                    ['text', 'textarea', ['help' => true]],
                    ['image_url', 'url', ['help' => true]],
                    ['preview_url', 'url', []],
                    ['title', 'text', ['string_length' => '40']],
                    ['buttons', 'textarea', ['help' => true]],
                    ['alt_text', 'text', ['help' => true]],
                ],
            ],
            Sns::T_ACCOUNT => [
                'icon' => 'fa-comments',
                'columns' => [
                    ['name', 'text', ['required' => '1', 'use_label_flg' => '1']],
                    ['provider', 'select_valtext', ['valtext' => Providers::KEYS, 'default' => Providers::DEFAULT, 'required' => '1', 'index_enabled' => '1', 'help' => true]],
                    ['basic_id', 'text', ['help' => true]],
                    ['status', 'select_valtext', ['valtext' => ['active', 'stopped'], 'default' => 'active', 'required' => '1']],
                    ['webhook_key', 'text', ['index_enabled' => '1', 'help' => true]],
                    ['timezone', 'text', ['default' => 'Asia/Tokyo', 'help' => true]],
                    ['quiet_from', 'time', ['help' => true]],
                    ['quiet_to', 'time', []],
                    ['greeting_template', 'select_table', ['select_target_table_name' => Sns::T_TEMPLATE, 'help' => true]],
                    ['optout_words', 'textarea', ['default' => "配信停止\nstop", 'help' => true]],
                    ['optin_words', 'textarea', ['default' => "配信再開\nstart", 'help' => true]],
                    ['monthly_note', 'text', ['help' => true]],
                    ['verified_at', 'datetime', ['help' => true]],
                    ['memo', 'textarea', []],
                ],
            ],
            Sns::T_TAG => [
                'icon' => 'fa-tag',
                'columns' => [
                    ['name', 'text', ['required' => '1', 'use_label_flg' => '1', 'freeword_search' => '1']],
                    ['account', 'select_table', ['select_target_table_name' => Sns::T_ACCOUNT, 'index_enabled' => '1']],
                    ['color', 'text', ['help' => true]],
                    ['folder', 'text', ['help' => true]],
                    ['description', 'text', []],
                ],
            ],
            Sns::T_FRIEND => [
                'icon' => 'fa-user-circle',
                'columns' => [
                    ['display_name', 'text', ['use_label_flg' => '1', 'freeword_search' => '1']],
                    ['account', 'select_table', ['select_target_table_name' => Sns::T_ACCOUNT, 'index_enabled' => '1', 'required' => '1']],
                    ['provider', 'select_valtext', ['valtext' => Providers::KEYS, 'default' => Providers::DEFAULT, 'index_enabled' => '1', 'help' => true]],
                    ['user_id', 'text', ['index_enabled' => '1', 'required' => '1', 'help' => true]],
                    ['state', 'select_valtext', ['valtext' => ['friend', 'blocked'], 'default' => 'friend', 'index_enabled' => '1']],
                    ['tags', 'select_table', ['select_target_table_name' => Sns::T_TAG] + $multi],
                    ['opted_out', 'yesno', ['help' => true]],
                    ['is_tester', 'yesno', ['help' => true]],
                    ['first_followed_at', 'datetime', []],
                    ['followed_at', 'datetime', []],
                    ['blocked_at', 'datetime', []],
                    ['picture_url', 'url', []],
                    ['language', 'text', []],
                    ['linked_user', 'user', ['help' => true]],
                    ['memo', 'textarea', []],
                    ['state_ts', 'text', ['help' => true]],
                ],
            ],
            Sns::T_SCENARIO => [
                'icon' => 'fa-random',
                'columns' => [
                    ['name', 'text', ['required' => '1', 'use_label_flg' => '1']],
                    ['account', 'select_table', ['select_target_table_name' => Sns::T_ACCOUNT, 'index_enabled' => '1', 'required' => '1']],
                    ['trigger', 'select_valtext', ['valtext' => ['follow', 'tag', 'manual'], 'default' => 'follow', 'required' => '1']],
                    ['start_tag', 'select_table', ['select_target_table_name' => Sns::T_TAG, 'help' => true]],
                    ['stop_tags', 'select_table', ['select_target_table_name' => Sns::T_TAG, 'help' => true] + $multi],
                    ['allow_reentry', 'yesno', ['help' => true]],
                    ['status', 'select_valtext', ['valtext' => ['draft', 'active', 'stopped'], 'default' => 'draft', 'required' => '1']],
                    ['memo', 'textarea', []],
                ],
            ],
            Sns::T_STEP => [
                'icon' => 'fa-list-ol',
                'columns' => [
                    ['name', 'text', ['use_label_flg' => '1']],
                    ['step_order', 'integer', ['required' => '1', 'number_min' => '1', 'default' => '1', 'help' => true]],
                    ['wait_kind', 'select_valtext', ['valtext' => ['minutes', 'days_at'], 'default' => 'minutes', 'required' => '1']],
                    ['wait_minutes', 'integer', ['number_min' => '0', 'default' => '0', 'help' => true]],
                    ['wait_days', 'integer', ['number_min' => '0', 'default' => '1', 'help' => true]],
                    ['at_time', 'time', ['help' => true]],
                    ['templates', 'select_table', ['select_target_table_name' => Sns::T_TEMPLATE, 'required' => '1', 'help' => true] + $multi],
                    ['require_tags', 'select_table', ['select_target_table_name' => Sns::T_TAG, 'help' => true] + $multi],
                    ['exclude_tags', 'select_table', ['select_target_table_name' => Sns::T_TAG] + $multi],
                    ['add_tags', 'select_table', ['select_target_table_name' => Sns::T_TAG, 'help' => true] + $multi],
                    ['remove_tags', 'select_table', ['select_target_table_name' => Sns::T_TAG] + $multi],
                ],
            ],
            Sns::T_BROADCAST => [
                'icon' => 'fa-bullhorn',
                'columns' => [
                    ['subject', 'text', ['required' => '1', 'use_label_flg' => '1']],
                    ['account', 'select_table', ['select_target_table_name' => Sns::T_ACCOUNT, 'index_enabled' => '1', 'required' => '1']],
                    ['provider', 'select_valtext', ['valtext' => Providers::KEYS, 'default' => Providers::DEFAULT, 'index_enabled' => '1', 'help' => true]],
                    ['target', 'select_valtext', ['valtext' => ['tags', 'all'], 'default' => 'tags', 'required' => '1', 'help' => true]],
                    ['tags', 'select_table', ['select_target_table_name' => Sns::T_TAG, 'help' => true] + $multi],
                    ['exclude_tags', 'select_table', ['select_target_table_name' => Sns::T_TAG] + $multi],
                    ['templates', 'select_table', ['select_target_table_name' => Sns::T_TEMPLATE, 'required' => '1', 'help' => true] + $multi],
                    ['send_at', 'datetime', ['help' => true]],
                    ['state', 'select_valtext', ['valtext' => ['draft', 'scheduled', 'sending', 'sent', 'failed', 'canceled'], 'default' => 'draft', 'index_enabled' => '1', 'help' => true]],
                    ['recipients', 'integer', []],
                    ['sent_count', 'integer', []],
                    ['failed_count', 'integer', []],
                    ['used', 'integer', []],
                    ['request_id', 'text', []],
                    ['tested_at', 'datetime', []],
                    ['tested_by', 'text', []],
                    ['tested_hash', 'text', []],
                    ['error', 'text', []],
                ],
            ],
            Sns::T_CONSENT => [
                'icon' => 'fa-check-square-o',
                'columns' => [
                    ['friend', 'select_table', ['select_target_table_name' => Sns::T_FRIEND, 'index_enabled' => '1', 'required' => '1']],
                    ['kind', 'select_valtext', ['valtext' => ['delivery', 'customer_link', 'terms'], 'required' => '1']],
                    ['version', 'text', ['help' => true]],
                    ['agreed_at', 'datetime', []],
                    ['withdrawn_at', 'datetime', []],
                    ['via', 'select_valtext', ['valtext' => ['form', 'button', 'manual'], 'default' => 'manual']],
                ],
            ],
        ];
    }

    /**
     * Role groups the setup makes, with their permissions on the tables (and the plugin).
     *
     * @return array<string, array<string, array<int, string>>>
     */
    public static function roleGroups(): array
    {
        $edit = [Permission::CUSTOM_VALUE_EDIT_ALL];
        $view = [Permission::CUSTOM_VALUE_VIEW_ALL];

        return [
            Sns::ROLE_ADMIN => [
                Sns::T_ACCOUNT => $edit, Sns::T_FRIEND => $edit, Sns::T_TAG => $edit, Sns::T_TEMPLATE => $edit,
                Sns::T_SCENARIO => $edit, Sns::T_STEP => $edit, Sns::T_BROADCAST => $edit, Sns::T_CONSENT => $edit,
            ],
            Sns::ROLE_STAFF => [
                Sns::T_ACCOUNT => $view, Sns::T_FRIEND => $edit, Sns::T_TAG => $edit, Sns::T_TEMPLATE => $edit,
                Sns::T_SCENARIO => $edit, Sns::T_STEP => $edit, Sns::T_BROADCAST => $edit, Sns::T_CONSENT => $edit,
            ],
            Sns::ROLE_SENDER => [
                Sns::T_ACCOUNT => $view, Sns::T_FRIEND => $view, Sns::T_TAG => $view, Sns::T_TEMPLATE => $view,
                Sns::T_SCENARIO => $view, Sns::T_STEP => $view, Sns::T_BROADCAST => $edit, Sns::T_CONSENT => $view,
            ],
        ];
    }

    // ---- install / upgrade ---------------------------------------------

    /**
     * @return array{ok: bool, message: string, steps: array<int, string>}
     */
    public static function install(): array
    {
        $steps = [];
        try {
            if (!Sns::coreReady()) {
                return ['ok' => false, 'message' => Lang::t('setup.needs_74'), 'steps' => []];
            }
            // the plugin's own tables: Exment runs database/migrations when the zip is uploaded;
            // this covers a copy put in place by hand
            if (!hasTable('sns_messages') && ($plugin = Sns::plugin()) !== null) {
                \Exceedone\Exment\Services\Plugin\PluginInstaller::migrationInstall($plugin);
                $steps[] = Lang::t('setup.step_db');
            }

            $importer = new TemplateImporter();
            $importer->import(static::template(), false, true);
            System::clearCache();
            $steps[] = Lang::t('setup.step_tables');

            static::registerPluginRow();
            $granted = static::grantRoles();
            if ($granted > 0) {
                $steps[] = Lang::t('setup.step_roles', ['count' => $granted]);
            }
            $keys = static::fillAccountKeys();
            if ($keys > 0) {
                $steps[] = Lang::t('setup.step_keys', ['count' => $keys]);
            }
            Menu::ensure(true);

            Sns::patchState(['installed' => true, 'schema_version' => static::VERSION, 'installed_at' => date('Y-m-d H:i:s')]);

            return ['ok' => true, 'message' => Lang::t('setup.done'), 'steps' => $steps];
        } catch (\Throwable $e) {
            $ref = substr(sha1(uniqid('', true)), 0, 8);
            Log::error('ExmentSns setup failed [' . $ref . ']: ' . get_class($e) . ': ' . $e->getMessage());

            return ['ok' => false, 'message' => Lang::t('setup.failed', ['ref' => $ref]), 'steps' => $steps];
        }
    }

    /** A newer schema after an update, once (a lock; a failure waits 15 minutes). */
    public static function ensureCurrent(): void
    {
        if (!static::needsUpgrade() || \Cache::has('exment_sns_schema_failed')) {
            return;
        }
        $lock = \Cache::lock('exment_sns_schema', 300);
        if (!$lock->get()) {
            return;
        }
        try {
            Sns::forget();
            if (static::needsUpgrade() && !static::install()['ok']) {
                \Cache::put('exment_sns_schema_failed', true, 900);
            }
        } finally {
            $lock->release();
        }
    }

    public static function needsUpgrade(): bool
    {
        return Sns::isInstalled() && intval(array_get(Sns::state(), 'schema_version', 0)) < static::VERSION;
    }

    /**
     * The fragment Exment's importer understands, with the names in the other languages.
     *
     * @return array<string, mixed>
     */
    public static function template(): array
    {
        $tables = [];
        foreach (static::tables() as $tableName => $def) {
            $columns = [];
            $order = 1;
            foreach ($def['columns'] as [$name, $type, $options]) {
                $columns[] = [
                    'column_name' => $name,
                    'column_view_name' => static::name("names.column.$tableName.$name", $name),
                    'column_type' => $type,
                    'description' => null,
                    'system_flg' => '0',
                    'order' => strval($order++),
                    'options' => static::columnOptions($tableName, $name, $options),
                ];
            }
            $tables[] = [
                'table_name' => $tableName,
                'table_view_name' => static::name("names.table.$tableName", $tableName),
                'description' => static::name("names.description.$tableName", ''),
                'system_flg' => '0',
                'showlist_flg' => '1',
                'order' => '0',
                'options' => static::localized(['icon' => $def['icon'], 'search_enabled' => '1', 'revision_flg' => '1'], [
                    'name_locale_' => "names.table.$tableName",
                    'description_locale_' => "names.description.$tableName",
                ]),
                'custom_columns' => $columns,
                'custom_column_multisettings' => [],
            ];
        }

        return [
            'custom_tables' => $tables,
            'custom_relations' => [[
                'relation_type' => '1',
                'options' => [],
                'parent_custom_table_name' => Sns::T_SCENARIO,
                'child_custom_table_name' => Sns::T_STEP,
            ]],
        ];
    }

    /**
     * @param array<string, mixed> $options
     * @return array<string, mixed>
     */
    protected static function columnOptions(string $table, string $column, array $options): array
    {
        if (($options['help'] ?? null) === true) {
            $options['help'] = Lang::t("names.help.$table.$column");
        }
        $options = static::localized($options, ['name_locale_' => "names.column.$table.$column"]);
        if (isset($options['valtext'])) {
            $values = $options['valtext'];
            unset($options['valtext']);
            $options['select_item_valtext'] = static::valtext($table, $column, $values, 'ja');
            foreach (static::LOCALES as $locale) {
                $options['select_item_valtext_locale_' . $locale] = static::valtext($table, $column, $values, $locale);
            }
        }

        return $options;
    }

    /** @param string[] $values */
    protected static function valtext(string $table, string $column, array $values, string $locale): string
    {
        return implode("\n", array_map(function ($v) use ($table, $column, $locale) {
            return $v . ',' . (Lang::in($locale, "names.option.$table.$column.$v") ?? Lang::in('ja', "names.option.$table.$column.$v") ?? $v);
        }, $values));
    }

    /**
     * @param array<string, mixed> $options
     * @param array<string, string> $prefixes option prefix => lang key
     * @return array<string, mixed>
     */
    protected static function localized(array $options, array $prefixes): array
    {
        foreach ($prefixes as $prefix => $key) {
            foreach (static::LOCALES as $locale) {
                $line = Lang::in($locale, $key);
                if ($line !== null) {
                    $options[$prefix . $locale] = $line;
                }
            }
        }

        return $options;
    }

    /** The stored (Japanese) name. */
    protected static function name(string $key, string $fallback): string
    {
        return Lang::in('ja', $key) ?? $fallback;
    }

    /**
     * Exment calls an event plugin only for the tables in its options.target_tables: the friends
     * (a tag added by hand starts the scenarios of the tag) and the broadcasts (their provider is
     * the account's), both also to copy the provider of the account on a save by a person.
     */
    protected static function registerPluginRow(): void
    {
        $plugin = Sns::plugin();
        if (!isset($plugin)) {
            return;
        }
        $options = (array) $plugin->options;
        $tables = array_values(array_filter(array_map('strval', stringToArray(array_get($options, 'target_tables', []))), 'strlen'));
        foreach ([Sns::T_FRIEND, Sns::T_BROADCAST] as $target) {
            if (!in_array($target, $tables, true)) {
                $tables[] = $target;
            }
        }
        $triggers = array_values(array_filter(array_map('strval', stringToArray(array_get($options, 'event_triggers', []))), 'strlen'));
        foreach (['saving', 'saved'] as $t) {
            if (!in_array($t, $triggers, true)) {
                $triggers[] = $t;
            }
        }
        $options['target_tables'] = $tables;
        $options['event_triggers'] = $triggers;
        if (is_nullorempty(array_get($options, 'batch_cron'))) {
            $options['batch_cron'] = '* * * * *';
        }
        $plugin->options = $options;
        if ($plugin->isDirty()) {
            $plugin->save();
        }
        Sns::forget();
    }

    /** An account without a webhook key gets one (24 random letters and digits). */
    public static function fillAccountKeys(): int
    {
        $table = Sns::table(Sns::T_ACCOUNT);
        if (!isset($table)) {
            return 0;
        }
        $n = 0;
        foreach ($table->getValueModel()->query()->limit(100)->get() as $model) {
            if (strval(array_get((array) $model->value, 'webhook_key')) !== '') {
                continue;
            }
            $model->setValue(['webhook_key' => static::newKey()]);
            $model->save();
            $n++;
        }

        return $n;
    }

    public static function newKey(): string
    {
        $chars = 'abcdefghijkmnpqrstuvwxyzABCDEFGHJKLMNPQRSTUVWXYZ23456789';
        $key = '';
        for ($i = 0; $i < 24; $i++) {
            $key .= $chars[random_int(0, strlen($chars) - 1)];
        }

        return $key;
    }

    protected static function grantRoles(): int
    {
        $created = 0;
        $plugin = Sns::plugin();
        $order = 60;
        foreach (static::roleGroups() as $name => $tables) {
            $group = RoleGroup::where('role_group_name', $name)->first();
            if (!isset($group)) {
                $group = new RoleGroup();
                $group->role_group_name = $name;
                $group->role_group_view_name = Lang::t("names.role.$name");
                $group->role_group_order = $order++;
                $group->description = Lang::t("names.role_help.$name");
                $group->save();
            }
            $targets = [];
            foreach ($tables as $tableName => $permissions) {
                $table = CustomTable::getEloquent($tableName);
                if (isset($table)) {
                    $targets[] = [RoleType::TABLE, $table->id, $permissions];
                }
            }
            if (isset($plugin)) {
                $targets[] = [RoleType::PLUGIN, $plugin->id, [Permission::PLUGIN_ACCESS]];
            }
            foreach ($targets as [$type, $id, $permissions]) {
                $exists = RoleGroupPermission::where('role_group_id', $group->id)
                    ->where('role_group_permission_type', $type)
                    ->where('role_group_target_id', $id)
                    ->exists();
                if ($exists) {
                    continue;
                }
                $permission = new RoleGroupPermission();
                $permission->role_group_id = $group->id;
                $permission->role_group_permission_type = $type;
                $permission->role_group_target_id = $id;
                $permission->permissions = array_values($permissions);
                $permission->save();
                $created++;
            }
        }

        return $created;
    }
}
