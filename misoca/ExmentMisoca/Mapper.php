<?php

namespace App\Plugins\ExmentMisoca;

/**
 * Misoca's data as the values of the tables of Exment's sales pack (7.3.1). Plain PHP: checked by
 * tools/test-mapper.php with the JSON of the API as documented.
 *
 * Where the documentation does not give every name of a field (the contacts), several names are
 * read in order; the first that has a value is taken.
 */
class Mapper
{
    /**
     * The units of Misoca: the table of Exment, its lines, the path of one item, the column of its number.
     *
     * @var array<string, array{label: string, table: string, lines: string|null, one: string|null, number: string|null}>
     */
    const OBJECTS = [
        'contacts' => ['label' => '取引先', 'table' => 'sales_customer', 'lines' => null, 'one' => null, 'number' => null],
        'dealing_items' => ['label' => '品目', 'table' => 'sales_item', 'lines' => null, 'one' => null, 'number' => null],
        'estimates' => ['label' => '見積書', 'table' => 'sales_quote', 'lines' => 'sales_quote_detail', 'one' => 'estimate', 'number' => 'quote_no'],
        'invoices' => ['label' => '請求書', 'table' => 'sales_invoice', 'lines' => 'sales_invoice_detail', 'one' => 'invoice', 'number' => 'invoice_no'],
        'delivery_slips' => ['label' => '納品書', 'table' => 'sales_delivery', 'lines' => 'sales_delivery_detail', 'one' => 'delivery_slip', 'number' => 'delivery_no'],
    ];

    /** the order the units are read in (the customers and the items before the documents) */
    const ORDER = ['contacts', 'dealing_items', 'estimates', 'invoices', 'delivery_slips'];

    /** the tax types of Misoca → the rate in percent */
    const TAX_TYPES = [
        'STANDARD_TAX_10' => 10,
        'REDUCED_TAX_8' => 8,
        'STANDARD_TAX_8' => 8,
        'STANDARD_TAX_5' => 5,
        'EXEMPTED_TAX' => 0,
    ];

    /**
     * The rate of a tax type (an unknown one: null, told by the import).
     *
     * @param mixed $taxType
     */
    public static function rate($taxType): ?int
    {
        if (is_string($taxType) && array_key_exists(strtoupper($taxType), self::TAX_TYPES)) {
            return self::TAX_TYPES[strtoupper($taxType)];
        }
        if (is_numeric($taxType)) {
            return (int) $taxType;
        }

        return null;
    }

    /**
     * The first value of the names that is not empty.
     *
     * @param array<string, mixed> $data
     * @param array<int, string> $names (a name may be "a.b" for a value in an object)
     * @return mixed
     */
    public static function pick(array $data, array $names)
    {
        foreach ($names as $name) {
            $value = $data;
            foreach (explode('.', $name) as $part) {
                $value = is_array($value) && array_key_exists($part, $value) ? $value[$part] : null;
            }
            if ($value !== null && $value !== '' && !is_array($value)) {
                return $value;
            }
        }

        return null;
    }

    /**
     * A contact of Misoca as a customer.
     *
     * @param array<string, mixed> $contact
     * @return array<string, mixed>
     */
    public static function customer(array $contact): array
    {
        $title = static::pick($contact, ['recipient_title', 'title', 'honorific']);
        $address = trim(implode(' ', array_filter([
            static::pick($contact, ['address1', 'address', 'recipient_address1']),
            static::pick($contact, ['address2', 'recipient_address2']),
        ], 'is_string')));

        return [
            'customer_name' => static::pick($contact, ['recipient_name', 'name', 'contact_group.name', 'company_name']),
            'document_name' => static::pick($contact, ['recipient_name', 'name']),
            'honorific' => is_string($title) ? (str_contains($title, '様') ? 'sama' : 'onchu') : null,
            'postal_code' => static::pick($contact, ['zip_code', 'postal_code', 'recipient_zip_code']),
            'address' => $address !== '' ? $address : null,
            'tel' => static::pick($contact, ['tel', 'phone', 'recipient_tel']),
            'email' => static::pick($contact, ['email', 'mail_address', 'recipient_email']),
            'registration_number' => static::pick($contact, ['registration_number', 'invoice_registration_number']),
            'customer_type' => 'customer',
        ];
    }

    /**
     * A dealing item of Misoca as an item.
     *
     * @param array<string, mixed> $item
     * @return array<string, mixed>
     */
    public static function item(array $item): array
    {
        return [
            'item_code' => static::pick($item, ['code', 'item_code']),
            'item_name' => static::pick($item, ['name']),
            'unit' => static::pick($item, ['unit_name', 'unit']),
            'unit_price' => static::pick($item, ['unit_price', 'price']),
            'tax_rate' => ($rate = static::rate(static::pick($item, ['tax_type']))) !== null ? strval($rate) : null,
            'active' => 1,
        ];
    }

    /**
     * A document of Misoca (an estimate, an invoice, a delivery slip): the values of its document
     * and its lines in the tables of the sales pack. The number is Misoca's (Exment numbers only
     * a document saved without one).
     *
     * @param array<string, mixed> $data
     * @return array{header: array<string, mixed>, lines: array<int, array<string, mixed>>, unknown_tax: array<int, string>}
     */
    public static function document(string $object, array $data): array
    {
        $note = static::pick($data, ['notes', 'note']);
        switch ($object) {
            case 'estimates':
                $header = [
                    'quote_no' => static::pick($data, ['estimate_number', 'number']),
                    'quote_date' => static::date(static::pick($data, ['issue_date'])),
                    'valid_until' => static::date(static::pick($data, ['expire_date', 'expiration_date'])),
                    'quote_title' => static::pick($data, ['subject', 'title']),
                ];
                break;
            case 'invoices':
                $header = [
                    'invoice_no' => static::pick($data, ['invoice_number', 'number']),
                    'invoice_date' => static::date(static::pick($data, ['issue_date'])),
                    'due_date' => static::date(static::pick($data, ['payment_due_on', 'due_date'])),
                    'subject' => static::pick($data, ['subject', 'title']),
                ];
                break;
            case 'delivery_slips':
                $header = [
                    'delivery_no' => static::pick($data, ['delivery_slip_number', 'delivery_number', 'number']),
                    'delivery_date' => static::date(static::pick($data, ['delivery_date', 'issue_date'])),
                    'subject' => static::pick($data, ['subject', 'title']),
                ];
                break;
            default:
                throw new \InvalidArgumentException('not a document of Misoca: ' . $object);
        }
        $header['note'] = $note;

        $lines = [];
        $unknown = [];
        foreach (array_values(is_array($data['items'] ?? null) ? $data['items'] : []) as $index => $item) {
            if (!is_array($item)) {
                continue;
            }
            $taxType = static::pick($item, ['tax_type']);
            $rate = static::rate($taxType);
            if ($rate === null && $taxType !== null) {
                $unknown[] = strval($taxType);
            }
            $date = static::date(static::pick($item, ['transaction_date']));
            $lines[] = [
                'sort_no' => $index + 1,
                'item_name' => static::pick($item, ['name']),
                'quantity' => static::pick($item, ['quantity']),
                'unit' => static::pick($item, ['unit_name', 'unit']),
                'unit_price' => static::pick($item, ['unit_price']),
                'tax_rate' => $rate !== null ? strval($rate) : null,
                // the day of the line (Misoca prints "[the day 納品分]" before the name)
                'note' => $date !== null ? $date . ' 納品分' : null,
                'line_type' => static::pick($item, ['quantity']) === null && static::pick($item, ['unit_price']) === null ? 'text' : 'normal',
            ];
        }

        return ['header' => $header, 'lines' => $lines, 'unknown_tax' => array_values(array_unique($unknown))];
    }

    /** what tells whether a line is the same (all but its place) */
    const LINE_KEYS = ['item_name', 'quantity', 'unit', 'unit_price', 'tax_rate', 'note', 'line_type'];

    /**
     * Which line of Exment each line of Misoca is (told by what is in it: no id of a line of Misoca is kept):
     *
     * 1. the same in everything, wherever it is now (lines added, taken out, moved)
     * 2. the same name (its quantity, price... changed)
     * 3. another name at the same place, with the same quantity and price (renamed)
     *
     * Two lines alike are taken in their order, first the one at the same place. A line that is
     * none of these is a new one: a record is not given to another thing.
     *
     * @param array<int, array<string, mixed>> $old the lines there: id => values
     * @param array<int, array<string, mixed>> $new the lines of Misoca (document())
     * @return array<int, int|null> for each line of Misoca: the id of the line there, or null
     */
    public static function matchLines(array $old, array $new): array
    {
        uksort($old, fn ($a, $b) => [(int) ($old[$a]['sort_no'] ?? 0), $a] <=> [(int) ($old[$b]['sort_no'] ?? 0), $b]);
        $matched = array_fill_keys(array_keys($new), null);
        $text = function (array $line, array $keys): string {
            return strval(json_encode(array_map(function ($key) use ($line) {
                $value = $line[$key] ?? null;

                return in_array($key, ['quantity', 'unit_price', 'tax_rate'], true) && is_numeric($value) ? strval((float) $value) : (is_scalar($value) ? trim(strval($value)) : '');
            }, $keys)));
        };
        $place = fn (array $line): int => (int) ($line['sort_no'] ?? 0);
        $all = fn (array $line): string => $text($line, self::LINE_KEYS);
        $name = fn (array $line): ?string => trim(strval($line['item_name'] ?? '')) !== '' ? $text($line, ['item_name']) : null;
        $renamed = fn (array $line): ?string => is_numeric($line['quantity'] ?? null) && is_numeric($line['unit_price'] ?? null)
            ? $text($line, ['sort_no', 'quantity', 'unit_price']) : null;
        // each rule first at the same place, then anywhere
        foreach ([$all, $name, $renamed] as $key) {
            foreach ([true, false] as $samePlace) {
                foreach ($new as $index => $line) {
                    $wanted = $matched[$index] === null ? $key($line) : null;
                    if ($wanted === null) {
                        continue;
                    }
                    foreach ($old as $id => $there) {
                        if ($key($there) === $wanted && (!$samePlace || $place($there) === $place($line))) {
                            $matched[$index] = $id;
                            unset($old[$id]);
                            break;
                        }
                    }
                }
            }
        }

        return $matched;
    }

    /**
     * What is written into a line that is kept: the line of Misoca, and
     *
     * - no amount: Exment writes it when there is a quantity and a price, and leaves the one there when there is none (a line that is now a text)
     * - no item, when the name is another one: the item there was chosen for the name before
     *
     * @param array<string, mixed> $old the values there
     * @param array<string, mixed> $line the line of Misoca (document())
     * @return array<string, mixed>
     */
    public static function keptLine(array $old, array $line): array
    {
        $name = fn (array $line): string => is_scalar($line['item_name'] ?? null) ? trim(strval($line['item_name'])) : '';

        return $line + ['amount' => null] + ($name($old) !== $name($line) ? ['item' => null, 'item_code' => null] : []);
    }

    /**
     * The value of invoice_status / payment_status of Misoca that means submitted (請求済) / paid
     * (入金済). The API spec gives only "enum [0, 1]"; its filter of the list orders them
     * "unsubmitted, submitted" and "unpaid, paid", so 1 is taken as submitted / paid. To be checked
     * with the real Misoca before a release (one place: here).
     */
    const MISOCA_STATE_ON = 1;

    /**
     * The state of an invoice of Exment (its "status") as Misoca has it: submitted, paid; null for
     * one Misoca has no state for (canceled) or an empty one.
     *
     * @return array{submitted: bool, paid: bool}|null
     */
    public static function invoiceState(?string $status): ?array
    {
        switch ($status) {
            case 'paid':
                return ['submitted' => true, 'paid' => true];
            case 'sent':
            case 'overdue':
            case 'partially_paid':
                return ['submitted' => true, 'paid' => false];
            case 'draft':
            case 'issued':
                return ['submitted' => false, 'paid' => false];
        }

        return null;
    }

    /**
     * The state of an invoice of Misoca (invoice_status, payment_status), or null when it does not
     * give them.
     *
     * @param array<string, mixed> $data
     * @return array{submitted: bool, paid: bool}|null
     */
    public static function misocaState(array $data): ?array
    {
        if (!array_key_exists('invoice_status', $data) && !array_key_exists('payment_status', $data)) {
            return null;
        }

        return [
            'submitted' => is_numeric($data['invoice_status'] ?? null) && (int) $data['invoice_status'] === self::MISOCA_STATE_ON,
            'paid' => is_numeric($data['payment_status'] ?? null) && (int) $data['payment_status'] === self::MISOCA_STATE_ON,
        ];
    }

    /**
     * The status of Exment for an invoice of Misoca: the one there when it means the same state
     * (overdue stays overdue: Misoca has only submitted), otherwise paid, sent, issued or draft.
     *
     * @param array<string, mixed> $data
     */
    public static function invoiceStatus(array $data, ?string $current = null): ?string
    {
        $state = static::misocaState($data);
        if ($state === null) {
            return null;
        }
        if ($current !== null && static::invoiceState($current) === $state) {
            return $current;
        }
        if ($state['paid']) {
            return 'paid';
        }
        if ($state['submitted']) {
            return 'sent';
        }

        return ($data['issued'] ?? false) === true ? 'issued' : 'draft';
    }

    /**
     * The calls that bring an invoice of Misoca to a state: [method, path] (PUT: on, DELETE: off).
     * The states only: "paid" before "submitted" off would be refused by nobody, but the order
     * keeps it plain: submitted first when on, paid first when off.
     *
     * @param array{submitted: bool, paid: bool} $want
     * @param array{submitted: bool, paid: bool}|null $now null: not known, every state set
     * @return array<int, array{0: string, 1: string}>
     */
    public static function stateCalls(string $id, array $want, ?array $now): array
    {
        $calls = [];
        $order = $want['paid'] ? ['submitted', 'paid'] : ['paid', 'submitted'];
        foreach ($order as $state) {
            if ($now !== null && $now[$state] === $want[$state]) {
                continue;
            }
            $calls[] = [$want[$state] ? 'PUT' : 'DELETE', 'invoice/' . $id . '/' . $state];
        }

        return $calls;
    }

    /** a rate of Exment → the tax type of Misoca (8: the reduced rate, as most 8 % in Japan now) */
    const RATE_TAX_TYPES = ['10' => 'STANDARD_TAX_10', '8' => 'REDUCED_TAX_8', '5' => 'STANDARD_TAX_5', '0' => 'EXEMPTED_TAX'];

    /** The tax type of Misoca for a rate (null: not known, told). */
    public static function taxType($rate): ?string
    {
        if ($rate === null || $rate === '') {
            return null;
        }

        return self::RATE_TAX_TYPES[strval((int) $rate)] ?? null;
    }

    /**
     * A customer of Exment as a contact (送り先) of Misoca.
     *
     * @param array<string, mixed> $values
     * @return array<string, mixed>
     */
    public static function toContact(array $values): array
    {
        $name = static::pick($values, ['document_name', 'customer_name']);

        return array_filter([
            'recipient_name' => is_string($name) ? $name : null,
            'recipient_title' => ($values['honorific'] ?? null) === 'sama' ? '様' : '御中',
            'zip_code' => $values['postal_code'] ?? null,
            'address1' => $values['address'] ?? null,
            'tel' => $values['tel'] ?? null,
            'email' => $values['email'] ?? null,
        ], fn ($v) => $v !== null && $v !== '');
    }

    /**
     * An item of Exment as a dealing item of Misoca.
     *
     * @param array<string, mixed> $values
     * @return array<string, mixed>
     */
    public static function toItem(array $values): array
    {
        return array_filter([
            'name' => $values['item_name'] ?? null,
            'unit_name' => $values['unit'] ?? null,
            'unit_price' => isset($values['unit_price']) && $values['unit_price'] !== '' ? (float) $values['unit_price'] : null,
            'tax_type' => static::taxType($values['tax_rate'] ?? null),
        ], fn ($v) => $v !== null && $v !== '');
    }

    /**
     * A document of Exment (its values and lines) as an estimate, an invoice or a delivery slip of
     * Misoca, for the contact $contactId of Misoca.
     *
     * @param array<string, mixed> $header
     * @param array<int, array<string, mixed>> $lines
     * @return array<string, mixed>
     */
    public static function toDocument(string $object, array $header, array $lines, ?string $contactId): array
    {
        switch ($object) {
            case 'estimates':
                $out = ['estimate_number' => $header['quote_no'] ?? null, 'issue_date' => $header['quote_date'] ?? null,
                    'expire_date' => $header['valid_until'] ?? null, 'subject' => $header['quote_title'] ?? null];
                break;
            case 'invoices':
                $out = ['invoice_number' => $header['invoice_no'] ?? null, 'issue_date' => $header['invoice_date'] ?? null,
                    'payment_due_on' => $header['due_date'] ?? null, 'subject' => $header['subject'] ?? null];
                break;
            case 'delivery_slips':
                $out = ['delivery_slip_number' => $header['delivery_no'] ?? null, 'issue_date' => $header['delivery_date'] ?? null,
                    'delivery_date' => $header['delivery_date'] ?? null, 'subject' => $header['subject'] ?? null];
                break;
            default:
                throw new \InvalidArgumentException('not a document of Misoca: ' . $object);
        }
        $out['contact_id'] = $contactId;
        if (($header['note'] ?? null) !== null && $header['note'] !== '') {
            $out['body'] = ['notes' => $header['note']];
        }
        $items = [];
        foreach ($lines as $line) {
            $text = ($line['line_type'] ?? 'normal') === 'text';
            $items[] = array_filter([
                'name' => $line['item_name'] ?? null,
                'quantity' => $text || !isset($line['quantity']) || $line['quantity'] === '' ? null : (float) $line['quantity'],
                'unit_name' => $line['unit'] ?? null,
                'unit_price' => $text || !isset($line['unit_price']) || $line['unit_price'] === '' ? null : (float) $line['unit_price'],
                'tax_type' => $text ? null : static::taxType($line['tax_rate'] ?? null),
            ], fn ($v) => $v !== null && $v !== '');
        }
        $out['items'] = $items;

        return array_filter($out, fn ($v) => $v !== null && $v !== '');
    }

    /** The words of the fields sent, for the person (summaryOf): key of the body => key of the words. */
    const SUMMARY_WORDS = [
        'recipient_name' => 'sum.name', 'recipient_title' => 'sum.title', 'zip_code' => 'sum.zip_code', 'address1' => 'sum.address',
        'tel' => 'sum.tel', 'email' => 'sum.email', 'name' => 'sum.item_name', 'unit_name' => 'sum.unit', 'unit_price' => 'sum.unit_price',
        'estimate_number' => 'sum.number', 'invoice_number' => 'sum.number', 'delivery_slip_number' => 'sum.number',
        'issue_date' => 'sum.issue_date', 'expire_date' => 'sum.expire_date', 'payment_due_on' => 'sum.due_date',
        'delivery_date' => 'sum.delivery_date', 'subject' => 'sum.subject',
    ];

    /**
     * What is sent to Misoca, for the person (the trial before sending): the fields with their
     * names, the customer by its name (not the id of Misoca), the number of the lines and the
     * total; not the codes of Misoca (the id of the contact, the type of the tax).
     *
     * @param array<string, mixed> $values the body sent
     * @param callable(string, array<string, mixed>=): string $t the words
     * @return array<string, string>
     */
    public static function summaryOf(string $object, array $values, ?string $customer, ?int $total, callable $t): array
    {
        $out = [];
        if ($customer !== null && isset($values['contact_id'])) {
            $out[$t('sum.customer')] = $customer;
        }
        foreach (static::SUMMARY_WORDS as $key => $word) {
            if (!isset($values[$key]) || !is_scalar($values[$key]) || strval($values[$key]) === '') {
                continue;
            }
            $value = $values[$key];
            $out[$t($word)] = $key === 'unit_price' && is_numeric($value) ? number_format((float) $value) : strval($value);
        }
        if (isset($values['body']['notes']) && is_scalar($values['body']['notes']) && strval($values['body']['notes']) !== '') {
            $out[$t('sum.note')] = strval($values['body']['notes']);
        }
        if (isset($values['items']) && is_array($values['items'])) {
            $out[$t('export_lines')] = strval(count($values['items']));
        }
        if ($total !== null && in_array($object, ['estimates', 'invoices', 'delivery_slips'], true)) {
            $out[$t('sum.total')] = '¥' . number_format($total);
        }

        return $out;
    }

    /**
     * The total with the tax Misoca shows for a document (null: not given).
     *
     * @param array<string, mixed> $data
     */
    public static function misocaTotal(array $data): ?int
    {
        $total = static::pick($data, ['body.total_amount_including_tax', 'total_amount_including_tax', 'total_price_including_tax', 'total']);

        return is_numeric($total) ? (int) round((float) $total) : null;
    }

    /**
     * The total with the tax as Exment computes it from the lines (as it does when the document is
     * saved: the quantity × the unit price toward zero, the tax rounded down once for each rate).
     *
     * @param array<int, array<string, mixed>> $lines
     */
    public static function exmentTotal(array $lines, bool $taxIncluded = false): int
    {
        $sums = [];
        foreach ($lines as $line) {
            if (!is_numeric($line['quantity'] ?? null) || !is_numeric($line['unit_price'] ?? null)) {
                continue;
            }
            $product = (int) round((float) $line['quantity'] * 100) * (int) round((float) $line['unit_price']);
            $amount = ($product < 0 ? -1 : 1) * intdiv(abs($product), 100);
            $rate = is_numeric($line['tax_rate'] ?? null) ? (int) $line['tax_rate'] : 0;
            $sums[$rate] = ($sums[$rate] ?? 0) + $amount;
        }
        $total = 0;
        foreach ($sums as $rate => $sum) {
            $tax = ($sum * $rate < 0 ? -1 : 1) * intdiv(abs($sum * $rate), $taxIncluded ? 100 + $rate : 100);
            $total += $taxIncluded ? $sum : $sum + $tax;
        }

        return $total;
    }

    /**
     * A name compared with the customers there (the candidates a person checks): no spaces, the
     * legal forms written one way.
     */
    public static function normalizeName(?string $name): string
    {
        $name = is_string($name) ? $name : '';
        if (function_exists('mb_convert_kana')) {
            $name = mb_convert_kana($name, 'asKV', 'UTF-8');
        }
        $name = str_replace(['（株）', '(株)', '㈱'], '株式会社', $name);
        $name = str_replace(['（有）', '(有)', '㈲'], '有限会社', $name);
        $name = preg_replace('/[\s\x{3000}・]+/u', '', $name) ?? $name;

        return mb_strtolower($name, 'UTF-8');
    }

    /**
     * A date as Y-m-d (Misoca writes 2026-11-30, 2026/11/30, or with the time).
     *
     * @param mixed $value
     */
    public static function date($value): ?string
    {
        if (!is_string($value) || $value === '') {
            return null;
        }
        if (preg_match('/^(\d{4})[-\/](\d{1,2})[-\/](\d{1,2})/', $value, $m) !== 1) {
            return null;
        }

        return sprintf('%04d-%02d-%02d', (int) $m[1], (int) $m[2], (int) $m[3]);
    }
}
