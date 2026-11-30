<?php

namespace App\Plugins\ExmentMisoca;

use Exceedone\Exment\Model\CustomTable;
use Exceedone\Exment\Model\CustomValue;
use Exceedone\Exment\Model\SyncLink;
use Exceedone\Exment\Model\SyncMapping;
use Exceedone\Exment\Services\Sync\SyncExporter;
use Exceedone\Exment\Services\Sync\SyncExportResult;

/**
 * The Misoca connector that also sends records of Exment to Misoca (the export of the data sync,
 * Exment 7.3.1: SyncExporter). A person tries it, then presses "Send": a customer becomes a
 * contact (送り先), an item a dealing item, a quote, an invoice or a delivery slip the same in
 * Misoca. The id in Misoca is kept by the data sync.
 *
 * Misoca has no update (its API creates only): a record sent once is not sent again; a change
 * is made in Misoca. The connection needs the scope "write" (read and write on the screen of the
 * connection).
 */
class MisocaExportConnector extends MisocaOAuthConnector implements SyncExporter
{
    public function capabilities(string $object): array
    {
        $known = array_key_exists($object, Mapper::OBJECTS);

        return ['import' => $known, 'export' => $known];
    }

    public function exportBlocked(SyncMapping $mapping): ?string
    {
        $connection = $mapping->connection;
        $scopes = isset($connection) ? strval($connection->setting('oauth_scopes')) : '';
        if (!in_array('write', preg_split('/[\s,]+/', $scopes) ?: [], true)) {
            return Lang::t('export_need_write');
        }

        return null;
    }

    public function exportValues(SyncMapping $mapping, CustomValue $record): array
    {
        $values = (array) $record->value;
        switch ($mapping->remote_object) {
            case 'contacts':
                return Mapper::toContact($values);
            case 'dealing_items':
                return Mapper::toItem($values);
        }
        $object = $mapping->remote_object;
        $definition = Mapper::OBJECTS[$object] ?? null;
        $lineTable = isset($definition['lines']) ? CustomTable::getEloquent($definition['lines']) : null;
        $table = $this->table($mapping);
        $lines = [];
        if ($lineTable instanceof CustomTable) {
            foreach ($lineTable->getValueModel()->query()->where('parent_id', $record->id)->where('parent_type', $table->table_name)->get() as $line) {
                $lines[] = (array) $line->value + ['_sort' => (int) ($line->value['sort_no'] ?? 0)];
            }
            usort($lines, fn ($a, $b) => $a['_sort'] <=> $b['_sort']);
        }

        return Mapper::toDocument($object, $values, $lines, $this->contactIdOf($mapping, $values['customer'] ?? null));
    }

    public function export(SyncMapping $mapping, CustomValue $record, array $values, ?SyncLink $link, bool $dry): SyncExportResult
    {
        $object = $mapping->remote_object;
        $summary = static::summary($object, $values);
        if (isset($link)) {
            // Misoca creates only: what is there is changed in Misoca
            return new SyncExportResult(SyncExportResult::SKIPPED, $link->remote_id, $link->remote_url, [Lang::t('export_no_update')], $summary);
        }
        $notes = [];
        if (!in_array($object, ['contacts', 'dealing_items'], true)) {
            if (!isset($values['contact_id'])) {
                return new SyncExportResult(SyncExportResult::SKIPPED, null, null, [Lang::t('export_customer_first')], $summary);
            }
            if (!isset($values['issue_date'])) {
                return new SyncExportResult(SyncExportResult::SKIPPED, null, null, [Lang::t('export_need_date')], $summary);
            }
            foreach ((array) ($values['items'] ?? []) as $item) {
                if (isset($item['unit_price']) && !isset($item['tax_type'])) {
                    $notes[] = Lang::t('export_tax_unknown', ['name' => strval($item['name'] ?? '')]);
                }
            }
        } elseif ($object === 'contacts' && !isset($values['recipient_name'])) {
            return new SyncExportResult(SyncExportResult::SKIPPED, null, null, [Lang::t('export_need_name')], $summary);
        } elseif ($object === 'dealing_items' && !isset($values['name'])) {
            return new SyncExportResult(SyncExportResult::SKIPPED, null, null, [Lang::t('export_need_name')], $summary);
        }
        if ($dry) {
            return new SyncExportResult(SyncExportResult::CREATED, null, null, $notes, $summary);
        }

        $one = static::one($object);
        $json = $this->api()->post($this->token($mapping->connection), $one, $values);
        $id = $json['id'] ?? null;
        if (!is_scalar($id) || strval($id) === '') {
            throw new MisocaException('json', $one);
        }

        return new SyncExportResult(SyncExportResult::CREATED, strval($id), null, $notes, $summary);
    }

    /** The path of one in the API of Misoca: contact, dealing_item, estimate, invoice, delivery_slip. */
    public static function one(string $object): string
    {
        return $object === 'contacts' ? 'contact' : ($object === 'dealing_items' ? 'dealing_item' : strval(Mapper::OBJECTS[$object]['one']));
    }

    /**
     * The contact of Misoca a customer was sent as, or read from (the link of the mapping of the
     * contacts of the same connection), or null.
     *
     * @param mixed $customer the id of the customer
     */
    protected function contactIdOf(SyncMapping $mapping, $customer): ?string
    {
        if (!is_scalar($customer) || strval($customer) === '') {
            return null;
        }
        $contacts = SyncMapping::query()->where('sync_connection_id', $mapping->sync_connection_id)->where('remote_object', 'contacts')->first();
        if (!$contacts instanceof SyncMapping) {
            return null;
        }
        $id = SyncLink::query()->where('sync_mapping_id', $contacts->id)->where('custom_value_id', (int) $customer)->value('remote_id');

        return is_scalar($id) ? strval($id) : null;
    }

    /**
     * What is sent, for the person.
     *
     * @param array<string, mixed> $values
     * @return array<string, string>
     */
    protected static function summary(string $object, array $values): array
    {
        $out = [];
        foreach ($values as $key => $value) {
            if ($key === 'items' && is_array($value)) {
                $out[Lang::t('export_lines')] = strval(count($value));
                continue;
            }
            if ($key === 'body' && is_array($value)) {
                $value = $value['notes'] ?? '';
            }
            $out[strval($key)] = is_scalar($value) ? strval($value) : '';
        }

        return $out;
    }
}
