<?php

namespace App\Plugins\ExmentSupportDesk\Portal;

/**
 * A CSV of a distributor read into contracts (plain data, no Exment).
 *
 * The billing CSV of iKAZUCHI (雷) has a row for each usage line: status, billing date,
 * customer ("<code> <name>"), usage no., subtotal, contract no., order no. It has neither the
 * product nor the term of the contract, so those stay as a person wrote them. A CSV that
 * does have them (the columns below) fills them in.
 */
class MaintenanceCsv
{
    const MAX_ROWS = 10000;

    const COLUMNS = [
        'contract_no' => ['契約', '契約番号', '契約ID', 'サブスクリプションID'],
        'customer' => ['顧客', '顧客名', '会社名', 'エンドユーザー'],
        'billed_on' => ['請求日'],
        'amount' => ['小計', '金額'],
        'plan' => ['商品名', '製品名', 'サービス名', 'プラン'],
        'start_on' => ['契約開始日', '利用開始日', '開始日'],
        'end_on' => ['契約終了日', '契約満了日', '終了日', '満了日', '次回更新日'],
        'quantity' => ['数量', 'ライセンス数'],
    ];

    /**
     * @return array{contracts: array<int, array<string, mixed>>, rows: int, skipped: int, columns: array<int, string>}
     * @throws \InvalidArgumentException the file cannot be used (code: encoding | columns)
     */
    public static function read(string $content): array
    {
        $content = preg_replace('/^\xEF\xBB\xBF/', '', $content);
        if (!mb_check_encoding($content, 'UTF-8')) {
            if (!mb_check_encoding($content, 'SJIS-win')) {
                throw new \InvalidArgumentException('encoding');
            }
            $content = mb_convert_encoding($content, 'UTF-8', 'SJIS-win');
        }
        $stream = fopen('php://temp', 'r+');
        fwrite($stream, $content);
        rewind($stream);
        $header = array_map('trim', array_map('strval', fgetcsv($stream, 0, ',', '"', '') ?: []));
        $at = [];
        foreach (static::COLUMNS as $key => $names) {
            foreach ($names as $name) {
                $i = array_search($name, $header, true);
                if ($i !== false) {
                    $at[$key] = $i;
                    break;
                }
            }
        }
        if (!isset($at['contract_no'], $at['customer'])) {
            fclose($stream);
            throw new \InvalidArgumentException('columns');
        }

        $contracts = [];
        $rows = $skipped = 0;
        while (($cells = fgetcsv($stream, 0, ',', '"', '')) !== false && $rows < static::MAX_ROWS) {
            if ($cells === [null] || implode('', array_map('strval', $cells)) === '') {
                continue;
            }
            $rows++;
            $get = function (string $key) use ($cells, $at) {
                return isset($at[$key]) ? trim(strval($cells[$at[$key]] ?? '')) : '';
            };
            $no = $get('contract_no');
            if ($no === '' || $no === '-') {
                $skipped++;
                continue;
            }
            [$code, $company] = static::customer($get('customer'));
            $billed = static::date($get('billed_on'));
            $amount = str_replace([',', '¥', '\\'], '', $get('amount'));
            $amount = is_numeric($amount) ? intval($amount) : null;
            $c = $contracts[$no] ?? ['contract_no' => $no, 'last_billed_on' => null, 'amount' => null];
            $c['customer_code'] = $code;
            $c['company'] = $company;
            // the amount of the last billing: its lines are added up
            if ($billed !== null && ($c['last_billed_on'] === null || $billed > $c['last_billed_on'])) {
                $c['last_billed_on'] = $billed;
                $c['amount'] = $amount;
            } elseif ($amount !== null && $billed === $c['last_billed_on']) {
                $c['amount'] = intval($c['amount']) + $amount;
            }
            foreach (['plan' => $get('plan'), 'start_on' => static::date($get('start_on')), 'end_on' => static::date($get('end_on')), 'quantity' => ctype_digit($get('quantity')) ? $get('quantity') : null] as $key => $value) {
                if ($value !== null && $value !== '') {
                    $c[$key] = $value;
                }
            }
            $contracts[$no] = $c;
        }
        fclose($stream);

        return ['contracts' => array_values($contracts), 'rows' => $rows, 'skipped' => $skipped, 'columns' => array_keys($at)];
    }

    /** @return array{0: string, 1: string} "ABC00012345678 Company" => the code and the name */
    protected static function customer(string $value): array
    {
        if (preg_match('/^([A-Za-z]{2,5}\d{6,})[\s　]+(.+)$/u', $value, $m)) {
            return [$m[1], trim($m[2])];
        }

        return ['', $value];
    }

    protected static function date(string $value): ?string
    {
        if (preg_match('#^(\d{4})[/-](\d{1,2})[/-](\d{1,2})#', $value, $m) && checkdate(intval($m[2]), intval($m[3]), intval($m[1]))) {
            return sprintf('%04d-%02d-%02d', $m[1], $m[2], $m[3]);
        }

        return null;
    }
}
