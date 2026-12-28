<?php

namespace App\Plugins\ExmentSales;

/**
 * What the screens know of the sales pack of Exment (7.3.1): the kinds of documents, their tables
 * and columns, and the words, the addresses and the views of the plugin.
 *
 * The kinds and their columns are plain data (no Exment), so that tools/ can check them.
 */
class Sales
{
    const PLUGIN_NAME = 'ExmentSales';

    /** The namespace of the words (Exment: "exment_" + snake_case of the plugin name). */
    const LANG = 'exment_exment_sales::sales.';

    const T_CUSTOMER = 'sales_customer';
    const T_ITEM = 'sales_item';

    /**
     * The kinds of documents: the table, the table of the lines (null: none), the column of the
     * number, of the date, of the subject, the dates of the kind, the columns shown with
     * "more" (くわしく), and the kinds it can be copied to.
     *
     * @var array<string, array{table: string, lines: string|null, number: string, date: string, subject: string|null, dates: array<int, string>, more: array<int, string>, to: array<int, string>}>
     */
    const KINDS = [
        'quote' => ['table' => 'sales_quote', 'lines' => 'sales_quote_detail', 'number' => 'quote_no', 'date' => 'quote_date',
            'subject' => 'quote_title', 'dates' => ['valid_until'], 'more' => ['deal'], 'to' => ['invoice']],
        'order' => ['table' => 'sales_order', 'lines' => 'sales_order_detail', 'number' => 'order_no', 'date' => 'order_date',
            'subject' => 'subject', 'dates' => [], 'more' => ['deal', 'quote_ref', 'status'], 'to' => ['invoice']],
        'delivery' => ['table' => 'sales_delivery', 'lines' => 'sales_delivery_detail', 'number' => 'delivery_no', 'date' => 'delivery_date',
            'subject' => 'subject', 'dates' => [], 'more' => ['order_ref', 'status'], 'to' => ['invoice']],
        'invoice' => ['table' => 'sales_invoice', 'lines' => 'sales_invoice_detail', 'number' => 'invoice_no', 'date' => 'invoice_date',
            'subject' => 'subject', 'dates' => ['due_date'], 'more' => ['price_mode', 'order_ref', 'delivery_ref', 'status'], 'to' => []],
        'receipt' => ['table' => 'sales_receipt', 'lines' => null, 'number' => 'receipt_no', 'date' => 'receipt_date',
            'subject' => null, 'dates' => [], 'more' => ['invoice_ref'], 'to' => []],
    ];

    /** the columns of a line the screen writes (the amount is computed) */
    const LINE_COLUMNS = ['item', 'item_code', 'item_name', 'quantity', 'unit', 'unit_price', 'tax_rate', 'line_type', 'note'];

    /** the columns of a line shown with "more" (くわしく) */
    const LINE_MORE = ['item_code', 'line_type', 'note'];

    /** the columns of where a document comes from, and the tables they select */
    const REFERENCES = ['quote_ref' => 'sales_quote', 'order_ref' => 'sales_order', 'delivery_ref' => 'sales_delivery', 'deal' => 'sales_deal'];

    /** the columns a copy to an invoice takes from the document (besides the customer and the lines) */
    const COPIED = ['subject', 'note'];

    public static function plugin(): ?\Exceedone\Exment\Model\Plugin
    {
        return \Exceedone\Exment\Model\Plugin::where('plugin_name', self::PLUGIN_NAME)->first();
    }

    public static function kind(string $kind): ?array
    {
        return self::KINDS[$kind] ?? null;
    }

    /**
     * The SQL key of a single-valued column of a table, for where and order by. Exment 8.0: the
     * typed column when the table keeps no JSON copy of the single values (physical-only), else
     * the JSON path. Older versions: the JSON path, as before.
     */
    public static function key(string $table, string $column): string
    {
        if (class_exists(\Exceedone\Exment\Services\Storage\ValueKey::class)) {
            return \Exceedone\Exment\Services\Storage\ValueKey::of($table, $column);
        }

        return 'value->' . $column;
    }

    public static function url(string ...$parts): string
    {
        $plugin = static::plugin();
        if (!isset($plugin)) {
            return admin_url(implode('/', array_merge(['plugins', 'exment_sales'], $parts)));
        }

        return admin_url($plugin->getRouteUri(...$parts));
    }

    public static function view(string $name): string
    {
        return 'exment_' . snake_case(self::PLUGIN_NAME) . '::' . $name;
    }

    /**
     * @param array<string, mixed> $replace
     */
    public static function trans(string $key, array $replace = [], ?string $locale = null): string
    {
        return strval(trans(self::LANG . $key, $replace, $locale));
    }

    /**
     * Where an invoice made from a document comes from, as the copies of the sales pack write it:
     * the document itself, and what the document names (the order of a delivery note, the quote of
     * an order, the deal). A column the table of the invoices does not have (quote_ref and deal,
     * before Exment 8.0.1) is left out when the invoice is saved. Plain data (tools/test-editor.php).
     *
     * @param array<string, mixed> $kind a row of KINDS
     * @param array<string, mixed> $header the values of the document
     * @param mixed $id the id of the document
     * @return array<string, mixed>
     */
    public static function references(array $kind, array $header, $id): array
    {
        $self = array_search($kind['table'], self::REFERENCES, true);
        $references = is_string($self) ? [$self => $id] : [];
        foreach (['quote_ref', 'order_ref', 'deal'] as $column) {
            if (!isset($references[$column]) && !in_array($header[$column] ?? null, [null, ''], true)) {
                $references[$column] = $header[$column];
            }
        }

        return $references;
    }

    /**
     * The references whose column selects a record of the table meant.
     *
     * @param array<string, mixed> $references column => id
     * @param array<string, string> $targets the columns that select a record: column => its table
     * @return array<string, mixed>
     */
    public static function fitting(array $references, array $targets): array
    {
        return array_filter($references, fn ($column) => isset(self::REFERENCES[$column]) && ($targets[$column] ?? null) === self::REFERENCES[$column], ARRAY_FILTER_USE_KEY);
    }

    /**
     * The values of a document sent by the form, cleaned: only the columns of its kind, the lines
     * with an item name or an amount, in their order. Plain data (tools/test-editor.php).
     *
     * @param array<string, mixed> $kind a row of KINDS
     * @param mixed $header the values of the document
     * @param mixed $lines the lines
     * @return array{header: array<string, mixed>, lines: array<int, array<string, mixed>>}
     */
    public static function clean(array $kind, $header, $lines): array
    {
        $header = is_array($header) ? $header : [];
        $allowed = array_merge(['customer', 'note', $kind['date']], $kind['dates'], $kind['more'], array_filter([$kind['subject']]));
        if ($kind['lines'] === null) {
            $allowed = array_merge($allowed, ['amount', 'receipt_for']);
        }
        $clean = [];
        foreach ($allowed as $column) {
            $value = $header[$column] ?? null;
            if (is_string($value)) {
                $value = trim($value);
            }
            if (is_scalar($value) || $value === null) {
                $clean[$column] = $value === '' ? null : $value;
            }
        }

        $rows = [];
        foreach (is_array($lines) ? array_values($lines) : [] as $line) {
            if (!is_array($line)) {
                continue;
            }
            $row = [];
            foreach (self::LINE_COLUMNS as $column) {
                $value = $line[$column] ?? null;
                $value = is_string($value) ? trim($value) : $value;
                $row[$column] = is_scalar($value) && $value !== '' ? $value : null;
            }
            // an empty line of the form (no name, no quantity, no price) is not a line
            if ($row['item_name'] === null && $row['quantity'] === null && $row['unit_price'] === null) {
                continue;
            }
            $id = $line['id'] ?? null;
            $row['id'] = is_scalar($id) && ctype_digit(strval($id)) ? (int) $id : null;
            $rows[] = $row;
        }

        return ['header' => $clean, 'lines' => $rows];
    }
}
