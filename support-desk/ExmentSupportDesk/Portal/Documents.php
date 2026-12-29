<?php

namespace App\Plugins\ExmentSupportDesk\Portal;

use App\Plugins\ExmentSupportDesk\Its;
use Carbon\Carbon;
use Exceedone\Exment\Model\CustomValue;

/**
 * The PDFs: quote, order sheet, delivery note, invoice and licence certificate. Drawn from the
 * record each time, and not kept. The issuer is the one of Exment's document settings
 * (発行元の設定), else the one of this plugin's settings.
 */
class Documents
{
    /** document => [title, column of the number, column of the date] */
    const QUOTE_DOCS = [
        'quote' => ['御見積書', 'quote_no', 'quote_date'],
        'order' => ['注文書', 'order_no', 'order_date'],
        'delivery' => ['納品書', 'delivery_no', 'delivery_date'],
        'invoice' => ['請求書', 'invoice_no', 'invoice_date'],
    ];
    const LICENSE = 'license';

    /** @return array{name: string, address: string, tel: string, fax: string, url: string, registration: string, bank: string} */
    public static function issuer(): array
    {
        $class = '\\Exceedone\\Exment\\Model\\DocumentIssuer';
        if (class_exists($class) && hasTable('document_issuers') && ($i = $class::findByCode(null)) !== null) {
            return ['name' => strval($i->name), 'address' => trim(($i->postal_code ? '〒' . $i->postal_code . "\n" : '') . $i->address),
                'tel' => strval($i->tel), 'fax' => strval($i->fax), 'url' => strval(Its::setting('issuer_url', '')), 'registration' => strval($i->registration_number), 'bank' => strval($i->bank_account)];
        }

        return ['name' => strval(Its::setting('issuer_name', '')), 'address' => strval(Its::setting('issuer_address', '')), 'tel' => strval(Its::setting('issuer_tel', '')), 'fax' => '',
            'url' => strval(Its::setting('issuer_url', '')), 'registration' => strval(Its::setting('issuer_registration', '')), 'bank' => strval(Its::setting('issuer_bank', ''))];
    }

    /** The logo (logoFile) or the seal (sealFile) of the issuer in Exment's document settings, else ''. */
    protected static function image(string $which): string
    {
        $class = '\\Exceedone\\Exment\\Model\\DocumentIssuer';
        try {
            $issuer = class_exists($class) && hasTable('document_issuers') ? $class::findByCode(null) : null;
            $file = isset($issuer) ? $issuer->{$which}() : null;

            return isset($file) ? strval(\Illuminate\Support\Facades\Storage::disk(config('admin.upload.disk'))->get($file->path)) : '';
        } catch (\Throwable $e) {
            \Log::warning('ExmentSupportDesk image: ' . $e->getMessage());

            return '';
        }
    }

    /** The documents of the record that bear the seal. @return array<int, string> */
    public static function seals(CustomValue $row): array
    {
        return array_values(array_intersect(['quote', 'delivery', 'invoice'], explode(',', strval(array_get($row->value, 'seals')))));
    }

    /** Whether the seal is printed: an agent who may use it put it on, or the public page did (PortalController::makeQuote). */
    protected static function sealed(CustomValue $row, string $doc): bool
    {
        return in_array($doc, static::seals($row), true);
    }

    public static function hasSeal(): bool
    {
        return static::image('sealFile') !== '';
    }

    /** Whether the login user may use the seal: the rule of Exment's document settings (administrators, and the role groups named there). */
    public static function maySeal(CustomValue $row): bool
    {
        $issuer = '\\Exceedone\\Exment\\Model\\DocumentIssuer';
        $context = '\\Exceedone\\Exment\\Services\\Document\\ExmentDocumentContext';
        if (!class_exists($issuer) || !class_exists($context) || !hasTable('document_issuers') || ($i = $issuer::findByCode(null)) === null) {
            return false;
        }

        return (new $context($row, \Exment::user()))->maySeal($i);
    }

    /** What the issuer lacks for a document (keys of issuer()). */
    public static function lacks(string $doc): array
    {
        $issuer = static::issuer();

        return array_values(array_filter($doc === 'invoice' ? ['name', 'address', 'registration', 'bank'] : ['name', 'address'], function ($key) use ($issuer) {
            return $issuer[$key] === '';
        }));
    }

    /** Whether the document of the record can be drawn now. */
    public static function drawable(CustomValue $row, string $doc): bool
    {
        if ($doc === static::LICENSE) {
            return array_get($row->value, 'status') === 'issued' && strval(array_get($row->value, 'license_key')) !== '';
        }

        return isset(static::QUOTE_DOCS[$doc]) && strval(array_get($row->value, static::QUOTE_DOCS[$doc][1])) !== '' && ProductSpec::priced(Store::lines($row));
    }

    public static function fileName(CustomValue $row, string $doc): string
    {
        [$title, $column] = $doc === static::LICENSE ? ['ライセンス証書', 'license_no'] : static::QUOTE_DOCS[$doc];

        return $title . '_' . preg_replace('/[^A-Za-z0-9_-]/', '', strval(array_get($row->value, $column))) . '.pdf';
    }

    public static function response(CustomValue $row, string $doc)
    {
        $name = static::fileName($row, $doc);

        return response(static::pdf($row, $doc), 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'attachment; filename="' . $doc . '.pdf"; filename*=UTF-8\'\'' . rawurlencode($name),
            'Cache-Control' => 'no-store, private',
            'X-Content-Type-Options' => 'nosniff',
            'X-Robots-Tag' => 'noindex, nofollow',
            'Referrer-Policy' => 'no-referrer',
        ]);
    }

    public static function pdf(CustomValue $row, string $doc): string
    {
        $pdf = new \TCPDF('P', 'mm', 'A4', true, 'UTF-8', false);
        $pdf->SetCreator('Exment');
        $pdf->SetTitle(static::fileName($row, $doc));
        // no line of the library at the foot of a paper for a customer
        \Closure::bind(function () {
            $this->tcpdflink = false;
        }, $pdf, \TCPDF::class)();
        $pdf->setPrintHeader(false);
        $pdf->setPrintFooter(false);
        $pdf->SetMargins(18, 18, 18);
        $pdf->SetAutoPageBreak(true, 16);
        $pdf->setFontSubsetting(true);
        [$font, $file] = static::font();
        if ($file !== '') {
            foreach (['B', 'I', 'BI'] as $style) {
                $pdf->AddFont($font, $style, $file);
            }
        }
        $pdf->SetFont($font, '', 10, $file);
        if ($doc !== static::LICENSE) {
            static::drawPaper($pdf, $row, $doc, $font);

            return strval($pdf->Output('', 'S'));
        }
        $pdf->AddPage();
        if (($logo = static::image('logoFile')) !== '') {
            try {
                $pdf->Image('@' . $logo, 18, 14, 30, 0, '', '', '', false, 300, '', false, false, 0, 'LT');
            } catch (\Throwable $e) {
                \Log::warning('ExmentSupportDesk logo: ' . $e->getMessage());
            }
            $pdf->SetXY(18, 18);
        }
        $pdf->writeHTML(static::licenseHtml($row), true, false, true, false, '');

        return strval($pdf->Output('', 'S'));
    }

    /** Whether the PDFs carry their font. Without one, a viewer that lacks Japanese fonts shows no text. */
    public static function embedsFont(): bool
    {
        return static::font()[1] !== '';
    }

    /** The Japanese font set for Exment's documents (EXMENT_DOCUMENT_FONT_FILE_JA), else a name the viewer has to know. @return array{0: string, 1: string} */
    protected static function font(): array
    {
        $printer = '\\Exceedone\\Exment\\Services\\Document\\DocumentPrinter';
        $file = class_exists($printer) && method_exists($printer, 'fontFile') ? strval($printer::fontFile('ja')) : '';
        if ($file !== '' && is_file($file)) {
            try {
                $dir = storage_path('app/document_fonts');
                if (!is_dir($dir)) {
                    @mkdir($dir, 0775, true);
                }
                $name = \TCPDF_FONTS::addTTFfont($file, 'TrueTypeUnicode', '', 32, $dir . '/');
                if ($name) {
                    return [$name, $dir . '/' . $name . '.php'];
                }
            } catch (\Throwable $e) {
                \Log::warning('ExmentSupportDesk document font: ' . $e->getMessage());
            }
        }

        return ['kozgopromedium', ''];
    }

    protected static function e($value): string
    {
        return nl2br(htmlspecialchars(strval($value), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'), false);
    }

    protected static function date($value): string
    {
        return empty($value) ? '' : Carbon::parse($value)->format('Y年n月j日');
    }

    protected static function yen($value): string
    {
        return (intval($value) < 0 ? '-' : '') . '¥' . number_format(abs(intval($value)));
    }

    /**
     * The quote, the order sheet, the delivery note and the invoice, laid out as the paper ones the
     * company sends: 18 lines a page, the amounts and the notes on the last.
     */
    protected static function drawPaper(\TCPDF $pdf, CustomValue $row, string $doc, string $font): void
    {
        $v = (array) $row->value;
        $issuer = static::issuer();
        $lines = Store::lines($row);
        $sum = ProductSpec::totals($lines);
        [, $noColumn, $dateColumn] = static::QUOTE_DOCS[$doc];
        $paper = [
            'quote' => ['見 積 番 号：', '御　　見　　積　　書', ['いつも格別のお引立てを賜り誠にありがとうございます。', '下記の通り御見積り申し上げます。'], '御見積金額（消費税込）'],
            'order' => ['注 文 番 号：', '注　　　文　　　書', ['下記の通り注文いたしますので宜しくお願いいたします。'], '注文金額（消費税込）'],
            'delivery' => ['納 品 番 号：', '納　　　品　　　書', ['いつも格別のお引立てを賜り誠にありがとうございます。', '下記の通り納品致します。宜しくご査収ください。'], '納　　品　　日'],
            'invoice' => ['請 求 番 号：', '御　　請　　求　　書', ['いつも格別のお引立てを賜り誠にありがとうございます。', '下記の通り御請求申し上げます。', '指定口座番号へお振込みをお願いいたします。', 'お手数ですが振込手数料は貴社負担願います。'], ''],
        ][$doc];
        $seal = static::sealed($row, $doc) ? static::image('sealFile') : '';
        $left = 22;
        $width = 166;
        $right = 114.5;
        $pdf->SetAutoPageBreak(false);
        $pdf->setCellPaddings(0.8, 0, 0.8, 0);
        // a text in a box: it gets smaller rather than leave the box. Only a name may take two lines; an amount never does
        $text = function ($x, $y, $w, $h, $value, $size = 10, $align = 'L', $style = '', $head = false, $wrap = false) use ($pdf, $font) {
            $pdf->SetFont($font, $style, $size);
            while (!$wrap && $size > 4 && $pdf->GetStringWidth(strval($value)) > $w - 1.8) {
                $size -= 0.25;
                $pdf->SetFont($font, $style, $size);
            }
            $pdf->SetFillColor(0, 0, 128);
            $pdf->SetTextColor($head ? 255 : 0);
            // one font file has one weight: bold is the same letters with a line around them
            $pdf->SetDrawColor($head ? 255 : 0);
            $pdf->setTextRenderingMode($style === 'B' ? 0.25 : 0, true, false);
            $pdf->MultiCell($w, $h, strval($value), 0, $align, $head, 0, $x, $y, true, 0, false, true, $h, 'M', true);
            $pdf->setTextRenderingMode(0, true, false);
        };
        $line = function ($x1, $y1, $x2, $y2, $thick = 0.7) use ($pdf) {
            $pdf->Line($x1, $y1, $x2, $y2, ['width' => $thick, 'color' => [0, 0, 0]]);
        };
        $box = function ($x, $y, $w, $h) use ($pdf) {
            $pdf->Rect($x, $y, $w, $h, 'D', ['all' => ['width' => 0.7, 'color' => [0, 0, 0]]]);
        };

        // who writes to whom: an order goes from the customer to us
        $company = strval($v['company'] ?? '');
        $customer = $company !== '' ? $company : strval($v['person'] ?? '');
        $to = $doc === 'order' ? $issuer['name'] . '　御中' : $customer . ($company !== '' ? '　御中' : '　様');
        $from = $doc === 'order' ? $customer : $issuer['name'];
        $address = $doc === 'order' ? (!empty($v['zip']) ? '〒' . $v['zip'] . "\n" : '') . strval($v['address'] ?? '') : $issuer['address'];
        $tel = $doc === 'order' ? strval($v['tel'] ?? '') : $issuer['tel'];
        $facts = array_slice(preg_split('/\r\n|\r|\n/', trim($address)) ?: [], 0, 3);
        $facts[] = ($tel !== '' ? 'TEL：' . $tel : '') . ($doc !== 'order' && $issuer['fax'] !== '' ? '　FAX：' . $issuer['fax'] : '');
        if ($doc === 'invoice') {
            if ($issuer['registration'] !== '') {
                array_unshift($facts, '登録番号：' . $issuer['registration']);
            }
            foreach (array_slice(array_values(array_filter(array_map('trim', preg_split('/\r\n|\r|\n/', $issuer['bank']) ?: []))), 0, 3) as $i => $bank) {
                $facts[] = ($i === 0 ? '振 込 先：' : '　　　　　') . $bank;
            }
            $facts[] = 'お支払期日：' . static::date($v['due_date'] ?? '');
        }
        $facts = array_values(array_filter($facts, function ($f) {
            return trim($f) !== '';
        }));

        $subject = strval($lines[0]['name'] ?? '') . (count($lines) > 1 ? '　他' . (count($lines) - 1) . '件' : '');
        $valid = '';
        if ($doc === 'quote' && !empty($v['valid_until'])) {
            $until = $v['valid_until'];
            $days = !empty($v['quote_date']) ? (int) round(Carbon::parse($v['quote_date'])->startOfDay()->diffInDays(Carbon::parse($until)->startOfDay(), false)) : 0;
            $valid = 'お見積り有効期限：' . ($days > 0 ? $days . '日間（' . static::date($until) . 'まで）' : static::date($until));
        }
        // the day of an order is written by the customer
        $date = $doc === 'order' ? '　　　年　　月　　日' : static::date($v[$dateColumn] ?? '');
        $columns = $doc === 'invoice'
            ? [['見積書番号', 24.5, 'C'], ['品　番・品　名', 55.6, 'L'], ['数量', 11.2, 'C'], ['単位', 14, 'C'], ['販売単価', 20.1, 'R'], ['金　額', 20.1, 'R'], ['備　考', 20.5, 'C']]
            : [['品　番・品　名', 60, 'L'], ['数量', 11.2, 'C'], ['単位', 14, 'C'], ['標準単価', 20.1, 'R'], ['販売単価', 20.1, 'R'], ['金　額', 20.1, 'R'], ['備　考', 20.5, 'C']];
        $pages = array_chunk($lines, 18);

        foreach ($pages as $n => $part) {
            $pdf->AddPage();
            $text(144, 13, 22, 4.5, $paper[0], 9, 'R');
            $text(166, 13, 22, 4.5, $v[$noColumn] ?? '', 9);
            $text(144, 17.5, 22, 4.5, '作　成　日：', 9, 'R');
            $text(166, 17.5, 22, 4.5, $date, 9);
            $text($right, 24, 73.5, 9, $paper[1], 18, 'C', 'B', true);
            // under the letters, so that they can still be read
            if ($seal !== '') {
                try {
                    $pdf->Image('@' . $seal, 170.5, 35, 17, 17, '', '', '', true, 300, '', false, false, 0, 'CM');
                } catch (\Throwable $e) {
                    \Log::warning('ExmentSupportDesk seal: ' . $e->getMessage());
                }
            }

            $text($left, 36, 78, 7, $to, 13, 'L', 'B', false, true);
            $line($left, 43.2, $left + 78, 43.2);
            foreach ($paper[2] as $i => $lead) {
                $text($left, 44 + ($doc === 'invoice' ? 5 : 0) + 5 * $i, 78, 5, $lead, 9.5);
            }
            $text($right, 36, 73.5, 7, $from, 13, 'L', 'B', false, true);
            $step = $doc === 'invoice' ? 4.4 : 4.8;
            foreach ($facts as $i => $fact) {
                $text($right, 44 + $step * $i, 73.5, $step, $fact, $doc === 'invoice' ? 9.5 : 10);
            }

            if ($doc === 'invoice') {
                $top = 98;
                $x = $left;
                foreach ([['繰越金額', '', 31], ['今回御買上金額', static::yen($sum['subtotal']), 30], ['消費税額', static::yen($sum['tax']), 30], ['税込御買上金額', static::yen($sum['total']), 31], ['御請求金額', static::yen($sum['total']), 41.5]] as $i => [$title, $amount, $w]) {
                    $x = $i === 4 ? $left + 124.5 : $x;
                    $text($x, 82, $w, 5.2, $title, 10, 'C', '', true);
                    $text($x, 87.2, $w, 7.3, $amount, 12, 'C');
                    if ($i > 0 && $i < 4) {
                        $line($x, 82, $x, 94.5, 0.35);
                    }
                    $x += $w;
                }
                $box($left, 82, 122, 12.5);
                $box($left + 124.5, 82, 41.5, 12.5);
            } else {
                $top = 91;
                $text($left, 57, 13, 5.5, '件名：', 9.5);
                $text($left + 13, 57, 65, 5.5, $subject, 9.5, 'L', '', false, true);
                $line($left, 63, $left + 78, 63);
                $line($left, 71, $left + 78, 71);
                $text($left, 76, 78, 6, $valid, 10);
                $text($right, 71, 73.5, 5.5, $paper[3], 10, 'C', '', true);
                $text($right, 76.5, 73.5, 10.5, $doc === 'delivery' ? $date : static::yen($sum['total']), 16, 'C');
                $box($right, 71, 73.5, 16);
            }

            // the table: the empty lines are drawn too, as on the paper
            $x = $left;
            foreach ($columns as $i => [$title, $w, $align]) {
                $text($x, $top, $w, 7.2, $title, 10, 'C', '', true);
                foreach ($part as $k => $l) {
                    $cell = [$l['name'] ?? '', number_format(intval($l['quantity'] ?? 0)), $l['unit'] ?? '', static::yen($l['list_price'] ?? $l['unit_price']), static::yen($l['unit_price']),
                        static::yen(intval($l['quantity'] ?? 0) * intval($l['unit_price'])), $l['note'] ?? ''];
                    if ($doc === 'invoice') {
                        // the number of the quote in place of the list price
                        unset($cell[3]);
                        array_unshift($cell, $v['quote_no'] ?? '');
                    }
                    $text($x, $top + 7.2 + 6.5 * $k, $w, 6.5, array_values($cell)[$i], 9, $align, '', false, $align === 'L');
                }
                if ($i > 0) {
                    $line($x, $top, $x, $top + 7.2 + 6.5 * 18, 0.35);
                }
                $x += $w;
            }
            for ($k = 0; $k < 18; $k++) {
                $line($left, $top + 7.2 + 6.5 * $k, $left + $width, $top + 7.2 + 6.5 * $k, 0.35);
            }
            $box($left, $top, $width, 7.2 + 6.5 * 18);
            $y = $top + 7.2 + 6.5 * 18;
            if (count($pages) > 1) {
                $text($left, 287, $width, 4, ($n + 1) . ' / ' . count($pages), 8, 'C');
            }
            if ($n < count($pages) - 1) {
                $text($left, $y + 1, $width, 5, '次のページに続きます。', 9, 'R');
                continue;
            }

            $rows = [['小　　　　　計', $sum['subtotal']]];
            foreach ($sum['rates'] as $rate => $r) {
                // an invoice names the rate and what it is of (a qualified invoice has to)
                $rows[] = ['消　　費　　税' . ($doc === 'invoice' || count($sum['rates']) > 1 || $rate !== 10 ? '（' . $rate . '%対象 ' . static::yen($r['base']) . '）' : ''), $r['tax']];
            }
            $rows[] = ['合　　　　　計', $sum['total']];
            foreach ($rows as [$title, $amount]) {
                $text($left, $y, 125.4, 6.5, $title, 10, 'C', '', true);
                $text($left + 125.4, $y, 20.1, 6.5, static::yen($amount), 9, 'R');
                $line($left + 145.5, $y, $left + 145.5, $y + 6.5, 0.35);
                $box($left, $y, $width, 6.5);
                $y += 7.5;
            }

            $y += 1.5;
            $bottom = 286;
            $box($left, $y, $width, $bottom - $y);
            $text($left + 2, $y + 1, 14, 4.5, '備考：', 9.5);
            if ($doc === 'order') {
                $text($left + 16, $y + 1, 120, 4.5, '見積番号　' . strval($v['quote_no'] ?? ''), 9.5);
                continue;
            }
            $who = array_filter(['会社名' => $company, '部署名' => $v['department'] ?? '', 'ご担当者氏名' => !empty($v['person']) ? $v['person'] . '　様' : '',
                '住所' => trim((!empty($v['zip']) ? '〒' . $v['zip'] . ' ' : '') . ($v['address'] ?? '')), '電話番号' => $v['tel'] ?? '', 'メールアドレス' => $v['email'] ?? ''], 'strlen');
            $text($left + 16, $y + 1, 60, 4.5, 'お客様情報', 9.5);
            $y += 5.5;
            foreach ($who as $label => $value) {
                $text($left + 2, $y, 28, 4.1, $label . '：', 9, 'R');
                $text($left + 30, $y, 134, 4.1, preg_replace('/\s+/u', ' ', strval($value)), 9);
                $y += 4.1;
            }
            $note = trim(strval($v['doc_note'] ?? ''));
            if ($note !== '') {
                $pdf->SetFont($font, '', 9);
                $pdf->SetTextColor(0);
                if ($pdf->getStringHeight($width - 6, $note) <= $bottom - $y - 1) {
                    $pdf->MultiCell($width - 6, 0, $note, 0, 'L', false, 1, $left + 3, $y + 0.5);
                } else {
                    // more than the box takes: a page of its own
                    $text($left + 2, min($y, $bottom - 4.6), $width - 4, 4.1, '※ 備考の続きは次のページをご覧ください。', 9);
                    $pdf->SetAutoPageBreak(true, 16);
                    $pdf->AddPage();
                    $pdf->SetFont($font, '', 10);
                    $pdf->MultiCell($width, 0, '備考（' . ($v[$noColumn] ?? '') . "）\n\n" . $note, 0, 'L', false, 1, $left, 18);
                }
            }
        }
    }

    /** The product of a licence with the name of its edition. */
    public static function productName(CustomValue $row): string
    {
        $product = Store::find(Its::T_PRODUCT, array_get($row->value, 'product') ?? '');
        $p = isset($product) ? (array) $product->value : [];
        $name = strval($p['name'] ?? '');
        foreach (ProductSpec::editions($p['editions'] ?? '') as $e) {
            if ($e['key'] === strval(array_get($row->value, 'edition') ?? '')) {
                $name .= ' ' . $e['name'];
            }
        }

        return $name;
    }

    /** The certificate, laid out as the paper one the company sends. */
    protected static function licenseHtml(CustomValue $row): string
    {
        $v = (array) $row->value;
        $issuer = static::issuer();
        $product = Store::find(Its::T_PRODUCT, $v['product'] ?? '');
        $p = isset($product) ? (array) $product->value : [];
        $name = static::productName($row);
        $trial = ($v['kind'] ?? '') === 'trial';
        $rows = [
            'お客様番号' => $v['customer_no'] ?? '',
            '会社名' => $v['company'] ?? '',
            '部署名' => $v['department'] ?? '',
            'ご担当者氏名' => ($v['person'] ?? '') !== '' ? $v['person'] . '　様' : '',
            '住所' => trim((!empty($v['zip']) ? '〒' . $v['zip'] . ' ' : '') . ($v['address'] ?? '')),
            '電話番号' => $v['tel'] ?? '',
            'FAX番号' => $v['fax'] ?? '',
            'メールアドレス' => $v['email'] ?? '',
            '製品名' => $name . ($trial ? '　トライアル' : ''),
            'ライセンス数' => $v['quantity'] ?? 1,
            $trial ? 'トライアルキー' : 'ライセンスキー' => $v['license_key'] ?? '',
        ];
        if (!$trial) {
            $rows['発行年月日'] = static::date($v['issued_on'] ?? '');
        }
        if (!empty($v['expires_on'])) {
            $rows['有効期限'] = static::date($v['expires_on']) . 'まで';
        }
        if (!empty($p['url'])) {
            $rows['製品URL'] = $p['url'];
        }

        $html = '<div style="text-align:center;font-size:15pt"><b>ライセンス証書</b></div><br>'
            . '下記の通り' . ($trial ? 'トライアルキー' : 'ライセンス') . 'を発行致します。'
            . (!empty($p['url']) ? '<br>本製品に関する情報は、製品URLにて提供致しておりますのでご活用ください。' : '')
            . '<br><br>【ライセンス情報】<br><table cellpadding="5">';
        foreach ($rows as $label => $value) {
            $html .= '<tr><td width="22%" style="border:1px solid #000">' . $label . '</td><td width="78%" style="border:1px solid #000">' . static::e($value) . '</td></tr>';
        }
        $html .= '</table>' . static::conditionsHtml(strval($p['conditions'] ?? ''));

        return $html . '<br><br>【お問い合わせ先】<br>' . static::e($issuer['name']) . ($issuer['tel'] !== '' ? '<br>TEL : ' . static::e($issuer['tel']) : '')
            . ($issuer['url'] !== '' ? '<br>URL : ' . static::e($issuer['url']) : '');
    }

    /** The conditions of the product: a table from the lines "a,b,c", and the notes that start with ※. */
    protected static function conditionsHtml(string $text): string
    {
        $table = $notes = [];
        foreach (preg_split('/\r\n|\r|\n/', trim($text)) ?: [] as $line) {
            if (mb_substr(trim($line), 0, 1) === '※') {
                $notes[] = trim($line);
            } elseif (trim($line) !== '') {
                $table[] = array_map('trim', explode(',', $line));
            }
        }
        if ($table === [] && $notes === []) {
            return '';
        }
        $html = '<br><br>【製品個別条件】<br>製品個別の使用条件などは以下のとおりです。';
        if ($table !== []) {
            $columns = max(array_map('count', $table));
            $width = round(100 / $columns, 2);
            $html .= '<br><table cellpadding="5" nobr="true">';
            foreach ($table as $cells) {
                $html .= '<tr>';
                for ($i = 0; $i < $columns; $i++) {
                    $html .= '<td width="' . $width . '%" style="border:1px solid #000;text-align:center">' . static::e($cells[$i] ?? '') . '</td>';
                }
                $html .= '</tr>';
            }
            $html .= '</table>';
        }

        return $html . implode('', array_map(function ($note) {
            return '<br>' . static::e($note);
        }, $notes));
    }
}
