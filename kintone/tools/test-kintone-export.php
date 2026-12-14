<?php
// The export of the kintone connector (KintoneExportConnector) against the installed Exment:
// the class loads and implements the interfaces of the data sync of this Exment (7.3 and 8.0),
// the plugin registers it, and a record is tried and sent to a fake kintone (nothing leaves
// this machine).
//
//   php kintone/tools/test-kintone-export.php   (Exment from .github/ci/vendor; composer update there first)

require __DIR__ . '/../../.github/ci/bootstrap.php';

use App\Plugins\ExmentKintone\KintoneApi;
use App\Plugins\ExmentKintone\KintoneConnector;
use App\Plugins\ExmentKintone\KintoneExportConnector;
use App\Plugins\ExmentKintone\Lang;
use App\Plugins\ExmentKintone\Plugin;
use Exceedone\Exment\Model\CustomValue;
use Exceedone\Exment\Model\SyncConnection;
use Exceedone\Exment\Model\SyncLink;
use Exceedone\Exment\Model\SyncMapping;
use Exceedone\Exment\Services\Sync\SyncConnector;
use Exceedone\Exment\Services\Sync\SyncConnectors;
use Exceedone\Exment\Services\Sync\SyncException;
use Exceedone\Exment\Services\Sync\SyncExporter;
use Exceedone\Exment\Services\Sync\SyncExportResult;

$failed = 0;
function check(string $name, bool $ok): void
{
    global $failed;
    echo ($ok ? 'ok   ' : 'FAIL ') . $name . "\n";
    $failed += $ok ? 0 : 1;
}

// the least of an application: the locale for Lang::t
$app = new Illuminate\Foundation\Application(sys_get_temp_dir());
$app->instance('config', new Illuminate\Config\Repository(['app' => ['locale' => 'en', 'timezone' => 'Asia/Tokyo']]));
Illuminate\Support\Facades\Facade::setFacadeApplication($app);

if (!interface_exists(SyncExporter::class)) {
    echo "This Exment has no export of the data sync (7.3.2 or later). Nothing to check.\n";
    exit(0);
}

// the plugin registers the connector that can send
require_once __DIR__ . '/../ExmentKintone/Lang.php';
require_once __DIR__ . '/../ExmentKintone/KintoneApi.php';
require_once __DIR__ . '/../ExmentKintone/Plugin.php';
Plugin::registerConnector();
$registered = (new ReflectionClass(SyncConnectors::class))->getStaticPropertyValue('connectors');
check('registered: kintone', isset($registered['kintone']));
check('registered: the export connector', ($registered['kintone'] ?? null) instanceof KintoneExportConnector);
check('implements SyncConnector and SyncExporter', ($registered['kintone'] ?? null) instanceof SyncConnector && ($registered['kintone'] ?? null) instanceof SyncExporter);
check('capabilities: import and export', (new KintoneExportConnector())->capabilities('1') === ['import' => true, 'export' => true]);

// a fake kintone
$records = ['7' => true];
$writes = [];
$fail = null;
$api = new KintoneApi(function (string $path, array $query) use (&$records) {
    if ($path === '/k/v1/app/form/fields.json') {
        return [200, json_encode(['properties' => [
            'title' => ['type' => 'SINGLE_LINE_TEXT', 'code' => 'title'],
            'qty' => ['type' => 'NUMBER', 'code' => 'qty'],
            'due' => ['type' => 'DATE', 'code' => 'due'],
            'at' => ['type' => 'DATETIME', 'code' => 'at'],
            'owner' => ['type' => 'USER_SELECT', 'code' => 'owner'],
            'tags' => ['type' => 'CHECK_BOX', 'code' => 'tags'],
            'made' => ['type' => 'CREATED_TIME', 'code' => 'made'],
            'file' => ['type' => 'FILE', 'code' => 'file'],
        ]]), 'application/json'];
    }
    if ($path === '/k/v1/records.json') {
        preg_match('/\$id = (\d+)/', strval($query['query'] ?? ''), $m);
        $found = isset($m[1], $records[$m[1]]) ? [['$id' => ['type' => '__ID__', 'value' => $m[1]]]] : [];
        return [200, json_encode(['records' => $found]), 'application/json'];
    }
    return [404, json_encode(['code' => 'GAIA_XX', 'message' => 'not here']), 'application/json'];
}, function (string $method, string $path, array $body) use (&$writes, &$records, &$fail) {
    $writes[] = [$method, $path, $body];
    if ($fail !== null) {
        return $fail;
    }
    if ($method === 'PUT') {
        if (!isset($records[strval($body['id'])])) {
            return [404, json_encode(['code' => 'GAIA_RE01', 'message' => 'The record is not found.'])];
        }
        return [200, json_encode(['revision' => '2'])];
    }
    $records['8'] = true;
    return [200, json_encode(['id' => '8', 'revision' => '1'])];
});

$connector = new class ($api) extends KintoneExportConnector {
    public function __construct(private KintoneApi $fake)
    {
    }

    protected function api(SyncConnection $connection): KintoneApi
    {
        return $this->fake;
    }
};

$connection = new SyncConnection();
$connection->connector = 'kintone';
$connection->settings = ['domain' => 'example'];
$mapping = new SyncMapping();
$mapping->remote_object = '12';
$mapping->field_map = [
    ['remote' => 'title', 'column' => 'title'],
    ['remote' => 'qty', 'column' => 'qty'],
    ['remote' => 'due', 'column' => 'due'],
    ['remote' => 'at', 'column' => 'at'],
    ['remote' => 'owner', 'column' => 'owner'],
    ['remote' => 'tags', 'column' => 'tags'],
    ['remote' => 'made', 'column' => 'made'],
    ['remote' => 'file', 'column' => 'file'],
    ['remote' => 'gone', 'column' => 'gone'],
    ['remote' => '$id', 'column' => 'id'],
    ['remote' => '', 'column' => 'empty'],
];
$mapping->setRelation('connection', $connection);

// off unless the connection allows it
check('blocked: not set', $connector->exportBlocked($mapping) === Lang::t('export_off'));
$connection->settings = ['domain' => 'example', 'allow_export' => 'no'];
check('blocked: no', $connector->exportBlocked($mapping) !== null);
$connection->settings = ['domain' => 'example', 'allow_export' => ' YES '];
check('allowed: yes', $connector->exportBlocked($mapping) === null);
$noConnection = new SyncMapping();
$noConnection->setRelation('connection', null);
check('blocked: no connection', $connector->exportBlocked($noConnection) !== null);

// the values of a record (a record of Exment without a table: only getValue is asked)
$fakeRecord = function (array $values): CustomValue {
    $record = new class () extends CustomValue {
        /** @var array<string, mixed> */
        public array $fake = [];

        /**
         * Without a table: Exment's constructor is not called; the values are the attributes.
         *
         * @param array<string, mixed> $attributes
         */
        public function __construct(array $attributes = [])
        {
            $this->fake = $attributes;
        }

        public function getValue($column, $label = false, $options = [])
        {
            return $this->fake[$column] ?? null;
        }

        public function getLabel($label_columns = null)
        {
            return 'label';
        }
    };
    $record->fake = $values;
    return $record;
};
$owner = $fakeRecord(['user_code' => 'taro']);
$record = $fakeRecord([
    'title' => 'Item <1>',
    'qty' => 3,
    'due' => '2026-12-02',
    'at' => new Carbon\Carbon('2026-12-02 10:00:00', 'Asia/Tokyo'),
    'owner' => collect([$owner]),
    'tags' => ['a', 'b'],
    'made' => '2026-12-01',
    'file' => 'x.pdf',
    'gone' => 'x',
]);
$values = $connector->exportValues($mapping, $record);
check('values: the fields of the mapping, by code', array_keys($values) === ['at', 'due', 'file', 'gone', 'made', 'owner', 'qty', 'tags', 'title']);
check('values: not $id or an empty code', !isset($values['$id']) && !isset($values['']));
check('values: a time with its offset', $values['at'] === '2026-12-02T10:00:00+09:00');
check('values: a user by its code', $values['owner'] === ['taro']);
check('values: a list', $values['tags'] === ['a', 'b']);
check('values: text as is', $values['title'] === 'Item <1>' && $values['qty'] === 3);

// the trial of a new record: nothing written
$result = $connector->export($mapping, $record, $values, null, true);
check('trial new: created', $result->kind === SyncExportResult::CREATED && $result->remoteId === null);
check('trial new: nothing written', count($writes) === 0);
check('trial new: the fields left out are named', count($result->notes) === 1 && str_contains($result->notes[0], 'made') && str_contains($result->notes[0], 'file') && str_contains($result->notes[0], 'gone'));
check('trial new: the summary', ($result->summary['title'] ?? null) === 'Item <1>' && ($result->summary['owner'] ?? null) === 'taro');

// the send of a new record: POST
$result = $connector->export($mapping, $record, $values, null, false);
check('send new: created 8', $result->kind === SyncExportResult::CREATED && $result->remoteId === '8');
check('send new: the address', $result->url === 'https://example.cybozu.com/k/12/show#record=8');
check('send new: POST record.json', count($writes) === 1 && $writes[0][0] === 'POST' && $writes[0][1] === '/k/v1/record.json' && $writes[0][2]['app'] === '12');
$sent = $writes[0][2]['record'] ?? [];
check('send new: the types of kintone', ($sent['qty']['value'] ?? null) === '3' && ($sent['due']['value'] ?? null) === '2026-12-02' && ($sent['at']['value'] ?? null) === '2026-12-02T10:00:00+09:00' && ($sent['owner']['value'] ?? null) === [['code' => 'taro']] && ($sent['tags']['value'] ?? null) === ['a', 'b']);
check('send new: not the fields kintone makes, files or unknown', !isset($sent['made']) && !isset($sent['file']) && !isset($sent['gone']));

// with a link: changed, never added again
$link = new SyncLink();
$link->remote_id = '7';
$writes = [];
$result = $connector->export($mapping, $record, $values, $link, true);
check('trial linked: updated, nothing written', $result->kind === SyncExportResult::UPDATED && count($writes) === 0);
$result = $connector->export($mapping, $record, $values, $link, false);
check('send linked: PUT on the same id', $result->kind === SyncExportResult::UPDATED && count($writes) === 1 && $writes[0][0] === 'PUT' && strval($writes[0][2]['id']) === '7');

// a record gone in kintone: skipped, on the trial and on the send
unset($records['7']);
$writes = [];
$result = $connector->export($mapping, $record, $values, $link, true);
check('trial gone: skipped', $result->kind === SyncExportResult::SKIPPED && count($writes) === 0 && str_contains(implode(' ', $result->notes), '7'));
$result = $connector->export($mapping, $record, $values, $link, false);
check('send gone (GAIA_RE01): skipped', $result->kind === SyncExportResult::SKIPPED && count($writes) === 1);

// another error of kintone: an error of the sync with kintone's code, no secret
$fail = [403, json_encode(['code' => 'GAIA_NO01', 'message' => 'No permission.'])];
try {
    $connector->export($mapping, $record, $values, null, false);
    check('send denied: an error', false);
} catch (SyncException $e) {
    check('send denied: an error with the code', str_contains($e->getMessage(), 'GAIA_NO01'));
}
$fail = null;

// nothing to send
$result = $connector->export($mapping, $record, ['made' => 'x', 'file' => 'y'], null, false);
check('nothing to send: skipped', $result->kind === SyncExportResult::SKIPPED && str_contains(implode(' ', $result->notes), Lang::t('export_nothing')));

// a connection that cannot write (the import-only api)
$readOnly = new class (new KintoneApi(fn () => [200, json_encode(['properties' => ['title' => ['type' => 'SINGLE_LINE_TEXT']]]), 'application/json'])) extends KintoneExportConnector {
    public function __construct(private KintoneApi $fake)
    {
    }

    protected function api(SyncConnection $connection): KintoneApi
    {
        return $this->fake;
    }
};
try {
    $readOnly->export($mapping, $record, ['title' => 'x'], null, false);
    check('read only: an error', false);
} catch (SyncException $e) {
    check('read only: an error', true);
}

// the import-only connector stays as it was
check('import connector: no export', !(new KintoneConnector()) instanceof SyncExporter);

echo $failed === 0 ? "All passed.\n" : $failed . " failed.\n";
exit($failed === 0 ? 0 : 1);
