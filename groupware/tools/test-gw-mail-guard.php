<?php
// ExmentGroupware: the checks before the web mail connects to a mail server (Mail\HostGuard),
// the limits of what the IMAP client reads (Mail\ImapClient), when a saved password is used
// again (Mail\WebMail::keepsServers), and the Office page's messages written as text. Plain
// PHP: names are resolved by a fake, nothing connects anywhere.
//
//   php groupware/tools/test-gw-mail-guard.php

namespace {
    if (!function_exists('app')) {
        function app()
        {
            return new class () {
                public function getLocale()
                {
                    return 'en';
                }
            };
        }
    }
    $dir = __DIR__ . '/../ExmentGroupware';
    require $dir . '/GwText.php';
    require $dir . '/Mail/MailException.php';
    require $dir . '/Mail/HostGuard.php';
    require $dir . '/Mail/ImapClient.php';
    require $dir . '/Mail/WebMail.php';
}

namespace GwMailGuardTest {
    use App\Plugins\ExmentGroupware\GwText;
    use App\Plugins\ExmentGroupware\Mail\HostGuard;
    use App\Plugins\ExmentGroupware\Mail\ImapClient;
    use App\Plugins\ExmentGroupware\Mail\MailException;
    use App\Plugins\ExmentGroupware\Mail\WebMail;

    $ok = 0;
    $bad = 0;
    $check = function (string $label, bool $cond, $extra = '') use (&$ok, &$bad) {
        echo ($cond ? 'ok   ' : 'NG   '), $label, $cond ? '' : '  ' . var_export($extra, true), "\n";
        $cond ? $ok++ : $bad++;
    };
    /** @return string the message of the MailException, or '' when none */
    $error = function (callable $fn): string {
        try {
            $fn();
        } catch (MailException $e) {
            return $e->getMessage() !== '' ? $e->getMessage() : '(empty)';
        }
        return '';
    };

    // ---- HostGuard::check -------------------------------------------------------------------
    $dns = [
        'mail.example.test' => ['203.0.113.10'],
        'v6.example.test' => ['2001:db8:1::25', '203.0.113.11'],
        'pub6.example.test' => ['2606:4700::1111'],
        'mixed.example.test' => ['203.0.113.12', '10.0.0.5'],
        'cgnat.example.test' => ['100.64.1.1'],
        'bench.example.test' => ['198.18.0.1'],
        'ula.example.test' => ['fd00::25'],
        'll.example.test' => ['fe80::1'],
        'meta.example.test' => ['169.254.169.254'],
        'loop.example.test' => ['127.0.0.1'],
        'loop6.example.test' => ['::1'],
        'mapped.example.test' => ['::ffff:10.0.0.1'],
        'nat64.example.test' => ['64:ff9b::a00:1'],
        'none.example.test' => [],
    ];
    $calls = [];
    HostGuard::setResolver(function ($host) use ($dns, &$calls) {
        $calls[] = $host;
        return $dns[$host] ?? [];
    });
    HostGuard::allowPrivate(false);

    $check('public name: the address checked is returned', HostGuard::check('mail.example.test', 993) === '203.0.113.10');
    $check('the name is resolved once per check', $calls === ['mail.example.test'], $calls);
    $check('public IPv6 address: returned', HostGuard::check('pub6.example.test', 993) === '2606:4700::1111');
    $check('socket host of IPv6 in brackets', HostGuard::socketHost('2606:4700::1111') === '[2606:4700::1111]' && HostGuard::socketHost('203.0.113.10') === '203.0.113.10');
    $check('public address typed as is', HostGuard::check('203.0.113.20', 587, 'tls') === '203.0.113.20');

    $privateMsg = GwText::get('mail_err.host_private', ['host' => 'x']);
    $isPrivate = function (string $msg) use ($privateMsg) {
        return $msg !== '' && strpos($privateMsg, substr($msg, 0, 5)) === 0;
    };
    foreach (['mixed', 'cgnat', 'bench', 'ula', 'll', 'meta', 'loop', 'loop6', 'mapped', 'nat64', 'v6'] as $n) {
        $msg = $error(function () use ($n) {
            HostGuard::check($n . '.example.test', 993);
        });
        $check("refused: $n.example.test", $msg !== '' && $isPrivate($msg), $msg);
    }
    foreach (['127.0.0.1', '10.1.2.3', '100.100.0.1', '198.19.255.1', '172.16.0.1', '192.168.1.1', '169.254.169.254', '::1', 'fc00::1', 'fe80::1', '::ffff:127.0.0.1', '[::1]', 'localhost', 'mail.localhost', '0.0.0.0'] as $h) {
        $check("refused: $h", $error(function () use ($h) {
            HostGuard::check($h, 993);
        }) !== '');
    }
    $check('unknown name: refused', $error(function () {
        HostGuard::check('none.example.test', 993);
    }) === GwText::get('mail_err.host_unknown', ['host' => 'none.example.test']));
    $check('other port: refused', $error(function () {
        HostGuard::check('mail.example.test', 6379);
    }) !== '');

    // ---- no encryption ----------------------------------------------------------------------
    $check('no encryption: refused by default', $error(function () {
        HostGuard::check('mail.example.test', 143, 'none');
    }) === GwText::get('mail_err.plain_refused'));
    $check('unknown security word: refused', $error(function () {
        HostGuard::check('mail.example.test', 143, '');
    }) === GwText::get('mail_err.plain_refused'));
    $check('ssl and tls: allowed', HostGuard::check('mail.example.test', 993, 'ssl') !== null && HostGuard::check('mail.example.test', 587, 'tls') !== null);
    HostGuard::allowPrivate(true);
    $check('internal network allowed: no encryption allowed', $error(function () {
        HostGuard::check('mail.intra', 143, 'none');
    }) === '');
    $check('internal network allowed: connects by name (null)', HostGuard::check('10.0.0.5', 143, 'none') === null && HostGuard::privateAllowed());
    HostGuard::allowPrivate(false);
    $check('setting off again', !HostGuard::privateAllowed());

    // ---- TLS options: the name typed is checked, not the address ----------------------------
    $tls = HostGuard::tlsOptions('mail.example.test');
    $check('tls: peer name and SNI are the name', $tls['peer_name'] === 'mail.example.test' && $tls['SNI_server_name'] === 'mail.example.test'
        && $tls['verify_peer'] === true && $tls['verify_peer_name'] === true, $tls);

    // ---- the connections use the address checked --------------------------------------------
    $mailbox = file_get_contents($dir . '/Mail/Mailbox.php');
    $sender = file_get_contents($dir . '/Mail/Sender.php');
    $imapSrc = file_get_contents($dir . '/Mail/ImapClient.php');
    $check('Mailbox: connects to the address HostGuard gave', (bool) preg_match('/\$ip = HostGuard::check\([^;]+imap_security[^;]*\);\s*\$imap->connect\([^;]*\$ip\)/', $mailbox));
    $check('Sender: connects to the address HostGuard gave', (bool) preg_match('/\$ip = HostGuard::check\(\$host, [^;]+\$security\)/', $sender)
        && strpos($sender, 'HostGuard::socketHost($ip)') !== false && strpos($sender, "setStreamOptions(['ssl' => HostGuard::tlsOptions(\$host)])") !== false);
    $check('ImapClient: the socket goes to the address, TLS to the name', strpos($imapSrc, '$target = $ip !== null') !== false && strpos($imapSrc, 'HostGuard::tlsOptions($host)') !== false);

    // ---- IMAP reading limits ----------------------------------------------------------------
    $client = function (string $server) {
        return new class ($server) extends ImapClient {
            public function __construct(string $server)
            {
                parent::__construct(5);
                $s = fopen('php://memory', 'w+b');
                fwrite($s, $server);
                rewind($s);
                $this->socket = $s;
            }

            public function response(): string
            {
                return $this->readResponse();
            }

            public function open(): bool
            {
                return is_resource($this->socket);
            }
        };
    };
    $small = function (string $server) {
        return new class ($server) extends ImapClient {
            const MAX_LINE_BYTES = 64;
            const MAX_LITERAL_BYTES = 32;
            const MAX_RESPONSE_BYTES = 100;

            public function __construct(string $server)
            {
                parent::__construct(5);
                $s = fopen('php://memory', 'w+b');
                fwrite($s, $server);
                rewind($s);
                $this->socket = $s;
            }

            public function response(): string
            {
                return $this->readResponse();
            }

            public function open(): bool
            {
                return is_resource($this->socket);
            }
        };
    };
    $tooLarge = GwText::get('mail_err.imap_too_large');

    $c = $client("* 1 FETCH (BODY[] {5}\r\nhello)\r\n");
    $check('imap: a normal literal is read', $c->response() === "* 1 FETCH (BODY[] {5}\r\nhello)\r\n");

    $c = $client("* 1 FETCH (BODY[] {999999999999}\r\nx)\r\n");
    $check('imap: a literal over the limit fails cleanly', $error(function () use ($c) {
        $c->response();
    }) === $tooLarge);
    $check('imap: the connection is closed after it', !$c->open());

    $c = $client('* 1 FETCH (BODY[] {' . (ImapClient::MAX_LITERAL_BYTES + 1) . "}\r\nx)\r\n");
    $check('imap: MAX_LITERAL_BYTES + 1 fails', $error(function () use ($c) {
        $c->response();
    }) === $tooLarge);

    $c = $small(str_repeat('A', 200));
    $check('imap: a line over the limit fails', $error(function () use ($c) {
        $c->response();
    }) === $tooLarge);

    $c = $small("* 1 FETCH (BODY[] {32}\r\n" . str_repeat('x', 32) . "{32}\r\n" . str_repeat('y', 32) . "{32}\r\n" . str_repeat('z', 32) . ")\r\n");
    $check('imap: a response over the limit fails', $error(function () use ($c) {
        $c->response();
    }) === $tooLarge);

    $c = $small("* 1 FETCH (BODY[] {20}\r\n" . str_repeat('x', 20) . ")\r\n");
    $check('imap: under the small limits it reads', strlen($c->response()) > 20);

    $check('imap: the limits are constants a subclass can change', strpos($imapSrc, 'static::MAX_LITERAL_BYTES') !== false && strpos($imapSrc, 'static::MAX_LINE_BYTES') !== false && strpos($imapSrc, 'static::MAX_RESPONSE_BYTES') !== false);

    // ---- the saved password is used again only for the same servers --------------------------
    $existing = (object) [
        'imap_host' => 'imap.example.test', 'imap_port' => 993, 'imap_security' => 'ssl',
        'smtp_host' => 'smtp.example.test', 'smtp_port' => 465, 'smtp_security' => 'ssl',
        'username' => 'user@example.test', 'auth_type' => 'password',
    ];
    $same = (array) $existing;
    unset($same['auth_type']);
    $check('password kept: same servers', WebMail::keepsServers($existing, $same));
    $check('password kept: only the case of the name differs', WebMail::keepsServers($existing, array_merge($same, ['imap_host' => 'IMAP.example.test'])));
    $check('password kept: ssl to tls', WebMail::keepsServers($existing, array_merge($same, ['smtp_security' => 'tls'])));
    foreach ([
        'imap_host' => 'other.example.test', 'smtp_host' => 'other.example.test', 'imap_port' => 143,
        'smtp_port' => 587, 'username' => 'other@example.test', 'imap_security' => 'none', 'smtp_security' => 'none',
    ] as $k => $v) {
        $check("password asked again: $k changed", !WebMail::keepsServers($existing, array_merge($same, [$k => $v])));
    }
    $webSrc = file_get_contents($dir . '/Mail/WebMail.php');
    $check('postAccount: checks the servers before using the saved password', (bool) preg_match("/existing->auth_type === 'password'\) \{\s*\/\/[^\n]*\n\s*if \(!static::keepsServers\(\\\$existing, \\\$values\)\) \{\s*throw new MailException\(GwText::get\('mail_err.password_again'\)\)/", $webSrc));
    $accountsView = file_get_contents($dir . '/resources/views/mail_accounts.blade.php');
    $check('account form: "none" only when allowed', substr_count($accountsView, "@if (!empty(\$allow_plain))<option value=\"none\">") === 2
        && strpos($webSrc, "'allow_plain' => HostGuard::privateAllowed()") !== false);

    // ---- the words in every language ---------------------------------------------------------
    foreach (['ja', 'en', 'de', 'es', 'ko', 'vi', 'zh_CN'] as $loc) {
        $lines = require $dir . '/resources/lang/' . $loc . '/groupware.php';
        $check("words in $loc", !empty($lines['mail_err']['password_again']) && !empty($lines['mail_err']['plain_refused']) && !empty($lines['mail_err']['imap_too_large']));
    }

    // ---- the Office page writes its messages as text -----------------------------------------
    $office = file_get_contents($dir . '/resources/views/office.blade.php');
    $check('office page: no markup from data (innerHTML and the like)', !preg_match('/innerHTML|outerHTML|insertAdjacentHTML|document\.write/', $office));
    $check('office page: messages as text', strpos($office, 'textContent = plain(') !== false && strpos($office, 'createTextNode(plain(part))') !== false);

    echo $bad === 0 ? "all passed ($ok)\n" : "$bad failed, $ok passed\n";
    exit($bad === 0 ? 0 : 1);
}
