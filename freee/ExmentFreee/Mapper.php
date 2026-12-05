<?php

namespace App\Plugins\ExmentFreee;

/**
 * freee 会計 ↔ the tables of the sales pack of Exment: partners ↔ customers, items ↔ items,
 * deals (income) ↔ invoices. Plain PHP (the tests run it without Exment).
 */
class Mapper
{
    /** the units: the table of Exment */
    const OBJECTS = [
        'partners' => ['label' => '取引先', 'table' => 'sales_customer'],
        'items' => ['label' => '品目', 'table' => 'sales_item'],
        'deals' => ['label' => '取引（売上）', 'table' => 'sales_invoice'],
    ];

    /** the customers and the items before the deals */
    const ORDER = ['partners', 'items', 'deals'];

    /** a rate of Exment → the display_category of a tax of freee (with the name "sales_with_tax") */
    const RATE_CATEGORIES = ['10' => 'tax_10', '8' => 'tax_r8', '5' => 'tax_5'];

    /** the account item of the sales */
    const SALES_ACCOUNT = '売上高';

    /**
     * The first value of the names that is not empty.
     *
     * @param array<string, mixed> $data
     * @param array<int, string> $names a.b reads inside
     * @return mixed
     */
    public static function pick(array $data, array $names)
    {
        foreach ($names as $name) {
            $value = $data;
            foreach (explode('.', $name) as $part) {
                $value = is_array($value) && array_key_exists($part, $value) ? $value[$part] : null;
            }
            if ($value !== null && $value !== '') {
                return $value;
            }
        }
        return null;
    }

    /**
     * A partner of freee as a customer.
     *
     * @param array<string, mixed> $partner
     * @return array<string, mixed>
     */
    public static function customer(array $partner): array
    {
        $title = static::pick($partner, ['default_title']);
        $address = trim(implode(' ', array_filter([static::pick($partner, ['address_attributes.street_name1']), static::pick($partner, ['address_attributes.street_name2'])], 'is_string')));

        return array_filter([
            'customer_name' => static::pick($partner, ['name']),
            'document_name' => static::pick($partner, ['long_name', 'name']),
            'honorific' => is_string($title) ? (str_contains($title, '様') ? 'sama' : 'onchu') : null,
            'postal_code' => static::pick($partner, ['address_attributes.zipcode']),
            'address' => $address !== '' ? $address : null,
            'tel' => static::pick($partner, ['phone']),
            'email' => static::pick($partner, ['email']),
            'registration_number' => static::pick($partner, ['invoice_registration_number']),
            'customer_type' => 'customer',
        ], fn ($v) => $v !== null);
    }

    /**
     * A customer of Exment as a partner of freee (name: 255 characters, unique in the company).
     *
     * @param array<string, mixed> $values
     * @return array<string, mixed>
     */
    public static function toPartner(array $values): array
    {
        $name = static::pick($values, ['customer_name', 'document_name']);
        $number = is_string($values['registration_number'] ?? null) ? strtoupper(trim($values['registration_number'])) : '';
        if ($number !== '' && preg_match('/^T?\d{13}$/', $number) === 1) {
            $number = $number[0] === 'T' ? $number : 'T' . $number;
        } else {
            $number = '';
        }
        $address = array_filter([
            'zipcode' => $values['postal_code'] ?? null,
            'street_name1' => isset($values['address']) && $values['address'] !== '' ? mb_substr(strval($values['address']), 0, 255) : null,
        ], fn ($v) => $v !== null && $v !== '');

        return array_filter([
            'name' => is_string($name) ? mb_substr($name, 0, 255) : null,
            'long_name' => isset($values['document_name']) && $values['document_name'] !== '' ? mb_substr(strval($values['document_name']), 0, 255) : null,
            'default_title' => ($values['honorific'] ?? null) === 'sama' ? '様' : '御中',
            'phone' => $values['tel'] ?? null,
            'email' => $values['email'] ?? null,
            'invoice_registration_number' => $number !== '' ? $number : null,
            'qualified_invoice_issuer' => $number !== '' ? true : null,
            'address_attributes' => $address !== [] ? $address : null,
        ], fn ($v) => $v !== null && $v !== '');
    }

    /**
     * An item of freee as an item (freee has its name and code only).
     *
     * @param array<string, mixed> $item
     * @return array<string, mixed>
     */
    public static function item(array $item): array
    {
        return array_filter([
            'item_name' => static::pick($item, ['name']),
            'item_code' => static::pick($item, ['code']),
        ], fn ($v) => $v !== null);
    }

    /**
     * An item of Exment as an item of freee (its name: 30 characters, unique in the company).
     *
     * @param array<string, mixed> $values
     * @return array<string, mixed>
     */
    public static function toItem(array $values): array
    {
        $name = static::pick($values, ['item_name']);
        return is_string($name) ? ['name' => mb_substr($name, 0, 30)] : [];
    }

    /**
     * Whether some of a deal of freee was paid (settled, a payment kept, or less due than the
     * amount): such a deal is not changed from Exment (a PUT would replace its details).
     *
     * @param array<string, mixed> $deal
     */
    public static function hasPayment(array $deal): bool
    {
        if (($deal['status'] ?? null) === 'settled') {
            return true;
        }
        if (isset($deal['payments']) && is_array($deal['payments']) && $deal['payments'] !== []) {
            return true;
        }
        $amount = $deal['amount'] ?? null;
        $due = $deal['due_amount'] ?? null;

        return is_numeric($amount) && is_numeric($due) && (int) $due < (int) $amount;
    }

    /**
     * Whether the company of a connection may be used: the links were made for one company
     * (kept), and a link of another company is not used. A new company is kept when there is no
     * link yet.
     *
     * @return string 'ok', 'keep' (keep this company) or 'changed' (refuse)
     */
    public static function companyUse(?string $kept, int $company, bool $hasLinks): string
    {
        if ($kept === strval($company)) {
            return 'ok';
        }
        if ($kept === null || $kept === '' || !$hasLinks) {
            return 'keep';
        }

        return 'changed';
    }

    /**
     * The status of Exment for a deal of freee: paid when settled, partially paid when some was
     * paid; null otherwise (the status there is kept: sent, overdue...).
     *
     * @param array<string, mixed> $deal
     */
    public static function invoiceStatus(array $deal): ?string
    {
        if (($deal['status'] ?? null) === 'settled') {
            return 'paid';
        }
        $amount = $deal['amount'] ?? null;
        $due = $deal['due_amount'] ?? null;
        if (is_numeric($amount) && is_numeric($due) && (int) $due > 0 && (int) $due < (int) $amount) {
            return 'partially_paid';
        }
        return null;
    }

    /**
     * The tax code of freee for a rate: the tax "sales_with_tax" of its category (available ones).
     *
     * @param array<int, array<string, mixed>> $taxes GET /api/1/taxes/companies/{company_id}
     */
    public static function taxCode(array $taxes, $rate): ?int
    {
        $category = self::RATE_CATEGORIES[strval((int) $rate)] ?? null;
        if ($category === null || $rate === null || $rate === '') {
            return null;
        }
        foreach ($taxes as $tax) {
            if (($tax['name'] ?? null) === 'sales_with_tax' && ($tax['display_category'] ?? null) === $category && ($tax['available'] ?? true) !== false && is_numeric($tax['code'] ?? null)) {
                return (int) $tax['code'];
            }
        }
        return null;
    }

    /**
     * The amount of a line with the tax (freee takes the amounts with the tax).
     *
     * @param array<string, mixed> $line
     */
    public static function lineAmount(array $line, bool $taxIncluded): int
    {
        $amount = $line['amount'] ?? null;
        if (!is_numeric($amount)) {
            $amount = (float) ($line['quantity'] ?? 0) * (float) ($line['unit_price'] ?? 0);
        }
        $amount = (float) $amount;
        if ($taxIncluded) {
            return (int) round($amount);
        }
        $rate = is_numeric($line['tax_rate'] ?? null) ? (float) $line['tax_rate'] : 0.0;
        return (int) floor($amount * (100 + $rate) / 100);
    }

    /**
     * An invoice of Exment as a deal (income) of freee: one row a line with a price; the total kept
     * as Exment has it (the difference of the rounding put on the largest row, told).
     *
     * @param array<string, mixed> $header the values of the invoice
     * @param array<int, array<string, mixed>> $lines the values of its lines
     * @param array<int, array<string, mixed>> $taxes the taxes of the company
     * @return array{deal: array<string, mixed>, notes: array<int, string>, missing_tax: array<int, string>}
     */
    public static function toDeal(array $header, array $lines, ?int $partnerId, int $accountItemId, array $taxes): array
    {
        $taxIncluded = ($header['price_mode'] ?? 'exclusive') === 'inclusive';
        $details = [];
        $missing = [];
        foreach ($lines as $line) {
            if (($line['line_type'] ?? 'normal') === 'text') {
                continue;
            }
            $code = static::taxCode($taxes, $line['tax_rate'] ?? null);
            if ($code === null) {
                $missing[] = strval($line['item_name'] ?? '');
                continue;
            }
            $quantity = $line['quantity'] ?? null;
            $description = trim(strval($line['item_name'] ?? '') . (is_numeric($quantity) ? ' × ' . rtrim(rtrim(number_format((float) $quantity, 2, '.', ''), '0'), '.') . strval($line['unit'] ?? '') : ''));
            $details[] = [
                'account_item_id' => $accountItemId,
                'tax_code' => $code,
                'amount' => static::lineAmount($line, $taxIncluded),
                'description' => mb_substr($description, 0, 250),
            ];
        }
        $notes = [];
        $total = $header['total'] ?? null;
        $sum = array_sum(array_column($details, 'amount'));
        if (is_numeric($total) && $details !== [] && (int) round((float) $total) !== $sum) {
            $diff = (int) round((float) $total) - $sum;
            $largest = array_search(max(array_column($details, 'amount')), array_column($details, 'amount'), true);
            $details[$largest]['amount'] += $diff;
            $notes[] = 'rounding:' . $diff;
        }

        return [
            'deal' => array_filter([
                'issue_date' => $header['invoice_date'] ?? null,
                'due_date' => $header['due_date'] ?? null,
                'type' => 'income',
                'partner_id' => $partnerId,
                'ref_number' => isset($header['invoice_no']) && $header['invoice_no'] !== '' ? mb_substr(strval($header['invoice_no']), 0, 255) : null,
                'details' => array_slice($details, 0, 100),
            ], fn ($v) => $v !== null && $v !== ''),
            'notes' => $notes,
            'missing_tax' => $missing,
        ];
    }

    /** The words of the fields sent (summaryOf): key of freee => key of the words. */
    const SUMMARY_WORDS = [
        'name' => 'sum_name', 'long_name' => 'sum_long_name', 'default_title' => 'sum_title', 'phone' => 'sum_phone',
        'email' => 'sum_email', 'invoice_registration_number' => 'sum_registration_number',
    ];

    /**
     * What is sent to freee for a customer or an item, for the person (the trial before sending):
     * the fields with their names, the address in one line; not the codes of freee.
     *
     * @param array<string, mixed> $values the body sent
     * @param callable(string, array<string, mixed>=): string $t the words
     * @return array<string, string>
     */
    public static function summaryOf(array $values, callable $t): array
    {
        $out = [];
        foreach (static::SUMMARY_WORDS as $key => $word) {
            if (isset($values[$key]) && is_scalar($values[$key]) && strval($values[$key]) !== '') {
                $out[$t($word)] = strval($values[$key]);
            }
        }
        if (isset($values['address_attributes']) && is_array($values['address_attributes'])) {
            $address = trim(implode(' ', array_filter(array_map('strval', array_filter($values['address_attributes'], 'is_scalar')))));
            if ($address !== '') {
                $out[$t('sum_address')] = $address;
            }
        }

        return $out;
    }
}
