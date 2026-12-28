<?php

namespace App\Plugins\ExmentExpense;

use Exceedone\Exment\Model\CustomTable;
use Exceedone\Exment\Model\CustomValue;
use Exceedone\Exment\Model\System;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Document\Properties;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Shared\Date;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

/**
 * The Excel of one claim: the form resources/template.xlsx, filled at the cells resources/template.json gives
 * (Excelの出力). Its texts are the ones of the form, in Japanese whatever the language of the person.
 * Another form takes its place as these two files: nothing changes here.
 */
class Excel
{
    protected const FORM = __DIR__ . '/resources/template';

    /** @var array<string, mixed>|null */
    protected static ?array $form = null;

    /**
     * Where the values go in the form, how many lines it has, and how many of them a page.
     *
     * @return array<string, mixed>
     */
    public static function form(): array
    {
        return static::$form ??= (array)json_decode(strval(file_get_contents(static::FORM . '.json')), true);
    }

    /**
     * @return array{0: string, 1: string} the name of the file and its contents
     * @throws \Illuminate\Validation\ValidationException more lines than the form has: never a file with some of them left out
     */
    public static function make(CustomValue $claim, string $baseUrl): array
    {
        $data = Claims::toArray($claim, $baseUrl);
        Claims::checkRowsMax(count($data['rows']));
        $form = static::form();
        $book = IOFactory::load(static::FORM . '.xlsx');
        $sheet = $book->getSheet(0);
        $month = str_replace('-', '', $data['month']);

        $approver = $data['status']['kind'] === 'done' ? $data['approver'] : ['name' => '', 'date' => null];
        foreach ([
            'company' => static::company(),
            'user' => $data['user'],
            'apply_date' => static::day($data['apply_date']),
            'approver' => $approver['name'] === '' ? '' : $approver['name'] . '（' . str_replace('-', '/', strval($approver['date'])) . '）',
            'note' => $data['note'] === '' ? '備考：' : "備考：\n" . $data['note'],
        ] as $name => $value) {
            static::put($sheet, $form['cells'][$name] ?? null, $value);
        }
        if (isset($form['cells']['note'])) {
            static::fit($sheet, $form['cells']['note'], static::room($sheet, $form['cells']['note']));
        }

        $items = static::items($book, $form['items'] ?? []);
        $room = static::room($sheet, $form['columns']['content'] . $form['first_row']);
        for ($n = 0; $n < $form['lines']; $n++) {
            $r = $form['first_row'] + $n;
            // a line the claim does not have is empty, whatever the form has there (a date that follows the one above)
            $row = $data['rows'][$n] ?? null;
            $values = is_null($row) ? [] : static::values($row, $items);
            foreach ($form['columns'] as $name => $column) {
                // the 科目 is a formula of the form: a text takes its place only where the formula finds none. The one of 有・無 stays
                // on the lines that are left, for somebody who goes on in the file
                if (!in_array($name, ['account_name', 'invoice'], true) || isset($values[$name])) {
                    static::put($sheet, $column . $r, $values[$name] ?? null);
                }
            }
            static::fit($sheet, $form['columns']['content'] . $r, $room);
            if (isset($values['receipt'], $form['columns']['receipt'])) {
                $cell = $form['columns']['receipt'] . $r;
                $sheet->getCell($cell)->getHyperlink()->setUrl(url_join($baseUrl, 'claim', $data['id'], 'receipts', $row['id']));
                $sheet->getStyle($cell)->getFont()->setUnderline(true)->getColor()->setRGB('0563C1');
            }
        }
        // the pages without lines stay in the sheet, folded away: the formulas are the ones of the form
        $page = $form['lines_of_a_page'];
        $end = $form['first_row'] + $form['lines'];
        $empty = $form['first_row'] + max(1, intval(ceil(count($data['rows']) / $page))) * $page;
        for ($r = $empty; $r < $end; $r++) {
            $sheet->getRowDimension($r)->setVisible(false);
        }
        // a break inside or before the folded lines would print empty pages
        for ($r = $empty - 1; $r < $end - 1; $r += $page) {
            $sheet->setBreak("A$r", Worksheet::BREAK_NONE);
        }

        $sheet->setTitle($month);
        $book->setActiveSheetIndex(0);
        $user = preg_replace('/[\\\\\/:*?"<>|\s　]+/u', '', $data['user']);
        // the second claim of a month 「2026年11月分（2）」 is another file
        $number = preg_match('/（(\d+)）$/u', $data['title'], $match) ? '_' . $match[1] : '';
        $name = "経費精算インボイス_{$month}_{$user}{$number}";
        // a form keeps the names of the people who made it: the file has the one of its claim
        $book->setProperties((new Properties())->setCreator($data['user'])->setLastModifiedBy($data['user'])->setTitle($name));

        // in memory: on a web server PHP may have no temporary folder it can write to (Apache CGI on Windows)
        $stream = fopen('php://memory', 'w+b');
        try {
            // the formulas are worked out here too, for a viewer that does not calculate
            IOFactory::createWriter($book, 'Xlsx')->save($stream);
            $content = strval(stream_get_contents($stream, -1, 0));
        } finally {
            fclose($stream);
            $book->disconnectWorksheets();
        }
        return [$name . '.xlsx', $content];
    }

    /**
     * What a line of the form gets, by the names of template.json.
     *
     * @param array<int, array<string, mixed>> $items the ones the form finds by their number
     * @return array<string, mixed>
     */
    protected static function values(array $row, array $items): array
    {
        $no = $row['account_no'] ?? $row['gone']['no'] ?? null;
        return [
            'use_date' => static::day($row['use_date']),
            'account_no' => $no,
            // a line made before the plugin has a 科目 and no number
            'account_name' => $row['gone']['name'] ?? ($row['old_account'] !== '' ? $row['old_account'] : (is_null($no) || isset($items[$no]) ? null : Items::all()[$no]['name'])),
            'project' => $row['project'],
            'content' => static::content($row),
            'amount' => $row['amount'],
            // the formulas of the form take any text here for an invoice
            'invoice_no' => Claims::isInvoiceNo($row['invoice_no']) ? $row['invoice_no'] : null,
            // the line counts as one with an invoice: as on the screen, by インボイス不要 of 経費項目
            'invoice' => is_null($row['amount']) ? null : (Claims::isInvoiceNo($row['invoice_no']) || Claims::isFree($row) ? '有' : '無'),
            'receipt' => is_null($row['receipt']) ? null : '開く',
            'tax_rate' => $row['tax_rate'],
        ];
    }

    /**
     * The payee and 軽減8% go with the content, unless they are written there already: the form has no cell for them
     * (V, 税率, is a hidden helper of the form).
     */
    protected static function content(array $row): string
    {
        $content = $row['content'];
        if ($row['payee'] !== '' && mb_strpos($content, $row['payee']) === false) {
            $content .= ($content === '' ? '' : '　') . $row['payee'];
        }
        if ($row['tax_rate'] === '8' && mb_strpos($content, '軽減') === false) {
            $content .= '（軽減8%）';
        }
        return $content;
    }

    /**
     * The sheet 経費項目 of the form, from the table: the formulas of 科目 look the number up there.
     *
     * @param array<string, mixed> $place
     * @return array<int, array<string, mixed>> the items that are in it: the formulas read a fixed number of its lines
     */
    protected static function items(Spreadsheet $book, array $place): array
    {
        $sheet = $book->getSheetByName($place['sheet'] ?? '');
        if (is_null($sheet)) {
            return [];
        }
        $items = array_slice(Items::all(), 0, $place['last_row'] - $place['first_row'] + 1, true);
        $rows = array_values($items);
        for ($r = $place['first_row']; $r <= $place['last_row']; $r++) {
            $item = $rows[$r - $place['first_row']] ?? null;
            static::put($sheet, $place['no'] . $r, $item['no'] ?? null);
            static::put($sheet, $place['name'] . $r, $item['name'] ?? null);
        }
        return $items;
    }

    protected static function company(): string
    {
        $table = CustomTable::getEloquent('base_info');
        $row = $table ? $table->getValueModel()->query()->first() : null;
        return strval(($row ? $row->getValue('company_name') : null) ?: System::site_name());
    }

    /** A text is written as a text, always: a content that begins with "=" is not a formula. No cell: the form has none for it. */
    protected static function put(Worksheet $sheet, ?string $cell, string|int|float|null $value): void
    {
        if (is_null($cell)) {
            return;
        }
        $empty = is_null($value) || $value === '';
        $sheet->setCellValueExplicit($cell, $empty ? null : $value, $empty ? DataType::TYPE_NULL : (is_string($value) ? DataType::TYPE_STRING : DataType::TYPE_NUMERIC));
    }

    /**
     * The row of a long text gets higher: Excel does not show what a row has no room for, on paper neither, and the payee and
     * 軽減8% are at the end of it. (Excel does this by itself, but not for cells that are merged.)
     */
    protected static function fit(Worksheet $sheet, string $cell, float $room): void
    {
        $lines = 0;
        foreach (explode("\n", strval($sheet->getCell($cell)->getValue())) as $text) {
            // 全角 takes two, 「→」 too (mb_strwidth() counts it as one)
            $width = 2 * mb_strlen($text) - preg_match_all('/[ -~｡-ﾟ]/u', $text);
            $lines += max(1, intval(ceil($width / $room)));
        }
        $height = $lines * $sheet->getStyle($cell)->getFont()->getSize() * 4 / 3;
        $row = $sheet->getRowDimension(Coordinate::coordinateFromString($cell)[1]);
        if ($lines > 1 && $height > $row->getRowHeight()) {
            $row->setRowHeight(min(409, $height)); // the highest Excel knows
        }
    }

    /** How many 半角 letters a line of a cell has room for, together with the cells it is merged with. */
    protected static function room(Worksheet $sheet, string $cell): float
    {
        [$from, $to] = Coordinate::rangeBoundaries($sheet->getCell($cell)->getMergeRange() ?: $cell);
        $width = 0;
        for ($column = $from[0]; $column <= $to[0]; $column++) {
            $width += $sheet->getColumnDimensionByColumn($column)->getWidth();
        }
        // a width is counted in figures of 11 points. A quarter less: Excel does not fill a line to its end
        return $width * 11 / $sheet->getStyle($cell)->getFont()->getSize() * 0.75;
    }

    /** A date as Excel counts it. */
    protected static function day(?string $date): float|int|null
    {
        return $date ? Date::PHPToExcel(new \DateTime($date)) : null;
    }
}
