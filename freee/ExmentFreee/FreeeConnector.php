<?php

namespace App\Plugins\ExmentFreee;

use Carbon\Carbon;
use Exceedone\Exment\Model\CustomTable;
use Exceedone\Exment\Model\CustomValue;
use Exceedone\Exment\Model\SyncConnection;
use Exceedone\Exment\Model\SyncLink;
use Exceedone\Exment\Model\SyncMapping;
use Exceedone\Exment\Model\SyncReview;
use Exceedone\Exment\Services\Sync\ChangesPage;
use Exceedone\Exment\Services\Sync\RemoteField;
use Exceedone\Exment\Services\Sync\RemoteItem;
use Exceedone\Exment\Services\Sync\RemoteObject;
use Exceedone\Exment\Services\Sync\SyncConnector;
use Exceedone\Exment\Services\Sync\SyncException;
use Exceedone\Exment\Services\Sync\SyncExporter;
use Exceedone\Exment\Services\Sync\SyncExportResult;
use Exceedone\Exment\Services\Sync\SyncOAuth;
use Exceedone\Exment\Services\Sync\SyncWriter;
use Exceedone\Exment\Services\Sync\SyncWriteResult;
use Illuminate\Support\Facades\Http;

/**
 * freee 会計 for the data sync of Exment 7.3.1 (OAuth, reviews, export).
 *
 * - Partners ↔ customers. Import: a partner that may be a customer already waits for a person.
 *   Export: create or update.
 * - Items ↔ items (freee keeps only their names). Import and export.
 * - Deals ↔ invoices. Export: an invoice sent as a deal of sales (income). The import reads back
 *   only the state of paying of the deals sent from Exment (settled → paid, partly → partially paid).
 *
 * Nothing else changes freee: no payment, no deletion (FreeeApi::WRITES).
 */
class FreeeConnector implements SyncConnector, SyncWriter, SyncOAuth, SyncExporter
{
    use EncryptedSent;

    const KEY = 'freee';

    /** freee counts the calls a day (3,000 to 10,000 by the plan): slow and steady */
    const CALLS_PER_MINUTE = 30;

    /** @var callable|null the HTTP of the tests (method, url, headers, body) → [status, headers, body] */
    public static $send = null;
    public static string $base = FreeeApi::BASE;
    public static string $accounts = FreeeApi::ACCOUNTS;

    public function key(): string
    {
        return self::KEY;
    }

    public function label(): string
    {
        return 'freee 会計';
    }

    public function settingFields(): array
    {
        return ['company_id' => Lang::t('setting_company_id')];
    }

    public function secretFields(): array
    {
        return ['client_id' => Lang::t('secret_client_id'), 'client_secret' => Lang::t('secret_client_secret')];
    }

    public function test(SyncConnection $connection): ?string
    {
        try {
            $this->api()->get($this->token($connection), 'api/1/companies/' . $this->companyId($connection));
            return null;
        } catch (\Throwable $e) {
            return $this->message($e);
        }
    }

    public function objects(SyncConnection $connection): array
    {
        return array_map(fn ($key) => new RemoteObject($key, Mapper::OBJECTS[$key]['label']), Mapper::ORDER);
    }

    public function fields(SyncConnection $connection, string $object): array
    {
        // written by the connector (SyncWriter): no field map to choose
        return [new RemoteField('id', 'ID', 'text')];
    }

    public function changes(SyncConnection $connection, string $object, ?string $cursor, int $limit): ChangesPage
    {
        if (!array_key_exists($object, Mapper::OBJECTS)) {
            throw new SyncException('unknown unit: ' . $object);
        }
        $company = $this->companyId($connection);
        $query = ['company_id' => $company] + ($object === 'deals' ? ['type' => 'income'] : []);
        $list = $this->api()->all($this->token($connection), 'api/1/' . $object, $object, $query, $object === 'deals' ? 100 : 500);
        $rows = [];
        foreach ($list as $row) {
            if (isset($row['id'])) {
                $rows[] = ['id' => strval($row['id']), 'at' => strval(Mapper::pick($row, ['update_date', 'issue_date']) ?? ''), 'row' => $row];
            }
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
            $items[] = new RemoteItem($row['id'], $row['row'], $row['at'] !== '' ? Carbon::parse($row['at']) : null);
            $last = $row['at'] . '|' . $row['id'];
        }
        return new ChangesPage($items, $last, $done);
    }

    public function allIds(SyncConnection $connection, string $object): ?array
    {
        // removed in freee: kept in Exment
        return null;
    }

    public function attachments(SyncConnection $connection, string $object, RemoteItem $item): array
    {
        return [];
    }

    public function capabilities(string $object): array
    {
        $known = array_key_exists($object, Mapper::OBJECTS);
        return ['import' => $known, 'export' => $known];
    }

    public function callsPerMinute(): int
    {
        return self::CALLS_PER_MINUTE;
    }

    // ---------------------------------------------------------------- the import

    public function write(SyncMapping $mapping, RemoteItem $item, bool $dry): SyncWriteResult
    {
        $table = $this->table($mapping);
        $linked = $this->linked($mapping, $item->id, $table);
        switch ($mapping->remote_object) {
            case 'partners':
                $values = Mapper::customer($item->values);
                if (!isset($linked)) {
                    $decision = SyncReview::decision((int) $mapping->id, $item->id);
                    if ($decision !== null && ctype_digit($decision)) {
                        $linked = $table->getValueModel()->query()->find((int) $decision);
                    } elseif ($decision === null) {
                        $candidates = $this->candidates($table, $values);
                        if ($candidates !== []) {
                            return SyncWriteResult::review(strval($values['customer_name'] ?? $item->id), $candidates);
                        }
                    }
                }
                return $this->save($linked ?? $table->getValueModel(), $values, $dry, isset($linked) ? SyncWriteResult::UPDATED : SyncWriteResult::CREATED, !isset($linked));
            case 'items':
                $values = Mapper::item($item->values);
                if (!isset($linked) && isset($values['item_name'])) {
                    // an item of the same name there is that one
                    $linked = $table->getValueModel()->query()->where(static::queryKey($table, 'item_name'), $values['item_name'])->first();
                }
                return $this->save($linked ?? $table->getValueModel(), $values, $dry, isset($linked) ? SyncWriteResult::UPDATED : SyncWriteResult::CREATED, !isset($linked));
            default:
                // the deals: only the state of paying of an invoice sent from Exment
                if (!isset($linked)) {
                    return new SyncWriteResult(SyncWriteResult::SKIPPED, null, [Lang::t('note_deal_not_sent', ['id' => $item->id])]);
                }
                $status = Mapper::invoiceStatus($item->values);
                if ($status === null || strval($linked->getValue('status')) === $status) {
                    return new SyncWriteResult(SyncWriteResult::UNCHANGED, (int) $linked->id);
                }
                return $this->save($linked, ['status' => $status], $dry, SyncWriteResult::UPDATED, false);
        }
    }

    /**
     * The key to filter $column of $table by: ValueKey::of of Exment 8.0 (on a table that keeps its values in typed
     * columns only, the typed column); an Exment without it: the JSON path, as before.
     */
    public static function queryKey(CustomTable $table, string $column): string
    {
        if (class_exists(\Exceedone\Exment\Services\Storage\ValueKey::class)) {
            return \Exceedone\Exment\Services\Storage\ValueKey::of($table, $column);
        }
        return 'value->' . $column;
    }

    /**
     * @param array<string, mixed> $values
     */
    protected function save(CustomValue $record, array $values, bool $dry, string $kind, bool $all): SyncWriteResult
    {
        if (!$all) {
            // a record there: its own values kept, the empty ones filled (the state always)
            foreach ($values as $key => $value) {
                if ($key !== 'status' && !in_array($record->getValue($key), [null, ''], true)) {
                    unset($values[$key]);
                }
            }
        }
        if ($dry) {
            return new SyncWriteResult($kind, $record->id ?? null);
        }
        $record->setValue($values);
        $record->saved_notify(false);
        $record->save();
        return new SyncWriteResult($kind, (int) $record->id);
    }

    /**
     * The customers there that may be the same (the name, or the registration number).
     *
     * @param array<string, mixed> $values
     * @return array<int, array{id: int, label: string}>
     */
    protected function candidates(CustomTable $table, array $values): array
    {
        $name = preg_replace('/\s+/u', '', strval($values['customer_name'] ?? ''));
        $number = strval($values['registration_number'] ?? '');
        $found = [];
        foreach ($table->getValueModel()->query()->orderBy('id')->limit(5000)->get() as $customer) {
            $same = ($name !== '' && preg_replace('/\s+/u', '', strval($customer->getValue('customer_name'))) === $name)
                || ($number !== '' && strval($customer->getValue('registration_number')) === $number);
            if ($same) {
                $found[] = ['id' => (int) $customer->id, 'label' => strval($customer->getValue('customer_name'))];
            }
            if (count($found) >= 5) {
                break;
            }
        }
        return $found;
    }

    // ---------------------------------------------------------------- the export

    public function exportBlocked(SyncMapping $mapping): ?string
    {
        $connection = $mapping->connection;
        if (!isset($connection) || !$connection->hasSecret('access_token')) {
            return Lang::t('export_connect_first');
        }
        return null;
    }

    public function exportValues(SyncMapping $mapping, CustomValue $record): array
    {
        $values = (array) $record->value;
        switch ($mapping->remote_object) {
            case 'partners':
                return Mapper::toPartner($values);
            case 'items':
                return Mapper::toItem($values);
        }
        $lines = [];
        $lineTable = CustomTable::getEloquent('sales_invoice_detail');
        if ($lineTable instanceof CustomTable) {
            foreach ($lineTable->getValueModel()->query()->where('parent_id', $record->id)->where('parent_type', 'sales_invoice')->get() as $line) {
                $lines[] = (array) $line->value;
            }
            usort($lines, fn ($a, $b) => (int) ($a['sort_no'] ?? 0) <=> (int) ($b['sort_no'] ?? 0));
        }
        // the ids of freee are read when it is sent (export()); here what decides the deal
        return ['header' => array_intersect_key($values, array_flip(['invoice_no', 'invoice_date', 'due_date', 'customer', 'price_mode', 'total'])), 'lines' => $lines];
    }

    public function export(SyncMapping $mapping, CustomValue $record, array $values, ?SyncLink $link, bool $dry): SyncExportResult
    {
        return $this->tellEncrypted($record, $values, $this->send($mapping, $record, $values, $link, $dry));
    }

    /** @param array<string, mixed> $values */
    protected function send(SyncMapping $mapping, CustomValue $record, array $values, ?SyncLink $link, bool $dry): SyncExportResult
    {
        $connection = $mapping->connection;
        $object = $mapping->remote_object;
        $company = $this->companyId($connection);
        $token = $this->token($connection);
        $api = $this->api();
        $notes = [];

        if ($object === 'deals') {
            $partner = $this->partnerIdOf($mapping, $values['header']['customer'] ?? null);
            if ($partner === null) {
                return new SyncExportResult(SyncExportResult::SKIPPED, null, null, [Lang::t('export_customer_first')]);
            }
            if (!isset($values['header']['invoice_date'])) {
                return new SyncExportResult(SyncExportResult::SKIPPED, null, null, [Lang::t('export_need_date')]);
            }
            $taxes = $api->get($token, 'api/1/taxes/companies/' . $company)['taxes'] ?? [];
            $account = $this->salesAccountId($company, $token);
            if ($account === null) {
                return new SyncExportResult(SyncExportResult::SKIPPED, null, null, [Lang::t('export_no_account')]);
            }
            $made = Mapper::toDeal($values['header'], $values['lines'], $partner, $account, is_array($taxes) ? $taxes : []);
            if ($made['missing_tax'] !== []) {
                return new SyncExportResult(SyncExportResult::SKIPPED, null, null, [Lang::t('export_tax_unknown', ['names' => implode(', ', $made['missing_tax'])])]);
            }
            if ($made['deal']['details'] === []) {
                return new SyncExportResult(SyncExportResult::SKIPPED, null, null, [Lang::t('export_no_lines')]);
            }
            foreach ($made['notes'] as $note) {
                $notes[] = Lang::t('export_rounding', ['diff' => substr($note, strlen('rounding:'))]);
            }
            $body = $made['deal'] + ['company_id' => $company];
            $summary = [
                Lang::t('sum_ref') => strval($body['ref_number'] ?? ''),
                Lang::t('sum_date') => strval($body['issue_date']),
                Lang::t('sum_rows') => strval(count($body['details'])),
                Lang::t('sum_total') => number_format(array_sum(array_column($body['details'], 'amount'))),
            ];
            if (isset($link)) {
                // a deal paid (even partly) is not changed from Exment: its details would be replaced
                $deal = $api->get($token, 'api/1/deals/' . $link->remote_id, ['company_id' => $company])['deal'] ?? [];
                if (Mapper::hasPayment(is_array($deal) ? $deal : [])) {
                    return new SyncExportResult(SyncExportResult::SKIPPED, $link->remote_id, $link->remote_url, [Lang::t('export_deal_settled')], $summary);
                }
                if (!$dry) {
                    $api->put($token, 'api/1/deals/' . $link->remote_id, $body);
                }
                return new SyncExportResult(SyncExportResult::UPDATED, $link->remote_id, $link->remote_url, $notes, $summary);
            }
            if ($dry) {
                return new SyncExportResult(SyncExportResult::CREATED, null, null, $notes, $summary);
            }
            $json = $api->post($token, 'api/1/deals', $body);
            return $this->made($json['deal']['id'] ?? null, 'deals', $notes, $summary);
        }

        $key = $object === 'partners' ? 'partner' : 'item';
        if (!isset($values['name'])) {
            return new SyncExportResult(SyncExportResult::SKIPPED, null, null, [Lang::t('export_need_name')]);
        }
        $body = $values + ['company_id' => $company];
        $summary = Mapper::summaryOf($values, [Lang::class, 't']);
        if (isset($link)) {
            if (!$dry) {
                $api->put($token, 'api/1/' . $object . '/' . $link->remote_id, $body);
            }
            return new SyncExportResult(SyncExportResult::UPDATED, $link->remote_id, $link->remote_url, $notes, $summary);
        }
        if ($dry) {
            return new SyncExportResult(SyncExportResult::CREATED, null, null, $notes, $summary);
        }
        $json = $api->post($token, 'api/1/' . $object, $body);
        return $this->made($json[$key]['id'] ?? null, $object, $notes, $summary);
    }

    /**
     * @param mixed $id
     * @param array<int, string> $notes
     * @param array<string, string> $summary
     */
    protected function made($id, string $object, array $notes, array $summary): SyncExportResult
    {
        if (!is_scalar($id) || strval($id) === '') {
            throw new FreeeException('json', $object);
        }
        return new SyncExportResult(SyncExportResult::CREATED, strval($id), null, $notes, $summary);
    }

    /** The account item 売上高 of the company (kept for the run). */
    protected function salesAccountId(int $company, string $token): ?int
    {
        static $cache = [];
        if (!array_key_exists($company, $cache)) {
            $cache[$company] = null;
            foreach ((array) ($this->api()->get($token, 'api/1/account_items', ['company_id' => $company, 'keyword' => Mapper::SALES_ACCOUNT])['account_items'] ?? []) as $row) {
                if (($row['name'] ?? null) === Mapper::SALES_ACCOUNT && is_numeric($row['id'] ?? null)) {
                    $cache[$company] = (int) $row['id'];
                    break;
                }
            }
        }
        return $cache[$company];
    }

    /**
     * The partner of freee a customer was sent as or read from (the mapping of the partners of the
     * same connection), or null.
     *
     * @param mixed $customer
     */
    protected function partnerIdOf(SyncMapping $mapping, $customer): ?int
    {
        if (!is_scalar($customer) || strval($customer) === '') {
            return null;
        }
        $partners = SyncMapping::query()->where('sync_connection_id', $mapping->sync_connection_id)->where('remote_object', 'partners')->first();
        if (!$partners instanceof SyncMapping) {
            return null;
        }
        $id = SyncLink::query()->where('sync_mapping_id', $partners->id)->where('custom_value_id', (int) $customer)->value('remote_id');
        return is_numeric($id) ? (int) $id : null;
    }

    // ---------------------------------------------------------------- OAuth

    public function oauthScopes(SyncConnection $connection): array
    {
        // freee gives what the app was made with (read and write): one choice, to say so
        return ['read write' => Lang::t('scope_read_write')];
    }

    public function oauthAuthorizeUrl(SyncConnection $connection, string $redirectUri, string $state, array $scopes): string
    {
        return FreeeApi::authorizeUrl(strval($connection->secret('client_id')), $redirectUri, $state, static::$accounts);
    }

    public function oauthExchange(SyncConnection $connection, string $code, string $redirectUri): ?string
    {
        $clientId = $connection->secret('client_id');
        $clientSecret = $connection->secret('client_secret');
        if (!is_string($clientId) || $clientId === '' || !is_string($clientSecret) || $clientSecret === '') {
            return Lang::t('need_secrets');
        }
        try {
            static::keepTokens($connection, $this->api()->tokenFromCode($clientId, $clientSecret, $code, $redirectUri));
        } catch (FreeeException $e) {
            return $e->getMessage();
        }
        return null;
    }

    // ---------------------------------------------------------------- the tokens, the company

    public function api(): FreeeApi
    {
        $send = static::$send ?? function (string $method, string $url, array $headers, ?string $body) {
            $request = Http::withHeaders($headers)->timeout(60)->connectTimeout(10);
            $response = $body !== null
                ? $request->withBody($body, $headers['Content-Type'] ?? 'application/json')->send($method, $url)
                : $request->send($method, $url);
            $out = [];
            foreach ($response->headers() as $name => $values) {
                $out[strtolower($name)] = is_array($values) ? implode(', ', $values) : strval($values);
            }
            return [$response->status(), $out, $response->body()];
        };
        return new FreeeApi($send, static::$base, static::$accounts);
    }

    /** The access token; a new one by the refresh token (which freee renews each time) when it ends within a minute. */
    public function token(?SyncConnection $connection): string
    {
        if (!isset($connection)) {
            throw new FreeeException('unauthorized');
        }
        $token = $connection->secret('access_token');
        $expires = (int) ($connection->setting('token_expires_at') ?? 0);
        if (is_string($token) && $token !== '' && ($expires === 0 || $expires > time() + 60)) {
            return $token;
        }
        $refresh = $connection->secret('refresh_token');
        $clientId = $connection->secret('client_id');
        $clientSecret = $connection->secret('client_secret');
        if (!is_string($refresh) || $refresh === '' || !is_string($clientId) || !is_string($clientSecret)) {
            throw new FreeeException('unauthorized');
        }
        $tokens = $this->api()->tokenFromRefresh($clientId, $clientSecret, $refresh);
        static::keepTokens($connection, $tokens);
        return $tokens['access_token'];
    }

    /**
     * @param array{access_token: string, refresh_token: string|null, expires_at: int|null, company_id: int|null} $tokens
     */
    public static function keepTokens(SyncConnection $connection, array $tokens): void
    {
        $connection->setSecret('access_token', $tokens['access_token']);
        if ($tokens['refresh_token'] !== null) {
            $connection->setSecret('refresh_token', $tokens['refresh_token']);
        }
        $settings = (array) $connection->settings;
        $settings['token_expires_at'] = $tokens['expires_at'];
        // the company chosen when allowing the app, unless one was set
        if (($settings['company_id'] ?? '') === '' && $tokens['company_id'] !== null) {
            $settings['company_id'] = strval($tokens['company_id']);
        }
        $connection->settings = $settings;
        $connection->save();
    }

    protected function companyId(?SyncConnection $connection): int
    {
        $id = isset($connection) ? $connection->setting('company_id') : null;
        if (!isset($connection) || !is_numeric($id) || (int) $id <= 0) {
            throw new FreeeException('no_company');
        }
        $company = (int) $id;
        // the ids of freee kept in the links belong to one company: another company is refused
        // while there are links (kept with the connection, not shown)
        $settings = (array) $connection->settings;
        $kept = isset($settings['linked_company_id']) ? strval($settings['linked_company_id']) : null;
        $use = Mapper::companyUse($kept, $company, $kept !== null && $kept !== strval($company) && static::hasLinks($connection));
        if ($use === 'changed') {
            throw new FreeeException('company_changed');
        }
        if ($use === 'keep') {
            $settings['linked_company_id'] = strval($company);
            $connection->settings = $settings;
            $connection->save();
        }
        return $company;
    }

    /** Whether a connection has links (ids of freee kept for records). */
    protected static function hasLinks(SyncConnection $connection): bool
    {
        return SyncLink::query()
            ->whereIn('sync_mapping_id', SyncMapping::query()->where('sync_connection_id', $connection->id)->select('id'))
            ->exists();
    }

    protected function table(SyncMapping $mapping): CustomTable
    {
        $table = $mapping->customTable();
        if (!$table instanceof CustomTable) {
            throw new SyncException(Lang::t('no_table', ['table' => strval(Mapper::OBJECTS[$mapping->remote_object]['table'] ?? '')]));
        }
        return $table;
    }

    protected function linked(SyncMapping $mapping, string $remoteId, CustomTable $table): ?CustomValue
    {
        $id = SyncLink::query()->where('sync_mapping_id', $mapping->id)->where('remote_id', $remoteId)->value('custom_value_id');
        $record = is_numeric($id) ? $table->getValueModel()->query()->find((int) $id) : null;
        return $record instanceof CustomValue ? $record : null;
    }

    /** A message without a secret. */
    protected function message(\Throwable $e): string
    {
        if ($e instanceof FreeeException && $e->reason === 'unauthorized') {
            return Lang::t('reconnect');
        }
        if ($e instanceof FreeeException && $e->reason === 'no_company') {
            return Lang::t('no_company');
        }
        if ($e instanceof FreeeException && $e->reason === 'company_changed') {
            return Lang::t('company_changed');
        }
        return $e instanceof FreeeException || $e instanceof SyncException ? $e->getMessage() : get_class($e);
    }
}
