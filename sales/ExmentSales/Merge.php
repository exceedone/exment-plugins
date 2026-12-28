<?php

namespace App\Plugins\ExmentSales;

/**
 * Delivery notes of one customer put into one invoice (合算, as Misoca's): the lines of each
 * delivery note, in the order of their dates, each group under a line of text
 * "2026/12/05 納品分（D-202612-0003）". Plain data (tools/test-list.php).
 */
class Merge
{
    /** the delivery notes put into one invoice at most */
    const MAX = 50;

    /** the languages of the words of the plugin */
    const LOCALES = ['ja', 'en', 'vi', 'zh_CN', 'ko', 'de', 'es'];

    /**
     * The language the lines and the note of the invoice are written in: the language of the
     * document (of its layout), else of the site; not the language of the person who merges
     * (a Japanese invoice gets no Vietnamese line).
     */
    public static function locale(?string $layout, ?string $site): string
    {
        foreach ([$layout, $site] as $locale) {
            if (is_string($locale) && in_array($locale, self::LOCALES, true)) {
                return $locale;
            }
        }

        return 'ja';
    }

    /**
     * Why the delivery notes cannot be put together (a key of the words), or null.
     *
     * @param array<int, array{customer: mixed}> $deliveries
     */
    public static function refusal(array $deliveries): ?string
    {
        if (count($deliveries) < 2) {
            return 'merge.two';
        }
        if (count($deliveries) > self::MAX) {
            return 'merge.too_many';
        }
        $customers = array_unique(array_map(function ($delivery) {
            return strval($delivery['customer'] ?? '');
        }, $deliveries));
        if (count($customers) !== 1 || reset($customers) === '') {
            return 'merge.one_customer';
        }

        return null;
    }

    /**
     * The order of the delivery notes, when all of them are of the same one; else null.
     *
     * @param array<int, array<string, mixed>> $deliveries
     */
    public static function order(array $deliveries): ?string
    {
        $orders = array_unique(array_map(fn ($delivery) => strval($delivery['order'] ?? ''), $deliveries));

        return count($orders) === 1 && reset($orders) !== '' ? strval(reset($orders)) : null;
    }

    /**
     * The delivery notes in the order of the invoice: by their date, then their number.
     *
     * @param array<int, array<string, mixed>> $deliveries
     * @return array<int, array<string, mixed>>
     */
    public static function ordered(array $deliveries): array
    {
        usort($deliveries, function ($a, $b) {
            return [strval($a['date'] ?? ''), strval($a['number'] ?? '')] <=> [strval($b['date'] ?? ''), strval($b['number'] ?? '')];
        });

        return array_values($deliveries);
    }

    /**
     * The lines of the invoice: for each delivery note (by its date, then its number), a line of
     * text, then its lines.
     *
     * @param array<int, array{date: string|null, number: string|null, lines: array<int, array<string, mixed>>}> $deliveries
     * @param string $heading the text of the line of a delivery note, with :date and :number
     * @return array<int, array<string, mixed>>
     */
    public static function lines(array $deliveries, string $heading): array
    {
        $deliveries = static::ordered($deliveries);
        $lines = [];
        foreach ($deliveries as $delivery) {
            $date = isset($delivery['date']) && $delivery['date'] !== '' ? str_replace('-', '/', substr(strval($delivery['date']), 0, 10)) : '';
            $lines[] = [
                'item_name' => trim(strtr($heading, [':date' => $date, ':number' => strval($delivery['number'] ?? '')])),
                'line_type' => 'text',
                'quantity' => null,
                'unit_price' => null,
                // a line of text has no amount and no tax rate (none on the PDF)
                'tax_rate' => null,
            ];
            foreach ($delivery['lines'] as $line) {
                unset($line['id'], $line['sort_no']);
                $lines[] = $line;
            }
        }

        return $lines;
    }
}
