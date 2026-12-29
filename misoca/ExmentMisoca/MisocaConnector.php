<?php

namespace App\Plugins\ExmentMisoca;

use Carbon\Carbon;
use Exceedone\Exment\Enums\FileType;
use Exceedone\Exment\Model\CustomTable;
use Exceedone\Exment\Model\CustomValue;
use Exceedone\Exment\Model\File as ExmentFile;
use Exceedone\Exment\Model\SyncConnection;
use Exceedone\Exment\Model\SyncLink;
use Exceedone\Exment\Model\SyncMapping;
use Exceedone\Exment\Services\Sync\ChangesPage;
use Exceedone\Exment\Services\Sync\RemoteField;
use Exceedone\Exment\Services\Sync\RemoteItem;
use Exceedone\Exment\Services\Sync\RemoteObject;
use Exceedone\Exment\Services\Sync\SyncConnector;
use Exceedone\Exment\Services\Sync\SyncException;
use Exceedone\Exment\Services\Sync\SyncFinisher;
use Exceedone\Exment\Services\Sync\SyncWriter;
use Exceedone\Exment\Services\Sync\SyncWriteResult;
use Illuminate\Support\Facades\Http;

/**
 * The Misoca connector of Exment's data sync (7.3): Misoca's contacts, dealing items, estimates,
 * invoices and delivery slips into the tables of the sales pack (7.3.1). Import only.
 *
 * It writes each item itself (SyncWriter): a document with its lines, and the PDF of Misoca kept
 * as an attachment. The data sync keeps the rest: the link of each item (so a run again makes
 * nothing twice, and an item of the same values is not written again), the runs, the dry run
 * (what would be created, updated, skipped), the schedule.
 *
 * A contact is matched by its link only. One without a link and with a customer of the same name
 * (or registration number) there is not merged: it waits for a person on the page of the plugin.
 *
 * An item skipped (a contact waiting, a document whose contact is not there yet) is passed by the
 * cursor of its mapping: when a contact gets its customer, the cursors of the documents go back to
 * the start (the items of the same values are not written again), and so does the cursor of the
 * contacts when a person decides (Plugin::decide).
 */
class MisocaConnector implements SyncConnector, SyncWriter, SyncFinisher
{
    const KEY = 'misoca';

    /** the calls a minute (Misoca gives no limit: slowly) */
    const CALLS_PER_MINUTE = 30;

    /** the seconds a page waits after 429 at most, in all (the schedule waits as Misoca says) */
    const PAGE_WAIT = 10;

    /** a test gives the HTTP call of a fake Misoca, and its address */
    /** @var callable|null */
    public static $send = null;
    public static string $base = MisocaApi::BASE;

    /** @var array<int, bool> the mappings of contacts that linked a customer in this run */
    protected static array $linked = [];

    /** the units of the documents (their cursors go back when a contact gets its customer) */
    const DOCUMENTS = ['estimates', 'invoices', 'delivery_slips'];

    public function key(): string
    {
        return self::KEY;
    }

    public function label(): string
    {
        return 'Misoca';
    }

    public function settingFields(): array
    {
        return [];
    }

    public function secretFields(): array
    {
        return ['client_id' => Lang::t('secret_client_id'), 'client_secret' => Lang::t('secret_client_secret')];
    }

    public function test(SyncConnection $connection): ?string
    {
        try {
            $this->api()->get($this->token($connection), 'contacts', ['page' => 1, 'per_page' => 1]);

            return null;
        } catch (\Throwable $e) {
            return $this->message($e);
        }
    }

    public function objects(SyncConnection $connection): array
    {
        $objects = [];
        foreach (Mapper::ORDER as $key) {
            $objects[] = new RemoteObject($key, Mapper::OBJECTS[$key]['label']);
        }

        return $objects;
    }

    public function fields(SyncConnection $connection, string $object): array
    {
        // written by the connector (SyncWriter): no field map to choose
        return [new RemoteField('id', 'ID', 'text')];
    }

    public function changes(SyncConnection $connection, string $object, ?string $cursor, int $limit): ChangesPage
    {
        $definition = Mapper::OBJECTS[$object] ?? null;
        if ($definition === null) {
            throw new SyncException('unknown unit: ' . $object);
        }
        $api = $this->api();
        $token = $this->token($connection);
        // the documents: the ones not in the trash, done or not (without the type, Misoca lists the open ones only)
        $list = $api->all($token, $object, $definition['one'] !== null ? ['type' => 'untrashed'] : []);
        $rows = [];
        foreach ($list as $row) {
            if (!isset($row['id'])) {
                continue;
            }
            $rows[] = ['id' => strval($row['id']), 'at' => strval(Mapper::pick($row, ['updated_at', 'created_at']) ?? ''), 'row' => $row];
        }
        // oldest first; the cursor is "time|id"
        usort($rows, fn ($a, $b) => [$a['at'], (int) $a['id']] <=> [$b['at'], (int) $b['id']]);
        [$afterAt, $afterId] = array_pad(explode('|', strval($cursor), 2), 2, '');
        $items = [];
        $last = $cursor;
        $done = true;
        foreach ($rows as $row) {
            if ($cursor !== null && [$row['at'], (int) $row['id']] <= [$afterAt, (int) $afterId]) {
                continue;
            }
            if (count($items) >= $limit) {
                $done = false;
                break;
            }
            $data = $row['row'];
            if ($definition['one'] !== null) {
                // the document with its lines
                $data = $api->get($token, $definition['one'] . '/' . rawurlencode($row['id']));
                $data = isset($data[$definition['one']]) && is_array($data[$definition['one']]) ? $data[$definition['one']] : $data;
            }
            $items[] = new RemoteItem($row['id'], $data, $row['at'] !== '' ? Carbon::parse($row['at']) : null, null, null, $definition['one'] !== null);
            $last = $row['at'] . '|' . $row['id'];
        }

        return new ChangesPage($items, $last, $done);
    }

    public function allIds(SyncConnection $connection, string $object): ?array
    {
        // a document removed in Misoca stays in Exment (it may have been issued)
        return null;
    }

    public function attachments(SyncConnection $connection, string $object, RemoteItem $item): array
    {
        // the PDF is kept by write()
        return [];
    }

    public function capabilities(string $object): array
    {
        return ['import' => array_key_exists($object, Mapper::OBJECTS), 'export' => false];
    }

    public function callsPerMinute(): int
    {
        return self::CALLS_PER_MINUTE;
    }

    // ---------------------------------------------------------------- writing

    public function write(SyncMapping $mapping, RemoteItem $item, bool $dry): SyncWriteResult
    {
        switch ($mapping->remote_object) {
            case 'contacts':
                return $this->writeContact($mapping, $item, $dry);
            case 'dealing_items':
                return $this->writeSimple($mapping, $item, $dry, Mapper::item($item->values));
            default:
                return $this->writeDocument($mapping, $item, $dry);
        }
    }

    protected function writeContact(SyncMapping $mapping, RemoteItem $item, bool $dry): SyncWriteResult
    {
        $values = Mapper::customer($item->values);
        $table = $this->table($mapping);
        $connectionId = (int) $mapping->sync_connection_id;
        $linked = $this->linked($mapping, $item->id, $table);
        if (isset($linked)) {
            return $this->saveValues($linked, $values, $dry, SyncWriteResult::UPDATED, true);
        }

        $decision = static::decisionOf($mapping, $item->id);
        if ($decision !== null && ctype_digit($decision)) {
            // the person chose a customer there: linked to it, its own values kept (the empty ones filled)
            $customer = $table->getValueModel()->query()->find((int) $decision);
            if ($customer instanceof CustomValue) {
                $result = $this->saveValues($customer, $values, $dry, SyncWriteResult::UPDATED, false);
                if (!$dry) {
                    State::done($connectionId, $item->id);
                    static::$linked[(int) $mapping->id] = true;
                }

                return $result;
            }
        }
        if ($decision !== 'new') {
            $candidates = $this->candidates($table, $values);
            if ($candidates !== []) {
                $name = strval($values['customer_name'] ?? '');
                // Exment 7.3.1: the reviews of the data sync, on the screen of the mapping
                if (static::coreReviews()) {
                    return SyncWriteResult::review($name, array_map(fn ($c) => ['id' => $c['id'], 'label' => $c['name']], $candidates));
                }
                if (!$dry) {
                    State::addPending($connectionId, $item->id, $name, $candidates);
                }

                return new SyncWriteResult(SyncWriteResult::SKIPPED, null, [Lang::t('note_candidates', ['name' => $name])]);
            }
        }
        $result = $this->saveValues($table->getValueModel(), $values, $dry, SyncWriteResult::CREATED, true);
        if (!$dry) {
            State::done($connectionId, $item->id);
            static::$linked[(int) $mapping->id] = true;
        }

        return $result;
    }

    /**
     * An item written as one record of the table of the mapping (the dealing items).
     *
     * @param array<string, mixed> $values
     */
    protected function writeSimple(SyncMapping $mapping, RemoteItem $item, bool $dry, array $values): SyncWriteResult
    {
        $table = $this->table($mapping);
        $linked = $this->linked($mapping, $item->id, $table);

        return $this->saveValues($linked ?? $table->getValueModel(), $values, $dry, isset($linked) ? SyncWriteResult::UPDATED : SyncWriteResult::CREATED, true);
    }

    protected function writeDocument(SyncMapping $mapping, RemoteItem $item, bool $dry): SyncWriteResult
    {
        $object = $mapping->remote_object;
        $definition = Mapper::OBJECTS[$object];
        $table = $this->table($mapping);
        $lineTable = CustomTable::getEloquent($definition['lines']);
        if (!$lineTable instanceof CustomTable) {
            throw new SyncException(Lang::t('no_table', ['table' => $definition['lines']]));
        }
        $document = Mapper::document($object, $item->values);
        $notes = [];
        foreach ($document['unknown_tax'] as $taxType) {
            $notes[] = Lang::t('note_tax', ['type' => $taxType]);
        }

        // a dry run tells the states of each invoice as Misoca gives them (to check what 0 / 1 mean)
        if ($dry && $object === 'invoices' && Mapper::misocaState($item->values) !== null) {
            $notes[] = Lang::t('note_state', [
                'number' => strval(reset($document['header']) ?: $item->id),
                'invoice' => json_encode($item->values['invoice_status'] ?? null),
                'payment' => json_encode($item->values['payment_status'] ?? null),
                'issued' => json_encode($item->values['issued'] ?? null),
                'status' => strval(Mapper::invoiceStatus($item->values)),
            ]);
        }

        // the customer: the one linked to the contact of Misoca
        $contactId = Mapper::pick($item->values, ['contact_id', 'contact.id']);
        $customer = $contactId !== null ? $this->customerOf($mapping, strval($contactId)) : null;
        if (!isset($customer)) {
            return new SyncWriteResult(SyncWriteResult::SKIPPED, null, array_merge($notes, [Lang::t('note_no_customer', ['number' => strval(reset($document['header']) ?: $item->id)])]));
        }
        $header = $document['header'] + ['customer' => $customer->id];

        $linked = $this->linked($mapping, $item->id, $table);
        if ($object === 'invoices') {
            // the state of Misoca (submitted, paid); the one there kept when it means the same
            $status = Mapper::invoiceStatus($item->values, isset($linked) ? strval($linked->getValue('status')) : null);
            if ($status !== null) {
                $header['status'] = $status;
            }
        }
        $kind = isset($linked) ? SyncWriteResult::UPDATED : SyncWriteResult::CREATED;
        $misocaTotal = Mapper::misocaTotal($item->values);
        $exmentTotal = Mapper::exmentTotal($document['lines']);
        if ($misocaTotal !== null && $misocaTotal !== $exmentTotal) {
            // kept as Exment computes it; told so a person can look at it
            $notes[] = Lang::t('note_total', ['number' => strval(reset($document['header'])), 'misoca' => number_format($misocaTotal), 'exment' => number_format($exmentTotal)]);
        }
        if ($dry) {
            return new SyncWriteResult($kind, $linked->id ?? null, $notes);
        }

        $saved = \DB::transaction(function () use ($table, $lineTable, $linked, $header, $document) {
            $value = $linked ?? $table->getValueModel();
            $value->setValue($header);
            $value->save();
            // the lines as Misoca has them now: a line that is there keeps its record (its id, and
            // what a person added to it); one that is gone is deleted, a new one is made
            $rows = [];
            foreach ($lineTable->getValueModel()->query()->where('parent_id', $value->id)->where('parent_type', $table->table_name)->orderBy('id')->get() as $old) {
                $rows[$old->id] = $old;
            }
            $kept = Mapper::matchLines(array_map(fn ($old) => is_array($old->value) ? $old->value : [], $rows), $document['lines']);
            foreach (array_diff_key($rows, array_flip(array_filter($kept, fn ($id) => $id !== null))) as $old) {
                $old->delete();
            }
            foreach ($document['lines'] as $index => $line) {
                $row = $kept[$index] !== null ? $rows[$kept[$index]] : null;
                if ($row === null) {
                    $row = $lineTable->getValueModel();
                    $row->parent_id = $value->id;
                    $row->parent_type = $table->table_name;
                    $line = array_filter($line, fn ($v) => $v !== null);
                } else {
                    // a line kept: also what Misoca has no more (a unit taken out)
                    $line = Mapper::keptLine(is_array($row->value) ? $row->value : [], $line);
                }
                $row->setValue($line);
                $row->save();
            }

            return $value;
        });

        // the PDF of Misoca, kept as an attachment (once for each version of it)
        try {
            $this->keepPdf($mapping, $item, $saved, strval(reset($document['header']) ?: $item->id));
        } catch (\Throwable $e) {
            $notes[] = Lang::t('note_pdf', ['message' => $this->message($e)]);
        }

        return new SyncWriteResult($kind, $saved->id, $notes);
    }

    /**
     * @param array<string, mixed> $values
     */
    protected function saveValues(CustomValue $value, array $values, bool $dry, string $kind, bool $overwrite): SyncWriteResult
    {
        if ($dry) {
            return new SyncWriteResult($kind, $value->exists ? $value->id : null);
        }
        foreach ($values as $column => $new) {
            if ($new === null) {
                continue;
            }
            // a customer a person chose: its own values stay, the empty ones are filled
            if (!$overwrite && $value->getValue($column) !== null && $value->getValue($column) !== '') {
                continue;
            }
            $value->setValue($column, $new);
        }
        $value->save();

        return new SyncWriteResult($kind, $value->id);
    }

    protected function keepPdf(SyncMapping $mapping, RemoteItem $item, CustomValue $value, string $number): void
    {
        $definition = Mapper::OBJECTS[$mapping->remote_object];
        $pdf = $this->api()->pdf($this->token($mapping->connection), $definition['one'] . '/' . rawurlencode($item->id) . '/pdf');
        $name = 'Misoca_' . preg_replace('/[^A-Za-z0-9._-]+/', '_', $number) . '.pdf';
        $hash = hash('sha256', $pdf);
        // the same PDF kept already: nothing
        $table = $value->custom_table;
        $documents = CustomTable::getEloquent('document');
        if (isset($documents)) {
            foreach ($documents->getValueModel()->query()->where('parent_id', $value->id)->where('parent_type', $table->table_name)->get() as $doc) {
                if ($doc->getValue('document_name') !== $name) {
                    continue;
                }
                $file = ExmentFile::getData($doc->getValue('file_uuid'));
                if (isset($file) && \Storage::disk(config('admin.upload.disk'))->exists($file->path)
                    && hash('sha256', strval(\Storage::disk(config('admin.upload.disk'))->get($file->path))) === $hash) {
                    return;
                }
            }
        }
        $file = ExmentFile::storeAs(FileType::CUSTOM_VALUE_DOCUMENT, $pdf, $table->table_name, $name)->saveCustomValue($value->id, null, $table);
        $file->saveDocumentModel($value, $name);
    }

    /**
     * The end of a run of the contacts: when a contact got its customer, the documents of the
     * connection are read again from the start (those waiting for it are written; the others,
     * unchanged, are not).
     */
    public function finished(SyncMapping $mapping, bool $dry, bool $complete): array
    {
        if ($dry || $mapping->remote_object !== 'contacts' || empty(static::$linked[(int) $mapping->id])) {
            return [];
        }
        unset(static::$linked[(int) $mapping->id]);
        static::rewind((int) $mapping->sync_connection_id, self::DOCUMENTS);

        return [];
    }

    /**
     * The cursors of the mappings of a connection back to the start.
     *
     * @param array<int, string> $objects
     */
    public static function rewind(int $connectionId, array $objects): void
    {
        SyncMapping::query()->where('sync_connection_id', $connectionId)->whereIn('remote_object', $objects)->update(['cursor' => null]);
    }

    // ---------------------------------------------------------------- helpers

    protected function table(SyncMapping $mapping): CustomTable
    {
        $table = $mapping->customTable();
        if (!$table instanceof CustomTable) {
            throw new SyncException(Lang::t('no_table', ['table' => strval($mapping->custom_table_id)]));
        }

        return $table;
    }

    /** The record linked to an item of the mapping. */
    protected function linked(SyncMapping $mapping, string $remoteId, CustomTable $table): ?CustomValue
    {
        $link = SyncLink::query()->where('sync_mapping_id', $mapping->id)->where('remote_id', $remoteId)->first();
        if (!isset($link, $link->custom_value_id)) {
            return null;
        }
        $value = $table->getValueModel()->query()->find($link->custom_value_id);

        return $value instanceof CustomValue ? $value : null;
    }

    /** The customer linked to a contact of Misoca (by the mapping of the contacts of the same connection). */
    protected function customerOf(SyncMapping $mapping, string $contactId): ?CustomValue
    {
        $contacts = SyncMapping::query()->where('sync_connection_id', $mapping->sync_connection_id)->where('remote_object', 'contacts')->first();
        $table = CustomTable::getEloquent('sales_customer');
        if (!$contacts instanceof SyncMapping || !$table instanceof CustomTable) {
            return null;
        }

        return $this->linked($contacts, $contactId, $table);
    }

    /** Whether the data sync keeps the reviews itself (Exment 7.3.1: SyncWriteResult::review). */
    public static function coreReviews(): bool
    {
        return class_exists('\\Exceedone\\Exment\\Model\\SyncReview') && method_exists(SyncWriteResult::class, 'review');
    }

    /**
     * What a person decided for a contact: on the screen of the mapping (Exment 7.3.1), or on the
     * page of the plugin (before, and the decisions made there before an update).
     */
    public static function decisionOf(SyncMapping $mapping, string $contactId): ?string
    {
        if (static::coreReviews()) {
            $decision = \Exceedone\Exment\Model\SyncReview::decision((int) $mapping->id, $contactId);
            if ($decision !== null) {
                return $decision;
            }
        }

        return State::decision((int) $mapping->sync_connection_id, $contactId);
    }

    /**
     * The customers there that might be the same one (the same name, or the same registration number).
     *
     * @param array<string, mixed> $values
     * @return array<int, array{id: int, name: string}>
     */
    protected function candidates(CustomTable $table, array $values): array
    {
        $name = Mapper::normalizeName(is_string($values['customer_name'] ?? null) ? $values['customer_name'] : null);
        $number = is_string($values['registration_number'] ?? null) ? $values['registration_number'] : '';
        if ($name === '' && $number === '') {
            return [];
        }
        $found = [];
        foreach ($table->getValueModel()->query()->orderBy('id')->limit(5000)->get() as $customer) {
            $same = ($name !== '' && Mapper::normalizeName(strval($customer->getValue('customer_name'))) === $name)
                || ($number !== '' && strval($customer->getValue('registration_number')) === $number);
            if ($same) {
                $found[] = ['id' => (int) $customer->id, 'name' => strval($customer->getValue('customer_name'))];
            }
            if (count($found) >= 5) {
                break;
            }
        }

        return $found;
    }

    public function api(): MisocaApi
    {
        $send = static::$send ?? function (string $method, string $url, array $headers, ?string $body) {
            $request = Http::withHeaders($headers)->timeout(60)->connectTimeout(10);
            if ($body !== null) {
                $request = $request->withBody($body, $headers['Content-Type'] ?? 'application/x-www-form-urlencoded');
            }
            // each method as it is: the states of an invoice are PUT (set) and DELETE (unset); sent as GET,
            // Misoca did not change them
            $response = $request->send(strtoupper($method), $url);
            $out = [];
            foreach ($response->headers() as $name => $values) {
                $out[strtolower($name)] = is_array($values) ? implode(', ', $values) : strval($values);
            }

            return [$response->status(), $out, $response->body()];
        };

        $api = new MisocaApi($send, static::$base);
        // on a page, a request does not wait minutes for Misoca (429): it says "later" instead;
        // the schedule (the console, the queue) waits as Misoca says
        return app()->runningInConsole() ? $api : $api->waitUpTo(static::PAGE_WAIT);
    }

    /**
     * The access token of a connection; a new one by the refresh token when it ends within a minute.
     */
    public function token(?SyncConnection $connection): string
    {
        if (!isset($connection)) {
            throw new MisocaException('unauthorized');
        }
        $token = $connection->secret('access_token');
        $expires = (int) ($connection->settings['token_expires_at'] ?? 0);
        if (is_string($token) && $token !== '' && ($expires === 0 || $expires > time() + 60)) {
            return $token;
        }
        $refresh = $connection->secret('refresh_token');
        $clientId = $connection->secret('client_id');
        $clientSecret = $connection->secret('client_secret');
        if (!is_string($refresh) || $refresh === '' || !is_string($clientId) || !is_string($clientSecret)) {
            throw new MisocaException('unauthorized');
        }
        $tokens = $this->api()->tokenFromRefresh($clientId, $clientSecret, $refresh);
        static::keepTokens($connection, $tokens);

        return $tokens['access_token'];
    }

    /**
     * @param array{access_token: string, refresh_token: string|null, expires_at: int|null} $tokens
     */
    public static function keepTokens(SyncConnection $connection, array $tokens): void
    {
        $connection->setSecret('access_token', $tokens['access_token']);
        if ($tokens['refresh_token'] !== null) {
            $connection->setSecret('refresh_token', $tokens['refresh_token']);
        }
        $settings = (array) $connection->settings;
        $settings['token_expires_at'] = $tokens['expires_at'];
        $settings['connected_at'] = date('Y-m-d H:i:s');
        $connection->settings = $settings;
        $connection->save();
    }

    /** A message without a secret. */
    protected function message(\Throwable $e): string
    {
        if ($e instanceof MisocaException && $e->reason === 'unauthorized') {
            return Lang::t('reconnect');
        }
        if ($e instanceof MisocaException && $e->reason === 'busy') {
            return Lang::t('busy');
        }

        return $e instanceof MisocaException || $e instanceof SyncException ? $e->getMessage() : get_class($e);
    }
}
