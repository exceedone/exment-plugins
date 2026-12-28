<?php

namespace App\Plugins\ExmentKintone;

use Exceedone\Exment\Model\CustomValue;
use Exceedone\Exment\Model\SyncLink;
use Exceedone\Exment\Model\SyncMapping;
use Exceedone\Exment\Services\Sync\SyncException;
use Exceedone\Exment\Services\Sync\SyncExporter;
use Exceedone\Exment\Services\Sync\SyncExportResult;

/**
 * The kintone connector that can also send a record of Exment to its app (the export of the data
 * sync, Exment 7.3.2 or later). Registered instead of KintoneConnector only when Exment has the
 * interface (Plugin::registerConnector), so the plugin still loads on Exment 7.3.0 and 7.3.1.
 *
 * - Off unless the connection says so ("Send to kintone": yes). An API token also needs the
 *   permissions to add and edit records.
 * - A person tries first (nothing is written), then presses "Send" (SyncExport).
 * - Sent: the fields of the mapping, as the types of the app want them. The fields kintone makes
 *   (record number, creator, times, calculated), files and tables are not sent, and named.
 * - With a link (sent or read before) the record of kintone is changed, never added again; a
 *   record that is gone in kintone is skipped with a note.
 */
class KintoneExportConnector extends KintoneConnector implements SyncExporter
{
    use EncryptedSent;

    public function capabilities(string $object): array
    {
        return ['import' => true, 'export' => true];
    }

    public function exportBlocked(SyncMapping $mapping): ?string
    {
        $connection = $mapping->connection;
        if (!isset($connection) || strtolower(trim(strval($connection->setting('allow_export')))) !== 'yes') {
            return Lang::t('export_off');
        }
        return null;
    }

    public function exportValues(SyncMapping $mapping, CustomValue $record): array
    {
        $values = [];
        foreach ((array)$mapping->field_map as $pair) {
            $code = strval($pair['remote'] ?? '');
            $column = strval($pair['column'] ?? '');
            if ($code === '' || $column === '' || str_starts_with($code, '$')) {
                continue;
            }
            $values[$code] = static::plain($record->getValue($column));
        }
        ksort($values);
        return $values;
    }

    public function export(SyncMapping $mapping, CustomValue $record, array $values, ?SyncLink $link, bool $dry): SyncExportResult
    {
        return $this->tellEncrypted($record, $values, $this->send($mapping, $record, $values, $link, $dry));
    }

    /** @param array<string, mixed> $values */
    protected function send(SyncMapping $mapping, CustomValue $record, array $values, ?SyncLink $link, bool $dry): SyncExportResult
    {
        $connection = $mapping->connection;
        if (!isset($connection)) {
            throw new SyncException(Lang::t('export_off'));
        }
        $app = strval($mapping->remote_object);
        $api = $this->api($connection);
        $left = [];
        $kintoneRecord = KintoneApi::recordFor($values, $api->fields($app), $left);
        $notes = count($left) > 0 ? [Lang::t('export_left', ['fields' => implode(', ', $left)])] : [];
        $summary = static::summary($kintoneRecord);
        $host = strval($this->host($connection));

        if (count($kintoneRecord) === 0) {
            return new SyncExportResult(SyncExportResult::SKIPPED, $link->remote_id ?? null, null, array_merge($notes, [Lang::t('export_nothing')]), $summary);
        }

        if (isset($link)) {
            $id = strval($link->remote_id);
            $url = KintoneApi::recordUrl($host, $app, $id);
            // the record is still there (the trial reads it; the send finds out by its answer)
            if ($dry) {
                $found = $api->get('/k/v1/records.json', ['app' => $app, 'query' => '$id = ' . intval($id), 'fields' => ['$id']])['records'] ?? [];
                if (count($found) === 0) {
                    return new SyncExportResult(SyncExportResult::SKIPPED, $id, null, array_merge($notes, [Lang::t('export_gone', ['id' => $id])]), $summary);
                }
                return new SyncExportResult(SyncExportResult::UPDATED, $id, $url, $notes, $summary);
            }
            try {
                $api->write('PUT', '/k/v1/record.json', ['app' => $app, 'id' => $id, 'record' => $kintoneRecord]);
            } catch (\RuntimeException $e) {
                // GAIA_RE01: the record is not there
                if (str_contains($e->getMessage(), 'GAIA_RE01') || $e->getCode() === 404) {
                    return new SyncExportResult(SyncExportResult::SKIPPED, $id, null, array_merge($notes, [Lang::t('export_gone', ['id' => $id])]), $summary);
                }
                throw new SyncException(static::message($e));
            }
            return new SyncExportResult(SyncExportResult::UPDATED, $id, $url, $notes, $summary);
        }

        if ($dry) {
            return new SyncExportResult(SyncExportResult::CREATED, null, null, $notes, $summary);
        }
        try {
            $answer = $api->write('POST', '/k/v1/record.json', ['app' => $app, 'record' => $kintoneRecord]);
        } catch (\RuntimeException $e) {
            throw new SyncException(static::message($e));
        }
        $id = strval($answer['id'] ?? '');
        if ($id === '') {
            throw new SyncException('kintone did not answer the id of the record.');
        }
        return new SyncExportResult(SyncExportResult::CREATED, $id, KintoneApi::recordUrl($host, $app, $id), $notes, $summary);
    }

    /**
     * A value of Exment as kintone can take it: text, a number, a list (a select of more values,
     * users by their code), a date as text.
     *
     * @param mixed $value
     * @return mixed
     */
    protected static function plain($value)
    {
        if ($value instanceof \DateTimeInterface) {
            // with its offset: a time of Exment is in the time zone of the site, not in UTC
            return $value->format('Y-m-d\TH:i:sP');
        }
        if ($value instanceof \Illuminate\Support\Collection) {
            $value = $value->all();
        }
        if ($value instanceof CustomValue) {
            // a user by its code (kintone's login name), any other record by its label
            $code = $value->getValue('user_code');
            return !is_nullorempty($code) ? strval($code) : strval($value->getLabel());
        }
        if (is_array($value)) {
            return array_values(array_map(fn ($one) => static::plain($one), $value));
        }
        return is_null($value) ? '' : (is_scalar($value) ? $value : strval(json_encode($value)));
    }

    /**
     * What is shown to the person: the first fields and their values.
     *
     * @param array<string, array{value: mixed}> $record
     * @return array<string, string>
     */
    protected static function summary(array $record): array
    {
        $summary = [];
        foreach (array_slice($record, 0, 6, true) as $code => $field) {
            $value = $field['value'];
            if (is_array($value)) {
                $value = implode(', ', array_map(fn ($one) => is_array($one) ? strval($one['code'] ?? '') : strval($one), $value));
            }
            $summary[strval($code)] = mb_strimwidth(strval($value), 0, 80, '…');
        }
        return $summary;
    }
}
