<?php

namespace App\Plugins\ExmentExpense;

use Exceedone\Exment\Model\CustomColumn;
use Exceedone\Exment\Model\CustomTable;
use Exceedone\Exment\Model\Menu as MenuModel;
use Exceedone\Exment\Model\Plugin as PluginModel;
use Exceedone\Exment\Model\RoleGroup;
use Exceedone\Exment\Model\System;
use Exceedone\Exment\Services\FeaturePacks;
use Exceedone\Exment\Services\Features;
use Exceedone\Exment\Services\TemplateImportExport\TemplateImporter;

/**
 * What the screens need: the request pack of Exment (申請パック), the columns the plugin adds to it,
 * the table 経費項目 with its 22 items, the role group that only reads, and the entry in the menu.
 * It may run again: only what is missing is made, and no data is changed.
 *
 * The names are the ones of the Japanese form. The names of the tables and the columns have their
 * English beside them (name_locale_en), as the tables of the packs of Exment.
 */
class Setup
{
    /** The columns added to 経費精算 and 経費明細: name, view name, English name, type, options. */
    public const COLUMNS = [
        Claims::CLAIM => [
            ['target_month', '対象月', 'Month', 'date', ['index_enabled' => '1']],
        ],
        Claims::DETAIL => [
            // "account" (7 choices) is already a column of the pack and its type cannot change: another name
            ['account_item', '番号・科目', 'No. and item', 'select_table', ['index_enabled' => '1', 'select_target_table_name' => Items::TABLE]],
            ['account_by', '科目の決め方', 'How the item was chosen', 'select_valtext', [
                'select_item_valtext' => "receipt,自動（領収書）\nword,自動（言葉）\nmanual,手で選んだ",
                'select_item_valtext_locale_en' => "receipt,Automatic (receipt)\nword,Automatic (words)\nmanual,Chosen by hand",
            ]],
            ['account_reason', '科目の理由', 'Why this item', 'text', ['string_length' => '256']],
            ['project', 'プロジェクト名等', 'Project', 'text', ['string_length' => '256']],
            ['content', '経路・内容など', 'Route or content', 'textarea', []],
            ['tax_rate', '税率', 'Tax rate', 'select_valtext', self::TAX_OPTIONS],
            ['invoice_no', 'インボイス番号', 'Invoice number', 'text', ['string_length' => '256']],
            ['source', '入れ方', 'Entered by', 'select_valtext', [
                'select_item_valtext' => "manual,手入力\nocr,AI-OCR\ncopy,複写",
                'select_item_valtext_locale_en' => "manual,By hand\nocr,AI-OCR\ncopy,Copy",
            ]],
            ['no_receipt_reason', '領収書が無い理由', 'Why there is no receipt', 'select_valtext', [
                'select_item_valtext' => "lost,紛失\nnot_issued,発行されない\nother,その他",
                'select_item_valtext_locale_en' => "lost,Lost\nnot_issued,Not issued\nother,Other",
            ]],
            ['no_receipt_note', '理由の説明', 'About the reason', 'text', ['string_length' => '256']],
            ['alt_evidence', '代わりの証跡', 'Other evidence', 'file', []],
        ],
    ];

    public const TAX_OPTIONS = [
        'select_item_valtext' => "10,10%\n8,軽減 8%\nexempt,対象外・非課税",
        'select_item_valtext_locale_en' => "10,10%\n8,8% (reduced)\nexempt,No tax",
    ];

    public const ITEM_COLUMNS = [
        ['account_no', '番号', 'No.', 'integer', ['required' => '1', 'index_enabled' => '1', 'unique' => '1', 'number_min' => '1']],
        ['account_name', '科目', 'Item', 'text', ['required' => '1', 'index_enabled' => '1', 'string_length' => '256', 'freeword_search' => '1']],
        ['keywords', '言葉', 'Words', 'textarea', []],
        ['default_tax', '税率の初期値', 'Default tax rate', 'select_valtext', self::TAX_OPTIONS],
        ['no_invoice', 'インボイス不要', 'No invoice needed', 'yesno', []],
    ];

    /** 社労士・税理士の閲覧: the role group of the people who only read the claims. */
    public const VIEWERS = 'expense_viewer_group';

    /** 申請パック as 機能の管理 calls it, and its columns the plugin works with. The pack of Exment 7.3 had no 部署. */
    public const PACK = 'request';
    protected const PACK_COLUMNS = [
        Claims::CLAIM => ['title' => '件名', 'apply_date' => '申請日', 'total' => '合計', 'note' => '備考', 'department' => '部署'],
        Claims::DETAIL => ['use_date' => '日付', 'account' => '科目', 'payee' => '支払先', 'amount' => '金額', 'receipt' => '領収書'],
    ];

    /** How long a setup waits for one that is running, and after how long one that was cut off no longer counts (seconds). */
    protected const WAIT = 30;
    protected const HOLD = 300;

    /** @return array<int, array{label: string, ok: bool, note: string}> */
    public static function check(PluginModel $plugin): array
    {
        $line = fn (string $key, bool $ok, string $note = '') => ['label' => Pack::trans('setup.check.' . $key), 'ok' => $ok, 'note' => $note];
        $pack = static::packState();
        $missing = static::missing(static::added());
        $others = static::ofOtherType();
        $items = is_null(CustomTable::getEloquent(Items::TABLE)) ? 0 : count(Items::all());
        return [
            $line('pack', $pack === 'ok', $pack === 'ok' ? '' : Pack::trans('setup.pack_' . $pack, ['name' => Features::label(static::PACK)])),
            $line('columns', count($missing) + count($others) === 0, implode('、', $missing) . (count($others) === 0 ? '' : static::otherType($others))),
            $line('items', $items > 0, Pack::trans('setup.items', ['n' => $items])),
            $line('lines', boolval(optional(CustomTable::getEloquent(Claims::DETAIL))->getOption('inherit_parent_permission'))),
            $line('viewers', RoleGroup::where('role_group_name', static::VIEWERS)->exists()),
            $line('menu', !is_null(Menu::entry()) && is_null(static::groupWithoutViewers())),
            $line('users', !is_null($plugin->getOption('all_user_enabled')), strval($plugin->getOption('all_user_enabled')) === '0' ? Pack::trans('setup.users_off') : ''),
        ];
    }

    public static function ready(): bool
    {
        return count(static::missing(static::PACK_COLUMNS)) === 0 && count(static::missing(static::added())) === 0
            && count(static::ofOtherType()) === 0 && !is_null(CustomTable::getEloquent(Items::TABLE)) && count(Items::all()) > 0;
    }

    /** @return array<string, array<string, string>> table => the columns the plugin adds, name => view name */
    protected static function added(): array
    {
        return array_map(fn ($columns) => array_column($columns, 1, 0), static::COLUMNS);
    }

    /**
     * What the tables lack of these columns.
     *
     * @param array<string, array<string, string>> $columns table => name => view name
     * @return array<int, string> view names
     */
    protected static function missing(array $columns): array
    {
        $missing = [];
        foreach ($columns as $table => $names) {
            $there = !is_null(CustomTable::getEloquent($table));
            foreach ($names as $name => $viewName) {
                if (!$there || is_null(CustomColumn::getEloquent($name, $table))) {
                    $missing[] = $viewName;
                }
            }
        }
        return $missing;
    }

    /**
     * The columns that have the name of one of the plugin, and another type: the site had its own. Exment does not change the type of a
     * column, and would keep 案件A in a YES/NO as 1. 一行 and 複数行 of a text are one here.
     *
     * @return array<int, string>
     */
    protected static function ofOtherType(): array
    {
        $type = fn (string $type) => $type === 'textarea' ? 'text' : $type;
        $others = [];
        foreach (static::COLUMNS + [Items::TABLE => static::ITEM_COLUMNS] as $table => $columns) {
            foreach ($columns as [$name, , , $wanted]) {
                $column = CustomColumn::getEloquent($name, $table);
                if (!is_null($column) && $type($column->column_type) !== $type($wanted)) {
                    $others[] = $column->custom_table->table_view_name . ' ' . $column->column_view_name . '（' . $name . '）';
                }
            }
        }
        return $others;
    }

    /** @param array<int, string> $columns */
    protected static function otherType(array $columns): string
    {
        return Pack::trans('setup.other_type', ['columns' => implode('、', $columns)]);
    }

    /**
     * One at a time: the button pressed twice, or by two administrators, made the tables and the columns twice. The second one
     * waits, and finds everything there.
     *
     * @throws \Illuminate\Contracts\Cache\LockTimeoutException the other one still runs
     * @throws \Illuminate\Validation\ValidationException 申請パック cannot be installed
     */
    public static function run(PluginModel $plugin): void
    {
        Pack::allow(static::HOLD);
        \Cache::lock(Menu::LOCK, static::HOLD)->block(static::WAIT, fn () => static::make($plugin));
    }

    protected static function make(PluginModel $plugin): void
    {
        // what another setup made while this one waited
        System::clearCache();
        $others = static::ofOtherType();
        if (count($others) > 0) {
            Claims::fail(static::otherType($others));
        }
        static::pack($plugin);

        // is_update: what is there already is left as it is
        (new TemplateImporter())->import(static::json(), false, true);
        System::clearCache();

        static::linesFollowTheirClaim();
        static::items();
        Menu::ensure($plugin, true);
        static::showToViewers();
        static::openToAll($plugin);
        System::clearCache();
    }

    // ---- 申請パック ---------------------------------------------------------------------------

    /**
     * none: a table of it is not there. old: the tables lack a column. locked: so, and the server does not allow the pack. off: they
     * are complete, but for 機能の管理 the pack is not installed (it came as a template) or not turned on. ok: nothing to do.
     */
    protected static function packState(): string
    {
        $locked = Features::locked(static::PACK);
        if (count(static::missing(static::PACK_COLUMNS)) > 0) {
            $there = collect(static::PACK_COLUMNS)->keys()->every(fn ($table) => !is_null(CustomTable::getEloquent($table)));
            return $locked ? 'locked' : ($there ? 'old' : 'none');
        }
        // the tables are all the plugin needs: a pack the server keeps off is not asked for
        return $locked || static::packInstalled() ? 'ok' : 'off';
    }

    protected static function packInstalled(): bool
    {
        return Features::setting(static::PACK)['enabled'] && !is_null(FeaturePacks::installedAt(static::PACK));
    }

    /**
     * Turned on by Exment itself, as on the page 機能の管理: that page then has it as installed, and what the tables lack is added
     * to them and to their forms. When only columns are missing of a pack that is installed, only they are added: another table or a
     * menu the site has taken out stays out. What is turned on here goes off with the feature of the plugin (PackSwitch).
     */
    protected static function pack(PluginModel $plugin): void
    {
        $state = static::packState();
        if ($state === 'ok') {
            return;
        }
        if ($state === 'locked') {
            Claims::fail(Pack::trans('setup.pack_locked', ['name' => Features::label(static::PACK)]));
        }
        $was = Features::setting(static::PACK)['enabled'];
        $turnOn = function () use ($state, $was) {
            try {
                $state === 'old' && static::packInstalled() ? FeaturePacks::addMissingColumns(static::PACK) : FeaturePacks::turnOn(static::PACK);
            } catch (\Throwable $e) {
                \Log::error($e);
                // off again, as Exment does: turned on the next time, it is installed again
                if (!$was) {
                    FeaturePacks::turnOff(static::PACK);
                }
            }
        };
        $was ? $turnOn() : PackSwitch::record($plugin, $turnOn);
        System::clearCache();
        if (static::packState() !== 'ok') {
            Claims::fail(Pack::trans('setup.pack_failed', ['name' => Features::label(static::PACK)]));
        }
    }

    /**
     * Who may see a claim sees its lines: an approver who is only in 申請者 would be asked to approve a claim that
     * looks empty. (The lines have their own table, and the workflow gives the approver the claim only.)
     */
    protected static function linesFollowTheirClaim(): void
    {
        $table = Claims::details();
        if (!boolval($table->getOption('inherit_parent_permission'))) {
            $table->setOption('inherit_parent_permission', '1');
            $table->save();
        }
    }

    // ---- the tables and the columns ----------------------------------------------------------

    /**
     * The table and the columns, in the form of a template of Exment.
     *
     * @return array<string, mixed>
     */
    protected static function json(): array
    {
        $column = fn (array $columns, int $from) => collect($columns)->map(fn ($c, $i) => [
            'column_name' => $c[0], 'column_view_name' => $c[1], 'column_type' => $c[3],
            'system_flg' => '0', 'order' => strval($from + $i), 'options' => $c[4] + ['name_locale_en' => $c[2]],
        ])->all();

        $tables = [[
            'table_name' => Items::TABLE,
            'table_view_name' => '経費項目',
            'description' => '経費精算の番号と科目、自動で選ぶための言葉です。',
            'system_flg' => '0', 'showlist_flg' => '1', 'order' => '0',
            'options' => [
                'name_locale_en' => 'Expense item',
                'description_locale_en' => 'The numbers and the items of the expense claims, and the words that choose them.',
                'icon' => 'fa-list-ol', 'search_enabled' => '1', 'one_record_flg' => '0', 'revision_flg' => '1',
                // everyone who makes or approves a claim reads the items
                'all_user_editable_flg' => '0', 'all_user_viewable_flg' => '1', 'all_user_accessable_flg' => '1',
            ],
            'custom_columns' => $column(static::ITEM_COLUMNS, 1),
            'custom_column_multisettings' => array_map(fn ($name, $priority) => [
                'multisetting_type' => '2',
                'priority' => strval($priority),
                'options' => ['table_label_table_name' => Items::TABLE, 'table_label_column_name' => $name],
            ], ['account_no', 'account_name'], [1, 2]),
        ]];
        foreach (static::COLUMNS as $name => $columns) {
            $tables[] = ['table_name' => $name, 'custom_columns' => $column($columns, 20)];
        }
        // the labels a table has are the site's (Exment would make them again)
        $items = CustomTable::getEloquent(Items::TABLE);
        if ($items && $items->table_labels()->exists()) {
            unset($tables[0]['custom_column_multisettings']);
        }
        return [
            'custom_tables' => $tables,
            'roles' => [[
                'role_group_name' => static::VIEWERS,
                'role_group_view_name' => '経費の閲覧（社労士・税理士）',
                'role_group_order' => '0',
                'description' => 'すべての経費精算と集計を見るだけの人。社労士・税理士を入れます。直すこと・申請することはできません。',
                'role_group_permissions' => array_map(fn ($table) => [
                    'role_group_permission_type' => '1', 'permissions' => ['custom_value_view_all'], 'role_group_target_name' => $table,
                ], [Claims::CLAIM, Claims::DETAIL]),
            ]],
        ];
    }

    /**
     * The 22 items, all of them or none, and only while there is not one: after that they are the site's, which changes their numbers and
     * takes away what it does not use.
     */
    protected static function items(): void
    {
        Items::forget();
        if (count(Items::all()) > 0) {
            return;
        }
        \DB::transaction(function () {
            foreach (Items::DEFAULTS as [$no, $name, $words, $tax, $noInvoice]) {
                $row = CustomTable::getEloquent(Items::TABLE)->getValueModel();
                $row->setValue([
                    'account_no' => $no, 'account_name' => $name, 'keywords' => $words ?: null,
                    'default_tax' => $tax ?: null, 'no_invoice' => $noInvoice,
                ]);
                $row->save();
            }
        });
        Items::forget();
    }

    /** The name of プロジェクト名等 on the screens. */
    public static function renameProject(string $label): void
    {
        $column = CustomColumn::getEloquent('project', Claims::DETAIL);
        $column->column_view_name = $label;
        // the name the site chose, in every language
        $column->setOption('name_locale_en', $label);
        $column->save();
        System::clearCache();
    }

    // ---- who sees it --------------------------------------------------------------------------

    /**
     * The group of the menu the entry is in, when it is shown to some role groups only and 経費の閲覧 is not one
     * of them (the pack shows 申請・承認 to 申請者 and 承認者): 社労士・税理士 would not see the entry.
     */
    protected static function groupWithoutViewers(): ?MenuModel
    {
        $parent = MenuModel::find(optional(Menu::entry())->parent_id);
        $viewers = RoleGroup::where('role_group_name', static::VIEWERS)->value('id');
        $shown = $parent ? $parent->visible_role_groups : [];
        return count($shown) === 0 || is_null($viewers) || in_array(intval($viewers), $shown, true) ? null : $parent;
    }

    /** Only adds 経費の閲覧 to the role groups of that group: what each menu in it needs stays as it is. */
    protected static function showToViewers(): void
    {
        $parent = static::groupWithoutViewers();
        if ($parent) {
            $parent->visible_role_groups = array_merge($parent->visible_role_groups, [intval(RoleGroup::where('role_group_name', static::VIEWERS)->value('id'))]);
            $parent->save();
        }
    }

    /**
     * Until the setup only the administrators see the plugin. After it everybody may open it (what a person sees is
     * decided by the tables), unless the site has chosen otherwise in プラグイン管理.
     */
    protected static function openToAll(PluginModel $plugin): void
    {
        if (is_null($plugin->getOption('all_user_enabled'))) {
            $plugin->setOption('all_user_enabled', '1');
            $plugin->save();
        }
    }
}
