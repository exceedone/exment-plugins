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
    /** the most choices of items in the form (and of customers whose names cannot be searched) */
    const MAX_CHOICES = 2000;

    /** up to so many customers are all in the select; with more, they are searched by name */
    const ALL_CUSTOMERS = 200;

    /** with a search: the newest customers shown before it, and the most a search gives */
    const FEW_CUSTOMERS = 30;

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
        foreach ($columns as $column) {
            $raw = isset($value) ? $value->getValue($column) : null;
            if ($raw instanceof CustomValue) {
                $raw = $raw->id;
            } elseif ($raw instanceof \DateTimeInterface) {
                $raw = $raw->format('Y-m-d');
            }
            $header[$column] = is_scalar($raw) ? strval($raw) : null;
        }
        if (!isset($value)) {
            $header[$kind['date']] = date('Y-m-d');
        }

        $lines = [];
        if (isset($value) && $kind['lines'] !== null) {
            $lineTable = static::table($kind['lines']);
            $rows = isset($lineTable) ? $lineTable->getValueModel()->query()
                ->where('parent_id', $value->id)->where('parent_type', $kind['table'])->get() : collect();
            foreach ($rows as $row) {
                $line = ['id' => $row->id];
                foreach (array_merge(Sales::LINE_COLUMNS, ['sort_no']) as $column) {
                    $raw = $row->getValue($column);
                    $line[$column] = $raw instanceof CustomValue ? $raw->id : (is_scalar($raw) ? strval($raw) : null);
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
     * values() for the form: an encrypted column is empty, with the masked value beside it ("masked": the
     * placeholder); left empty, it stays as it is (save()).
     *
     * @param array<string, mixed> $kind
     * @return array{header: array<string, mixed>, lines: array<int, array<string, mixed>>, number: string|null, masked: array<string, string>}
     */
    public static function formValues(array $kind, ?CustomValue $value): array
    {
        $values = static::values($kind, $value);
        [$values['header'], $masked] = static::blank(static::table($kind['table']), $values['header']);
        foreach ($values['lines'] as $i => $line) {
            [$line, $line['masked']] = static::blank(static::table($kind['lines']), $line);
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
        $table = static::table(Sales::T_CUSTOMER);
        if (!isset($table)) {
            return ['rows' => [], 'search' => false];
        }
        $query = fn () => $table->getValueModel()->query();
        // an encrypted name cannot be searched by a part of it
        $searchable = !in_array('customer_name', EncryptedText::names($table), true);
        $rows = $query()->orderBy('id')->limit($searchable ? self::ALL_CUSTOMERS + 1 : self::MAX_CHOICES)->get();
        $search = $searchable && count($rows) > self::ALL_CUSTOMERS;
        if ($search) {
            $rows = $query()->orderByDesc('id')->limit(self::FEW_CUSTOMERS)->get();
        }
        $customers = [];
        // the one chosen, also when it is not among them
        $first = is_numeric($chosen) ? $query()->find((int) $chosen) : null;
        if ($first instanceof CustomValue) {
            $customers[$first->id] = $first;
        }
        foreach ($rows as $row) {
            $customers[$row->id] = $row;
        }
        if (!$search) {
            ksort($customers);
        }

        return ['rows' => array_values(array_map([static::class, 'customerRow'], $customers)), 'search' => $search];
    }

    /**
     * The customers of a name, as Exment searches the table by words (its columns, and the setting
     * of the site: from the beginning of the text, or any part of it), the ones the user may see.
     *
     * @return array{rows: array<int, array<string, string>>, more: bool} more: there are others
     */
    public static function findCustomers(string $words): array
    {
        $words = trim(mb_substr($words, 0, 100));
        $table = static::table(Sales::T_CUSTOMER);
        if ($words === '' || !isset($table)) {
            return ['rows' => [], 'more' => false];
        }
        $found = [];
        foreach ($table->searchValue($words, ['maxCount' => self::FEW_CUSTOMERS + 1]) ?? [] as $customer) {
            $found[] = static::customerRow($customer);
        }

        return ['rows' => array_slice($found, 0, self::FEW_CUSTOMERS), 'more' => count($found) > self::FEW_CUSTOMERS];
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

    /**
     * The customers the user may see (with their billing terms) and the items in use.
     *
     * @param mixed $customer the id of the customer of the document
     * @return array{customers: array{rows: array<int, array<string, string>>, search: bool}, items: array<int, array<string, mixed>>}
     */
    public static function choices($customer = null): array
    {
        $items = [];
        $table = static::table(Sales::T_ITEM);
        if (isset($table)) {
            foreach ($table->getValueModel()->query()->orderBy('id')->limit(self::MAX_CHOICES)->get() as $item) {
                if ($item->getValue('active') !== null && !boolval($item->getValue('active'))) {
                    continue;
                }
                // what goes into a line: nothing rather than a masked text
                $shown = EncryptedText::of($item);
                $line = array_diff_key($shown, array_flip(EncryptedText::names($table)));
                $items[] = [
                    'id' => $item->id,
                    'code' => strval($shown['item_code'] ?? ''),
                    'name' => strval($shown['item_name'] ?? ''),
                    'line_code' => strval($line['item_code'] ?? ''),
                    'line_name' => strval($line['item_name'] ?? ''),
                    'unit' => strval($line['unit'] ?? ''),
                    'price' => strval($item->getValue('unit_price') ?? ''),
                    'rate' => strval($item->getValue('tax_rate') ?? '10'),
                ];
            }
        }

        return ['customers' => static::customers($customer), 'items' => $items];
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
            $value->setValue(EncryptedText::changed($value, $data['header']));
            $value->save();

            if ($kind['lines'] !== null) {
                $lineTable = static::table($kind['lines']);
                if (!isset($lineTable)) {
                    throw new \RuntimeException('no table of the lines');
                }
                $kept = [];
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
                    $row->setValue(EncryptedText::changed($row, array_intersect_key($line, array_flip(Sales::LINE_COLUMNS)) + ['sort_no' => $index + 1]));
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
