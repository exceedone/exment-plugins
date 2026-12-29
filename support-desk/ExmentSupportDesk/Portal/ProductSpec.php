<?php

namespace App\Plugins\ExmentSupportDesk\Portal;

/**
 * The products of the public pages, as plain data (no Exment, so that tools/ can check it).
 *
 * The editions of a product are written one a line: "key,name,unit price,trial".
 * An empty price means the quote is written by a person; "1" in the last place lets
 * the edition be tried. A product without editions is one edition with the key "".
 */
class ProductSpec
{
    const MAX_QUANTITY = 100000;

    /** what is asked for of a product with maintenance: the product with it, or the maintenance alone */
    const WITH_MAINTENANCE = '1';
    const MAINTENANCE_ONLY = 'only';

    /**
     * @return array<int, array{key: string, name: string, price: int|null, trial: bool}>
     */
    public static function editions(?string $text): array
    {
        $out = [];
        foreach (preg_split('/\r\n|\r|\n/', strval($text)) ?: [] as $line) {
            $parts = array_map('trim', explode(',', $line));
            if ($parts[0] === '' || !preg_match('/^[A-Za-z0-9_-]{1,32}$/', $parts[0]) || isset($out[$parts[0]])) {
                continue;
            }
            $out[$parts[0]] = [
                'key' => $parts[0],
                'name' => ($parts[1] ?? '') !== '' ? $parts[1] : $parts[0],
                'price' => static::price($parts[2] ?? null),
                'trial' => ($parts[3] ?? '') === '1',
            ];
        }

        return array_values($out);
    }

    /** A price: null when there is none (then a person writes the quote). 0 is not a price. */
    public static function price($value): ?int
    {
        $value = str_replace([',', ' '], '', strval($value));

        return ctype_digit($value) && intval($value) > 0 ? intval($value) : null;
    }

    /** The maintenance of one year for one: a percentage of the price. Null when it is not offered. */
    public static function maintenance(?int $price, $rate): ?int
    {
        $rate = trim(strval($rate));

        return $price !== null && ctype_digit($rate) ? static::price(intdiv($price * intval($rate), 100)) : null;
    }

    /**
     * What can be chosen: one row for each edition of each product.
     *
     * @param array<int|string, array<string, mixed>> $products id => values of the product
     * @return array<string, array<string, mixed>> "<id>:<edition>" => row
     */
    public static function choices(array $products, bool $trialOnly = false): array
    {
        $out = [];
        foreach ($products as $id => $p) {
            $editions = static::editions($p['editions'] ?? '');
            if (empty($editions)) {
                $editions = [['key' => '', 'name' => '', 'price' => static::price($p['unit_price'] ?? null), 'trial' => true]];
            }
            foreach ($editions as $e) {
                if ($trialOnly && !$e['trial']) {
                    continue;
                }
                $out[$id . ':' . $e['key']] = [
                    'product_id' => $id,
                    'code' => strval($p['code'] ?? ''),
                    'product' => strval($p['name'] ?? ''),
                    'edition' => $e['key'],
                    'edition_name' => $e['name'],
                    'label' => trim(strval($p['name'] ?? '') . ' ' . $e['name']),
                    'price' => $e['price'],
                    'unit' => strval($p['unit'] ?? '') !== '' ? strval($p['unit']) : '式',
                    'tax_rate' => is_numeric($p['tax_rate'] ?? null) ? intval($p['tax_rate']) : 10,
                    'maintenance' => static::maintenance($e['price'], $p['maintenance_rate'] ?? null),
                ];
            }
        }

        return $out;
    }

    /**
     * The lines of a quote from the quantities of the form. The names and the prices are
     * always the ones of the product, never what the form sends.
     *
     * @param array<string, array<string, mixed>> $choices
     * @param mixed $quantities "<id>:<edition>" => quantity
     * @param mixed $maintenance "<id>:<edition>" => WITH_MAINTENANCE or MAINTENANCE_ONLY, for the maintenance of a year for each
     * @return array<int, array<string, mixed>>
     */
    public static function lines(array $choices, $quantities, $maintenance = []): array
    {
        $lines = [];
        foreach (is_array($quantities) ? $quantities : [] as $key => $quantity) {
            if (!isset($choices[$key]) || !is_scalar($quantity) || !ctype_digit(trim(strval($quantity)))) {
                continue;
            }
            $quantity = intval($quantity);
            if ($quantity < 1 || $quantity > static::MAX_QUANTITY) {
                continue;
            }
            $c = $choices[$key];
            $maint = is_array($maintenance) && is_scalar($maintenance[$key] ?? null) ? strval($maintenance[$key]) : '';
            if ($maint === static::MAINTENANCE_ONLY && !isset($c['maintenance'])) {
                // no longer offered: never the product in its place
                continue;
            }
            if ($c['price'] === null) {
                // the page has only a mark for it: what is needed is in the note, an agent writes the amounts
                $quantity = 1;
                $c['unit'] = '式';
            }
            if ($maint !== static::MAINTENANCE_ONLY) {
                $lines[] = ['name' => $c['label'], 'quantity' => $quantity, 'unit' => $c['unit'], 'list_price' => $c['price'], 'unit_price' => $c['price'], 'tax_rate' => $c['tax_rate']];
            }
            if (isset($c['maintenance']) && in_array($maint, [static::WITH_MAINTENANCE, static::MAINTENANCE_ONLY], true)) {
                $lines[] = ['name' => $c['label'] . ' 年間保守', 'quantity' => $quantity, 'unit' => $c['unit'], 'list_price' => $c['maintenance'], 'unit_price' => $c['maintenance'],
                    'tax_rate' => $c['tax_rate'], 'note' => '1年分'];
            }
        }

        return $lines;
    }

    /** The rate of a discount in percent: 1 to 99, or 0 for none. */
    public static function discountRate($value): int
    {
        $value = trim(strval($value));

        return ctype_digit($value) && intval($value) < 100 ? intval($value) : 0;
    }

    /**
     * Take a discount from the price of each line, down to the yen. The price before it stays in
     * list_price, printed beside it. A line without a price is left to the agent.
     *
     * @param array<int, array<string, mixed>> $lines
     * @return array<int, array<string, mixed>>
     */
    public static function discounted(array $lines, int $rate): array
    {
        return array_map(function ($line) use ($rate) {
            return isset($line['unit_price']) ? ['unit_price' => intdiv($line['unit_price'] * (100 - $rate), 100)] + $line : $line;
        }, $lines);
    }

    /**
     * The lines an agent wrote on the quote page, cleaned.
     *
     * @param mixed $input
     * @return array<int, array<string, mixed>>
     */
    public static function agentLines($input): array
    {
        $lines = [];
        foreach (array_slice(is_array($input) ? $input : [], 0, 50) as $row) {
            $name = is_array($row) ? trim(strval($row['name'] ?? '')) : '';
            if ($name === '') {
                continue;
            }
            $price = str_replace(',', '', trim(strval($row['unit_price'] ?? '')));
            $quantity = str_replace(',', '', trim(strval($row['quantity'] ?? '')));
            $list = str_replace(',', '', trim(strval($row['list_price'] ?? '')));
            $rate = strval($row['tax_rate'] ?? '10');
            $lines[] = [
                'name' => mb_substr($name, 0, 200),
                'quantity' => ctype_digit($quantity) ? min(static::MAX_QUANTITY, max(1, intval($quantity))) : 1,
                'unit' => mb_substr(trim(strval($row['unit'] ?? '')), 0, 10) ?: '式',
                // the price before a discount: printed beside the price of sale
                'list_price' => preg_match('/^\d{1,10}$/', $list) ? intval($list) : null,
                'note' => mb_substr(trim(strval($row['note'] ?? '')), 0, 20),
                // a discount is a line with a price below zero
                'unit_price' => preg_match('/^-?\d{1,10}$/', $price) ? intval($price) : null,
                'tax_rate' => in_array($rate, ['10', '8', '0'], true) ? intval($rate) : 10,
            ];
        }

        return $lines;
    }

    /** Whether every line has its price: the quote can be printed. */
    public static function priced(array $lines): bool
    {
        foreach ($lines as $line) {
            if (!isset($line['unit_price'])) {
                return false;
            }
        }

        return !empty($lines);
    }

    /**
     * The amounts. The tax is rounded down once for each rate (as a qualified invoice asks).
     *
     * @return array{subtotal: int, tax: int, total: int, rates: array<int, array{base: int, tax: int}>}
     */
    public static function totals(array $lines): array
    {
        $rates = [];
        foreach ($lines as $line) {
            $rate = intval($line['tax_rate'] ?? 10);
            $rates[$rate]['base'] = ($rates[$rate]['base'] ?? 0) + intval($line['quantity'] ?? 0) * intval($line['unit_price'] ?? 0);
        }
        krsort($rates);
        $subtotal = $tax = 0;
        foreach ($rates as $rate => $row) {
            $t = intdiv($row['base'] * $rate, 100);
            $rates[$rate]['tax'] = $t;
            $subtotal += $row['base'];
            $tax += $t;
        }

        return ['subtotal' => $subtotal, 'tax' => $tax, 'total' => $subtotal + $tax, 'rates' => $rates];
    }
}
