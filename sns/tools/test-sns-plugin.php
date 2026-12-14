<?php
// ExmentSns: the plugin itself (plain PHP, no Exment):
//   php sns/tools/test-sns-plugin.php
// - config.json: the names, the version, the types, every route has its method
// - Feature management: three rows (app, send, webhook), all off at first, send and webhook need the app
// - the words: the 7 languages have the same keys and placeholders; every word the code asks for exists
// - the tables: every table, column and choice has a name in the 7 languages
// - the unique keys of the migration (each event once, each step once), the provider columns, no table
//   named line_ (Exment has line_flex_template and line_send_log of its own)
// - the providers: LINE available; Meta, X and Google coming soon (listed, never sending)
// - the account list: friends, sent this month, the last event received, per account and in all
// - secrets: never in a view, never in a log line, the form fields hidden by Exment's operation log,
//   an empty field keeps the secret

namespace {
    $GLOBALS['features_registered'] = [];
    $GLOBALS['features_settings'] = [];
    // a small Features of Exment (register, enabled with "requires"), made with eval so that PHPStan
    // reads Exment's own class
    eval(<<<'PHP'
    namespace Exceedone\Exment\Services;

    class Features
    {
        public static function register(string $key, array $definition): void
        {
            $GLOBALS['features_registered'][$key] = $definition;
        }

        public static function enabled(string $key, int $depth = 0): bool
        {
            if ($depth > 5 || !array_key_exists($key, $GLOBALS['features_registered']) || empty($GLOBALS['features_settings'][$key])) {
                return false;
            }
            $requires = $GLOBALS['features_registered'][$key]['requires'] ?? null;

            return !isset($requires) || static::enabled($requires, $depth + 1);
        }
    }
    PHP);
    // the permissions the role groups get (Exment's enum)
    eval(<<<'PHP'
    namespace Exceedone\Exment\Enums;

    class Permission
    {
        const CUSTOM_VALUE_EDIT_ALL = 'custom_value_edit_all';
        const CUSTOM_VALUE_VIEW_ALL = 'custom_value_view_all';
        const PLUGIN_ACCESS = 'plugin_access';
    }
    PHP);
}

namespace SnsTest {
    require __DIR__ . '/sns-test-lib.php';
    $dir = dirname(__DIR__) . '/ExmentSns';
    require_once $dir . '/Sns.php';
    require_once $dir . '/Feature.php';
    require_once $dir . '/Schema.php';
    require_once $dir . '/Menu.php';

    use App\Plugins\ExmentSns\Accounts;
    use App\Plugins\ExmentSns\Providers\Line\LineProvider;
    use App\Plugins\ExmentSns\Providers\Providers;
    use App\Plugins\ExmentSns\Sender;
    use App\Plugins\ExmentSns\Feature;
    use App\Plugins\ExmentSns\Schema;

    // ---- config.json ----------------------------------------------------------
    $config = json_decode((string) file_get_contents($dir . '/config.json'), true);
    check('config.json is JSON', is_array($config));
    check('plugin_name ExmentSns, uri exment_sns', ($config['plugin_name'] ?? '') === 'ExmentSns' && ($config['uri'] ?? '') === 'exment_sns');
    check('version 0.2.0', ($config['version'] ?? '') === '0.2.0');
    check('a uuid of its own (not the one of ExmentLine)', preg_match('/\A[0-9a-f]{8}-[0-9a-f]{4}-4[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}\z/', (string) ($config['uuid'] ?? '')) === 1 && ($config['uuid'] ?? '') !== '66514d4e-b093-42c8-b05f-004ff7a4e6b2');
    check('the name in the list: Exment Plugin SNS (Social media tool)', ($config['plugin_view_name_en'] ?? '') === 'Exment Plugin SNS (Social media tool)' && strpos((string) ($config['plugin_view_name'] ?? ''), 'Exment Plugin SNS') === 0);
    foreach (['de', 'es', 'ko', 'vi', 'zh_CN'] as $l) {
        check("a name and a description in $l", !empty($config['plugin_view_name_' . $l]) && !empty($config['description_' . $l]));
    }
    check('types page, batch, dashboard, event', ($config['plugin_type'] ?? '') === 'page,batch,dashboard,event');
    check('the batch every minute', ($config['batch_cron'] ?? '') === '* * * * *');
    check('Exment 7.3.3 or later', ($config['exment_requires'] ?? '') === '>=7.3.3');
    $page = (string) file_get_contents($dir . '/PluginPage.php');
    foreach ($config['route'] as $route) {
        check('the route ' . $route['method'] . ' /' . $route['uri'] . ' has PluginPage::' . $route['function'], preg_match('/public function ' . preg_quote($route['function'], '/') . '\(/', $page) === 1);
    }
    check('the webhook is not an admin route (no login for an SNS)', count(array_filter($config['route'], function ($r) {
        return strpos($r['uri'], 'webhook') !== false;
    })) === 0);
    $routes = (string) file_get_contents($dir . '/PublicRoutes.php');
    check('the webhook route has no session or CSRF middleware', strpos($routes, 'adminweb') === false && strpos($routes, "'web'") === false && strpos($routes, "'/webhook/{provider}/{key}'") !== false);

    // ---- Feature management ---------------------------------------------------
    $plugin = new class () {
        public $plugin_name = 'ExmentSns';

        public function getRouteUri()
        {
            return 'plugins/exment_sns';
        }
    };
    Feature::register($plugin);
    $reg = $GLOBALS['features_registered'];
    check('three rows: exment_sns.app, .send, .webhook', array_keys($reg) === [Feature::APP, Feature::SEND, Feature::WEBHOOK] && Feature::APP === 'exment_sns.app');
    check('none was there before (existing false: off at first)', count(array_filter($reg, function ($d) {
        return ($d['existing'] ?? null) !== false;
    })) === 0);
    check('the app stops the pages by their address (plugins/exment_sns)', ($reg[Feature::APP]['endpoints'] ?? null) === ['plugins/exment_sns']);
    check('send and webhook need the app', ($reg[Feature::SEND]['requires'] ?? '') === Feature::APP && ($reg[Feature::WEBHOOK]['requires'] ?? '') === Feature::APP);
    $GLOBALS['features_settings'] = [];
    check('nothing is on at first', !Feature::on(Feature::APP) && !Feature::on(Feature::SEND) && !Feature::on(Feature::WEBHOOK));
    $GLOBALS['features_settings'] = [Feature::SEND => true, Feature::WEBHOOK => true];
    check('send and webhook on, the app off: both off', !Feature::on(Feature::SEND) && !Feature::on(Feature::WEBHOOK));
    $GLOBALS['features_settings'] = [Feature::APP => true];
    check('only the app on: the screens open, nothing sent, no webhook', Feature::on(Feature::APP) && !Feature::on(Feature::SEND) && !Feature::on(Feature::WEBHOOK));
    $GLOBALS['features_settings'] = [Feature::APP => true, Feature::SEND => true, Feature::WEBHOOK => true];
    check('all on', Feature::on(Feature::SEND) && Feature::on(Feature::WEBHOOK));
    $controller = (string) file_get_contents($dir . '/WebhookController.php');
    $door = (string) file_get_contents($dir . '/Webhook.php');
    check('the webhook answers 404 while its row is off (asked by the controller itself)', strpos($controller, 'Feature::on(Feature::WEBHOOK)') !== false && strpos($door, "if (!\$featureOn) {\n            return \$out(404, 'feature_off'") !== false);
    check('every answer that is not 2xx writes one warning line with its reason, and notes it on the account', strpos($controller, "\\Log::warning('exment_sns webhook refused: ' . \$reason") !== false && strpos($controller, "Accounts::noteWebhook(\$accountId, \$providerKey, \$result['reason'], \$now)") !== false);
    $pages = (string) file_get_contents($dir . '/Pages.php');
    foreach (['postFriendSend', 'postBroadcastSend', 'postBroadcastTest'] as $m) {
        $body = substr($pages, (int) strpos($pages, 'function ' . $m . '('), 900);
        check("$m answers 404 while sending is off", strpos($body, 'Feature::on(Feature::SEND)') !== false && strpos($body, '404') !== false);
    }
    $sns = (string) file_get_contents($dir . '/Sns.php');
    check('every send asks the gate: the feature "send" and a demo site', strpos($sns, "Feature::on(Feature::SEND)") !== false && strpos($sns, "allowsOutboundMessage('LINE')") !== false);

    // ---- the words ----------------------------------------------------------------
    $flat = function (array $a, string $p = '') use (&$flat) {
        $o = [];
        foreach ($a as $k => $v) {
            $key = $p === '' ? (string) $k : $p . '.' . $k;
            $o += is_array($v) ? $flat($v, $key) : [$key => $v];
        }

        return $o;
    };
    $marks = function ($s) {
        preg_match_all('/(?<![A-Za-z0-9_]):[a-z][a-z0-9_]*|\{name\}/', (string) $s, $m);
        $r = $m[0];
        sort($r);

        return implode(' ', $r);
    };
    $locales = ['ja', 'en', 'de', 'es', 'ko', 'vi', 'zh_CN'];
    $words = [];
    foreach ($locales as $l) {
        $file = $dir . '/resources/lang/' . $l . '/sns.php';
        $words[$l] = is_file($file) ? $flat(require $file) : [];
        check("the words in $l are there", count($words[$l]) > 200, count($words[$l]));
    }
    foreach ($locales as $l) {
        if ($l === 'ja') {
            continue;
        }
        $missing = array_keys(array_diff_key($words['ja'], $words[$l]));
        $extra = array_keys(array_diff_key($words[$l], $words['ja']));
        check("$l has every key of ja, and no other", count($missing) === 0 && count($extra) === 0, ['missing' => array_slice($missing, 0, 10), 'extra' => array_slice($extra, 0, 10)]);
        $bad = [];
        foreach ($words['ja'] as $k => $v) {
            if (isset($words[$l][$k]) && $marks($v) !== $marks($words[$l][$k])) {
                $bad[] = $k;
            }
            if (isset($words[$l][$k]) && trim((string) $words[$l][$k]) === '') {
                $bad[] = $k . ' (empty)';
            }
        }
        check("$l has the same placeholders", count($bad) === 0, array_slice($bad, 0, 10));
    }
    // every literal key the code asks for
    $asked = [];
    $it = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($dir, \FilesystemIterator::SKIP_DOTS));
    foreach ($it as $file) {
        if (!preg_match('/\.php$/', $file->getFilename()) || strpos(str_replace('\\', '/', $file->getPathname()), '/resources/lang/') !== false) {
            continue;
        }
        preg_match_all('/(?:Lang|\$L)::t\(\'([a-z_]+(?:\.[A-Za-z0-9_]+)+)\'/', (string) file_get_contents($file->getPathname()), $m);
        foreach ($m[1] as $k) {
            $asked[$k] = true;
        }
        preg_match_all('/\'((?:account|reason|broadcast|friend|setup|provider)\.[a-z_]+)\'/', (string) file_get_contents($file->getPathname()), $m);
        foreach ($m[1] as $k) {
            $asked[$k] = true;
        }
    }
    $missing = array_values(array_filter(array_keys($asked), function ($k) use ($words) {
        return !isset($words['ja'][$k]) || !isset($words['en'][$k]);
    }));
    check('every word the code asks for is in ja and en (' . count($asked) . ')', count($missing) === 0, $missing);
    // the words chosen at run time
    $sets = [
        'state' => ['queued', 'retry', 'sending', 'sent', 'failed', 'canceled', 'received'],
        'source' => ['step', 'broadcast', 'manual', 'test', 'greeting', 'reply', 'webhook'],
        'kind' => ['push', 'multicast', 'broadcast', 'reply', 'message'],
        'enrollment' => ['active', 'done', 'stopped'],
        'event_state' => ['pending', 'processing', 'done', 'failed'],
        'action' => ['tag_add', 'tag_remove', 'scenario', 'optout'],
        'nav' => ['home', 'dashboard', 'friends', 'broadcasts', 'logs', 'tables', 'setup'],
        'provider' => array_merge(Providers::KEYS, ['title', 'lead', 'coming_soon', 'add', 'unavailable_account']),
        'feature' => ['app', 'app_help', 'send', 'send_help', 'webhook', 'webhook_help'],
        'reason' => ['send_off', 'demo', 'blocked', 'opted_out', 'no_user', 'no_friend', 'no_message', 'quota_unknown', 'quota_exceeded', 'token', 'no_recipient', 'state', 'no_tags', 'not_tested', 'no_tester', 'too_late', 'failed', 'account_stopped', 'enrollment', 'scenario', 'step', 'stop_tag', 'template', 'provider_unavailable'],
        'friend' => ['opted_out_on', 'opted_out_off'],
        'setup' => ['run', 'update'],
        // Webhook::REFUSED (test-sns-webhook.php checks every reason given is one of them)
        'webhook_reason' => ['not_installed', 'too_large', 'feature_off', 'rate_limited', 'key_unknown', 'provider_unavailable', 'no_secret', 'secret_unreadable', 'no_signature', 'signature_mismatch', 'bad_json', 'error'],
    ];
    $lack = [];
    foreach ($sets as $group => $keys) {
        foreach ($keys as $k) {
            if (!isset($words['ja']["$group.$k"])) {
                $lack[] = "$group.$k";
            }
        }
    }
    check('the words chosen at run time are there', count($lack) === 0, $lack);

    // ---- the tables ---------------------------------------------------------------
    $template = Schema::template();
    $names = 0;
    $noName = [];
    foreach ($template['custom_tables'] as $t) {
        foreach (array_merge(['ja'], Schema::LOCALES) as $l) {
            if ($l !== 'ja' && empty($t['options']['name_locale_' . $l])) {
                $noName[] = $t['table_name'] . " ($l)";
            }
        }
        if ($t['table_view_name'] === $t['table_name']) {
            $noName[] = $t['table_name'] . ' (ja)';
        }
        foreach ($t['custom_columns'] as $c) {
            $names++;
            if ($c['column_view_name'] === $c['column_name']) {
                $noName[] = $t['table_name'] . '.' . $c['column_name'] . ' (ja)';
            }
            foreach (Schema::LOCALES as $l) {
                if (empty($c['options']['name_locale_' . $l])) {
                    $noName[] = $t['table_name'] . '.' . $c['column_name'] . " ($l)";
                }
                if (isset($c['options']['select_item_valtext'])) {
                    foreach (explode("\n", (string) $c['options']['select_item_valtext_locale_' . $l]) as $row) {
                        [$v, $text] = explode(',', $row, 2) + [1 => ''];
                        if ($text === $v || $text === '') {
                            $noName[] = $t['table_name'] . '.' . $c['column_name'] . ".$v ($l)";
                        }
                    }
                }
            }
            if (isset($c['options']['help']) && (!is_string($c['options']['help']) || strpos($c['options']['help'], 'names.help.') === 0)) {
                $noName[] = $t['table_name'] . '.' . $c['column_name'] . ' (help)';
            }
        }
    }
    check("8 tables, $names columns: every name, choice and help in every language", count($template['custom_tables']) === 8 && count($noName) === 0, array_slice($noName, 0, 15));
    $types = ['text', 'textarea', 'url', 'integer', 'time', 'datetime', 'select_valtext', 'select_table', 'yesno', 'user'];
    $badType = [];
    foreach ($template['custom_tables'] as $t) {
        foreach ($t['custom_columns'] as $c) {
            if (!in_array($c['column_type'], $types, true)) {
                $badType[] = $t['table_name'] . '.' . $c['column_name'];
            }
        }
    }
    check('only column types Exment has', count($badType) === 0, $badType);
    check('the steps are children of the scenario (1:n)', ($template['custom_relations'][0]['parent_custom_table_name'] ?? '') === 'sns_scenario' && ($template['custom_relations'][0]['child_custom_table_name'] ?? '') === 'sns_scenario_step');
    $tableText = json_encode(Schema::tables());
    check('no custom table has a column for a secret or a token', preg_match('/"(secret|account_secret|token|access_token)"/', (string) $tableText) === 0);
    check('three role groups', array_keys(Schema::roleGroups()) === ['sns_admin_group', 'sns_staff_group', 'sns_sender_group']);
    check('only LINE admins edit the accounts', Schema::roleGroups()['sns_staff_group']['sns_account'] !== Schema::roleGroups()['sns_admin_group']['sns_account']);
    check('a webhook key: 24 letters and digits', preg_match('/\A[A-Za-z0-9]{24}\z/', Schema::newKey()) === 1 && Schema::newKey() !== Schema::newKey());

    $env0 = new Env();

    // ---- the migration ---------------------------------------------------------------
    $migrations = glob($dir . '/database/migrations/*.php') ?: [];
    check('one migration (a new plugin: no upgrade of ExmentLine)', count($migrations) === 1 && basename($migrations[0]) === '2026_12_12_000000_create_sns_tables.php', array_map('basename', $migrations));
    $migration = (string) file_get_contents($dir . '/database/migrations/2026_12_12_000000_create_sns_tables.php');
    check('the event id is unique', preg_match("/string\('event_id', 64\)->unique\(\)/", $migration) === 1);
    check('a step is sent once: (friend, step, round) unique', strpos($migration, "unique(['friend_id', 'step_id', 'round']") !== false);
    check('a scenario is entered once a round: (friend, scenario, round) unique', strpos($migration, "unique(['friend_id', 'scenario_id', 'round']") !== false);
    check('a postback code is unique', preg_match("/char\('code', 20\)->unique\(\)/", $migration) === 1);
    preg_match_all("/Schema::create\('([a-z_]+)'/", $migration, $m);
    $dbTables = $m[1];
    check('the 8 tables of the plugin, all sns_', $dbTables === ['sns_account_secrets', 'sns_webhook_events', 'sns_messages', 'sns_enrollments', 'sns_deliveries', 'sns_postbacks', 'sns_daily_stats', 'sns_quota'], $dbTables);
    $blocks = preg_split("/Schema::create\('/", $migration) ?: [];
    $withProvider = [];
    foreach (array_slice($blocks, 1) as $block) {
        $name = substr($block, 0, (int) strpos($block, "'"));
        $body = substr($block, 0, (int) strpos($block, '});'));
        if (strpos($body, "string('provider', 16)") !== false) {
            $withProvider[] = $name;
        }
    }
    check('a provider column where rows come from or go to an SNS', $withProvider === ['sns_account_secrets', 'sns_webhook_events', 'sns_messages', 'sns_deliveries', 'sns_daily_stats', 'sns_quota'], $withProvider);
    check('the account notes the last request taken and the last refused (reason, time)', strpos($migration, "dateTime('webhook_ok_at')") !== false && strpos($migration, "string('webhook_error', 32)") !== false && strpos($migration, "dateTime('webhook_error_at')") !== false);

    // ---- no name of line_ (Exment's own line_flex_template, line_send_log) -------------------
    $names = array_merge(array_keys(Schema::tables()), array_keys(Schema::roleGroups()), $dbTables, [\App\Plugins\ExmentSns\Sns::STATE_KEY, \App\Plugins\ExmentSns\Menu::MENU_NAME]);
    check('no custom table, table, role group or key starts with line_ or lin_', count(array_filter($names, function ($n) {
        return preg_match('/\Alin(e)?_/', $n) === 1;
    })) === 0, $names);
    check('the custom tables are the 8 sns_ tables', array_keys(Schema::tables()) === ['sns_template', 'sns_account', 'sns_tag', 'sns_friend', 'sns_scenario', 'sns_scenario_step', 'sns_broadcast', 'sns_consent']);
    $code = '';
    foreach (new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($dir, \FilesystemIterator::SKIP_DOTS)) as $file) {
        if (preg_match('/\.php$/', $file->getFilename()) && strpos(str_replace('\\', '/', $file->getPathname()), '/resources/lang/') === false) {
            $code .= (string) file_get_contents($file->getPathname());
        }
    }
    check('the code never names line_flex_template or line_send_log (only the comment of the migration)', substr_count($code, 'line_flex_template') === 1 && substr_count($code, 'line_send_log') === 1);
    check('no table, query or name of the code starts with line_ or lin_', preg_match("/'lin(e)?_(?!flex_template|send_log)[a-z_]+'/", $code) === 0);

    // ---- the provider column of the custom tables ---------------------------------------------
    $columns = function (string $table) {
        $out = [];
        foreach (Schema::tables()[$table]['columns'] as [$name, $type, $options]) {
            $out[$name] = [$type, $options];
        }

        return $out;
    };
    $acc = $columns('sns_account');
    check('sns_account has provider: a required choice of line, meta, x, google; line by default', isset($acc['provider']) && $acc['provider'][0] === 'select_valtext' && ($acc['provider'][1]['valtext'] ?? null) === ['line', 'meta', 'x', 'google'] && ($acc['provider'][1]['default'] ?? '') === 'line' && ($acc['provider'][1]['required'] ?? '') === '1');
    check('the friends and the broadcasts have the provider of their account too', isset($columns('sns_friend')['provider']) && isset($columns('sns_broadcast')['provider']));
    check('the friends, tags, scenarios and broadcasts belong to an account', ($columns('sns_friend')['account'][1]['select_target_table_name'] ?? '') === 'sns_account' && ($columns('sns_tag')['account'][1]['select_target_table_name'] ?? '') === 'sns_account'
        && ($columns('sns_scenario')['account'][1]['select_target_table_name'] ?? '') === 'sns_account' && ($columns('sns_broadcast')['account'][1]['select_target_table_name'] ?? '') === 'sns_account');
    $tpl = Schema::template();
    $accTable = array_values(array_filter($tpl['custom_tables'], function ($t) {
        return $t['table_name'] === 'sns_account';
    }))[0];
    $provCol = array_values(array_filter($accTable['custom_columns'], function ($c) {
        return $c['column_name'] === 'provider';
    }))[0];
    check('the choices of the provider say which are coming soon (ja and en)', strpos((string) $provCol['options']['select_item_valtext'], 'meta,Meta（準備中）') !== false && strpos((string) $provCol['options']['select_item_valtext_locale_en'], 'x,X (coming soon)') !== false, $provCol['options']['select_item_valtext']);

    // ---- the providers --------------------------------------------------------------------------
    check('the providers: line, meta, x, google in this order', Providers::KEYS === ['line', 'meta', 'x', 'google']);
    check('LINE is available', Providers::get('line')->available() && Providers::get('line') instanceof LineProvider && Providers::availableKeys() === ['line']);
    foreach (['meta', 'x', 'google'] as $soon) {
        $p = Providers::get($soon);
        check("$soon is coming soon: not available, sends nothing, takes no webhook", !$p->available() && $p->maxMessages() === 0 && $p->parse('{"events":[]}') === null
            && $p->verify('{}', 'x', 'secret') === false && $p->push($env0->ctx, 1, 'u', [['type' => 'text', 'text' => 'x']], 'k')['error'] === 'provider_unavailable');
    }
    $listing = Providers::listing();
    check('the list of the screens: each with a label, the coming soon ones with their note', count($listing) === 4 && $listing[0]['note'] === null && count(array_filter($listing, function ($p) {
        return !$p['available'] && is_string($p['note']) && $p['note'] !== '' && $p['label'] !== '';
    })) === 3, $listing);
    foreach ($locales as $l) {
        check("\"coming soon\" and the names of the SNS in $l", !empty($words[$l]['provider.coming_soon']) && !empty($words[$l]['provider.meta']) && !empty($words[$l]['provider.google']));
    }
    check('an unknown key is never used to send', !Providers::get('myspace')->available() && !Providers::known('myspace'));
    $providerDir = (string) implode('', array_map('file_get_contents', glob($dir . '/Providers/*.php') ?: []));
    check('no network code for the ones coming soon (only LINE has a client)', strpos($providerDir, 'Guzzle') === false && strpos($providerDir, 'Transport') === false && strpos($providerDir, 'http') === false);
    $env0->store->putFriend(['account_id' => $env0->account['id']]);
    $metaAccount = $env0->store->putAccount(['provider' => 'meta', 'webhook_key' => 'm' . str_repeat('c', 23)]);
    $metaFriend = $env0->store->putFriend(['account_id' => $metaAccount['id']]);
    $env0->gate = null;
    $sent = Sender::push($env0->ctx, $metaFriend, [['type' => 'text', 'text' => 'hi']], 'manual');
    check('a friend of an account coming soon: refused provider_unavailable, nothing sent', $sent['ok'] === false && $sent['error'] === 'provider_unavailable' && count($env0->line->requests) === 0, $sent);

    // ---- the account list ---------------------------------------------------------------------
    $list = new Env();
    $a1 = $list->account;
    $a2 = $list->store->putAccount(['name' => 'Second', 'webhook_key' => 's' . str_repeat('d', 23)]);
    $a3 = $list->store->putAccount(['name' => 'Soon', 'provider' => 'x', 'webhook_key' => 'x' . str_repeat('e', 23)]);
    foreach ([['friend', $a1], ['friend', $a1], ['blocked', $a1], ['friend', $a2]] as [$state, $acct]) {
        $list->store->putFriend(['account_id' => $acct['id'], 'state' => $state]);
    }
    $list->store->bump($a1['id'], '2026-01-01', 'sent', 3);
    $list->store->bump($a1['id'], '2026-01-05', 'sent', 2);
    $list->store->bump($a1['id'], '2025-12-31', 'sent', 7);
    $list->store->bump($a2['id'], '2026-01-02', 'sent', 1);
    $list->store->addWebhookEvent(['event_id' => 'e1', 'provider' => 'line', 'account_id' => $a1['id'], 'type' => 'message', 'event_ts' => 0, 'redelivery' => false, 'body' => [], 'state' => 'pending', 'attempts' => 0, 'created_at' => $list->now - 600]);
    $list->store->addWebhookEvent(['event_id' => 'e2', 'provider' => 'line', 'account_id' => $a1['id'], 'type' => 'follow', 'event_ts' => 0, 'redelivery' => false, 'body' => [], 'state' => 'pending', 'attempts' => 0, 'created_at' => $list->now - 60]);
    $rows = Accounts::listing($list->ctx);
    $byId = [];
    foreach ($rows as $row) {
        $byId[$row['account']['id']] = $row;
    }
    check('the list has every account, with its provider', count($rows) === 3 && $byId[$a1['id']]['provider']['key'] === 'line' && $byId[$a3['id']]['provider']['key'] === 'x' && $byId[$a3['id']]['provider']['available'] === false);
    check('the friends now: friends only (not those who blocked)', $byId[$a1['id']]['friends'] === 2 && $byId[$a2['id']]['friends'] === 1 && $byId[$a3['id']]['friends'] === 0);
    check('sent this month (the account\'s time zone): not last month', $byId[$a1['id']]['sent_month'] === 5 && $byId[$a2['id']]['sent_month'] === 1, [$byId[$a1['id']]['sent_month'], $byId[$a2['id']]['sent_month']]);
    check('the last event received (null: never)', $byId[$a1['id']]['last_received'] === $list->now - 60 && $byId[$a2['id']]['last_received'] === null);
    $totals = Accounts::totals($rows);
    check('in all: 3 accounts, 3 friends, 6 sent, the latest event', $totals === ['accounts' => 3, 'friends' => 3, 'sent_month' => 6, 'last_received' => $list->now - 60], $totals);
    $pagesSrc = (string) file_get_contents($dir . '/Pages.php');
    $index = substr($pagesSrc, (int) strpos($pagesSrc, 'public function index('), 1200);
    check('the top screen is the account list (and the SNS coming soon)', strpos($index, 'Accounts::listing(') !== false && strpos($index, 'Providers::listing()') !== false);
    $indexView = (string) file_get_contents($dir . '/resources/views/index.blade.php');
    check('each row links to the account\'s screen', strpos($indexView, "\$U::url('account/' . \$c['id'])") !== false && strpos($indexView, "provider.coming_soon") !== false);
    // ---- the menu ---------------------------------------------------------------------------
    // an icon of its own (the menu folded shows only the icons): not fa-comments, the chat of Groupware
    $menu = (string) file_get_contents($dir . '/Menu.php');
    check('the menu icon is fa-comment, not fa-comments', strpos($menu, "const ICON = 'fa-comment';") !== false && strpos($menu, "'icon' => static::ICON,") !== false && strpos($menu, "'icon' => 'fa-comments'") === false);
    check('the menu entry is exment_sns', strpos($menu, "const MENU_NAME = 'exment_sns';") !== false);

    // ---- secrets ----------------------------------------------------------------------------
    $views = '';
    foreach (array_merge(glob($dir . '/resources/views/*.blade.php') ?: [], glob($dir . '/resources/views/providers/*.blade.php') ?: []) as $v) {
        $views .= (string) file_get_contents($v);
    }
    check('no view prints a secret or a token', preg_match("/\['(secret|token)'\]|secret_enc|token_enc|->secrets\(/", $views) === 0);
    check('the secret and token fields are password fields, never filled', preg_match('/name="\{\{ \$C::F_(SECRET|TOKEN) \}\}"[^>]*value=/', $views) === 0 && substr_count($views, 'type="password"') === 2);
    // always hidden by Exment's operation log (7.3.3 or later) (LogOperation::requiredHideColumns)
    $hidden = ['password', 'access_token', 'system_line_channel_secret', 'system_line_channel_token'];
    check('the fields of the secret and the token are names Exment\'s operation log always hides', in_array(LineProvider::F_SECRET, $hidden, true) && in_array(LineProvider::F_TOKEN, $hidden, true));
    $logLines = [];
    foreach (array_merge(glob($dir . '/*.php') ?: [], glob($dir . '/Providers/*.php') ?: [], glob($dir . '/Providers/*/*.php') ?: []) as $f) {
        foreach (file($f) ?: [] as $n => $text) {
            if (preg_match('/(Log::|->log\(|\\\\Log::)/', $text) && preg_match('/\$secret|\$token\b|\$secrets|getContent|header\(|\$body\b|\$payload/', $text)) {
                $logLines[] = basename($f) . ':' . ($n + 1);
            }
        }
    }
    check('no log line has a secret, a token, a header or a body', count($logLines) === 0, $logLines);

    $now = ['client_id' => '1234567890', 'secret_set' => true, 'token_set' => false, 'token_mode' => 'stateless'];
    $plan = LineProvider::plan([LineProvider::F_CLIENT_ID => '', LineProvider::F_SECRET => '', LineProvider::F_TOKEN => ''], $now);
    check('every field empty: nothing changes but the mode', $plan['errors'] === [] && $plan['set'] === ['token_mode' => 'stateless'], $plan);
    $plan = LineProvider::plan([LineProvider::F_SECRET => 'not-a-secret'], $now);
    check('a secret of the wrong form is refused', in_array('account.error_secret', $plan['errors'], true));
    $plan = LineProvider::plan([LineProvider::F_SECRET => str_repeat('ab', 16)], $now);
    check('a new secret is set', ($plan['set']['secret'] ?? '') === str_repeat('ab', 16) && $plan['errors'] === []);
    $plan = LineProvider::plan([LineProvider::F_MODE => 'long'], $now);
    check('a long-lived token chosen without one: refused', in_array('account.error_no_token', $plan['errors'], true));
    $plan = LineProvider::plan([LineProvider::F_MODE => 'long', LineProvider::F_TOKEN => str_repeat('T', 40)], $now);
    check('a long-lived token given: set', $plan['errors'] === [] && ($plan['set']['token'] ?? '') === str_repeat('T', 40));
    $plan = LineProvider::plan([LineProvider::F_CLEAR_TOKEN => '1'], ['token_set' => true] + $now);
    check('the long-lived token removed', ($plan['set']['token'] ?? null) === '');
    $plan = LineProvider::plan([LineProvider::F_SECRET => str_repeat('ab', 16)], ['client_id' => null, 'secret_set' => false, 'token_set' => false, 'token_mode' => 'stateless']);
    check('a secret without a channel ID: asked for', in_array('account.error_need_id', $plan['errors'], true));
    check('a channel ID is digits', in_array('account.error_channel_id', LineProvider::plan([LineProvider::F_CLIENT_ID => '12ab'], $now)['errors'], true));

    done();
}
