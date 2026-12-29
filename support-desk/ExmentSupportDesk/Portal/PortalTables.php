<?php

namespace App\Plugins\ExmentSupportDesk\Portal;

use App\Plugins\ExmentSupportDesk\Its;

/**
 * The tables of the public quote and trial pages and of the management pages. They are part
 * of Schema::tables(): ordinary Exment tables, made by the setup.
 */
class PortalTables
{
    /** the documents of a quote, in the order of the work: document => status it brings */
    const QUOTE_STATUSES = [
        'new' => '依頼あり',
        'quoted' => '見積済み',
        'ordered' => '受注',
        'delivered' => '納品済み',
        'invoiced' => '請求済み',
        'lost' => '失注',
    ];

    const LICENSE_KINDS = ['trial' => 'トライアル', 'full' => '正式'];

    const LICENSE_STATUSES = [
        'unverified' => 'メールの確認待ち',
        'waiting' => '担当者の対応待ち',
        'issued' => '発行済み',
    ];

    /** @return array<int, array<int, mixed>> who the record is for: the same columns in the three tables */
    protected static function person(bool $companyRequired = false): array
    {
        return [
            ['company', '会社名', 'text', ($companyRequired ? ['required' => '1'] : []) + ['freeword_search' => '1', 'index_enabled' => '1']],
            ['department', '部署名', 'text', []],
            ['person', '担当者名', 'text', ['freeword_search' => '1']],
            ['email', 'メールアドレス', 'email', ['index_enabled' => '1', 'freeword_search' => '1']],
            ['tel', '電話番号', 'text', []],
            ['zip', '郵便番号', 'text', []],
            ['address', '住所', 'text', []],
        ];
    }

    /** @return array<string, array<string, mixed>> */
    public static function tables(): array
    {
        $product = ['select_target_table_name' => Its::T_PRODUCT];

        return [
            Its::T_PRODUCT => [
                'label' => '製品・サービス',
                'icon' => 'fa-cube',
                'description' => '公開ページの問い合わせ・見積・トライアルと、保守の一覧で選ぶ製品。',
                'columns' => [
                    ['name', '名前', 'text', ['required' => '1', 'use_label_flg' => '1']],
                    ['code', '製品コード', 'text', ['required' => '1', 'index_enabled' => '1', 'help' => '半角の英数字。キーを発行する仕組みが、どの製品かを見分けるのに使います。']],
                    ['editions', 'エディション', 'textarea', ['help' => "1 行に 1 つ、「記号,名前,単価,試用」の形で書きます。単価が空なら担当者が見積を作ります。試用できるものは最後に 1 を付けます。例: pro,プロフェッショナル,50000,1"]],
                    ['unit_price', '単価', 'integer', ['number_min' => '0', 'help' => 'エディションがない製品の税抜の単価。空なら担当者が見積を作ります。']],
                    ['maintenance_rate', '年間保守の率（%）', 'integer', ['number_min' => '0', 'help' => '見積で「年間保守」を選べるようにします。1 年分の金額は、単価のこの割合です（例: 10）。空なら選べません。']],
                    ['unit', '単位', 'text', ['default' => '式']],
                    ['tax_rate', '消費税率（%）', 'integer', ['default' => '10', 'number_min' => '0']],
                    ['for_inquiry', '問い合わせで選べる', 'yesno', ['default' => '1']],
                    ['for_quote', '見積で選べる', 'yesno', ['default' => '1']],
                    ['for_trial', 'トライアルで選べる', 'yesno', ['default' => '0']],
                    ['for_maintenance', '保守で選べる', 'yesno', ['default' => '1']],
                    ['url', '製品URL', 'text', ['help' => 'ライセンス証書に印刷します。']],
                    ['conditions', '製品個別条件', 'textarea', ['help' => "ライセンス証書に表で印刷します。1 行目が見出し、2 行目からが内容で、「,」で区切ります。「※」で始まる行は表の下の注記になります。例:\nライセンス数,デバイス数\n1本につき,1台"]],
                    ['display_order', '並び順', 'integer', ['default' => '0']],
                    ['active', '使用中', 'yesno', ['default' => '1']],
                ],
            ],
            Its::T_QUOTE => [
                'label' => '見積依頼',
                'icon' => 'fa-file-text-o',
                'description' => '見積の依頼と、そこから作る見積書・注文書・納品書・請求書。',
                'columns' => array_merge([
                    ['quote_no', '見積番号', 'text', ['use_label_flg' => '1', 'index_enabled' => '1', 'freeword_search' => '1']],
                    ['status', '状態', 'select_valtext', ['valtext' => static::QUOTE_STATUSES, 'default' => 'new', 'required' => '1', 'index_enabled' => '1']],
                    ['ticket', 'チケット', 'select_table', ['select_target_table_name' => Its::T_TICKET]],
                ], static::person(), [
                    ['request_note', 'ご要望', 'textarea', []],
                    ['lines', '明細', 'textarea', ['help' => '見積の画面で直します（JSON）。']],
                    ['subtotal', '小計', 'integer', []],
                    ['tax', '消費税', 'integer', []],
                    ['total', '合計', 'integer', []],
                    ['doc_note', '備考', 'textarea', ['help' => '書類に印刷されます。']],
                    ['quote_date', '見積日', 'date', ['index_enabled' => '1']],
                    ['valid_until', '見積の有効期限', 'date', []],
                    ['order_no', '注文番号', 'text', []],
                    ['order_date', '注文日', 'date', []],
                    ['delivery_no', '納品番号', 'text', []],
                    ['delivery_date', '納品日', 'date', []],
                    ['invoice_no', '請求番号', 'text', []],
                    ['invoice_date', '請求日', 'date', []],
                    ['due_date', 'お支払期限', 'date', []],
                    ['seals', '角印を押した書類', 'text', ['help' => '見積の画面で押します。']],
                ]),
            ],
            Its::T_LICENSE => [
                'label' => 'ライセンスキー',
                'icon' => 'fa-key',
                'description' => '発行したライセンスキー（トライアルと正式）。',
                'columns' => array_merge([
                    ['license_no', '証書番号', 'text', ['use_label_flg' => '1', 'index_enabled' => '1', 'freeword_search' => '1']],
                    ['kind', '種別', 'select_valtext', ['valtext' => static::LICENSE_KINDS, 'default' => 'trial', 'required' => '1', 'index_enabled' => '1']],
                    ['status', '状態', 'select_valtext', ['valtext' => static::LICENSE_STATUSES, 'default' => 'issued', 'required' => '1', 'index_enabled' => '1']],
                    ['product', '製品', 'select_table', $product + ['index_enabled' => '1']],
                    ['edition', 'エディション', 'text', []],
                    ['quantity', 'ライセンス数', 'integer', ['default' => '1', 'number_min' => '1']],
                    ['license_key', 'ライセンスキー', 'text', ['freeword_search' => '1']],
                    ['issued_on', '発行日', 'date', ['index_enabled' => '1']],
                    ['expires_on', '有効期限', 'date', ['index_enabled' => '1', 'help' => '空なら期限なし。']],
                    ['ticket', 'チケット', 'select_table', ['select_target_table_name' => Its::T_TICKET]],
                    ['customer_no', 'お客様番号', 'text', ['freeword_search' => '1']],
                ], static::person(), [
                    ['fax', 'FAX番号', 'text', []],
                    ['note', 'メモ', 'textarea', []],
                ]),
            ],
            Its::T_MAINTENANCE => [
                'label' => '保守契約',
                'icon' => 'fa-wrench',
                'description' => '保守・サブスクリプションの契約と、お客様の担当者。',
                'columns' => array_merge([
                    ['product', '製品', 'select_table', $product + ['required' => '1', 'index_enabled' => '1']],
                    ['contract_no', '契約番号', 'text', ['use_label_flg' => '1', 'index_enabled' => '1', 'freeword_search' => '1']],
                    ['plan', '契約の内容', 'text', ['freeword_search' => '1']],
                    ['quantity', '数量', 'integer', ['number_min' => '0']],
                    ['start_on', '保守の開始日', 'date', []],
                    ['end_on', '保守の終了日', 'date', ['index_enabled' => '1']],
                    ['customer', 'お客様', 'select_table', ['select_target_table_name' => Its::T_CUSTOMER]],
                    ['customer_code', '顧客コード', 'text', ['freeword_search' => '1']],
                ], static::person(true), [
                    ['amount', '金額', 'integer', []],
                    ['last_billed_on', '最後の請求日', 'date', []],
                    ['source', '登録元', 'text', ['help' => 'CSV から取り込んだ契約は csv。']],
                    ['note', 'メモ', 'textarea', []],
                ]),
            ],
        ];
    }
}
