<?php

namespace App\Plugins\ExmentMisoca;

use Exceedone\Exment\Model\CustomTable;
use Exceedone\Exment\Model\CustomValue;
use Exceedone\Exment\Model\SyncLink;
use Exceedone\Exment\Model\SyncMapping;
use Exceedone\Exment\Services\Sync\SyncException;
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
    use EncryptedSent;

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

        $out = Mapper::toDocument($object, $values, $lines, $this->contactIdOf($mapping, $values['customer'] ?? null));
        if ($object === 'invoices') {
            // not sent in the body: set by the calls of the states (and hashed: a new state is sent)
            $out[self::STATE_KEY] = Mapper::invoiceState(isset($values['status']) ? strval($values['status']) : null);
        }

        return $out;
    }

    public function export(SyncMapping $mapping, CustomValue $record, array $values, ?SyncLink $link, bool $dry): SyncExportResult
    {
        return $this->tellEncrypted($record, $values, $this->send($mapping, $record, $values, $link, $dry));
    }

    /** @param array<string, mixed> $values */
    protected function send(SyncMapping $mapping, CustomValue $record, array $values, ?SyncLink $link, bool $dry): SyncExportResult
    {
        $object = $mapping->remote_object;
        $want = $values[self::STATE_KEY] ?? null;
        unset($values[self::STATE_KEY]);
        $summary = Mapper::summaryOf($object, $values, static::customerName($record), static::totalOf($record), [Lang::class, 't']);
        if (isset($link)) {
            // Misoca creates only: the contents are changed in Misoca; the states of an invoice can be set
            if ($object === 'invoices' && is_array($want)) {
                $now = Mapper::misocaState($this->api()->get($this->token($mapping->connection), 'invoice/' . $link->remote_id));
                $calls = Mapper::stateCalls(strval($link->remote_id), $want, $now);
                if ($calls !== []) {
                    $summary[Lang::t('export_states')] = static::describe($calls);
                    if (!$dry) {
                        $this->setStates($mapping, $calls);
                    }

                    return new SyncExportResult(SyncExportResult::UPDATED, $link->remote_id, $link->remote_url, [Lang::t('export_states_only')], $summary);
                }
            }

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
        $token = $this->token($mapping->connection);
        try {
            $json = $this->api()->post($token, $one, $values);
        } catch (MisocaException $e) {
            // Misoca answered (an error): nothing was made
            throw $e;
        } catch (\Throwable $e) {
            // no answer (a time-out, the connection lost): the document may have been made in Misoca all the same
            throw new SyncException(Lang::t('export_no_answer'));
        }
        $id = $json['id'] ?? null;
        if (!is_scalar($id) || strval($id) === '') {
            throw new MisocaException('json', $one);
        }
        // The document is in Misoca now: the record is linked to it at once, before anything else can go wrong (an
        // error, the end of the process, a send of the same record by somebody else). The engine keeps this link when
        // the send ends (SyncExport::keep finds it by its id); a send again only sets the states of an invoice.
        $this->linkCreated($mapping, $record, strval($id));
        // a new invoice is unsubmitted and unpaid: its state as Exment has it
        if ($object === 'invoices' && is_array($want)) {
            $calls = Mapper::stateCalls(strval($id), $want, ['submitted' => false, 'paid' => false]);
            if ($calls !== []) {
                try {
                    $this->setStates($mapping, $calls);
                } catch (\Throwable $e) {
                    $message = $e instanceof MisocaException ? $e->getMessage() : get_class($e);
                    throw new SyncException(Lang::t('export_state_failed', ['id' => strval($id), 'message' => $message]));
                }
            }
        }

        return new SyncExportResult(SyncExportResult::CREATED, strval($id), null, $notes, $summary);
    }

    /**
     * The link of a record to the document made for it in Misoca, kept as soon as Misoca answered with its id, before
     * the send has ended. No hash of what was sent is kept: if the send does not end well, the next send is not
     * "unchanged", it sets the states of the linked invoice; if it ends well, the engine completes this link.
     */
    protected function linkCreated(SyncMapping $mapping, CustomValue $record, string $remoteId): void
    {
        $link = SyncLink::query()->where('sync_mapping_id', $mapping->id)->where('remote_id', $remoteId)->first()
            ?? new SyncLink(['sync_mapping_id' => $mapping->id, 'remote_id' => $remoteId, 'direction' => 'export']);
        $link->custom_value_id = $record->id;
        $link->export_hash = null;
        $link->exported_at = \Carbon\Carbon::now();
        $link->local_updated_at = \Carbon\Carbon::now();
        $link->save();
    }

    /** The key of the state of an invoice in the values (not sent in the body). */
    const STATE_KEY = '_state';

    /**
     * @param array<int, array{0: string, 1: string}> $calls
     */
    protected function setStates(SyncMapping $mapping, array $calls): void
    {
        $token = $this->token($mapping->connection);
        foreach ($calls as [$method, $path]) {
            $this->api()->state($token, $method, $path);
        }
    }

    /**
     * The calls of the states, for the person: "入金済にする", "請求済をやめる".
     *
     * @param array<int, array{0: string, 1: string}> $calls
     */
    protected static function describe(array $calls): string
    {
        return implode(', ', array_map(fn ($c) => Lang::t('export_state_' . (substr($c[1], -4) === 'paid' ? 'paid' : 'submitted') . '_' . ($c[0] === 'PUT' ? 'on' : 'off')), $calls));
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

    /** The name of the customer of a document of Exment (the contact in Misoca), for the person. */
    protected static function customerName(CustomValue $record): ?string
    {
        try {
            $customer = $record->getValue('customer');
        } catch (\Throwable $e) {
            return null;
        }
        if ($customer instanceof CustomValue) {
            $label = $customer->getLabel();
            return is_string($label) && $label !== '' ? $label : null;
        }

        return null;
    }

    /** The total with the tax of a document of Exment (as Exment computed it when it was saved). */
    protected static function totalOf(CustomValue $record): ?int
    {
        $total = $record->getValue('total');

        return is_numeric($total) ? (int) round((float) $total) : null;
    }
}
