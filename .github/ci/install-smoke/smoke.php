<?php

/**
 * Install smoke test: every plugin of this repository on a real Exment.
 *
 * Run from the root of an installed Exment (the boilerplate, after exment:inittest):
 *
 *   php smoke.php run <folder of the plugin zips> <folder for the results>
 *
 * For each plugin, in the order of the names:
 *   1. install:  the zip goes through Exment's plugin installer (PluginInstaller::uploadPlugin, what the
 *                upload form calls); the plugin must be there with the version of its config.json, and on.
 *                Every Blade file of the zip must compile to PHP that is right: a page that takes a parameter
 *                (the editor of a document) is not opened below
 *   2. features: the rows the plugin adds to Feature management are turned on (they start off)
 *   3. setup:    the setup of the plugin, when it has one (plugins.php: a POST to its own setup route, as
 *                the button of its setup page does)
 *   4. pages:    Exment's settings page of the plugin, and every GET route of its config.json that takes no
 *                parameter, asked through Laravel's HTTP kernel as the administrator. Redirects are
 *                followed. The last answer must be 200 (or what plugins.php says, with why)
 *   5. log:      nothing of level ERROR or above, no "ErrorException" and no "Stack trace" in
 *                storage/logs during the steps of the plugin, and no PHP deprecation raised with a file of
 *                the plugin in its call stack
 *
 * Each step runs in a PHP process of its own ("php smoke.php step ..."): a page that ends the process, or
 * a fatal error, stops that step only, and every request starts from a fresh application, as on a web
 * server. The plugins stay installed while the next ones are checked (a site has several). A plugin that
 * fails is turned off before the next one.
 *
 * No request leaves the machine: routes that call an external service are not asked (plugins.php).
 */

const SMOKE_ADMIN_LOGIN_USER_ID = 1; // the administrator of Exment's test data (TestDefine::TESTDATA_USER_LOGINID_ADMIN)
const SMOKE_MAX_REDIRECTS = 5;
const SMOKE_STEP_SECONDS = 600;

if (PHP_SAPI !== 'cli') {
    exit(1);
}

$mode = $argv[1] ?? '';
if ($mode === 'run') {
    exit(smoke_run(strval($argv[2] ?? ''), strval($argv[3] ?? '')));
}
if ($mode === 'step') {
    smoke_step(strval($argv[2] ?? ''), strval($argv[3] ?? ''));
    exit(0);
}
fwrite(STDERR, "usage: php smoke.php run <zips> <out>\n");
exit(2);

// =====================================================================================================
// the driver (plain PHP: Exment is not loaded here)
// =====================================================================================================

function smoke_run(string $zipDir, string $outDir): int
{
    if (!is_dir($zipDir) || $outDir === '') {
        fwrite(STDERR, "no zips in '$zipDir'\n");

        return 2;
    }
    if (!is_dir($outDir)) {
        mkdir($outDir, 0777, true);
    }
    $settings = require __DIR__ . '/plugins.php';
    $known = (array) ($settings['known_failures'] ?? []);
    $state = ['out' => $outDir, 'cookies' => [], 'n' => 0, 'baseline' => []];

    $plugins = [];
    foreach (glob(rtrim($zipDir, '/') . '/*.zip') ?: [] as $zip) {
        $json = smoke_zip_config($zip);
        if ($json === null) {
            fwrite(STDERR, "no config.json at the top of $zip\n");

            return 2;
        }
        $plugins[strval($json['plugin_name'])] = ['zip' => $zip, 'json' => $json];
    }
    ksort($plugins, SORT_STRING);
    if (count($plugins) === 0) {
        fwrite(STDERR, "no zips in '$zipDir'\n");

        return 2;
    }

    // ---- the site before the plugins --------------------------------------------------------------
    smoke_logs_take();
    $site = ['name' => '(Exment, before the plugins)', 'steps' => [], 'problems' => [], 'core' => []];
    $info = smoke_child($state, ['step' => 'site']);
    smoke_note($site, 'site', $info, $state, null, false);
    echo "Exment " . ($info['exment_version'] ?? '?') . ', Laravel ' . ($info['laravel_version'] ?? '?') . ', PHP ' . PHP_VERSION . "\n";
    echo '  new tables: ' . ($info['new_tables'] ?? '?') . "\n";
    foreach ((array) ($info['packs'] ?? []) as $key => $result) {
        echo "  pack $key: $result\n";
    }
    foreach ((array) ($info['urls'] ?? []) as $label => $url) {
        $chain = smoke_get($state, $site, strval($url), "site: $label", null, false);
        echo '  ' . $label . ': ' . smoke_chain_text($chain) . "\n";
        if (smoke_chain_status($chain) !== 200) {
            $site['problems'][] = "$label does not open: " . smoke_chain_text($chain);
        }
    }
    // what Exment itself raises without any plugin is not counted against a plugin
    foreach ($site['core'] as $entry) {
        $state['baseline'][$entry['key']] = true;
    }

    // ---- each plugin --------------------------------------------------------------------------------
    $rows = [];
    foreach ($plugins as $name => $plugin) {
        echo "\n== $name " . ($plugin['json']['version'] ?? '') . "\n";
        $rows[$name] = smoke_plugin($state, $name, $plugin, (array) ($settings['plugins'][$name] ?? []));
        $row = $rows[$name];
        foreach ($row['problems'] as $problem) {
            echo "  PROBLEM: $problem\n";
        }
        if (count($row['problems']) > 0 && isset($row['id'])) {
            // the next plugins are checked without this one
            smoke_child($state, ['step' => 'off', 'plugin' => $name]);
            smoke_logs_take();
            echo "  turned off before the next plugin\n";
        }
    }

    // ---- the result ---------------------------------------------------------------------------------
    $failed = [];
    foreach ($rows as $name => $row) {
        if (count($row['problems']) > 0 && !isset($known[$name])) {
            $failed[] = $name;
        }
    }
    $siteFailed = count($site['problems']) > 0;
    $summary = smoke_summary($info, $site, $rows, $known);
    file_put_contents("$outDir/summary.md", $summary);
    file_put_contents("$outDir/result.json", json_encode(['site' => $site, 'plugins' => $rows, 'failed' => $failed], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_PARTIAL_OUTPUT_ON_ERROR));
    echo "\n" . $summary . "\n";
    if ($siteFailed) {
        echo "FAILED: Exment itself did not open before the plugins (the harness, not a plugin)\n";

        return 1;
    }
    if (count($failed) > 0) {
        echo 'FAILED: ' . implode(', ', $failed) . "\n";

        return 1;
    }
    echo "OK\n";

    return 0;
}

/**
 * @param array<string, mixed> $state
 * @param array{zip: string, json: array<string, mixed>} $plugin
 * @param array<string, mixed> $setting plugins.php
 * @return array<string, mixed>
 */
function smoke_plugin(array &$state, string $name, array $plugin, array $setting): array
{
    $json = $plugin['json'];
    $row = [
        'name' => $name,
        'version' => strval($json['version'] ?? ''),
        'types' => strval($json['plugin_type'] ?? ''),
        'installed' => false,
        'setup' => null,
        'pages' => [],
        'steps' => [],
        'problems' => [],
        'core' => [],
        'log_bad' => 0,
        'deprecations' => 0,
    ];

    // a plugin for a later Exment (config.json: "exment_requires": ">=8.0.0"): the installer of this one
    // must refuse it, as an administrator who uploads it sees (not install it and fail later)
    $requires = trim(strval($json['exment_requires'] ?? ''));
    $have = strval(getenv('SMOKE_EXMENT_VERSION'));
    if ($have !== '' && preg_match('/^>=\s*([0-9.]+)$/', $requires, $m) === 1 && version_compare($have, $m[1], '<')) {
        $row['not_for'] = $requires;
        echo "  not for this Exment (exment_requires $requires): the installer must refuse it\n";
        $install = smoke_child($state, ['step' => 'install', 'zip' => $plugin['zip'], 'plugin' => $name, 'version' => $row['version']]);
        smoke_note($row, 'install (refused)', $install, $state, $name);
        if ($install['ok'] ?? false) {
            $row['installed'] = true;
            $row['id'] = $install['id'] ?? null;
            $row['problems'][] = "install: installed on an Exment it is not for (exment_requires $requires)";
        } elseif (strpos(strval($install['error'] ?? ''), 'the installer refused the zip: ') !== 0) {
            $row['problems'][] = 'install: ' . strval($install['error'] ?? smoke_died($install));
        } else {
            $row['refused'] = substr(strval($install['error']), strlen('the installer refused the zip: '));
            echo '  refused: ' . $row['refused'] . "\n";
        }

        return $row;
    }

    // 1. install
    $install = smoke_child($state, ['step' => 'install', 'zip' => $plugin['zip'], 'plugin' => $name, 'version' => $row['version']]);
    smoke_note($row, 'install', $install, $state, $name);
    if (!($install['ok'] ?? false)) {
        $row['problems'][] = 'install: ' . strval($install['error'] ?? smoke_died($install));

        return $row;
    }
    $row['installed'] = true;
    $row['id'] = $install['id'];
    echo '  installed (id ' . $install['id'] . ', ' . ($install['active'] ? 'on' : 'off') . ')' . "\n";

    $views = smoke_child($state, ['step' => 'views', 'zip' => $plugin['zip']]);
    smoke_note($row, 'views', $views, $state, $name);
    if (!($views['ok'] ?? false)) {
        $row['problems'][] = 'views: ' . strval($views['error'] ?? smoke_died($views));
    }

    // 2. the features of the plugin
    $features = smoke_child($state, ['step' => 'features', 'plugin' => $name, 'uri' => strval($install['uri'] ?? '')]);
    smoke_note($row, 'features', $features, $state, $name);
    if (!($features['ok'] ?? false)) {
        $row['problems'][] = 'features: ' . strval($features['error'] ?? smoke_died($features));
    } elseif (count((array) ($features['turned_on'] ?? [])) > 0) {
        echo '  features on: ' . implode(', ', (array) $features['turned_on']) . "\n";
    }

    $pageUrl = $install['page_url'] ?? null;
    $at = function (string $path) use ($pageUrl): string {
        return rtrim(strval($pageUrl), '/') . ($path === '' ? '' : '/' . ltrim($path, '/'));
    };

    // 3. setup
    $setup = (array) ($setting['setup'] ?? []);
    if (count($setup) > 0 && is_string($pageUrl)) {
        $row['setup'] = true;
        foreach ($setup as $call) {
            [$path, $params] = [strval($call[0]), (array) ($call[1] ?? [])];
            // the page of the form first: its session and its token, as a browser has them
            smoke_get($state, $row, $at($path), "setup: GET $path", $name);
            $post = smoke_request($state, $row, 'POST', $at($path), $params, "setup: POST $path", $name);
            echo "  setup POST $path: " . ($post['status'] ?? smoke_died($post)) . (isset($post['location']) ? ' -> ' . smoke_path(strval($post['location'])) : '') . "\n";
            if (!isset($post['status']) || $post['status'] >= 400) {
                $row['setup'] = false;
                $row['problems'][] = "setup: POST $path -> " . ($post['status'] ?? smoke_died($post)) . smoke_exception_text($post);
            }
        }
        // set up: the first page no longer sends to the setup page
        $chain = smoke_get($state, $row, $at(''), 'setup: the first page after it', $name);
        $last = end($chain) ?: [];
        if (smoke_chain_status($chain) !== 200 || preg_match('#/setup/?(\?.*)?$#', strval($last['url'] ?? '')) === 1) {
            $row['setup'] = false;
            $row['problems'][] = 'setup: the first page after the setup: ' . smoke_chain_text($chain) . smoke_exception_text($last);
        }
        echo '  setup: ' . ($row['setup'] ? 'done' : 'FAILED') . "\n";
    }

    // 4. pages
    $pages = ['(settings page of Exment)' => strval($install['edit_url'])];
    $expect = [];
    $skip = (array) ($setting['skip'] ?? []);
    if (is_string($pageUrl)) {
        foreach ((array) ($json['route'] ?? []) as $route) {
            $uri = strval($route['uri'] ?? '');
            if (strtolower(strval($route['method'] ?? '')) !== 'get' || strpos($uri, '{') !== false) {
                continue;
            }
            if (isset($skip[$uri])) {
                $row['pages'][] = ['path' => '/' . $uri, 'skipped' => strval($skip[$uri])];
                continue;
            }
            $pages['/' . $uri] = $at($uri) . (isset($setting['query'][$uri]) ? '?' . http_build_query((array) $setting['query'][$uri]) : '');
            if (isset($setting['expect'][$uri])) {
                $expect['/' . $uri] = (array) $setting['expect'][$uri];
            }
        }
    }
    foreach ($pages as $label => $url) {
        $chain = smoke_get($state, $row, $url, "page: $label", $name);
        $status = smoke_chain_status($chain);
        $last = end($chain) ?: [];
        // 200, or the answer plugins.php says the route gives here (with why)
        $want = isset($expect[$label]) ? intval($expect[$label][0]) : 200;
        $row['pages'][] = ['path' => $label, 'status' => $status, 'want' => $want, 'why' => isset($expect[$label]) ? strval($expect[$label][1] ?? '') : null, 'chain' => smoke_chain_text($chain), 'type' => strval($last['content_type'] ?? ''), 'bytes' => $last['bytes'] ?? null];
        echo "  $label: " . smoke_chain_text($chain) . ($want !== 200 ? " (expected: $want)" : '') . "\n";
        if ($status !== $want) {
            $row['problems'][] = "page $label: " . smoke_chain_text($chain) . smoke_exception_text($last);
        }
    }

    return $row;
}

/**
 * GET a URL and follow its redirects (inside the site).
 *
 * @param array<string, mixed> $state
 * @param array<string, mixed> $row
 * @return array<int, array<string, mixed>> the answers, the last one last
 */
function smoke_get(array &$state, array &$row, string $url, string $label, ?string $plugin, bool $count = true): array
{
    $chain = [];
    for ($i = 0; $i <= SMOKE_MAX_REDIRECTS; $i++) {
        $answer = smoke_request($state, $row, 'GET', $url, [], $label . ($i > 0 ? " (redirect $i)" : ''), $plugin, $count);
        $answer['url'] = $url;
        $chain[] = $answer;
        $status = intval($answer['status'] ?? 0);
        $location = strval($answer['location'] ?? '');
        if ($status < 300 || $status >= 400 || $location === '') {
            break;
        }
        $host = parse_url($location, PHP_URL_HOST);
        if (is_string($host) && $host !== parse_url($url, PHP_URL_HOST)) {
            break; // out of the site: not followed
        }
        $url = $location;
    }

    return $chain;
}

/**
 * @param array<string, mixed> $state
 * @param array<string, mixed> $row
 * @param array<string, mixed> $params
 * @return array<string, mixed>
 */
function smoke_request(array &$state, array &$row, string $method, string $url, array $params, string $label, ?string $plugin, bool $count = true): array
{
    if ($method !== 'GET') {
        $params['_token'] = $state['csrf'] ?? '';
    }
    $answer = smoke_child($state, ['step' => 'request', 'method' => $method, 'url' => $url, 'params' => $params, 'cookies' => $state['cookies']]);
    foreach ((array) ($answer['cookies'] ?? []) as $key => $value) {
        $state['cookies'][$key] = $value;
    }
    if (isset($answer['csrf'])) {
        $state['csrf'] = $answer['csrf'];
    }
    smoke_note($row, $label, $answer, $state, $plugin, $count);

    return $answer;
}

/**
 * Keep what a step left: the lines of the log, the PHP messages. Counts them against the plugin.
 *
 * @param array<string, mixed> $row
 * @param array<string, mixed> $answer
 * @param array<string, mixed> $state
 */
function smoke_note(array &$row, string $label, array $answer, array $state, ?string $plugin, bool $count = true): void
{
    $log = smoke_logs_take();
    $step = [
        'label' => $label,
        'status' => $answer['status'] ?? null,
        'location' => $answer['location'] ?? null,
        'exception' => $answer['exception'] ?? null,
        'died' => $answer['died'] ?? null,
        'log' => $log['bad'],
        'php' => [],
    ];
    foreach ($log['bad'] as $line) {
        $row['log_bad'] = ($row['log_bad'] ?? 0) + 1;
        if ($count) {
            $row['problems'][] = "log ($label): " . $line;
        }
    }
    $seen = [];
    foreach ((array) ($answer['php'] ?? []) as $entry) {
        $key = $entry['type'] . ' ' . $entry['message'] . ' ' . $entry['file'] . ':' . $entry['line'];
        if (isset($seen[$key])) {
            continue;
        }
        $seen[$key] = true;
        $entry['key'] = $key;
        $entry['step'] = $label;
        $step['php'][] = $entry;
        $owner = $entry['plugin'] ?? null;
        if ($owner !== null) {
            // a file of a plugin is in the call stack: the plugin's
            $row['deprecations'] = ($row['deprecations'] ?? 0) + 1;
            if ($count) {
                $row['problems'][] = "PHP ($label): " . $key . ($owner !== $plugin ? " [in $owner]" : '');
            }
        } elseif (!isset($state['baseline'][$key])) {
            $row['core'][$key] = $entry;
        }
    }
    $row['steps'][] = $step;
}

/**
 * The lines of storage/logs written since the last call that must not be there. The logs are emptied.
 *
 * @return array{bad: string[], deprecations: int}
 */
function smoke_logs_take(): array
{
    $bad = [];
    $deprecations = 0;
    foreach (glob('storage/logs/*.log') ?: [] as $file) {
        $text = strval(@file_get_contents($file));
        if ($text === '') {
            continue;
        }
        file_put_contents($file, '');
        foreach (preg_split('/\R/', $text) ?: [] as $line) {
            // "local.WARNING: ... is deprecated in <file> on line <n>": Laravel's line of a PHP deprecation
            // (LOG_DEPRECATIONS_CHANNEL). The same message is taken in the process with its call stack,
            // which says whether it is the plugin's (smoke_note): it is counted there
            if (preg_match('/\.WARNING: .*deprecat.* in .+ on line \d+/i', $line) === 1) {
                $deprecations++;
                continue;
            }
            if (preg_match('/\.(ERROR|CRITICAL|ALERT|EMERGENCY): |ErrorException|Stack trace|Deprecated/', $line) === 1) {
                if (count($bad) < 20) {
                    $bad[] = mb_strimwidth($line, 0, 400, '…');
                }
            }
        }
    }

    return ['bad' => $bad, 'deprecations' => $deprecations];
}

/**
 * One step in a process of its own.
 *
 * @param array<string, mixed> $state
 * @param array<string, mixed> $input
 * @return array<string, mixed>
 */
function smoke_child(array &$state, array $input): array
{
    $n = ++$state['n'];
    $in = sprintf('%s/step-%03d-in.json', $state['out'], $n);
    $out = sprintf('%s/step-%03d-out.json', $state['out'], $n);
    file_put_contents($in, json_encode($input, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE));
    $command = 'timeout ' . SMOKE_STEP_SECONDS . ' ' . escapeshellarg(PHP_BINARY) . ' -d memory_limit=1024M ' . escapeshellarg(__FILE__)
        . ' step ' . escapeshellarg($in) . ' ' . escapeshellarg($out) . ' 2>&1';
    $lines = [];
    $code = 0;
    exec($command, $lines, $code);
    $answer = is_file($out) ? json_decode(strval(file_get_contents($out)), true) : null;
    if (!is_array($answer)) {
        $answer = ['died' => 'the step wrote no result (exit code ' . $code . ')'];
    }
    if ($code !== 0 && !isset($answer['died'])) {
        $answer['died'] = 'exit code ' . $code . ($code === 124 ? ' (over ' . SMOKE_STEP_SECONDS . ' s)' : '');
    }
    $answer['output'] = mb_strimwidth(trim(implode("\n", array_slice($lines, -15))), 0, 1500, '…');

    return $answer;
}

/** @return array<string, mixed>|null the config.json at the top of the zip */
function smoke_zip_config(string $zip): ?array
{
    $archive = new ZipArchive();
    if ($archive->open($zip) !== true) {
        return null;
    }
    $text = $archive->getFromName('config.json');
    $archive->close();
    $json = is_string($text) ? json_decode(preg_replace('/^\xEF\xBB\xBF/', '', $text) ?? '', true) : null;

    return is_array($json) && isset($json['plugin_name']) ? $json : null;
}

/** @param array<int, array<string, mixed>> $chain */
function smoke_chain_status(array $chain): int
{
    $last = end($chain) ?: [];

    return intval($last['status'] ?? 0);
}

/** @param array<int, array<string, mixed>> $chain */
function smoke_chain_text(array $chain): string
{
    $parts = [];
    foreach ($chain as $i => $answer) {
        $status = isset($answer['status']) ? strval($answer['status']) : smoke_died($answer);
        $parts[] = $i === 0 ? $status : smoke_path(strval($answer['url'] ?? '')) . ' ' . $status;
    }

    return implode(' -> ', $parts);
}

/** @param array<string, mixed> $answer */
function smoke_died(array $answer): string
{
    $text = 'no answer: ' . strval($answer['died'] ?? 'the process ended');
    if (strval($answer['output'] ?? '') !== '') {
        $text .= ' | ' . preg_replace('/\s+/', ' ', strval($answer['output']));
    }

    return mb_strimwidth($text, 0, 600, '…');
}

/** @param array<string, mixed> $answer */
function smoke_exception_text(array $answer): string
{
    $e = $answer['exception'] ?? null;
    if (!is_array($e)) {
        return '';
    }

    return ' | ' . $e['class'] . ': ' . mb_strimwidth(strval($e['message']), 0, 300, '…') . ' (' . $e['file'] . ':' . $e['line'] . ')';
}

function smoke_path(string $url): string
{
    $path = strval(parse_url($url, PHP_URL_PATH));
    $query = parse_url($url, PHP_URL_QUERY);

    return $path . (is_string($query) && $query !== '' ? '?' . $query : '');
}

function smoke_cell(string $text): string
{
    return str_replace(['|', "\r", "\n"], ['\\|', ' ', ' '], $text);
}

/**
 * The table for the job summary (Markdown).
 *
 * @param array<string, mixed> $info
 * @param array<string, mixed> $site
 * @param array<string, array<string, mixed>> $rows
 * @param array<string, string> $known
 */
function smoke_summary(array $info, array $site, array $rows, array $known): string
{
    $ok = 'OK';
    $ng = '**NG**';
    $lines = [];
    $lines[] = '### Install smoke test: Exment ' . (getenv('SMOKE_EXMENT_REF') ?: strval($info['exment_version'] ?? '?')) . (getenv('SMOKE_EXMENT_SHA') ? ' @ ' . substr(strval(getenv('SMOKE_EXMENT_SHA')), 0, 9) : '') . ', Laravel ' . ($info['laravel_version'] ?? '?') . ', PHP ' . PHP_VERSION;
    $lines[] = '';
    if (count($site['problems']) > 0) {
        $lines[] = $ng . ' Exment before the plugins (the harness, not a plugin):';
        foreach ($site['problems'] as $problem) {
            $lines[] = '- ' . smoke_cell($problem);
        }
        $lines[] = '';
    }
    $lines[] = '| Plugin | Version | Type | Installed and on | Setup | Pages open | Log clean | Result |';
    $lines[] = '|---|---|---|---|---|---|---|---|';
    foreach ($rows as $name => $row) {
        $asked = array_values(array_filter($row['pages'], function ($page) {
            return !isset($page['skipped']);
        }));
        $good = count(array_filter($asked, function ($page) {
            return $page['status'] === $page['want'];
        }));
        $pages = !$row['installed'] ? '-' : ($good === count($asked) ? "$ok ($good/" . count($asked) . ')' : "$ng ($good/" . count($asked) . ')');
        $logBad = $row['log_bad'] + $row['deprecations'];
        $log = !$row['installed'] && $logBad === 0 ? '-' : ($logBad === 0 ? $ok : "$ng ($logBad)");
        if ($logBad === 0 && count($row['core']) > 0) {
            $log .= ' (Exment: ' . count($row['core']) . ')';
        }
        $result = count($row['problems']) === 0 ? $ok : (isset($known[$name]) ? 'known failure' : $ng);
        if (isset($row['not_for'])) {
            $refused = count($row['problems']) === 0 ? 'refused: ' . smoke_cell(strval($row['refused'] ?? '')) : $result;
            $lines[] = '| ' . implode(' | ', [$name, $row['version'], smoke_cell($row['types']), $row['installed'] ? $ng : '-', '-', '-', $log, 'not for this Exment (needs ' . smoke_cell($row['not_for']) . '), ' . $refused]) . ' |';
            continue;
        }
        $lines[] = '| ' . implode(' | ', [
            $name,
            $row['version'],
            smoke_cell($row['types']),
            $row['installed'] ? $ok : $ng,
            $row['setup'] === null ? 'none' : ($row['setup'] ? $ok : $ng),
            $pages,
            $log,
            $result,
        ]) . ' |';
    }
    $lines[] = '';
    $lines[] = 'Pages: Exment\'s settings page of the plugin and every GET route of its config.json without a parameter, as the administrator; redirects followed; the answer must be 200 (a route that cannot answer 200 on a site without data is listed with the answer it must give, under "Every page asked"). "Log clean": no ERROR line, no "ErrorException", no "Stack trace" in storage/logs, and no PHP deprecation with a file of the plugin in its call stack. "(Exment: n)": deprecations raised on the pages of the plugin without a file of a plugin in the call stack (not counted as a failure, listed below).';

    foreach ($rows as $name => $row) {
        if (count($row['problems']) === 0) {
            continue;
        }
        $lines[] = '';
        $lines[] = "#### $name" . (isset($known[$name]) ? ' (known failure: ' . smoke_cell($known[$name]) . ')' : '');
        foreach (array_slice($row['problems'], 0, 30) as $problem) {
            $lines[] = '- ' . smoke_cell(mb_strimwidth($problem, 0, 700, '…'));
        }
        if (count($row['problems']) > 30) {
            $lines[] = '- ... ' . (count($row['problems']) - 30) . ' more (result.json)';
        }
    }

    $core = [];
    foreach (array_merge(['site' => $site], $rows) as $name => $row) {
        foreach ($row['core'] as $entry) {
            $core[$entry['key']]['entry'] = $entry;
            $core[$entry['key']]['where'][$name === 'site' ? 'Exment without plugins' : $name] = true;
        }
    }
    if (count($core) > 0) {
        $lines[] = '';
        $lines[] = '#### PHP messages without a file of a plugin in the call stack (Exment or a library; not counted)';
        foreach (array_slice($core, 0, 40) as $key => $item) {
            $lines[] = '- `' . smoke_cell(mb_strimwidth(strval($key), 0, 400, '…')) . '` (' . implode(', ', array_keys($item['where'])) . ')';
        }
    }

    $skipped = [];
    foreach ($rows as $name => $row) {
        foreach ($row['pages'] as $page) {
            if (isset($page['skipped'])) {
                $skipped[] = "- $name `" . $page['path'] . '`: ' . smoke_cell($page['skipped']);
            }
        }
    }
    if (count($skipped) > 0) {
        $lines[] = '';
        $lines[] = '<details><summary>Routes not asked (' . count($skipped) . ')</summary>';
        $lines[] = '';
        $lines = array_merge($lines, $skipped);
        $lines[] = '';
        $lines[] = '</details>';
    }

    $lines[] = '';
    $lines[] = '<details><summary>Every page asked</summary>';
    $lines[] = '';
    $lines[] = '| Plugin | Page | Answer | Content type | Bytes |';
    $lines[] = '|---|---|---|---|---|';
    foreach ($rows as $name => $row) {
        foreach ($row['pages'] as $page) {
            if (isset($page['skipped'])) {
                continue;
            }
            $lines[] = "| $name | `" . smoke_cell($page['path']) . '` | ' . smoke_cell($page['chain'] . ($page['want'] !== 200 ? ' (expected here: ' . $page['why'] . ')' : '')) . ' | ' . smoke_cell(strval($page['type'])) . ' | ' . strval($page['bytes'] ?? '') . ' |';
        }
    }
    $lines[] = '';
    $lines[] = '</details>';

    return implode("\n", $lines) . "\n";
}

// =====================================================================================================
// a step (Exment is loaded here)
// =====================================================================================================

function smoke_step(string $inFile, string $outFile): void
{
    $input = json_decode(strval(file_get_contents($inFile)), true);
    $result = ['died' => 'the process ended before the step was over'];
    $php = [];
    $done = false;

    // also when the page ends the process (exit) or PHP stops on a fatal error
    register_shutdown_function(function () use (&$result, &$php, &$done, $outFile) {
        if (!$done) {
            $last = error_get_last();
            if (is_array($last)) {
                $result['died'] = 'PHP stopped: ' . $last['message'] . ' (' . $last['file'] . ':' . $last['line'] . ')';
            }
        }
        $result['php'] = $php;
        file_put_contents($outFile, json_encode($result, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_PARTIAL_OUTPUT_ON_ERROR | JSON_INVALID_UTF8_SUBSTITUTE));
    });

    require 'vendor/autoload.php';
    /** @var \Illuminate\Foundation\Application $app */
    $app = require 'bootstrap/app.php';

    // PHP's deprecations, warnings and notices, with whether a file of a plugin is in the call stack.
    // Laravel's handler is set by its bootstrapper HandleExceptions: this one is put in front of it right
    // after, and hands every message on to it (so what Laravel does with them stays as on a site).
    $app->afterBootstrapping(\Illuminate\Foundation\Bootstrap\HandleExceptions::class, function () use (&$php) {
        $previous = null;
        $previous = set_error_handler(function ($level, $message, $file = '', $line = 0) use (&$previous, &$php) {
            if ((error_reporting() & $level) !== 0 && count($php) < 300) {
                $owner = null;
                $files = [strval($file)];
                foreach (debug_backtrace(DEBUG_BACKTRACE_IGNORE_ARGS, 60) as $frame) {
                    $files[] = strval($frame['file'] ?? '');
                }
                foreach ($files as $path) {
                    if (preg_match('#[/\\\\]plugins[/\\\\]([A-Za-z0-9_]+)[/\\\\]#', $path, $m) === 1) {
                        $owner = $m[1];
                        break;
                    }
                }
                $types = [E_DEPRECATED => 'Deprecated', E_USER_DEPRECATED => 'Deprecated', E_WARNING => 'Warning', E_USER_WARNING => 'Warning', E_NOTICE => 'Notice', E_USER_NOTICE => 'Notice'];
                $php[] = [
                    'type' => $types[$level] ?? ('Error ' . $level),
                    'message' => mb_strimwidth(strval($message), 0, 400, '…'),
                    'file' => smoke_short(strval($file)),
                    'line' => intval($line),
                    'plugin' => $owner,
                ];
            }

            return is_callable($previous) ? $previous($level, $message, $file, $line) : false;
        });
    });

    try {
        if (($input['step'] ?? '') === 'request') {
            $result = smoke_step_request($app, $input);
        } else {
            $kernel = $app->make(\Illuminate\Contracts\Console\Kernel::class);
            $kernel->bootstrap();
            smoke_login();
            $result = call_user_func('smoke_step_' . $input['step'], $input);
        }
    } catch (\Throwable $e) {
        $result = ['ok' => false, 'error' => get_class($e) . ': ' . $e->getMessage() . ' (' . smoke_short($e->getFile()) . ':' . $e->getLine() . ')', 'exception' => smoke_exception($e)];
    }
    $done = true;
}

function smoke_short(string $path): string
{
    $base = getcwd() ?: '';
    $real = realpath($base) ?: $base;
    foreach ([$real, $base] as $root) {
        if ($root !== '' && strpos($path, $root . '/') === 0) {
            return substr($path, strlen($root) + 1);
        }
    }

    return $path;
}

/** @return array<string, mixed> */
function smoke_exception(\Throwable $e): array
{
    $trace = [];
    foreach (array_slice($e->getTrace(), 0, 12) as $frame) {
        $trace[] = smoke_short(strval($frame['file'] ?? '?')) . ':' . ($frame['line'] ?? '?') . ' ' . ($frame['class'] ?? '') . ($frame['type'] ?? '') . ($frame['function'] ?? '');
    }

    return [
        'class' => get_class($e),
        'message' => mb_strimwidth($e->getMessage(), 0, 1000, '…'),
        'file' => smoke_short($e->getFile()),
        'line' => $e->getLine(),
        'trace' => $trace,
    ];
}

/** The administrator of the test data, for Exment (\Exment::user()) and for the routes of the admin area. */
function smoke_login(): void
{
    $user = \Exceedone\Exment\Model\LoginUser::find(SMOKE_ADMIN_LOGIN_USER_ID);
    if (!isset($user)) {
        throw new \RuntimeException('the login user ' . SMOKE_ADMIN_LOGIN_USER_ID . ' of the test data is not there');
    }
    $guard = strval(config('admin.auth.guard') ?: 'admin');
    \Illuminate\Support\Facades\Auth::guard($guard)->setUser($user);
    \Illuminate\Support\Facades\Auth::shouldUse($guard);
}

/**
 * The site before the plugins: the versions, the sets of tables ("packs") of Feature management turned
 * on (the apps that work on them show their real pages, not "the tables are not there"), and the pages
 * of Exment asked first.
 *
 * @param array<string, mixed> $input
 * @return array<string, mixed>
 */
function smoke_step_site(array $input): array
{
    // as on a new site of Exment 8.0 (exment:inittest leaves it out): new tables on typed columns where the database
    // has them, so the tables the plugins ready for them create are made that way
    $storage = 'JSON';
    $defaults = '\\Exceedone\\Exment\\Services\\Storage\\StorageDefaults';
    $newTables = '\\Exceedone\\Exment\\Services\\Storage\\NewTableStorage';
    if (class_exists($defaults) && class_exists($newTables)) {
        $defaults::apply(false);
        \Exceedone\Exment\Model\System::clearCache();
        $storage = $newTables::defaultMode();
    }

    $packs = [];
    $packsClass = '\\Exceedone\\Exment\\Services\\FeaturePacks';
    if (class_exists($packsClass)) {
        foreach ($packsClass::keys() as $key) {
            try {
                $packsClass::turnOn($key);
                $packs[$key] = 'installed';
            } catch (\Throwable $e) {
                $packs[$key] = 'FAILED: ' . get_class($e) . ': ' . mb_strimwidth($e->getMessage(), 0, 300, '…');
            }
        }
    }
    \Exceedone\Exment\Model\System::clearCache();

    $version = null;
    try {
        $version = \Composer\InstalledVersions::getPrettyVersion('exceedone/exment');
        $current = \Exment::getExmentCurrentVersion();
        if (is_string($current) && $current !== '') {
            $version = $current . ' (' . $version . ')';
        }
    } catch (\Throwable $e) {
        // the version is only shown
    }

    return [
        'ok' => true,
        'exment_version' => $version,
        'laravel_version' => app()->version(),
        'new_tables' => $storage,
        'packs' => $packs,
        'urls' => [
            'the first page' => admin_url(''),
            'the list of the plugins' => admin_url('plugin'),
        ],
    ];
}

/**
 * The zip through the installer of Exment, as the upload form does it.
 *
 * @param array<string, mixed> $input
 * @return array<string, mixed>
 */
function smoke_step_install(array $input): array
{
    $name = strval($input['plugin']);
    // the installer takes the file away: a copy
    $local = tempnam(sys_get_temp_dir(), 'smoke') . '.zip';
    copy(strval($input['zip']), $local);
    session()->forget('errorMess');
    try {
        \Exceedone\Exment\Services\Plugin\PluginInstaller::uploadPlugin(
            new \Illuminate\Http\UploadedFile($local, basename(strval($input['zip'])), 'application/zip', null, true)
        );
    } finally {
        @unlink($local);
    }
    $error = session()->pull('errorMess');
    \Exceedone\Exment\Model\System::clearCache();
    \Exceedone\Exment\Model\System::clearRequestSession();
    $plugin = \Exceedone\Exment\Model\Plugin::query()->where('plugin_name', $name)->first();
    if (isset($error) || !isset($plugin)) {
        return ['ok' => false, 'error' => 'the installer refused the zip: ' . strval($error ?: 'no message, and the plugin is not there')];
    }
    if (strval($plugin->version) !== strval($input['version'])) {
        return ['ok' => false, 'error' => 'the version installed is ' . $plugin->version . ', config.json says ' . $input['version']];
    }
    $startsOn = boolval($plugin->active_flg);
    if (!$startsOn) {
        // a batch plugin starts off: turned on, as the administrator does on its settings page
        $plugin->active_flg = true;
        $plugin->save();
        \Exceedone\Exment\Model\System::clearCache();
    }

    return [
        'ok' => true,
        'id' => $plugin->id,
        'active' => boolval($plugin->active_flg),
        'started_on' => $startsOn,
        'uri' => $plugin->isPluginTypeUri() ? strval($plugin->getOptionUri()) : '',
        'page_url' => $plugin->isPluginTypeUri() ? strval($plugin->getFullUrl()) : null,
        'edit_url' => admin_urls('plugin', $plugin->id, 'edit'),
        'path' => smoke_short(strval($plugin->getFullPath())),
    ];
}

/**
 * The rows the plugin adds to Feature management (they start off): on.
 *
 * @param array<string, mixed> $input
 * @return array<string, mixed>
 */
function smoke_step_features(array $input): array
{
    $features = '\\Exceedone\\Exment\\Services\\Features';
    if (!class_exists($features)) {
        return ['ok' => true, 'turned_on' => []];
    }
    $name = strval($input['plugin']);
    $uri = strval($input['uri']);
    $core = array_keys($features::core());
    $values = [];
    foreach ($features::definitions() as $key => $definition) {
        $key = strval($key);
        if (in_array($key, $core, true)) {
            continue;
        }
        if (($definition['plugin'] ?? null) === $name || ($uri !== '' && strpos($key, $uri . '.') === 0)) {
            $values[$key] = ['enabled' => true, 'role_groups' => null, 'menu' => true];
        }
    }
    if (count($values) > 0) {
        $features::save($values);
        \Exceedone\Exment\Model\System::clearCache();
    }

    return ['ok' => true, 'turned_on' => array_keys($values)];
}

/**
 * Every Blade file of the zip, compiled and read by "php -l".
 *
 * @param array<string, mixed> $input
 * @return array<string, mixed>
 */
function smoke_step_views(array $input): array
{
    $zip = new ZipArchive();
    if ($zip->open(strval($input['zip'])) !== true) {
        return ['ok' => false, 'error' => 'the zip does not open'];
    }
    $bad = [];
    $file = strval(tempnam(sys_get_temp_dir(), 'smoke-view'));
    for ($i = 0; $i < $zip->numFiles; $i++) {
        $name = strval($zip->getNameIndex($i));
        if (substr($name, -10) !== '.blade.php') {
            continue;
        }
        $out = [];
        $code = 0;
        file_put_contents($file, \Illuminate\Support\Facades\Blade::compileString(strval($zip->getFromIndex($i))));
        exec(escapeshellarg(PHP_BINARY) . ' -d display_errors=1 -d log_errors=0 -l ' . escapeshellarg($file) . ' 2>&1', $out, $code);
        if ($code !== 0) {
            $bad[] = $name . ': ' . str_replace($file, 'the compiled file', trim(implode(' ', $out)));
        }
    }
    unlink($file);
    $zip->close();

    return ['ok' => count($bad) === 0, 'error' => implode(' / ', $bad)];
}

/**
 * A plugin that failed: off, so that the next ones are checked without it.
 *
 * @param array<string, mixed> $input
 * @return array<string, mixed>
 */
function smoke_step_off(array $input): array
{
    $plugin = \Exceedone\Exment\Model\Plugin::query()->where('plugin_name', strval($input['plugin']))->first();
    if (isset($plugin)) {
        $plugin->active_flg = false;
        $plugin->save();
        \Exceedone\Exment\Model\System::clearCache();
    }

    return ['ok' => true];
}

/**
 * One request through Laravel's HTTP kernel, as the administrator.
 *
 * @param \Illuminate\Foundation\Application $app
 * @param array<string, mixed> $input
 * @return array<string, mixed>
 */
function smoke_step_request($app, array $input): array
{
    // a web request, not a command (Application::runningInConsole)
    $_ENV['APP_RUNNING_IN_CONSOLE'] = 'false';
    $_SERVER['APP_RUNNING_IN_CONSOLE'] = 'false';

    $method = strval($input['method']);
    $request = \Illuminate\Http\Request::create(
        strval($input['url']),
        $method,
        (array) ($input['params'] ?? []),
        (array) ($input['cookies'] ?? []),
        [],
        ['HTTP_ACCEPT' => 'text/html,application/xhtml+xml,application/xml;q=0.9,*/*;q=0.8', 'HTTP_ACCEPT_LANGUAGE' => 'ja', 'HTTP_USER_AGENT' => 'exment-plugins-install-smoke']
    );
    $kernel = $app->make(\Illuminate\Contracts\Http\Kernel::class);
    // as Kernel::handle does it: the request first, then the providers
    $app->instance('request', $request);
    $kernel->bootstrap();
    smoke_login();

    $response = $kernel->handle($request);

    $result = [
        'status' => $response->getStatusCode(),
        'location' => $response->headers->get('Location'),
        'content_type' => strval($response->headers->get('Content-Type')),
        'cookies' => [],
    ];
    foreach ($response->headers->getCookies() as $cookie) {
        $result['cookies'][$cookie->getName()] = $cookie->getValue();
    }
    if ($request->hasSession()) {
        $result['csrf'] = $request->session()->token();
    }
    if (isset($response->exception) && $response->exception instanceof \Throwable) {
        $result['exception'] = smoke_exception($response->exception);
    }
    foreach (['X-Exment-Feature-Denied'] as $header) {
        if ($response->headers->has($header)) {
            $result['denied'] = strval($response->headers->get($header));
        }
    }

    // a download made while it is sent (a CSV, an Excel file): made here, and thrown away
    if ($response instanceof \Symfony\Component\HttpFoundation\StreamedResponse || $response instanceof \Symfony\Component\HttpFoundation\BinaryFileResponse) {
        $level = ob_get_level();
        ob_start();
        try {
            $response->sendContent();
            $result['bytes'] = ob_get_length();
        } catch (\Throwable $e) {
            $result['status'] = 500;
            $result['exception'] = smoke_exception($e);
        }
        while (ob_get_level() > $level) {
            ob_end_clean();
        }
    } else {
        $body = strval($response->getContent());
        $result['bytes'] = strlen($body);
        if (preg_match('#<title>(.*?)</title>#is', $body, $m) === 1) {
            $result['title'] = mb_strimwidth(trim(html_entity_decode($m[1])), 0, 120, '…');
        }
    }

    try {
        $kernel->terminate($request, $response);
    } catch (\Throwable $e) {
        $result['status'] = 500;
        $result['exception'] = smoke_exception($e);
    }

    return $result;
}
