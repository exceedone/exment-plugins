<?php

namespace App\Plugins\ExmentSales;

use Exceedone\Exment\Model\CustomValue;

/**
 * What the screens of the documents do with Exment, besides writing one (Editor): the rows of the
 * list, many PDFs at once, sending many at once, delivery notes into one invoice, the copies to the
 * next document (Exment 7.3.1: the copies of the sales pack), a monthly schedule from an invoice
 * (7.3.1: the invoice schedules). What a site's Exment does not have yet is not offered.
 */
class Actions
{
    // ---------------------------------------------------------------- what this Exment has

    public static function deliveriesUsable(): bool
    {
        return class_exists(\Exceedone\Exment\Services\Document\DocumentDeliveries::class)
            && \Exceedone\Exment\Services\Document\DocumentDeliveries::enabled();
    }

    public static function conversionsUsable(): bool
    {
        return class_exists(\Exceedone\Exment\Services\Sales\SalesConversions::class);
    }

    public static function schedulesUsable(): bool
    {
        return class_exists(\Exceedone\Exment\Services\Sales\InvoiceSchedules::class) && Editor::table('sales_invoice_schedule') !== null;
    }

    // ---------------------------------------------------------------- the list

    /**
     * The rows of the list of a kind: the documents the user may see, of the period and the
     * customer (the state is narrowed by Listing::narrow).
     *
     * @param array<string, mixed> $kind
     * @param array{state: string|null, from: string|null, to: string|null, customer: int|null} $filters
     * @return array<int, array<string, mixed>>
     */
    public static function rows(string $key, array $kind, array $filters): array
    {
        $table = Editor::table($kind['table']);
        if (!isset($table)) {
            return [];
        }
        $query = $table->getValueModel()->query();
        $dateKey = Sales::key($kind['table'], $kind['date']);
        if (isset($filters['from'])) {
            $query->where($dateKey, '>=', $filters['from']);
        }
        if (isset($filters['to'])) {
            $query->where($dateKey, '<=', $filters['to']);
        }
        if (isset($filters['customer'])) {
            $customerKey = Sales::key($kind['table'], 'customer');
            $query->where(function ($query) use ($filters, $customerKey) {
                $query->where($customerKey, $filters['customer'])->orWhere($customerKey, strval($filters['customer']));
            });
        }
        $values = $query->orderByDesc($dateKey)->orderByDesc('id')->limit(Listing::MAX_ROWS)->get();

        $issued = static::issuedIds($kind['table'], $values->pluck('id')->all());
        $delivered = static::deliveryStates($kind['table'], $values->pluck('id')->all());
        $amountColumn = $kind['lines'] === null ? 'amount' : 'total';
        $rows = [];
        foreach ($values as $value) {
            /** @var CustomValue $value */
            $status = $value->getValue('status');
            $customer = $value->getValue('customer');
            $date = $value->getValue($kind['date']);
            $amount = $value->getValue($amountColumn);
            $rows[] = [
                'id' => $value->id,
                'number' => strval(array_get(EncryptedText::of($value), $kind['number']) ?? ''),
                'date' => $date instanceof \DateTimeInterface ? $date->format('Y-m-d') : strval($date ?? ''),
                'customer' => $customer instanceof CustomValue ? strval($customer->getLabel()) : '',
                'subject' => $kind['subject'] !== null ? strval(array_get(EncryptedText::of($value), $kind['subject']) ?? '') : '',
                'amount' => is_numeric($amount) ? $amount : null,
                'state' => Listing::state(is_string($status) ? $status : null, isset($issued[$value->id]), $delivered[$value->id] ?? null),
                'url' => Sales::url('edit', $key, strval($value->id)),
            ];
        }

        return $rows;
    }

    /**
     * The records of a table with an issued PDF.
     *
     * @param array<int, mixed> $ids
     * @return array<int|string, true>
     */
    protected static function issuedIds(string $tableName, array $ids): array
    {
        $table = Editor::table($tableName);
        if (!isset($table) || count($ids) === 0 || !class_exists(\Exceedone\Exment\Model\DocumentIssue::class)) {
            return [];
        }

        return \Exceedone\Exment\Model\DocumentIssue::query()->where('custom_table_id', $table->id)->whereIn('custom_value_id', $ids)
            ->pluck('custom_value_id')->mapWithKeys(function ($id) {
                return [$id => true];
            })->all();
    }

    /**
     * The state of the last sending of each record (sent, opened, downloaded, ...).
     *
     * @param array<int, mixed> $ids
     * @return array<int|string, string>
     */
    protected static function deliveryStates(string $tableName, array $ids): array
    {
        $table = Editor::table($tableName);
        if (!isset($table) || count($ids) === 0 || !class_exists(\Exceedone\Exment\Model\DocumentDelivery::class)) {
            return [];
        }
        $issues = \Exceedone\Exment\Model\DocumentIssue::query()->where('custom_table_id', $table->id)->whereIn('custom_value_id', $ids)
            ->pluck('custom_value_id', 'id')->all();
        if (count($issues) === 0) {
            return [];
        }
        $states = [];
        foreach (\Exceedone\Exment\Model\DocumentDelivery::query()->whereIn('document_issue_id', array_keys($issues))->orderBy('id')->get() as $delivery) {
            $states[$issues[$delivery->document_issue_id]] = $delivery->state();
        }

        return $states;
    }

    /**
     * The records of the list the user chose, that the user may see.
     *
     * @param array<string, mixed> $kind
     * @param mixed $ids
     * @return array<int, CustomValue>
     */
    public static function chosen(array $kind, $ids): array
    {
        $table = Editor::table($kind['table']);
        $values = [];
        foreach (array_slice(array_unique(array_filter((array) $ids, function ($id) {
            return is_scalar($id) && ctype_digit(strval($id));
        })), 0, 100) as $id) {
            $value = isset($table) ? $table->getValueModel((int) $id) : null;
            if ($value instanceof CustomValue && $value->enableAccess() === true) {
                $values[] = $value;
            }
        }

        return $values;
    }

    // ---------------------------------------------------------------- many at once

    /**
     * The PDFs of the documents in one zip (made from the layout of the kind, not kept).
     *
     * @param array<string, mixed> $kind
     * @param array<int, CustomValue> $values
     * @return string|null the path of the zip (the caller sends it and removes it), null: none made
     */
    public static function zip(array $kind, array $values): ?string
    {
        $layout = Editor::layout($kind);
        if (!isset($layout) || count($values) === 0 || !class_exists(\ZipArchive::class)) {
            return null;
        }
        $path = tempnam(sys_get_temp_dir(), 'sales');
        $zip = new \ZipArchive();
        if ($path === false || $zip->open($path, \ZipArchive::OVERWRITE) !== true) {
            return null;
        }
        $names = [];
        $count = 0;
        foreach ($values as $value) {
            try {
                $pdf = \Exceedone\Exment\Services\Document\DocumentPrinter::pdf($layout, $value);
            } catch (\Throwable $e) {
                continue;
            }
            $name = $pdf->fileName;
            for ($i = 2; isset($names[$name]); $i++) {
                $name = preg_replace('/\.pdf$/', '', $pdf->fileName) . " ($i).pdf";
            }
            $names[$name] = true;
            $zip->addFromString($name, $pdf->content);
            $count++;
        }
        $zip->close();
        if ($count === 0) {
            @unlink($path);
            return null;
        }

        return $path;
    }

    /**
     * Send the documents by mail (Exment 7.3.1): issued first when they have no PDF, sent to the
     * billing address of the customer (else its address). Who may change a document sends it.
     *
     * @param array<string, mixed> $kind
     * @param array<int, CustomValue> $values
     * @return array{sent: int, skipped: array<int, string>}
     */
    public static function send(array $kind, array $values): array
    {
        $sent = 0;
        $skipped = [];
        $layout = Editor::layout($kind);
        foreach ($values as $value) {
            $label = strval(array_get(EncryptedText::of($value), $kind['number']) ?: ('#' . $value->id));
            $customer = $value->getValue('customer');
            $to = $customer instanceof CustomValue ? strval($customer->getValue('billing_email') ?: $customer->getValue('email')) : '';
            if ($to === '' || !isset($layout)) {
                $skipped[] = $label;
                continue;
            }
            try {
                $issue = \Exceedone\Exment\Model\DocumentIssue::query()->where('custom_table_id', $value->custom_table->id)
                    ->where('custom_value_id', $value->id)->whereNotNull('summary')->orderByDesc('id')->first()
                    ?? \Exceedone\Exment\Services\Document\DocumentIssues::issue($layout, $value);
                \Exceedone\Exment\Services\Document\DocumentDeliveries::send($issue, $to);
                $sent++;
            } catch (\Throwable $e) {
                $skipped[] = $label;
            }
        }

        return ['sent' => $sent, 'skipped' => $skipped];
    }

    // ---------------------------------------------------------------- one invoice of delivery notes

    /**
     * @param array<int, CustomValue> $deliveries
     * @return CustomValue|string the invoice, or the key of the words of why not
     */
    public static function merge(array $deliveries)
    {
        $kind = Sales::KINDS['delivery'];
        $data = [];
        foreach ($deliveries as $delivery) {
            $values = Editor::valuesFor($kind, $delivery, Sales::KINDS['invoice']['table'], Sales::KINDS['invoice']['lines']);
            $data[] = [
                'customer' => $values['header']['customer'] ?? null,
                'date' => $values['header'][$kind['date']] ?? null,
                'number' => $values['number'],
                'subject' => $values['header']['subject'] ?? null,
                'order' => $values['header']['order_ref'] ?? null,
                'lines' => $values['lines'],
            ];
        }
        $refusal = Merge::refusal($data);
        if ($refusal !== null) {
            return $refusal;
        }
        if (!Editor::mayCreate(Sales::KINDS['invoice'])) {
            return 'denied.create';
        }
        // the language of the invoice (its layout, else the site), not of the person who merges
        $layout = Editor::layout(Sales::KINDS['invoice']);
        $definition = isset($layout) ? $layout->definitionArray() : [];
        $locale = Merge::locale(is_string($definition['locale'] ?? null) ? $definition['locale'] : null, strval(config('exment.locale') ?: config('app.fallback_locale')));
        // the numbers in the order of the lines (by date)
        $data = Merge::ordered($data);
        $numbers = array_filter(array_column($data, 'number'));
        $header = [
            'customer' => $data[0]['customer'],
            'subject' => $data[0]['subject'],
            'invoice_date' => date('Y-m-d'),
            'status' => 'draft',
            'note' => Sales::trans('merge.note', ['numbers' => implode($locale === 'ja' ? '、' : ', ', $numbers)], $locale),
        ];
        // delivery notes of one order: the order, as an invoice made from one of them has it
        if (($order = Merge::order($data)) !== null) {
            $header += Editor::fitting(['order_ref' => $order], $kind['table']);
        }

        return Editor::save(Sales::KINDS['invoice'], null, ['header' => $header, 'lines' => Merge::lines($data, Sales::trans('merge.heading', [], $locale))]);
    }

    // ---------------------------------------------------------------- the next document

    /**
     * The copies of the sales pack from a table (Exment 7.3.1): suuid => [label, the kind it makes].
     *
     * @return array<string, array{label: string, to: string|null}>
     */
    public static function conversions(string $tableName): array
    {
        $table = Editor::table($tableName);
        if (!isset($table) || !static::conversionsUsable()) {
            return [];
        }
        $kinds = array_flip(array_column(Sales::KINDS, 'table'));
        $keys = array_keys(Sales::KINDS);
        $out = [];
        foreach (\Exceedone\Exment\Model\CustomCopy::query()->where('from_custom_table_id', $table->id)
            ->whereIn('suuid', \Exceedone\Exment\Services\Sales\SalesConversions::SUUIDS)->get() as $copy) {
            $to = $copy->to_custom_table;
            if (!isset($to) || $to->enableCreate(true) !== true) {
                continue;
            }
            $index = $kinds[$to->table_name] ?? null;
            $kindTo = $index !== null ? $keys[$index] : null;
            // the words of the plugin in the language of the user (the name of the copy is in one language)
            $label = $kindTo !== null ? Sales::trans('convert.to.' . $kindTo) : strval($copy->getOption('label'));
            $out[strval($copy->suuid)] = ['label' => $label, 'to' => $kindTo];
        }

        return $out;
    }

    /**
     * Copy a document into the next one (a copy of the sales pack, as its button on the data page).
     *
     * @return CustomValue|null the new document
     */
    public static function convert(CustomValue $value, string $suuid): ?CustomValue
    {
        if (!array_key_exists($suuid, static::conversions($value->custom_table->table_name)) || $value->enableAccess() !== true) {
            return null;
        }
        $copy = \Exceedone\Exment\Model\CustomCopy::query()->where('suuid', $suuid)->first();
        if (!isset($copy)) {
            return null;
        }
        $result = $copy->execute($value);
        $url = strval($result['redirect'] ?? '');
        $id = (int) substr($url, strrpos($url, '/') + 1);

        return $id > 0 ? $copy->to_custom_table->getValueModel($id) : null;
    }

    // ---------------------------------------------------------------- every month

    /**
     * A schedule (Exment 7.3.1) from an invoice: the same customer, subject, tax and lines, the
     * day of its date every month; stopped (active off) for the person to check and turn on.
     */
    public static function scheduleFrom(CustomValue $invoice): ?CustomValue
    {
        $table = Editor::table('sales_invoice_schedule');
        $lineTable = Editor::table('sales_invoice_schedule_detail');
        if (!isset($table, $lineTable) || $table->enableCreate(true) !== true) {
            return null;
        }
        $kind = Sales::KINDS['invoice'];
        $values = Editor::valuesFor($kind, $invoice, 'sales_invoice_schedule', 'sales_invoice_schedule_detail');
        $date = strval($values['header']['invoice_date'] ?? date('Y-m-d'));
        $day = (int) substr($date, 8, 2);
        $end = date('t', strtotime($date) ?: time()) === substr($date, 8, 2);

        return \DB::transaction(function () use ($table, $lineTable, $values, $date, $day, $end) {
            $schedule = $table->getValueModel();
            $schedule->setValue([
                'schedule_name' => strval($values['header']['subject'] ?? '') ?: strval($values['number'] ?? ''),
                'customer' => $values['header']['customer'] ?? null,
                'subject' => $values['header']['subject'] ?? null,
                'start_date' => date('Y-m-d', strtotime($date . ' +1 month') ?: time()),
                'invoice_day' => $end || $day > 28 ? 'end' : strval($day),
                'interval_months' => 1,
                'due_months' => 1,
                'due_day' => 'end',
                'create_days_before' => 0,
                'active' => 0,
                'price_mode' => $values['header']['price_mode'] ?? null,
                'note' => $values['header']['note'] ?? null,
            ]);
            $schedule->save();
            foreach ($values['lines'] as $index => $line) {
                $row = $lineTable->getValueModel();
                $row->parent_id = $schedule->id;
                $row->parent_type = 'sales_invoice_schedule';
                unset($line['id']);
                $row->setValue(array_intersect_key($line, array_flip(Sales::LINE_COLUMNS)) + ['sort_no' => $index + 1]);
                $row->save();
            }

            return $schedule;
        });
    }
}
