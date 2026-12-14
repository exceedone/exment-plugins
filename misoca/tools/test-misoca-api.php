<?php
// ExmentMisoca: the API of Misoca as the import reads it (MisocaApi), with a fake Misoca at
// https://misoca.invalid. Nothing here reaches the real Misoca: a call to any other address fails
// the test. Plain PHP (CI):
//   php misoca/tools/test-misoca-api.php
$dir = dirname(__DIR__) . '/ExmentMisoca';
require $dir . '/MisocaException.php';
require $dir . '/MisocaApi.php';

use App\Plugins\ExmentMisoca\MisocaApi;
use App\Plugins\ExmentMisoca\MisocaException;

$bad = 0;
$check = function (string $name, bool $ok, $extra = null) use (&$bad) {
    echo ($ok ? 'OK  ' : 'NG  ') . $name . ($ok || $extra === null ? '' : '  ' . json_encode($extra, JSON_UNESCAPED_UNICODE)) . "\n";
    if (!$ok) {
        $bad++;
    }
};

const FAKE = 'https://misoca.invalid';
const SECRET = 'the-client-secret-XYZ';
const TOKEN = 'the-access-token-ABC';

// ---- the fake Misoca: 250 invoices, 100 a page with a Link to the next one
$calls = [];
$fail429 = 0;
$send = function (string $method, string $url, array $headers, ?string $body) use (&$calls, &$fail429) {
    $calls[] = [$method, $url, $headers, $body];
    if (strpos($url, FAKE . '/') !== 0) {
        throw new \LogicException('the test called an address that is not the fake Misoca: ' . $url);
    }
    $path = substr($url, strlen(FAKE));
    if ($method === 'POST' && $path === '/oauth2/token') {
        parse_str((string) $body, $form);
        if (($form['client_secret'] ?? '') !== SECRET) {
            return [401, [], json_encode(['error' => 'invalid_client', 'error_description' => 'client secret ' . ($form['client_secret'] ?? '') . ' is wrong'])];
        }
        if (($form['grant_type'] ?? '') === 'authorization_code' && ($form['code'] ?? '') === 'good-code') {
            return [200, [], json_encode(['access_token' => TOKEN, 'refresh_token' => 'the-refresh', 'expires_in' => 86400, 'token_type' => 'bearer'])];
        }
        if (($form['grant_type'] ?? '') === 'refresh_token' && ($form['refresh_token'] ?? '') === 'the-refresh') {
            return [200, [], json_encode(['access_token' => 'new-token', 'expires_in' => 86400])];
        }
        return [400, [], json_encode(['error' => 'invalid_grant'])];
    }
    if (($headers['Authorization'] ?? '') !== 'Bearer ' . TOKEN) {
        return [401, [], '{"error":"unauthorized"}'];
    }
    $parts = parse_url($url);
    parse_str($parts['query'] ?? '', $query);
    if ($parts['path'] === '/api/v3/invoices') {
        if ($fail429 > 0) {
            $fail429--;
            return [429, ['retry-after' => '2'], ''];
        }
        $page = (int) ($query['page'] ?? 1);
        $per = (int) ($query['per_page'] ?? 20);
        $items = [];
        for ($i = ($page - 1) * $per + 1; $i <= min(250, $page * $per); $i++) {
            $items[] = ['id' => $i, 'invoice_number' => sprintf('202611-%04d', $i), 'type' => $query['type'] ?? null];
        }
        $link = $page * $per < 250 ? '<' . FAKE . '/api/v3/invoices?page=' . ($page + 1) . '>; rel="next"' : '';
        return [200, $link !== '' ? ['link' => $link] : [], json_encode($items)];
    }
    if ($parts['path'] === '/api/v3/contacts') {
        // no Link header: the pages end when one is not full
        $page = (int) ($query['page'] ?? 1);
        $items = $page === 1 ? array_map(fn ($i) => ['id' => $i], range(1, 100)) : ($page === 2 ? [['id' => 101]] : []);
        return [200, [], json_encode(['contacts' => $items])];
    }
    if ($parts['path'] === '/api/v3/invoice/7/pdf') {
        return [200, ['content-type' => 'application/pdf'], "%PDF-1.7\nfake"];
    }
    if ($parts['path'] === '/api/v3/invoice/8/pdf') {
        return [200, [], '<html>not a pdf</html>'];
    }
    return [404, [], '{}'];
};
$slept = [];
$api = new MisocaApi($send, FAKE, function (int $s) use (&$slept) { $slept[] = $s; });

// ---- the page where the user allows the app
$url = MisocaApi::authorizeUrl('client-1', 'https://ex.example.com/plugins/exment_misoca/oauth/callback', 'st-123', FAKE);
parse_str(parse_url($url, PHP_URL_QUERY), $q);
$check('authorize: the address of Misoca', strpos($url, FAKE . '/oauth2/authorize?') === 0);
$check('authorize: code, the app, the callback, read only, the state', $q === ['response_type' => 'code', 'client_id' => 'client-1',
    'redirect_uri' => 'https://ex.example.com/plugins/exment_misoca/oauth/callback', 'scope' => 'read', 'state' => 'st-123'], $q);
$check('authorize: the real Misoca by default', strpos(MisocaApi::authorizeUrl('c', 'r', 's'), 'https://app.misoca.jp/oauth2/authorize?') === 0);
// read and write (the export, on the screen of the data sync of Exment 7.3.1)
parse_str(parse_url(MisocaApi::authorizeUrl('c', 'https://ex.example.com/sync/oauth/callback/misoca', 's', FAKE, 'read write'), PHP_URL_QUERY), $q2);
$check('authorize: the scopes given, the callback of the data sync', ($q2['scope'] ?? null) === 'read write'
    && ($q2['redirect_uri'] ?? null) === 'https://ex.example.com/sync/oauth/callback/misoca', $q2);

// ---- the tokens
$t = $api->tokenFromCode('client-1', SECRET, 'good-code', 'https://ex.example.com/cb', 1000);
$check('token from the code', $t === ['access_token' => TOKEN, 'refresh_token' => 'the-refresh', 'expires_at' => 1000 + 86400], $t);
$check('the token is asked by POST, the secret in the body (not in the address)', end($calls)[0] === 'POST' && strpos(end($calls)[1], SECRET) === false && strpos((string) end($calls)[3], SECRET) !== false);
$t = $api->tokenFromRefresh('client-1', SECRET, 'the-refresh', 2000);
$check('token from the refresh token (no new refresh token: null)', $t === ['access_token' => 'new-token', 'refresh_token' => null, 'expires_at' => 2000 + 86400], $t);
try {
    $api->tokenFromCode('client-1', 'wrong-secret-QQQ', 'good-code', 'https://ex.example.com/cb');
    $check('a wrong secret is refused', false);
} catch (MisocaException $e) {
    $check('a wrong secret: the error of Misoca, no secret in the message', $e->reason === 'token' && strpos($e->getMessage(), 'invalid_client') !== false
        && strpos($e->getMessage(), 'wrong-secret-QQQ') === false, $e->getMessage());
}
try {
    $api->tokenFromCode('client-1', SECRET, 'bad-code', 'https://ex.example.com/cb');
    $check('a bad code is refused', false);
} catch (MisocaException $e) {
    $check('a bad code: invalid_grant', strpos($e->getMessage(), 'invalid_grant') !== false);
}

// ---- a list, page by page
$calls = [];
$all = $api->all(TOKEN, 'invoices', ['type' => 'untrashed']);
$check('250 invoices in 3 pages of 100', count($all) === 250 && count($calls) === 3, count($all));
$check('the Link of the next page followed', $all[249]['invoice_number'] === '202611-0250');
$check('type=untrashed and per_page=100 on every page', array_reduce($calls, fn ($ok, $c) => $ok && strpos($c[1], 'type=untrashed') !== false && strpos($c[1], 'per_page=100') !== false, true));
$check('the token in the header, not in the address', array_reduce($calls, fn ($ok, $c) => $ok && strpos($c[1], TOKEN) === false && $c[2]['Authorization'] === 'Bearer ' . TOKEN, true));
$calls = [];
$contacts = $api->all(TOKEN, 'contacts');
$check('no Link: the pages end when one is not full (an object with a list)', count($contacts) === 101 && count($calls) === 2, count($contacts));

// ---- too many calls: wait and try again
$fail429 = 2;
$slept = [];
$calls = [];
$all = $api->all(TOKEN, 'invoices', ['type' => 'untrashed']);
$check('429 twice: waited as Misoca said, then read everything', count($all) === 250 && $slept === [2, 2], $slept);
$fail429 = 9;
$slept = [];
try {
    $api->all(TOKEN, 'invoices');
    $check('429 again and again: stops', false);
} catch (MisocaException $e) {
    $check('429 again and again: stops after 3 tries', $e->reason === 'status' && count($slept) === 3, $slept);
}
$fail429 = 0;

// on a page: a short limit of the waiting, then "busy" (try again later)
$fail429 = 9;
$slept = [];
try {
    (new MisocaApi($send, FAKE, function (int $s) use (&$slept) { $slept[] = $s; }))->waitUpTo(3)->all(TOKEN, 'invoices');
    $check('a page does not wait long', false);
} catch (MisocaException $e) {
    $check('a page does not wait long: busy after the limit', $e->reason === 'busy' && array_sum($slept) <= 3, $slept);
}
$fail429 = 0;

// ---- errors
try {
    (new MisocaApi($send, FAKE))->get('expired-token', 'invoices');
    $check('an old token is refused', false);
} catch (MisocaException $e) {
    $check('an old token: unauthorized (to connect again), not the token in the message', $e->reason === 'unauthorized' && strpos($e->getMessage(), 'expired-token') === false);
}

// ---- the PDF
$check('the PDF of an invoice', $api->pdf(TOKEN, 'invoice/7/pdf') === "%PDF-1.7\nfake");
try {
    $api->pdf(TOKEN, 'invoice/8/pdf');
    $check('not a PDF is refused', false);
} catch (MisocaException $e) {
    $check('not a PDF is refused', $e->reason === 'pdf');
}

// ---- create one (the export): POST with JSON, the token in the header
$posted = [];
$sendPost = function (string $method, string $url, array $headers, ?string $body) use (&$posted) {
    if (strpos($url, FAKE . '/') !== 0) {
        throw new \LogicException('the test called an address that is not the fake Misoca: ' . $url);
    }
    $posted[] = [$method, $url, $headers, $body];
    if (($headers['Authorization'] ?? '') !== 'Bearer ' . TOKEN) {
        return [401, [], '{}'];
    }
    return [201, [], json_encode(['id' => 777, 'invoice_number' => 'INV-1'])];
};
$made = (new MisocaApi($sendPost, FAKE))->post(TOKEN, 'invoice', ['invoice_number' => 'INV-1', 'subject' => '11 月分']);
$check('post: the answer of Misoca', ($made['id'] ?? null) === 777, $made);
$check('post: POST to /api/v3/invoice, JSON, the token in the header only', $posted[0][0] === 'POST' && $posted[0][1] === FAKE . '/api/v3/invoice'
    && $posted[0][2]['Content-Type'] === 'application/json' && strpos($posted[0][1], TOKEN) === false && strpos((string) $posted[0][3], TOKEN) === false
    && json_decode((string) $posted[0][3], true) === ['invoice_number' => 'INV-1', 'subject' => '11 月分'], $posted[0]);
try {
    (new MisocaApi($sendPost, FAKE))->post('old-token', 'invoice', []);
    $check('post with an old token is refused', false);
} catch (MisocaException $e) {
    $check('post with an old token: unauthorized', $e->reason === 'unauthorized');
}

// ---- the states of an invoice: PUT / DELETE; PUT paid with a body (no date: the due date)
$posted = [];
$api2 = new MisocaApi($sendPost, FAKE);
$api2->state(TOKEN, 'PUT', 'invoice/12/paid');
$api2->state(TOKEN, 'DELETE', 'invoice/12/submitted');
$check('states: PUT paid with {}, DELETE submitted without a body', $posted[0][0] === 'PUT' && $posted[0][1] === FAKE . '/api/v3/invoice/12/paid' && $posted[0][3] === '{}'
    && $posted[1][0] === 'DELETE' && $posted[1][1] === FAKE . '/api/v3/invoice/12/submitted' && $posted[1][3] === null, $posted);
try {
    $api2->state(TOKEN, 'PUT', 'invoice/12/trashed');
    $check('a state other than paid / submitted is refused', false);
} catch (MisocaException $e) {
    $check('a state other than paid / submitted is refused', $e->reason === 'forbidden' && count($posted) === 2);
}

// ---- never by post (costs money) nor by mail: refused before anything is sent
$posted = [];
foreach (['invoice/5/send_by_postal_mail', 'estimate/5/distribute', '/invoice/5/send_by_postal_mail', 'invoice/5', 'contact/5/trashed', 'oauth2/token'] as $path) {
    try {
        (new MisocaApi($sendPost, FAKE))->post(TOKEN, $path, []);
        $check('refused: POST ' . $path, false);
    } catch (MisocaException $e) {
        $check('refused: POST ' . $path, $e->reason === 'forbidden');
    }
}
$check('nothing was sent for them', $posted === [], $posted);
$allowed = true;
foreach (['contact', 'contact_group', 'dealing_item', 'estimate', 'invoice', 'delivery_slip'] as $path) {
    try {
        MisocaApi::checkWrite('POST', $path);
    } catch (MisocaException $e) {
        $allowed = false;
    }
}
foreach ([['PUT', 'invoice/12/paid'], ['DELETE', 'invoice/12/submitted']] as [$m, $path]) {
    try {
        MisocaApi::checkWrite($m, $path);
    } catch (MisocaException $e) {
        $allowed = false;
    }
}
$check('allowed: the creates, and the states paid / submitted of an invoice', $allowed);
// and nowhere in the code of the plugin
$code = '';
foreach (glob($dir . '/*.php') as $file) {
    $code .= file_get_contents($file);
}
$check('the code never names send_by_postal_mail or distribute outside the rule', substr_count($code, 'send_by_postal_mail') === 1 && substr_count($code, '/distribute') === 1);

// ---- the helpers
$check('hasNext', MisocaApi::hasNext('<https://x/a?page=2>; rel="next", <https://x/a?page=9>; rel="last"') && !MisocaApi::hasNext('<https://x/a?page=1>; rel="prev"'));
$check('listOf', MisocaApi::listOf([['id' => 1]]) === [['id' => 1]] && MisocaApi::listOf(['invoices' => [['id' => 2]], 'total' => 1]) === [['id' => 2]] && MisocaApi::listOf(['a' => 1]) === []);

echo $bad === 0 ? "\nall OK\n" : "\n$bad NG\n";
exit($bad === 0 ? 0 : 1);
