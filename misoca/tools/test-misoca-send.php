<?php
// ExmentMisoca: what the connector really sends (MisocaConnector::api(), Laravel's HTTP client) to a fake
// Misoca: the method, the address and the body of each call, and an error answer. Nothing leaves this
// machine: the HTTP client is faked and any request the fake does not answer fails the test
// (preventStrayRequests).
//
//   php misoca/tools/test-misoca-send.php   (Exment from .github/ci/vendor; composer update there first)

require __DIR__ . '/../../.github/ci/bootstrap.php';

use App\Plugins\ExmentMisoca\MisocaConnector;
use App\Plugins\ExmentMisoca\MisocaException;
use Illuminate\Http\Client\Factory;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Facade;
use Illuminate\Support\Facades\Http;

$failed = 0;
function check(string $name, bool $ok, $extra = null): void
{
    global $failed;
    echo ($ok ? 'ok   ' : 'FAIL ') . $name . ($ok || $extra === null ? '' : '  ' . json_encode($extra, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)) . "\n";
    $failed += $ok ? 0 : 1;
}

foreach (['\Exceedone\Exment\Services\Sync\SyncConnector', '\Exceedone\Exment\Services\Sync\SyncWriter', '\Exceedone\Exment\Services\Sync\SyncFinisher'] as $interface) {
    if (!interface_exists($interface)) {
        echo "This Exment has no $interface (the data sync of 7.3.1 or later). Nothing to check.\n";
        exit(0);
    }
}
if (!method_exists(Factory::class, 'preventStrayRequests')) {
    echo "This Laravel cannot refuse the requests a fake does not answer. Nothing is checked.\n";
    exit(0);
}

$dir = __DIR__ . '/../ExmentMisoca';
foreach (['MisocaException', 'MisocaApi', 'Lang', 'Mapper', 'MisocaConnector'] as $class) {
    require_once "$dir/$class.php";
}

// the least of an application: app()->runningInConsole() and the Http facade
$app = new Illuminate\Foundation\Application(sys_get_temp_dir());
Facade::setFacadeApplication($app);
$app->instance(Factory::class, new Factory());
$app->instance('translator', new Illuminate\Translation\Translator(new Illuminate\Translation\ArrayLoader(), 'en'));

const FAKE = 'https://misoca.invalid';
const TOKEN = 'made-up-token';

// the fake Misoca: every call is written down; an answer chosen by the test for the states
$calls = [];
$stateAnswer = [200, '{}'];
// true: the creation of an invoice gets no answer (a time-out)
$noAnswer = false;
Http::preventStrayRequests();
Http::fake(function (Request $request) use (&$calls, &$stateAnswer, &$noAnswer) {
    $url = $request->url();
    $calls[] = ['method' => $request->method(), 'url' => $url, 'body' => $request->body()];
    if (strpos($url, FAKE . '/') !== 0) {
        throw new \LogicException('the test called an address that is not the fake Misoca: ' . $url);
    }
    $path = strval(parse_url($url, PHP_URL_PATH));
    if (preg_match('#^/api/v3/invoice/\d+/(paid|submitted)$#', $path) === 1) {
        // the state calls: only PUT (set) and DELETE (unset) change a state in Misoca
        if (!in_array($request->method(), ['PUT', 'DELETE'], true)) {
            return Http::response('{"error":"not found"}', 404);
        }
        return Http::response($stateAnswer[1], $stateAnswer[0]);
    }
    if ($request->method() === 'POST' && $path === '/api/v3/invoice') {
        if ($noAnswer) {
            throw new \Illuminate\Http\Client\ConnectionException('made-up: timed out');
        }
        return Http::response('{"id":71}', 200);
    }
    if ($request->method() === 'GET' && $path === '/api/v3/contacts') {
        return Http::response('[]', 200);
    }
    return Http::response('{"error":"not found"}', 404);
});

MisocaConnector::$base = FAKE;
MisocaConnector::$send = null; // the connector's own HTTP call
$api = (new MisocaConnector())->api();
$last = function () use (&$calls): array {
    return $calls[count($calls) - 1] ?? [];
};
$nth = function (int $i) use (&$calls): array {
    return $calls[$i] ?? [];
};
// a call that fails is a failed check, not the end of the test
$safe = function (string $name, callable $call) {
    try {
        return $call();
    } catch (\Throwable $e) {
        check($name . ': answered', false, get_class($e) . ': ' . $e->getMessage());
        return null;
    }
};

// set paid: PUT with a body ({} : Misoca takes the due date)
$calls = [];
$safe('paid on', fn () => $api->state(TOKEN, 'PUT', 'invoice/5/paid'));
check('paid on: sent as PUT', ($last()['method'] ?? null) === 'PUT', $last());
check('paid on: to invoice/5/paid', ($last()['url'] ?? null) === FAKE . '/api/v3/invoice/5/paid', $last());
check('paid on: with the body {}', ($last()['body'] ?? null) === '{}', $last());

// unset submitted: DELETE without a body
$calls = [];
$safe('submitted off', fn () => $api->state(TOKEN, 'DELETE', 'invoice/5/submitted'));
check('submitted off: sent as DELETE', ($last()['method'] ?? null) === 'DELETE', $last());
check('submitted off: to invoice/5/submitted', ($last()['url'] ?? null) === FAKE . '/api/v3/invoice/5/submitted', $last());
check('submitted off: no body', ($last()['body'] ?? null) === '', $last());

// set submitted, unset paid
$calls = [];
$safe('submitted on', fn () => $api->state(TOKEN, 'PUT', 'invoice/6/submitted'));
$safe('paid off', fn () => $api->state(TOKEN, 'DELETE', 'invoice/6/paid'));
check('submitted on, paid off: PUT then DELETE', array_column($calls, 'method') === ['PUT', 'DELETE'], $calls);
check('submitted on: no body', ($nth(0)['body'] ?? null) === '', $calls);

// the other calls as before: a create is a POST with the JSON, a list a GET
$calls = [];
$made = $safe('create', fn () => $api->post(TOKEN, 'invoice', ['subject' => 'made-up']));
check('create: POST with the JSON', ($last()['method'] ?? null) === 'POST' && ($last()['body'] ?? null) === '{"subject":"made-up"}' && ($made['id'] ?? null) === 71, $last());
$calls = [];
$safe('list', fn () => $api->get(TOKEN, 'contacts', ['page' => 1, 'per_page' => 1]));
check('list: GET', ($last()['method'] ?? null) === 'GET' && strpos(strval($last()['url'] ?? ''), FAKE . '/api/v3/contacts?') === 0, $last());

// an error answer is not "done": the state call stops with the reason (the export of the invoice fails)
foreach ([[422, '{"error":"unprocessable"}'], [500, ''], [401, '{"error":"unauthorized"}']] as $answer) {
    $stateAnswer = $answer;
    $calls = [];
    $error = null;
    try {
        $api->state(TOKEN, 'PUT', 'invoice/7/paid');
    } catch (MisocaException $e) {
        $error = $e;
    }
    check('an answer ' . $answer[0] . ' stops the state call', $error !== null, $calls);
    check('an answer ' . $answer[0] . ': the token is not in the message', $error === null || strpos($error->getMessage(), TOKEN) === false);
}
$stateAnswer = [200, '{}'];

// a refused call is refused before it is sent
$calls = [];
try {
    $api->state(TOKEN, 'PUT', 'invoice/8/send_by_postal_mail');
    check('a call that is not a state is refused', false);
} catch (MisocaException $e) {
    check('a call that is not a state is refused', true);
}
check('and nothing was sent', $calls === [], $calls);

// ---- a new invoice whose state cannot be set: the invoice is in Misoca, so the record is linked to it at once
// (a send again sets the state only and makes no second invoice), and the send is told as failed
if (interface_exists('\\Exceedone\\Exment\\Services\\Sync\\SyncOAuth') && interface_exists('\\Exceedone\\Exment\\Services\\Sync\\SyncExporter')) {
    require_once "$dir/MisocaOAuthConnector.php";
    require_once "$dir/MisocaExportConnector.php";
    $exporter = new class () extends \App\Plugins\ExmentMisoca\MisocaExportConnector {
        /** @var array<int, array{0: int, 1: string}> */
        public array $madeLinks = [];

        /** @var array<int, int> the links made when the states were sent, at each send of them */
        public array $linksAtStates = [];

        public function token(?\Exceedone\Exment\Model\SyncConnection $connection): string
        {
            return TOKEN;
        }

        protected function linkCreated(\Exceedone\Exment\Model\SyncMapping $mapping, \Exceedone\Exment\Model\CustomValue $record, string $remoteId): void
        {
            $this->madeLinks[] = [intval($record->id), $remoteId];
        }

        protected function setStates(\Exceedone\Exment\Model\SyncMapping $mapping, array $calls): void
        {
            $this->linksAtStates[] = count($this->madeLinks);
            parent::setStates($mapping, $calls);
        }

        protected static function customerName(\Exceedone\Exment\Model\CustomValue $record): ?string
        {
            return 'Made-up Trading';
        }

        protected static function totalOf(\Exceedone\Exment\Model\CustomValue $record): ?int
        {
            return 3300;
        }
    };
    $mapping = new \Exceedone\Exment\Model\SyncMapping();
    $mapping->remote_object = 'invoices';
    $mapping->setRelation('connection', new \Exceedone\Exment\Model\SyncConnection());
    /** @var \Exceedone\Exment\Model\CustomValue $record */
    // a record of no table, without the database
    $record = new class () extends \Exceedone\Exment\Model\CustomValue {
    };
    $record->setRawAttributes(['id' => 31]);
    $values = ['contact_id' => '11', 'issue_date' => '2026-12-01', 'items' => [], '_state' => ['submitted' => true, 'paid' => false]];

    // the state answered with an error
    $stateAnswer = [422, '{"error":"unprocessable"}'];
    $calls = [];
    $error = null;
    try {
        $exporter->export($mapping, $record, $values, null, false);
    } catch (\Throwable $e) {
        $error = $e;
    }
    $stateAnswer = [200, '{}'];
    check('state failed: the invoice was made (POST invoice)', ($nth(0)['method'] ?? null) === 'POST' && ($nth(0)['url'] ?? null) === FAKE . '/api/v3/invoice', $calls);
    check('state failed: then PUT invoice/71/submitted', ($nth(1)['method'] ?? null) === 'PUT' && ($nth(1)['url'] ?? null) === FAKE . '/api/v3/invoice/71/submitted', $calls);
    check('state failed: the send is told as failed', $error instanceof \Exceedone\Exment\Services\Sync\SyncException, $error === null ? null : get_class($error));
    check('state failed: the message says the invoice was made', $error !== null && str_contains($error->getMessage(), 'export_state_failed'), $error === null ? null : $error->getMessage());
    check('state failed: the record is linked to the invoice made', $exporter->madeLinks === [[31, '71']], $exporter->madeLinks);
    check('state failed: linked before the states were sent', $exporter->linksAtStates === [1], $exporter->linksAtStates);

    // the state answered: no link kept by the connector (the engine keeps it), the result "created"
    $exporter->madeLinks = [];
    $exporter->linksAtStates = [];
    $calls = [];
    $result = $safe('state set', fn () => $exporter->export($mapping, $record, $values, null, false));
    check('state set: created, with the id', $result !== null && $result->kind === 'created' && $result->remoteId === '71', $result);
    check('state set: POST then PUT', array_column($calls, 'method') === ['POST', 'PUT'], $calls);
    // linked as soon as Misoca gave the id: a process that ends while the states are sent leaves the link
    check('state set: linked to the invoice made', $exporter->madeLinks === [[31, '71']], $exporter->madeLinks);
    check('state set: linked before the states were sent', $exporter->linksAtStates === [1], $exporter->linksAtStates);

    // no answer to the creation: maybe made in Misoca; told so, and no link (there is no id)
    $exporter->madeLinks = [];
    $exporter->linksAtStates = [];
    $noAnswer = true;
    $calls = [];
    $error = null;
    try {
        $exporter->export($mapping, $record, $values, null, false);
    } catch (\Throwable $e) {
        $error = $e;
    }
    $noAnswer = false;
    check('no answer: the send is told as failed', $error instanceof \Exceedone\Exment\Services\Sync\SyncException, $error === null ? null : get_class($error));
    check('no answer: the message says it may be in Misoca', $error !== null && str_contains($error->getMessage(), 'export_no_answer'), $error === null ? null : $error->getMessage());
    check('no answer: no link, no state sent', $exporter->madeLinks === [] && $exporter->linksAtStates === [], [$exporter->madeLinks, $calls]);
} else {
    echo "This Exment has no OAuth or export of the data sync: the send of an invoice is not checked.\n";
}

echo $failed === 0 ? "all ok\n" : "$failed failed\n";
exit($failed === 0 ? 0 : 1);
