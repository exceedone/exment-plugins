<?php
// ExmentLine: the plugin itself (plain PHP, no Exment):
//   php line/tools/test-line-plugin.php
// - config.json: the names, the version, the types, every route has its method
// - Feature management: three rows (app, send, webhook), all off at first, send and webhook need the app
// - the words: the 7 languages have the same keys and placeholders; every word the code asks for exists
// - the tables: every table, column and choice has a name in the 7 languages
// - the unique keys of the migration (each event once, each step once)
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

namespace LineTest {
    require __DIR__ . '/line-test-lib.php';
    $dir = dirname(__DIR__) . '/ExmentLine';
    require_once $dir . '/Line.php';
    require_once $dir . '/Feature.php';
    require_once $dir . '/Schema.php';

    use App\Plugins\ExmentLine\Channels;
    use App\Plugins\ExmentLine\Feature;
    use App\Plugins\ExmentLine\Schema;

    // ---- config.json ----------------------------------------------------------
    $config = json_decode((string) file_get_contents($dir . '/config.json'), true);
    check('config.json is JSON', is_array($config));
    check('plugin_name ExmentLine, uri exment_line', ($config['plugin_name'] ?? '') === 'ExmentLine' && ($config['uri'] ?? '') === 'exment_line');
    check('version 0.1.0', ($config['version'] ?? '') === '0.1.0');
    check('the name in the list: Exment Plugin LINE', strpos((string) ($config['plugin_view_name_en'] ?? ''), 'Exment Plugin LINE') === 0 && strpos((string) ($config['plugin_view_name'] ?? ''), 'Exment Plugin LINE') === 0);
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
    check('the webhook is not an admin route (no login for LINE)', count(array_filter($config['route'], function ($r) {
        return strpos($r['uri'], 'webhook') !== false;
    })) === 0);
    $routes = (string) file_get_contents($dir . '/PublicRoutes.php');
    check('the webhook route has no session or CSRF middleware', strpos($routes, 'adminweb') === false && strpos($routes, "'web'") === false && strpos($routes, 'exment-line') !== false);

    // ---- Feature management ---------------------------------------------------
    $plugin = new class () {
        public $plugin_name = 'ExmentLine';

        public function getRouteUri()
        {
            return 'plugins/exment_line';
        }
    };
    Feature::register($plugin);
    $reg = $GLOBALS['features_registered'];
    check('three rows: exment_line.app, .send, .webhook', array_keys($reg) === [Feature::APP, Feature::SEND, Feature::WEBHOOK] && Feature::APP === 'exment_line.app');
    check('none was there before (existing false: off at first)', count(array_filter($reg, function ($d) {
        return ($d['existing'] ?? null) !== false;
    })) === 0);
    check('the app stops the pages by their address (plugins/exment_line)', ($reg[Feature::APP]['endpoints'] ?? null) === ['plugins/exment_line']);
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
    check('every answer that is not 2xx writes one warning line with its reason, and notes it on the channel', strpos($controller, "\\Log::warning('exment_line webhook refused: ' . \$reason") !== false && strpos($controller, "Channels::noteWebhook(\$channelId, \$result['reason'], \$now)") !== false);
    $pages = (string) file_get_contents($dir . '/Pages.php');
    foreach (['postFriendSend', 'postBroadcastSend', 'postBroadcastTest'] as $m) {
        $body = substr($pages, (int) strpos($pages, 'function ' . $m . '('), 900);
        check("$m answers 404 while sending is off", strpos($body, 'Feature::on(Feature::SEND)') !== false && strpos($body, '404') !== false);
    }
    $line = (string) file_get_contents($dir . '/Line.php');
    check('every send asks the gate: the feature "send" and a demo site', strpos($line, "Feature::on(Feature::SEND)") !== false && strpos($line, "allowsOutboundMessage('LINE')") !== false);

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
        $file = $dir . '/resources/lang/' . $l . '/line.php';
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
        preg_match_all('/\'((?:channel|reason|broadcast|friend|setup)\.[a-z_]+)\'/', (string) file_get_contents($file->getPathname()), $m);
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
        'nav' => ['home', 'channels', 'friends', 'broadcasts', 'logs', 'tables', 'setup'],
        'feature' => ['app', 'app_help', 'send', 'send_help', 'webhook', 'webhook_help'],
        'reason' => ['send_off', 'demo', 'blocked', 'opted_out', 'no_user', 'no_friend', 'no_message', 'quota_unknown', 'quota_exceeded', 'token', 'no_recipient', 'state', 'no_tags', 'not_tested', 'no_tester', 'too_late', 'failed', 'channel_stopped', 'enrollment', 'scenario', 'step', 'stop_tag', 'template'],
        'friend' => ['opted_out_on', 'opted_out_off'],
        'setup' => ['run', 'update'],
        // Webhook::REFUSED (test-line-webhook.php checks every reason given is one of them)
        'webhook_reason' => ['not_installed', 'too_large', 'feature_off', 'rate_limited', 'key_unknown', 'no_secret', 'secret_unreadable', 'no_signature', 'signature_mismatch', 'bad_json', 'error'],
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
    check('the steps are children of the scenario (1:n)', ($template['custom_relations'][0]['parent_custom_table_name'] ?? '') === 'line_scenario' && ($template['custom_relations'][0]['child_custom_table_name'] ?? '') === 'line_scenario_step');
    $tableText = json_encode(Schema::tables());
    check('no custom table has a column for a secret or a token', preg_match('/"(secret|channel_secret|token|access_token)"/', (string) $tableText) === 0);
    check('three role groups', array_keys(Schema::roleGroups()) === ['line_admin_group', 'line_staff_group', 'line_sender_group']);
    check('only LINE admins edit the channels', Schema::roleGroups()['line_staff_group']['line_channel'] !== Schema::roleGroups()['line_admin_group']['line_channel']);
    check('a webhook key: 24 letters and digits', preg_match('/\A[A-Za-z0-9]{24}\z/', Schema::newKey()) === 1 && Schema::newKey() !== Schema::newKey());

    // ---- the migration ---------------------------------------------------------------
    $migration = (string) file_get_contents($dir . '/database/migrations/2026_12_11_000000_create_lin_tables.php');
    check('webhookEventId is unique', preg_match("/string\('event_id', 64\)->unique\(\)/", $migration) === 1);
    check('a step is sent once: (friend, step, round) unique', strpos($migration, "unique(['friend_id', 'step_id', 'round']") !== false);
    check('a scenario is entered once a round: (friend, scenario, round) unique', strpos($migration, "unique(['friend_id', 'scenario_id', 'round']") !== false);
    check('a postback code is unique', preg_match("/char\('code', 20\)->unique\(\)/", $migration) === 1);
    check('every lin_ table', preg_match_all("/Schema::create\('(lin_[a-z_]+)'/", $migration, $m) === 8);
    $note = (string) file_get_contents($dir . '/database/migrations/2026_12_12_000000_add_webhook_note_to_lin_channel_secrets.php');
    check('the channel notes the last request taken and the last refused (reason, time)', strpos($note, "dateTime('webhook_ok_at')") !== false && strpos($note, "string('webhook_error', 32)") !== false && strpos($note, "dateTime('webhook_error_at')") !== false);

    // ---- the menu ---------------------------------------------------------------------------
    // an icon of its own (the menu folded shows only the icons): not fa-comments, the chat of Groupware
    $menu = (string) file_get_contents($dir . '/Menu.php');
    check('the menu icon is fa-comment, not fa-comments', strpos($menu, "const ICON = 'fa-comment';") !== false && strpos($menu, "'icon' => static::ICON,") !== false && strpos($menu, "'icon' => 'fa-comments'") === false);
    check('an entry that still has the old icon gets the new one (one an administrator chose stays)', strpos($menu, "const OLD_ICON = 'fa-comments';") !== false && strpos($menu, "->where('icon', static::OLD_ICON)->update(['icon' => static::ICON") !== false);

    // ---- secrets ----------------------------------------------------------------------------
    $views = '';
    foreach (glob($dir . '/resources/views/*.blade.php') ?: [] as $v) {
        $views .= (string) file_get_contents($v);
    }
    check('no view prints a secret or a token', preg_match("/\['(secret|token)'\]|secret_enc|token_enc|->secrets\(/", $views) === 0);
    check('the secret and token fields are password fields, never filled', preg_match('/name="\{\{ \$C::F_(SECRET|TOKEN) \}\}"[^>]*value=/', $views) === 0 && substr_count($views, 'type="password"') === 2);
    // always hidden by Exment's operation log (7.3.3 or later) (LogOperation::requiredHideColumns)
    $hidden = ['password', 'access_token', 'system_line_channel_secret', 'system_line_channel_token'];
    check('the fields of the secret and the token are names Exment\'s operation log always hides', in_array(Channels::F_SECRET, $hidden, true) && in_array(Channels::F_TOKEN, $hidden, true));
    $logLines = [];
    foreach (glob($dir . '/*.php') ?: [] as $f) {
        foreach (file($f) ?: [] as $n => $text) {
            if (preg_match('/(Log::|->log\(|\\\\Log::)/', $text) && preg_match('/\$secret|\$token\b|\$secrets|getContent|header\(|\$body\b|\$payload/', $text)) {
                $logLines[] = basename($f) . ':' . ($n + 1);
            }
        }
    }
    check('no log line has a secret, a token, a header or a body', count($logLines) === 0, $logLines);

    $now = ['line_channel_id' => '1234567890', 'secret_set' => true, 'token_set' => false, 'token_mode' => 'stateless'];
    $plan = Channels::plan([Channels::F_CHANNEL_ID => '', Channels::F_SECRET => '', Channels::F_TOKEN => ''], $now);
    check('every field empty: nothing changes but the mode', $plan['errors'] === [] && $plan['set'] === ['token_mode' => 'stateless'], $plan);
    $plan = Channels::plan([Channels::F_SECRET => 'not-a-secret'], $now);
    check('a secret of the wrong form is refused', in_array('channel.error_secret', $plan['errors'], true));
    $plan = Channels::plan([Channels::F_SECRET => str_repeat('ab', 16)], $now);
    check('a new secret is set', ($plan['set']['secret'] ?? '') === str_repeat('ab', 16) && $plan['errors'] === []);
    $plan = Channels::plan([Channels::F_MODE => 'long'], $now);
    check('a long-lived token chosen without one: refused', in_array('channel.error_no_token', $plan['errors'], true));
    $plan = Channels::plan([Channels::F_MODE => 'long', Channels::F_TOKEN => str_repeat('T', 40)], $now);
    check('a long-lived token given: set', $plan['errors'] === [] && ($plan['set']['token'] ?? '') === str_repeat('T', 40));
    $plan = Channels::plan([Channels::F_CLEAR_TOKEN => '1'], ['token_set' => true] + $now);
    check('the long-lived token removed', ($plan['set']['token'] ?? null) === '');
    $plan = Channels::plan([Channels::F_SECRET => str_repeat('ab', 16)], ['line_channel_id' => null, 'secret_set' => false, 'token_set' => false, 'token_mode' => 'stateless']);
    check('a secret without a channel ID: asked for', in_array('channel.error_need_id', $plan['errors'], true));
    check('a channel ID is digits', in_array('channel.error_channel_id', Channels::plan([Channels::F_CHANNEL_ID => '12ab'], $now)['errors'], true));

    done();
}
