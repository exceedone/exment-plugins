<?php

namespace App\Plugins\ExmentExpense;

use Exceedone\Exment\Model\CustomColumn;
use Exceedone\Exment\Model\CustomTable;
use Exceedone\Exment\Model\CustomValue;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Validation\ValidationException;

/**
 * 経費項目: the 22 items of the Excel form (1 to 21, and 99), kept in the table expense_item so that the
 * site can change the words and the defaults.
 */
class Items
{
    public const TABLE = 'expense_item';

    /**
     * The first values: number, name, words, default tax, and whether an invoice is not needed under
     * 30,000 yen. The items without words or a default stay empty here.
     */
    public const DEFAULTS = [
        [1, '旅費交通費（国内）', '→、往復、片道、電車、バス、タクシー、新幹線、駐車場', '10', 1],
        [2, '旅費交通費（国外）', '', '', 0],
        [3, '旅費交通費：保険', '', '', 0],
        [4, '通信費：携帯', '携帯、スマホ、モバイル', '10', 0],
        [5, '通信費：郵便・切手', '切手、郵便、レターパック、宅配', '10', 0],
        [6, '通信費：その他', '', '', 0],
        [7, '会議費：飲食', '打合せ、会議、カフェ', '10', 0],
        [8, '会議費：その他', '', '', 0],
        [9, '福利厚生費', '', '', 0],
        [10, '福利厚生費（非）', '', '', 0],
        [11, '消耗品', 'ケーブル、文具、用紙、トナー', '10', 0],
        [12, '租税公課：収入印紙', '収入印紙、印紙', 'exempt', 0],
        [13, '租税公課：その他', '', '', 0],
        [14, '行政手数料：謄本、印鑑証明取得', '', '', 0],
        [15, '交際費：飲食', '', '', 0],
        [16, '交際費：手土産・中元・歳暮', '', '', 0],
        [17, '交際費：慶弔禍福の際の支出', '', '', 0],
        [18, '交際費：ゴルフ等（交通費も含む）', '', '', 0],
        [19, '交際費：その他', '', '', 0],
        [20, '広告宣伝費：EXPO、懇親会などで宣伝目的のもの', '', '', 0],
        [21, '［製］材料仕入高', '', '', 0],
        [99, 'その他', '', '', 0],
    ];

    /**
     * The 7 choices of the column "account" of the request pack, by the number of the item. That
     * column stays filled, so the standard form and 経費のページ of Exment go on working.
     */
    public const PACK_ACCOUNT = [
        1 => 'travel', 2 => 'travel', 3 => 'travel',
        4 => 'communication', 5 => 'communication', 6 => 'communication',
        7 => 'meeting', 8 => 'meeting', 11 => 'supplies',
        15 => 'entertainment', 16 => 'entertainment', 17 => 'entertainment', 18 => 'entertainment', 19 => 'entertainment',
    ];

    /** Items an AI alone cannot tell apart (会議費 or 交際費): the person is asked to check. */
    public const CHECK = [7, 15];

    /** インボイス不要 only under this amount (yen). The screens get both from here (PluginPage). */
    public const FREE_UNDER = 30000;

    /** Words of item 1 that need an invoice even under 30,000 yen (科目番号の自動), as plain() writes them. */
    public const NEEDS_INVOICE = ['タクシー', 'taxi', '新幹線'];

    /** @var array<int, array<string, mixed>>|null by number */
    protected static ?array $items = null;

    /** @var array<int, array<string, mixed>|null> the ones that are taken away, by the id of their record */
    protected static array $gone = [];

    /**
     * Whoever asks: the rules of the plugin hold, and a saving keeps the numbers, also for a person who may not see the table.
     *
     * @return array<int, array<string, mixed>> by number, in the order of the numbers
     */
    public static function all(): array
    {
        if (static::$items !== null) {
            return static::$items;
        }
        $items = [];
        $query = static::query();
        foreach ($query ? $query->whereNull('deleted_at')->get() : [] as $row) {
            $item = static::toArray($row);
            $items[$item['no']] = $item;
        }
        ksort($items);
        return static::$items = $items;
    }

    protected static function query(): ?Builder
    {
        $table = CustomTable::getEloquent(static::TABLE);
        return $table ? $table->getValueModel()->query()->withoutGlobalScopes() : null;
    }

    /** @return array<string, mixed> */
    protected static function toArray(CustomValue $row): array
    {
        $value = $row->value;
        return [
            'id' => $row->id,
            'no' => intval(array_get($value, 'account_no')),
            'name' => strval(array_get($value, 'account_name')),
            'words' => preg_split('/[\s\x{3000}]*[、,\r\n][\s\x{3000}]*/u', preg_replace('/^[\s\x{3000}]+|[\s\x{3000}]+$/u', '', strval(array_get($value, 'keywords'))), -1, PREG_SPLIT_NO_EMPTY) ?: [],
            'tax' => strval(array_get($value, 'default_tax')),
            'no_invoice' => boolval(array_get($value, 'no_invoice')),
        ];
    }

    /** A text to look for words in: ﾀｸｼｰ, ＴＡＸＩ and Taxi are タクシー and taxi. */
    public static function plain(string $text): string
    {
        return mb_strtolower(mb_convert_kana($text, 'KVas'));
    }

    /**
     * Before an item comes back from the trash (PluginEvent): its number may be the one of another item by now, and Exment does not ask.
     *
     * @throws ValidationException shown as HTML
     */
    public static function checkRestored(CustomValue $row): void
    {
        if ($row->custom_table->table_name !== static::TABLE || is_null(CustomColumn::getEloquent('account_no', static::TABLE))) {
            return;
        }
        // several may come back in one go: the one before this one counts
        static::forget();
        $other = static::all()[static::toArray($row)['no']] ?? null;
        if (!is_null($other)) {
            throw ValidationException::withMessages(['value.account_no' => Pack::trans('error.item_no_taken', ['no' => strval($other['no']), 'name' => e($other['name'])])]);
        }
    }

    /**
     * The item of a text, by the words of the table: the one with the most words in it, then the one
     * with the longest word, then the smallest number. Null: no word is in it.
     *
     * @param string|null $account only the items of this choice of the column "account" (a line made before the plugin
     *     keeps the 科目 somebody chose for it)
     * @return array{no: int, words: string[]}|null
     */
    public static function guess(string $text, ?string $account = null): ?array
    {
        $best = null;
        $text = static::plain($text);
        foreach (static::all() as $item) {
            if (!is_null($account) && static::packAccount($item['no']) !== $account) {
                continue;
            }
            $words = array_values(array_filter($item['words'], fn ($word) => str_contains($text, static::plain($word))));
            if (count($words) === 0) {
                continue;
            }
            $score = [count($words), max(array_map('mb_strlen', $words))];
            if (is_null($best) || $score > $best['score']) {
                $best = ['no' => $item['no'], 'words' => $words, 'score' => $score];
            }
        }
        return is_null($best) ? null : ['no' => $best['no'], 'words' => $best['words']];
    }

    /** The choice of the column "account" of the request pack for an item. */
    public static function packAccount(int $no): string
    {
        return static::PACK_ACCOUNT[$no] ?? 'other';
    }

    public static function forget(): void
    {
        static::$items = null;
        static::$gone = [];
    }

    /** The number of an item from the id of its record. */
    public static function noOf($id): ?int
    {
        foreach (static::all() as $item) {
            if ($id !== null && $id !== '' && intval($item['id']) === intval($id)) {
                return $item['no'];
            }
        }
        return null;
    }

    /**
     * The item of a line that is taken away: it waits in the trash. Null: it is there, or there never was one.
     *
     * @return array<string, mixed>|null as in all()
     */
    public static function gone($id): ?array
    {
        if (!is_scalar($id) || intval($id) < 1 || !is_null(static::noOf($id))) {
            return null;
        }
        if (!array_key_exists(intval($id), static::$gone)) {
            $row = optional(static::query())->find(intval($id));
            static::$gone[intval($id)] = $row ? static::toArray($row) : null;
        }
        return static::$gone[intval($id)];
    }
}
