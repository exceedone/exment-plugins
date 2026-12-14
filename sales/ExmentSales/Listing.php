<?php

namespace App\Plugins\ExmentSales;

/**
 * The list of the documents of a kind (as the lists of Misoca and freee): narrowed by the state
 * (draft, issued, sent, opened, paid), the period of their date and the customer, with a row of
 * the totals. The state of a document is read from its status column, whether it was issued, and
 * the sendings of Exment (opened or downloaded by the receiver).
 *
 * The rules (state, filters, totals) are plain data (tools/test-list.php); the reading of the
 * records is in ListReader.
 */
class Listing
{
    const STATES = ['draft', 'issued', 'sent', 'opened', 'paid'];

    /** the documents shown at most (narrow by the period or the customer for more) */
    const MAX_ROWS = 500;

    /**
     * The state of a document shown in the list.
     *
     * @param string|null $status its status column (sales_invoice: draft, issued, sent, paid, ...)
     * @param bool $issued a PDF of it was issued (document_issues)
     * @param string|null $delivery the state of its last sending (sent, opened, downloaded, expired, revoked)
     */
    public static function state(?string $status, bool $issued, ?string $delivery): string
    {
        if (in_array($status, ['paid', 'partially_paid'], true)) {
            return 'paid';
        }
        if (in_array($delivery, ['opened', 'downloaded'], true)) {
            return 'opened';
        }
        if ($delivery === 'sent' || $status === 'sent') {
            return 'sent';
        }
        if ($issued || $status === 'issued') {
            return 'issued';
        }
        return 'draft';
    }

    /**
     * The filters of the list from the query, cleaned.
     *
     * @param array<string, mixed> $query
     * @return array{state: string|null, from: string|null, to: string|null, customer: int|null}
     */
    public static function filters(array $query): array
    {
        $date = function ($value): ?string {
            return is_string($value) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $value) === 1 ? $value : null;
        };
        $state = $query['state'] ?? null;
        $customer = $query['customer'] ?? null;

        return [
            'state' => is_string($state) && in_array($state, self::STATES, true) ? $state : null,
            'from' => $date($query['from'] ?? null),
            'to' => $date($query['to'] ?? null),
            'customer' => is_scalar($customer) && ctype_digit(strval($customer)) ? (int) $customer : null,
        ];
    }

    /**
     * The rows kept by the state of the filters, and their totals (the count, the sum of the amounts).
     *
     * @param array<int, array{state: string, amount: int|float|null}> $rows
     * @return array{rows: array<int, array<string, mixed>>, count: int, amount: int}
     */
    public static function narrow(array $rows, ?string $state): array
    {
        $kept = array_values(array_filter($rows, function ($row) use ($state) {
            return $state === null || $row['state'] === $state;
        }));
        $amount = 0;
        foreach ($kept as $row) {
            $amount += (int) round((float) ($row['amount'] ?? 0));
        }

        return ['rows' => $kept, 'count' => count($kept), 'amount' => $amount];
    }
}
