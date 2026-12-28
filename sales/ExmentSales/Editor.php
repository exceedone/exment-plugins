<?php

namespace App\Plugins\ExmentSales;

use Exceedone\Exment\Model\CustomTable;
use Exceedone\Exment\Model\CustomValue;
use Exceedone\Exment\Model\DocumentIssuer;
use Exceedone\Exment\Model\DocumentLayout;
use Exceedone\Exment\Services\Document\DocumentIssuerCheck;
use Exceedone\Exment\Services\Document\DocumentLayouts;

/**
 * Reading and saving a document of the sales pack for the screen: the document and its lines,
 * the choices of the form (customers, items), the layout of its preview, what the issuer lacks.
 *
 * Every read and write goes through the permissions of the login user (Exment's own): a user who
 * may not make or change the document is refused. The amounts and the totals are written by
 * Exment when it is saved (7.3.1); the number and the due date too, when they are empty.
 */
class Editor
{
    /** the most choices in the form when the names cannot be searched (encrypted, or without an index) */
    const MAX_CHOICES = 2000;

    /** up to so many customers, or items, are all in the form; with more, they are searched by name */
    const ALL_CHOICES = 200;

    /** with a search: the newest ones shown before it, and the most a search gives */
    const FEW_CHOICES = 30;

    /** the most records a search reads to leave out the items not in use */
    const MAX_SEARCHED = 1000;

    public static function table(string $name): ?CustomTable
    {
        $table = CustomTable::getEloquent($name);

        return $table instanceof CustomTable ? $table : null;
    }

    /**
     * Whether the tables of the kind are there (the sales pack of 7.3.1).
     *
     * @param array<string, mixed> $kind
     */
    public static function ready(array $kind): bool
    {
        return static::table($kind['table']) !== null && ($kind['lines'] === null || static::table($kind['lines']) !== null);
    }

    /**
     * The document of the kind the user may change, or null.
     *
     * @param array<string, mixed> $kind
     * @param mixed $id
     */
    public static function find(array $kind, $id): ?CustomValue
    {
        $table = static::table($kind['table']);
        $value = isset($table) && is_numeric($id) ? $table->getValueModel((int) $id) : null;
        if (!$value instanceof CustomValue || $value->enableEdit(true) !== true) {
            return null;
        }

        return $value;
    }

    /**
     * @param array<string, mixed> $kind
     */
    public static function mayCreate(array $kind): bool
    {
        $table = static::table($kind['table']);

        return isset($table) && $table->enableCreate(true) === true;
    }

    /**
     * The values of the form: the document and its lines.
     *
     * @param array<string, mixed> $kind
     * @return array{header: array<string, mixed>, lines: array<int, array<string, mixed>>, number: string|null}
     */
    public static function values(array $kind, ?CustomValue $value): array
    {
        $header = [];
        $columns = array_merge(['customer', 'note', $kind['date']], $kind['dates'], $kind['more'], array_filter([$kind['subject']]),
            $kind['lines'] === null ? ['amount', 'receipt_for'] : []);
        $targets = isset($value) ? static::targets($kind['table']) : [];
        foreach ($columns as $column) {
            $header[$column] = isset($value) ? static::plain($value, $column, $targets) : null;
        }
        if (!isset($value)) {
            $header[$kind['date']] = date('Y-m-d');
        }

        $lines = [];
        if (isset($value) && $kind['lines'] !== null) {
            $lineTable = static::table($kind['lines']);
            $rows = isset($lineTable) ? $lineTable->getValueModel()->query()
                ->where('parent_id', $value->id)->where('parent_type', $kind['table'])->get() : collect();
            $targets = static::targets($kind['lines']);
            foreach ($rows as $row) {
                $line = ['id' => $row->id];
                foreach (array_merge(Sales::LINE_COLUMNS, ['sort_no']) as $column) {
                    $line[$column] = static::plain($row, $column, $targets);
                }
                $lines[] = $line;
            }
            usort($lines, function ($a, $b) {
                return [(int) ($a['sort_no'] ?? 0), $a['id']] <=> [(int) ($b['sort_no'] ?? 0), $b['id']];
            });
        }
        // the number is shown, and written into the texts of an invoice of delivery notes
        $number = isset($value) ? array_get(EncryptedText::of($value), $kind['number']) : null;

        return ['header' => $header, 'lines' => $lines, 'number' => is_scalar($number) && $number !== '' ? strval($number) : null];
    }

    /**
     * A value as the form has it: a record selected by its id, a date as text. A record the user does not
     * see is empty: Exment gives a text in its place, which is not a value of the column.
     *
     * @param array<string, string> $targets the columns of the table that select a record (targets())
     */
    protected static function plain(CustomValue $row, string $column, array $targets): ?string
    {
        $raw = $row->getValue($column);
        if ($raw instanceof CustomValue) {
            return strval($raw->id);
        }
        if (isset($targets[$column])) {
            return null;
        }
        if ($raw instanceof \DateTimeInterface) {
            return $raw->format('Y-m-d');
        }

        return is_scalar($raw) ? strval($raw) : null;
    }

    /**
     * The columns that select a record, though the form shows none: one the user does not see, or that is not there any more.
     *
     * @param array<string, string> $targets the columns of the table that select a record (targets())
     * @return array<int, string>
     */
    protected static function unseen(CustomValue $row, array $targets): array
    {
        $stored = is_array($row->value) ? $row->value : [];

        return array_values(array_filter(array_keys($targets), fn ($column) => !in_array($stored[$column] ?? null, [null, '', []], true)
            && !$row->getValue($column) instanceof CustomValue));
    }

    /**
     * What a form sent back, with an id or nothing in the columns that select a record; one the form
     * could not show (unseen()) and that is still empty stays as it is.
     *
     * @param array<string, mixed> $values
     * @param array<string, string> $targets the columns of the table that select a record (targets())
     * @return array<string, mixed>
     */
    protected static function keepUnseen(CustomValue $row, array $values, array $targets): array
    {
        foreach (array_intersect_key($values, $targets) as $column => $id) {
            $values[$column] = is_scalar($id) && ctype_digit(strval($id)) ? $id : null;
        }
        foreach (static::unseen($row, $targets) as $column) {
            if (!isset($values[$column])) {
                unset($values[$column]);
            }
        }

        return $values;
    }

    /**
     * values() for the form: an encrypted column is empty, with the masked value beside it ("masked": the
     * placeholder); left empty, it stays as it is (save()). So does a record the user does not see, with
     * words that say so in place of its number.
     *
     * @param array<string, mixed> $kind
     * @return array{header: array<string, mixed>, lines: array<int, array<string, mixed>>, number: string|null, masked: array<string, string>}
     */
    public static function formValues(array $kind, ?CustomValue $value): array
    {
        $values = static::values($kind, $value);
        [$values['header'], $masked] = static::blank(static::table($kind['table']), $values['header']);
        $words = fn (array $columns): array => $columns === [] ? [] : array_fill_keys($columns, strval(exmtrans('common.message.notfound_or_deny')));
        $masked += isset($value) ? $words(static::unseen($value, array_intersect_key(static::targets($kind['table']), $values['header']))) : [];
        $lineTable = $values['lines'] !== [] ? static::table($kind['lines']) : null;
        $targets = isset($lineTable) ? array_intersect_key(static::targets($kind['lines']), array_flip(Sales::LINE_COLUMNS)) : [];
        $rows = $targets !== [] ? $lineTable->getValueModel()->query()->whereIn('id', array_column($values['lines'], 'id'))->get()->keyBy('id') : [];
        foreach ($values['lines'] as $i => $line) {
            [$line, $line['masked']] = static::blank($lineTable, $line);
            $line['masked'] += isset($rows[$line['id']]) ? $words(static::unseen($rows[$line['id']], $targets)) : [];
            $values['lines'][$i] = $line;
        }

        return $values + ['masked' => $masked];
    }

    /**
     * @param array<string, mixed> $values
     * @return array{0: array<string, mixed>, 1: array<string, string>} without the encrypted ones, and those masked
     */
    protected static function blank(?CustomTable $table, array $values): array
    {
        $masked = [];
        foreach (array_intersect_key(EncryptedText::masked($table, $values), array_flip(EncryptedText::names($table))) as $name => $text) {
            if (!in_array($text, [null, ''], true)) {
                $masked[$name] = strval($text);
                $values[$name] = null;
            }
        }

        return [$values, $masked];
    }

    /**
     * values() to copy into a document of another table: without what is encrypted here and would not be there.
     *
     * @param array<string, mixed> $kind
     * @return array{header: array<string, mixed>, lines: array<int, array<string, mixed>>, number: string|null}
     */
    public static function valuesFor(array $kind, CustomValue $value, string $toTable, string $toLines): array
    {
        $values = static::values($kind, $value);
        $lost = function (?string $from, string $to): array {
            $table = isset($from) ? static::table($from) : null;

            return array_flip(array_diff(EncryptedText::names($table), EncryptedText::names(static::table($to))));
        };
        $none = fn (array $row, array $names): array => array_merge($row, array_fill_keys(array_keys(array_intersect_key($row, $names)), null));
        $values['header'] = $none($values['header'], $lost($kind['table'], $toTable));
        $lines = $lost($kind['lines'], $toLines);
        $values['lines'] = array_map(fn ($line) => $none($line, $lines), $values['lines']);

        return $values;
    }

    /**
     * The names of the columns of a table as the site has them, and the choices of its select
     * columns (select_item_valtext: "value,label" a line).
     *
     * @return array{labels: array<string, string>, options: array<string, array<string, string>>}
     */
    public static function columns(?string $tableName): array
    {
        $labels = [];
        $options = [];
        $table = isset($tableName) ? static::table($tableName) : null;
        if (!isset($table)) {
            return ['labels' => $labels, 'options' => $options];
        }
        foreach ($table->custom_columns as $column) {
            $labels[$column->column_name] = strval($column->column_view_name);
            $text = $column->getOption('select_item_valtext');
            if (is_string($text) && $text !== '') {
                $choices = [];
                foreach (preg_split('/\r\n|\r|\n/', $text) ?: [] as $row) {
                    $parts = explode(',', $row, 2);
                    if (trim($parts[0]) !== '') {
                        $choices[trim($parts[0])] = trim($parts[1] ?? $parts[0]);
                    }
                }
                $options[$column->column_name] = $choices;
            }
        }

        return ['labels' => $labels, 'options' => $options];
    }

    /**
     * The customers to choose from: all the user may see, or, when they are many, the one chosen and
     * the newest ones, with a search by name (findCustomers).
     *
     * @param mixed $chosen the id of the customer of the document
     * @return array{rows: array<int, array<string, string>>, search: bool}
     */
    public static function customers($chosen = null): array
    {
        $found = static::some(static::table(Sales::T_CUSTOMER), ['customer_name'], is_scalar($chosen) ? [$chosen] : []);

        $rows = $found['chosen'] + $found['rows'];
        if (!$found['search']) {
            ksort($rows);
        }

        return ['rows' => array_values(array_map([static::class, 'customerRow'], $rows)), 'search' => $found['search']];
    }

    /**
     * The items in use to choose from, the same way, and the names of the ones the lines have
     * (also when they are not in use any more, or not among those to choose from).
     *
     * @param array<int, mixed> $chosen the ids of the items of the lines
     * @return array{rows: array<int, array<string, string>>, search: bool, chosen: array<string, string>}
     */
    public static function items(array $chosen = []): array
    {
        $found = static::some(static::table(Sales::T_ITEM), ['item_code', 'item_name'], $chosen, [static::class, 'inUse']);
        $names = [];
        foreach ($found['chosen'] as $id => $item) {
            $names[strval($id)] = static::itemRow($item)['label'];
        }

        return ['rows' => array_values(array_map([static::class, 'itemRow'], array_filter($found['rows'], [static::class, 'inUse']))), 'search' => $found['search'], 'chosen' => $names];
    }

    /**
     * The customers of a name, the ones the user may see.
     *
     * @return array{rows: array<int, array<string, string>>, more: bool} more: there are others
     */
    public static function findCustomers(string $words): array
    {
        $found = static::search(static::table(Sales::T_CUSTOMER), ['customer_name'], $words);

        return ['rows' => array_map([static::class, 'customerRow'], $found['rows']), 'more' => $found['more']];
    }

    /**
     * The items in use of a code or a name.
     *
     * @return array{rows: array<int, array<string, string>>, more: bool}
     */
    public static function findItems(string $words): array
    {
        $found = static::search(static::table(Sales::T_ITEM), ['item_code', 'item_name'], $words, [static::class, 'inUse']);

        return ['rows' => array_map([static::class, 'itemRow'], $found['rows']), 'more' => $found['more']];
    }

    /**
     * The records of a table for the form: all of them in their order, or, when they are many, the newest ones and a search.
     *
     * @param array<int, string> $names the columns searched
     * @param array<int, mixed> $chosen ids
     * @param callable|null $keep which of the newest ones, when there is a search
     * @return array{rows: array<int, CustomValue>, chosen: array<int, CustomValue>, search: bool} by id; chosen: the ones of $chosen the user may see
     */
    protected static function some(?CustomTable $table, array $names, array $chosen, ?callable $keep = null): array
    {
        if (!isset($table)) {
            return ['rows' => [], 'chosen' => [], 'search' => false];
        }
        $query = fn () => $table->getValueModel()->query();
        $byId = function ($values): array {
            $rows = [];
            foreach ($values as $value) {
                $rows[$value->id] = $value;
            }

            return $rows;
        };
        $searchable = count(array_intersect($names, array_keys(static::searched($table, $names)))) === count($names);
        $rows = $byId($query()->orderBy('id')->limit($searchable ? self::ALL_CHOICES + 1 : self::MAX_CHOICES)->get());
        $search = $searchable && count($rows) > self::ALL_CHOICES;
        if ($search) {
            $rows = $byId(static::first(fn () => $query()->orderByDesc('id'), self::FEW_CHOICES, $keep)['rows']);
        }
        $ids = array_values(array_unique(array_map('intval', array_filter($chosen, 'is_numeric'))));

        return ['rows' => $rows, 'chosen' => $ids === [] ? [] : $byId($query()->whereIn('id', $ids)->get()), 'search' => $search];
    }

    /**
     * The columns a search by words reads: the ones of the table's own search, and $names. Not one
     * the site keeps without an index (Exment searches the index), nor an encrypted one (a part of
     * it finds nothing).
     *
     * @param array<int, string> $names
     * @return array<string, mixed> by name (CustomColumn)
     */
    protected static function searched(CustomTable $table, array $names): array
    {
        $columns = [];
        foreach ($table->custom_columns as $column) {
            if (boolval($column->index_enabled) && (in_array($column->column_name, $names, true) || boolval($column->getOption('freeword_search')))) {
                $columns[$column->column_name] = $column;
            }
        }

        return array_diff_key($columns, array_flip(EncryptedText::names($table)));
    }

    /**
     * Records by words, as the search box of Exment's list: the columns the table searches by words
     * and $names, from the beginning of the text or any part of it (the setting of the site), the
     * records the user may see, in the order of their ids.
     *
     * @param array<int, string> $names
     * @param callable|null $keep which of them
     * @return array{rows: array<int, CustomValue>, more: bool}
     */
    protected static function search(?CustomTable $table, array $names, string $words, ?callable $keep = null): array
    {
        $words = trim(mb_substr($words, 0, 100));
        if ($words === '' || !isset($table)) {
            return ['rows' => [], 'more' => false];
        }
        $columns = array_values(static::searched($table, $names));
        if ($columns === []) {
            return ['rows' => [], 'more' => false];
        }
        return static::first(function () use ($table, $words, $columns) {
            $query = $table->getValueModel()->query();
            $table->getValueModel()->setSearchQueryOrWhere($query, $words, ['searchColumns' => $columns]);

            return $query->orderBy('id');
        }, self::FEW_CHOICES, $keep);
    }

    /**
     * The first records of a query: those to keep, read up to MAX_SEARCHED of them.
     *
     * @param callable $query a new query, in its order
     * @param callable|null $keep which of them
     * @return array{rows: array<int, CustomValue>, more: bool} more: there are others, or there may be (not all were read)
     */
    protected static function first(callable $query, int $count, ?callable $keep): array
    {
        $rows = [];
        $size = 100;
        $end = false;
        for ($from = 0; !$end && $from < self::MAX_SEARCHED && count($rows) <= $count; $from += $size) {
            $values = $query()->offset($from)->limit($size)->get();
            foreach ($values as $value) {
                if ($keep === null || $keep($value)) {
                    $rows[] = $value;
                }
            }
            $end = count($values) < $size;
        }

        return ['rows' => array_slice($rows, 0, $count), 'more' => !$end || count($rows) > $count];
    }

    /**
     * A customer in the select: its name as Exment shows it, and its billing terms (the due date).
     *
     * @return array{id: string, name: string, closing_day: string, payment_term: string}
     */
    protected static function customerRow(CustomValue $customer): array
    {
        return [
            'id' => strval($customer->id),
            'name' => strval(array_get(EncryptedText::of($customer), 'customer_name')),
            'closing_day' => strval($customer->getValue('closing_day') ?? ''),
            'payment_term' => strval($customer->getValue('payment_term') ?? ''),
        ];
    }

    protected static function inUse(CustomValue $item): bool
    {
        return $item->getValue('active') === null || boolval($item->getValue('active'));
    }

    /**
     * An item: how it is shown, and what goes into a line (nothing rather than a masked text).
     *
     * @return array<string, string>
     */
    protected static function itemRow(CustomValue $item): array
    {
        $shown = EncryptedText::of($item);
        $line = array_diff_key($shown, array_flip(EncryptedText::names($item->custom_table)));

        return [
            'id' => strval($item->id),
            'label' => trim(strval($shown['item_code'] ?? '') . ' ' . strval($shown['item_name'] ?? '')),
            'line_code' => strval($line['item_code'] ?? ''),
            'line_name' => strval($line['item_name'] ?? ''),
            'unit' => strval($line['unit'] ?? ''),
            'price' => strval($item->getValue('unit_price') ?? ''),
            'rate' => strval($item->getValue('tax_rate') ?? '10'),
        ];
    }

    /**
     * The layout of the preview: the active layout of the table (the first by name), or null.
     *
     * @param array<string, mixed> $kind
     */
    public static function layout(array $kind): ?DocumentLayout
    {
        $table = static::table($kind['table']);
        if (!isset($table) || !class_exists(DocumentLayouts::class) || !DocumentLayouts::enabled()) {
            return null;
        }
        $layout = DocumentLayout::query()->where('custom_table_id', $table->id)->where('status', DocumentLayout::STATUS_ACTIVE)
            ->orderBy('name')->orderBy('id')->first();

        return $layout instanceof DocumentLayout ? $layout : null;
    }

    /**
     * What the issuer still lacks for the kind (▲ on the screen).
     *
     * @return array<int, string>
     */
    public static function issuerMissing(string $kind): array
    {
        if (!class_exists(DocumentIssuerCheck::class)) {
            return [];
        }

        return DocumentIssuerCheck::missing(DocumentIssuer::findByCode(null), $kind);
    }

    /**
     * Save the document and its lines (cleaned by Sales::clean). The lines not sent are deleted;
     * Exment writes the amounts and the totals.
     *
     * @param array<string, mixed> $kind
     * @param array{header: array<string, mixed>, lines: array<int, array<string, mixed>>} $data
     */
    public static function save(array $kind, ?CustomValue $value, array $data): CustomValue
    {
        $table = static::table($kind['table']);
        if (!isset($table)) {
            throw new \RuntimeException('no table');
        }

        return \DB::transaction(function () use ($kind, $table, $value, $data) {
            $value ??= $table->getValueModel();
            $value->setValue(static::keepUnseen($value, EncryptedText::changed($value, $data['header']), static::targets($kind['table'])));
            $value->save();

            if ($kind['lines'] !== null) {
                $lineTable = static::table($kind['lines']);
                if (!isset($lineTable)) {
                    throw new \RuntimeException('no table of the lines');
                }
                $kept = [];
                $targets = static::targets($kind['lines']);
                foreach ($data['lines'] as $index => $line) {
                    $row = null;
                    if (isset($line['id'])) {
                        $row = $lineTable->getValueModel()->query()->where('parent_id', $value->id)->where('parent_type', $kind['table'])->find($line['id']);
                    }
                    if (!$row instanceof CustomValue) {
                        $row = $lineTable->getValueModel();
                        $row->parent_id = $value->id;
                        $row->parent_type = $kind['table'];
                    }
                    $row->setValue(static::keepUnseen($row, EncryptedText::changed($row, array_intersect_key($line, array_flip(Sales::LINE_COLUMNS)) + ['sort_no' => $index + 1]), $targets));
                    $row->save();
                    $kept[] = $row->id;
                }
                // the lines taken out on the screen
                foreach ($lineTable->getValueModel()->query()->where('parent_id', $value->id)->where('parent_type', $kind['table'])
                    ->whereNotIn('id', $kept)->get() as $row) {
                    $row->delete();
                }
            }

            return $value;
        });
    }

    /**
     * The references an invoice can keep: those whose column of the invoices selects a record of
     * the table meant. A site may have a column of its own of the same name (a text, a number).
     *
     * @param array<string, mixed> $references column => id
     * @param string $from the table of the document they were read from: its own columns must select the same tables (its own id is not read from one)
     * @return array<string, mixed>
     */
    public static function fitting(array $references, string $from): array
    {
        $own = array_intersect_key($references, array_flip(array_keys(Sales::REFERENCES, $from, true)));
        $read = Sales::fitting(array_diff_key($references, $own), static::targets($from));

        return Sales::fitting($own + $read, static::targets(Sales::KINDS['invoice']['table']));
    }

    /**
     * The columns of a table that select a record: column => the name of the table selected.
     *
     * @return array<string, string>
     */
    protected static function targets(string $tableName): array
    {
        $targets = [];
        foreach (static::table($tableName)->custom_columns ?? [] as $column) {
            if (strval($column->column_type) === 'select_table') {
                $target = \Exceedone\Exment\Model\CustomTable::getEloquent($column->getOption('select_target_table'));
                $targets[strval($column->column_name)] = strval($target->table_name ?? '');
            }
        }

        return $targets;
    }

    /**
     * A new invoice from a document (a quote, an order, a delivery note): its customer, subject,
     * note and lines; the invoice date today. Saved as a draft for the user to check.
     *
     * @param array<string, mixed> $kind
     */
    public static function invoiceFrom(array $kind, CustomValue $source): CustomValue
    {
        $invoiceKind = Sales::KINDS['invoice'];
        $values = static::valuesFor($kind, $source, $invoiceKind['table'], $invoiceKind['lines']);
        $header = [
            'customer' => $values['header']['customer'] ?? null,
            'subject' => $kind['subject'] !== null ? ($values['header'][$kind['subject']] ?? null) : null,
            'note' => $values['header']['note'] ?? null,
            'invoice_date' => date('Y-m-d'),
            'status' => 'draft',
        ] + static::fitting(Sales::references($kind, $values['header'], $source->id), $kind['table']);
        $lines = array_map(function ($line) {
            unset($line['id'], $line['sort_no']);
            return $line;
        }, $values['lines']);

        return static::save($invoiceKind, null, ['header' => $header, 'lines' => $lines]);
    }
}
