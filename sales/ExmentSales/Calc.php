<?php

namespace App\Plugins\ExmentSales;

/**
 * The numbers of a document, as Exment computes them when it is saved (Exment 7.3.1: the
 * amount of a line and the totals of a document are written by the server). The screen shows the
 * same numbers while it is being written, so they do not change when it is saved.
 *
 * Plain PHP (no Exment): the same rules are in the script of the page (editor.blade.php) and
 * checked against each other by tools/test-calc.php.
 */
class Calc
{
    /** the rates marked as reduced on a Japanese invoice */
    const REDUCED_RATES = [8];

    /** the payment terms of a customer (sales_customer.payment_term) */
    const TERMS = ['next_month_end', 'next_next_month_end', 'month_end', 'days_30'];

    /**
     * The amount of a line: the quantity (up to 2 decimals) × the unit price (yen), in yen,
     * rounded toward zero. Null when one of them is empty (a line of text).
     *
     * @param mixed $quantity
     * @param mixed $price
     */
    public static function amount($quantity, $price): ?int
    {
        if (!is_numeric($quantity) || !is_numeric($price)) {
            return null;
        }
        $hundredths = (int) round((float) $quantity * 100);
        $product = $hundredths * (int) round((float) $price);
        $sign = $product < 0 ? -1 : 1;

        return $sign * intdiv(abs($product), 100);
    }

    /**
     * The totals of the lines by rate: the tax rounded down once for each rate (the rule of a
     * qualified invoice), the rates from the highest.
     *
     * @param array<int, array{amount: int|null, rate: mixed}> $lines
     * @return array{rates: array<int, array{rate: int, reduced: bool, subtotal: int, tax: int}>, subtotal: int, tax: int, total: int}
     */
    public static function totals(array $lines, bool $taxIncluded = false): array
    {
        $sums = [];
        foreach ($lines as $line) {
            if (!isset($line['amount'])) {
                continue;
            }
            $rate = is_numeric($line['rate'] ?? null) ? (int) $line['rate'] : 0;
            $sums[$rate] = ($sums[$rate] ?? 0) + (int) $line['amount'];
        }
        krsort($sums);
        $rates = [];
        $subtotal = 0;
        $tax = 0;
        foreach ($sums as $rate => $sum) {
            if ($taxIncluded) {
                $rateTax = static::down($sum * $rate, 100 + $rate);
                $rateSubtotal = $sum - $rateTax;
            } else {
                $rateTax = static::down($sum * $rate, 100);
                $rateSubtotal = $sum;
            }
            $rates[] = ['rate' => $rate, 'reduced' => in_array($rate, self::REDUCED_RATES, true), 'subtotal' => $rateSubtotal, 'tax' => $rateTax];
            $subtotal += $rateSubtotal;
            $tax += $rateTax;
        }

        return ['rates' => $rates, 'subtotal' => $subtotal, 'tax' => $tax, 'total' => $subtotal + $tax];
    }

    /**
     * The due date of an invoice of a date (Y-m-d), from the closing day ("end" or 1–28) and the
     * payment term of its customer; the end of the next month by default.
     */
    public static function dueDate(string $date, ?string $term, ?string $closing): ?string
    {
        $time = strtotime($date);
        if ($time === false) {
            return null;
        }
        $year = (int) date('Y', $time);
        $month = (int) date('n', $time);
        $day = (int) date('j', $time);
        // the closing date: the end of the month, or the day n of this month or of the next
        if (is_string($closing) && ctype_digit($closing) && (int) $closing >= 1 && (int) $closing <= 28) {
            if ($day > (int) $closing) {
                $month++;
            }
            $closeDay = (int) $closing;
        } else {
            $closeDay = null;
        }
        $closeMonth = mktime(0, 0, 0, $month, 1, $year);
        $close = mktime(0, 0, 0, (int) date('n', $closeMonth), $closeDay ?? (int) date('t', $closeMonth), (int) date('Y', $closeMonth));

        switch (in_array($term, self::TERMS, true) ? $term : 'next_month_end') {
            case 'month_end':
                $due = mktime(0, 0, 0, (int) date('n', $close), (int) date('t', $close), (int) date('Y', $close));
                break;
            case 'next_next_month_end':
                $first = mktime(0, 0, 0, (int) date('n', $close) + 2, 1, (int) date('Y', $close));
                $due = mktime(0, 0, 0, (int) date('n', $first), (int) date('t', $first), (int) date('Y', $first));
                break;
            case 'days_30':
                $due = $close + 30 * 86400;
                break;
            default:
                $first = mktime(0, 0, 0, (int) date('n', $close) + 1, 1, (int) date('Y', $close));
                $due = mktime(0, 0, 0, (int) date('n', $first), (int) date('t', $first), (int) date('Y', $first));
        }

        return date('Y-m-d', $due);
    }

    /** a division rounded toward zero */
    protected static function down(int $numerator, int $denominator): int
    {
        $sign = $numerator < 0 ? -1 : 1;

        return $sign * intdiv(abs($numerator), $denominator);
    }
}
