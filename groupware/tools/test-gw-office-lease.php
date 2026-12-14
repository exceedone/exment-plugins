<?php
// ExmentGroupware: the check outs the Office editor makes (OfficeLeases: kept while the page is
// open, released when it has been silent, never a check out made elsewhere), the words of a mail
// sent as one JSON part (WebMail::messageFields), and the install of ibisOffice (one at a time,
// a complete copy kept, older versions only removed). Plain PHP: stand-ins of DB, Schema and of
// an uploaded file; nothing is downloaded.
//
//   php groupware/tools/test-gw-office-lease.php

namespace Illuminate\Support\Facades {
    class GwLeaseDb
    {
        /** @var array<string, array<int, array<string, mixed>>> */
        public static $tables = [];
    }

    class GwLeaseQuery
    {
        public $table;
        public $wheres = [];

        public function __construct(string $table)
        {
            $this->table = $table;
        }

        public function where($col, $op, $val = null)
        {
            if (func_num_args() === 2) {
                $val = $op;
                $op = '=';
            }
            $this->wheres[] = [$col, $op, $val];
            return $this;
        }

        protected function keys(): array
        {
            $out = [];
            foreach (GwLeaseDb::$tables[$this->table] ?? [] as $k => $r) {
                $ok = true;
                foreach ($this->wheres as [$c, $op, $v]) {
                    $have = $r[$c] ?? null;
                    if ($op === '=' && !($have !== null && strval($have) === strval($v))) {
                        $ok = false;
                    }
                    if ($op === '<' && !(strval($have) < strval($v))) {
                        $ok = false;
                    }
                }
                if ($ok) {
                    $out[] = $k;
                }
            }
            return $out;
        }

        public function first()
        {
            $k = $this->keys();
            return empty($k) ? null : (object) GwLeaseDb::$tables[$this->table][$k[0]];
        }

        public function get()
        {
            return array_map(function ($k) {
                return (object) GwLeaseDb::$tables[$this->table][$k];
            }, $this->keys());
        }

        public function exists()
        {
            return !empty($this->keys());
        }

        public function update(array $v)
        {
            $keys = $this->keys();
            foreach ($keys as $k) {
                GwLeaseDb::$tables[$this->table][$k] = array_merge(GwLeaseDb::$tables[$this->table][$k], $v);
            }
            return count($keys);
        }

        public function delete()
        {
            $keys = $this->keys();
            foreach ($keys as $k) {
                unset(GwLeaseDb::$tables[$this->table][$k]);
            }
            return count($keys);
        }

        public function insert(array $row)
        {
            GwLeaseDb::$tables[$this->table][] = $row;
            return true;
        }
    }

    class DB
    {
        public static function table($t)
        {
            return new GwLeaseQuery($t);
        }
    }

    class Schema
    {
        public static function hasTable($t)
        {
            return true;
        }
    }
}

namespace Illuminate\Http {
    class UploadedFile
    {
        public $path;
        public $valid = true;

        public function __construct(string $path)
        {
            $this->path = $path;
        }

        public function isValid()
        {
            return $this->valid;
        }

        public function getSize()
        {
            return filesize($this->path);
        }

        public function getRealPath()
        {
            return $this->path;
        }
    }
}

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
    require $dir . '/OfficeLeases.php';
    require $dir . '/IbisOffice.php';
    require $dir . '/Mail/MailException.php';
    require $dir . '/Mail/WebMail.php';
}

namespace GwOfficeLeaseTest {
    use App\Plugins\ExmentGroupware\GwText;
    use App\Plugins\ExmentGroupware\IbisOffice;
    use App\Plugins\ExmentGroupware\Mail\MailException;
    use App\Plugins\ExmentGroupware\Mail\WebMail;
    use App\Plugins\ExmentGroupware\OfficeLeases;
    use Illuminate\Support\Facades\GwLeaseDb;

    $dir = __DIR__ . '/../ExmentGroupware';
    $ok = 0;
    $bad = 0;
    $check = function (string $label, bool $cond, $extra = '') use (&$ok, &$bad) {
        echo ($cond ? 'ok   ' : 'NG   '), $label, $cond ? '' : '  ' . var_export($extra, true), "\n";
        $cond ? $ok++ : $bad++;
    };

    // ---- OfficeLeases -------------------------------------------------------------------------
    $now = '2026-12-09 10:00:00';
    OfficeLeases::$clock = function () use (&$now) {
        return $now;
    };
    $node = function (int $id) {
        foreach (GwLeaseDb::$tables['file_nodes'] as $r) {
            if ($r['id'] === $id) {
                return $r;
            }
        }
        return null;
    };
    GwLeaseDb::$tables = [
        'file_nodes' => [
            ['id' => 1, 'checked_out_user_id' => 7, 'checked_out_at' => '2026-12-09 09:59:00'],
            ['id' => 2, 'checked_out_user_id' => 8, 'checked_out_at' => '2026-12-09 08:00:00'],
            ['id' => 3, 'checked_out_user_id' => null, 'checked_out_at' => null],
        ],
        'gw_office_leases' => [],
    ];

    $check('start: own check out is kept', OfficeLeases::start(1, 7) && count(GwLeaseDb::$tables['gw_office_leases']) === 1);
    $check('start: another user\'s check out is not', !OfficeLeases::start(2, 7));
    $check('start: a file not checked out is not', !OfficeLeases::start(3, 7));
    $check('beat: own lease', OfficeLeases::beat(1, 7));
    $check('beat: not another user', !OfficeLeases::beat(1, 8));

    $now = '2026-12-09 10:20:00';
    $check('20 minutes silent: kept', OfficeLeases::releaseIdle() === 0 && $node(1)['checked_out_user_id'] === 7 && !OfficeLeases::anyIdle());
    $now = '2026-12-09 10:31:00';
    $check('31 minutes silent: waits to be released', OfficeLeases::anyIdle());
    $check('31 minutes silent: released', OfficeLeases::releaseIdle(1) === 1 && $node(1)['checked_out_user_id'] === null && $node(1)['checked_out_at'] === null);
    $check('released: the lease is gone', empty(GwLeaseDb::$tables['gw_office_leases']) && !OfficeLeases::beat(1, 7));
    $check('the check out of another user is untouched', $node(2)['checked_out_user_id'] === 8);

    // a new check out made on the file page after the editor's: never released by the old lease
    GwLeaseDb::$tables['file_nodes'][0] = ['id' => 1, 'checked_out_user_id' => 7, 'checked_out_at' => '2026-12-09 10:31:00'];
    OfficeLeases::start(1, 7);
    GwLeaseDb::$tables['file_nodes'][0]['checked_out_at'] = '2026-12-09 10:40:00';
    $now = '2026-12-09 11:30:00';
    $check('a later check out of the file page: not released', OfficeLeases::releaseIdle() === 0 && $node(1)['checked_out_user_id'] === 7);
    $check('its old lease is removed', empty(GwLeaseDb::$tables['gw_office_leases']));

    // checked in by the page: the lease ends
    GwLeaseDb::$tables['file_nodes'][0] = ['id' => 1, 'checked_out_user_id' => 7, 'checked_out_at' => '2026-12-09 11:30:00'];
    OfficeLeases::start(1, 7);
    OfficeLeases::end(1, 7);
    $check('end: the lease is removed', empty(GwLeaseDb::$tables['gw_office_leases']));

    $page = file_get_contents($dir . '/PluginPage.php');
    $batch = file_get_contents($dir . '/PluginBatch.php');
    $office = file_get_contents($dir . '/resources/views/office.blade.php');
    $config = json_decode(file_get_contents($dir . '/config.json'), true);
    $routes = array_column($config['route'], 'function', 'uri');
    $check('route office-lease is a POST to officeLease', ($routes['office-lease/{workspace}/{node}'] ?? '') === 'officeLease'
        && in_array(['method' => 'post', 'uri' => 'office-lease/{workspace}/{node}', 'function' => 'officeLease'], $config['route'], true));
    $check('page: officeLease for the user\'s own check out', strpos($page, 'public function officeLease(') !== false && strpos($page, "\\Exment::getUserId()") !== false);
    $check('page: idle check outs released when Office opens a file', strpos($page, 'OfficeLeases::releaseIdle($id)') !== false);
    $check('batch: releases idle check outs', strpos($batch, 'OfficeLeases::releaseIdle()') !== false && strpos($batch, 'OfficeLeases::anyIdle()') !== false);
    $check('office page: start, beat and end', strpos($office, "lease('start')") !== false && strpos($office, "lease('beat')") !== false
        && strpos($office, "lease('end')") !== false && strpos($office, "lf.append('act', 'end')") !== false);
    $check('migration of the leases table', count(glob($dir . '/database/migrations/*_create_gw_office_leases.php')) === 1);

    // ---- the words of a mail as one JSON part --------------------------------------------------
    $req = function (array $input, $file) {
        return new class ($input, $file) {
            public $in;
            public $f;

            public function __construct($in, $f)
            {
                $this->in = $in;
                $this->f = $f;
            }

            public function input($k, $d = null)
            {
                return $this->in[$k] ?? $d;
            }

            public function file($k)
            {
                return $k === 'message' ? $this->f : null;
            }
        };
    };
    $tmp = tempnam(sys_get_temp_dir(), 'gwm');
    file_put_contents($tmp, json_encode(['to' => 'a@example.test', 'cc' => '', 'bcc' => 'b@example.test', 'subject' => 'Hello', 'html' => '<p>Hi</p>', 'in_reply_to' => '<x@y>', 'references' => '<x@y>']));
    $f = WebMail::messageFields($req(['subject' => 'not this'], new \Illuminate\Http\UploadedFile($tmp)));
    $check('message part: read', $f['to'] === 'a@example.test' && $f['bcc'] === 'b@example.test' && $f['subject'] === 'Hello' && $f['html'] === '<p>Hi</p>' && $f['references'] === '<x@y>', $f);
    $f = WebMail::messageFields($req(['to' => 'old@example.test', 'subject' => 'Old page'], null));
    $check('form fields: still read (a page loaded before)', $f['to'] === 'old@example.test' && $f['subject'] === 'Old page' && $f['html'] === '');
    file_put_contents($tmp, '{"to": ["x"], "subject": 5}');
    $f = WebMail::messageFields($req([], new \Illuminate\Http\UploadedFile($tmp)));
    $check('message part: values as text, a list is dropped', $f['to'] === '' && $f['subject'] === '5', $f);
    foreach (['not json' => 'nope', 'too deep' => str_repeat('[', 20) . str_repeat(']', 20)] as $label => $body) {
        file_put_contents($tmp, $body);
        $msg = '';
        try {
            WebMail::messageFields($req([], new \Illuminate\Http\UploadedFile($tmp)));
        } catch (MailException $e) {
            $msg = $e->getMessage();
        }
        $check("message part: $label refused", $msg === GwText::get('mail_err.compose_failed'), $msg);
    }
    unlink($tmp);
    $mail = file_get_contents($dir . '/resources/views/mail.blade.php');
    preg_match('/function compData\(\) \{(.*?)\n\}/s', $mail, $m);
    $comp = $m[1] ?? '';
    $check('composer: the words go in the JSON part', strpos($comp, "fd.append('message', new Blob([JSON.stringify(m)]") !== false);
    foreach (['to', 'cc', 'bcc', 'subject', 'html', 'in_reply_to', 'references'] as $k) {
        $check("composer: no form field $k", strpos($comp, "fd.append('$k'") === false && !preg_match("/\\[[^\\]]*'$k'[^\\]]*\\]\\.forEach/", $comp));
    }

    // ---- ibisOffice install --------------------------------------------------------------------
    $check('remove: older versions only', IbisOffice::versionsToRemove(['0.8.1', '0.8.9', '0.9.0', '0.10.0', 'x'], '0.8.9') === ['0.8.1']);
    $check('remove: nothing when it is the oldest', IbisOffice::versionsToRemove(['0.8.9', '1.0.0'], '0.8.9') === []);
    $src = file_get_contents($dir . '/IbisOffice.php');
    $check('install: the SHA-256 of the download is checked', strpos($src, "hash_equals(static::SHA256, strval(hash_file('sha256', \$zipPath)))") !== false
        && (bool) preg_match('/const SHA256 = \'[0-9a-f]{64}\'/', $src));
    $check('install: one at a time', strpos($src, 'flock($lock, LOCK_EX | LOCK_NB)') !== false);
    $check('install: a complete copy is kept (its .htaccess and loader-manifest.json brought up to date)', (bool) preg_match('/if \(\$this->isInstalled\(\)\) \{\s*static::writeHtaccess\(dirname\(\$this->installDir\(\)\)\);\s*static::writeLoaderManifest\(\$this->installDir\(\), static::VERSION\);\s*\$this->removeOlder\(\);\s*return;/', $src));
    $check('install: moved into place in one step', strpos($src, "\$stage = dirname(\$dest) . '/.install-'") !== false && strpos($src, '@rename($stage, $dest)') !== false);
    $check('install: no removal of every other version', strpos($src, "if (\$version !== static::VERSION)") === false);
    // ---- the .htaccess of ibisOffice ------------------------------------------------------------
    // Each directive with the IfModule sections it sits in.
    $ht = IbisOffice::htaccess();
    $directives = [];
    $stack = [];
    $balanced = true;
    foreach (preg_split('/\R/', $ht) as $line) {
        $line = trim($line);
        if ($line === '' || $line[0] === '#') {
            continue;
        }
        if (preg_match('#^</(\w+)>$#', $line, $m)) {
            $open = array_pop($stack);
            $balanced = $balanced && $open !== null && strpos($open, '<' . $m[1]) === 0;
            continue;
        }
        if (preg_match('#^<(\w+)(\s[^>]*)?>$#', $line, $m)) {
            $stack[] = $line;
            continue;
        }
        $directives[] = ['line' => $line, 'in' => $stack];
    }
    $check('htaccess: sections balanced', $balanced && empty($stack));
    $within = function (array $d, string $section) {
        return in_array($section, $d['in'], true);
    };
    $find = function (string $re) use ($directives) {
        return array_values(array_filter($directives, function ($d) use ($re) {
            return preg_match($re, $d['line']) === 1;
        }));
    };
    $toGz = $find('/^RewriteRule .*\$1\.gz /');
    $check('htaccess: one rule to the .gz copies', count($toGz) === 1);
    $check('htaccess: the .gz rule only with mod_headers', count($toGz) === 1 && $within($toGz[0], '<IfModule mod_headers.c>') && $within($toGz[0], '<IfModule mod_rewrite.c>'));
    $check('htaccess: no rewrite outside mod_headers', empty(array_filter($find('/^Rewrite/'), function ($d) use ($within) {
        return !$within($d, '<IfModule mod_headers.c>');
    })));
    $check('htaccess: .js and .wasm go to the .gz', count($toGz) === 1 && preg_match('/\bjs\b/', $toGz[0]['line']) === 1 && preg_match('/\bwasm\b/', $toGz[0]['line']) === 1);
    $conds = array_column($find('/^RewriteCond /'), 'line');
    $check('htaccess: only to browsers that accept gzip', in_array('RewriteCond %{HTTP:Accept-Encoding} gzip', $conds, true));
    $check('htaccess: only when the .gz is there', in_array('RewriteCond %{REQUEST_FILENAME}.gz -f', $conds, true));
    $enc = $find('/^Header set Content-Encoding gzip$/');
    $check('htaccess: Content-Encoding for the .gz, with mod_headers', count($enc) === 1 && $within($enc[0], '<FilesMatch "\.gz$">') && $within($enc[0], '<IfModule mod_headers.c>'));
    $vary = $find('/^Header (append|merge) Vary Accept-Encoding$/');
    $check('htaccess: Vary Accept-Encoding for the plain and the .gz files', count($vary) === 1 && $within($vary[0], '<IfModule mod_headers.c>')
        && preg_match('/js.*\(\\\.gz\)\?\$/', implode(' ', $vary[0]['in'])) === 1, $vary);
    $jsType = $find('#^ForceType text/javascript$#');
    $check('htaccess: the .js.gz is sent as JavaScript, with mod_headers', count($jsType) === 1 && $within($jsType[0], '<FilesMatch "\.m?js\.gz$">') && $within($jsType[0], '<IfModule mod_headers.c>'));
    $wasmType = $find('#^ForceType application/wasm$#');
    $check('htaccess: the .wasm.gz is sent as wasm, with mod_headers', count($wasmType) === 1 && $within($wasmType[0], '<IfModule mod_headers.c>'));
    $check('htaccess: every ForceType with mod_headers', empty(array_filter($find('/^ForceType /'), function ($d) use ($within) {
        return !$within($d, '<IfModule mod_headers.c>');
    })));
    $check('htaccess: the .wasm type and on the fly compression kept', !empty($find('#^AddType application/wasm \.wasm$#')) && !empty($find('/^AddOutputFilterByType DEFLATE /')));

    $htDir = sys_get_temp_dir() . '/gw-htaccess-' . getmypid();
    @mkdir($htDir, 0777, true);
    $htFile = $htDir . '/.htaccess';
    @unlink($htFile);
    $check('htaccess: written when missing', IbisOffice::writeHtaccess($htDir) === true && file_get_contents($htFile) === $ht);
    $check('htaccess: not written again when the same', IbisOffice::writeHtaccess($htDir) === false);
    file_put_contents($htFile, "# an older one\n<FilesMatch \"\.gz$\">\n</FilesMatch>\n");
    $check('htaccess: an older one is replaced', IbisOffice::writeHtaccess($htDir) === true && file_get_contents($htFile) === $ht);
    unlink($htFile);
    rmdir($htDir);
    $page = file_get_contents($dir . '/PluginPage.php');
    $check('htaccess: brought up to date on the plugin page and when Office opens (a file or an attachment)', substr_count($page, '$office->refreshHtaccess();') === 3);

    // loader-manifest.json: the loader of ibisOffice asks for it at every start (a 404 in the
    // console without it). It must say what no manifest says: the wasm as one file, no font blocks.
    $manifest = json_decode(IbisOffice::loaderManifest('0.8.9'), true);
    $check('manifest: schema 1 and the version of the copy (another version stops the start)', is_array($manifest) && ($manifest['schema'] ?? null) === 1 && ($manifest['app'] ?? null) === '0.8.9');
    // chunked-fetch.js: no wasm listed, no files and "subsets" -> the wasm is fetched as one file
    $check('manifest: no parts of the wasm (fetched as the one file)', ($manifest['files'] ?? null) === [] && !empty($manifest['subsets']));
    // subset-fetch.js: subsets of schema 1 with a list of fonts; the list is empty
    $check('manifest: no blocks of fonts', ($manifest['subsets']['schema'] ?? null) === 1 && ($manifest['subsets']['fonts'] ?? null) === []);
    $mfDir = sys_get_temp_dir() . '/gw-manifest-' . getmypid();
    @mkdir($mfDir, 0777, true);
    $mfFile = $mfDir . '/' . IbisOffice::MANIFEST_NAME;
    @unlink($mfFile);
    $check('manifest: named as the loader asks for it', IbisOffice::MANIFEST_NAME === 'loader-manifest.json');
    $check('manifest: written when missing', IbisOffice::writeLoaderManifest($mfDir, '0.8.9') === true && file_get_contents($mfFile) === IbisOffice::loaderManifest('0.8.9'));
    file_put_contents($mfFile, '{"schema":1,"app":"0.8.9","files":[{"role":"wasm","chunks":[]}]}');
    $check('manifest: one that is there (parts made by the site) is kept', IbisOffice::writeLoaderManifest($mfDir, '0.8.9') === false && strpos(file_get_contents($mfFile), '"role":"wasm"') !== false);
    unlink($mfFile);
    rmdir($mfDir);
    $check('manifest: not written into a folder that is not there', IbisOffice::writeLoaderManifest($mfDir, '0.8.9') === false && !is_dir($mfDir));
    $src = file_get_contents($dir . '/IbisOffice.php');
    $check('manifest: written at the install and for the copies installed before', strpos($src, 'static::writeLoaderManifest($out, static::VERSION);') !== false && strpos($src, "static::writeLoaderManifest(public_path(static::PUBLIC_DIR . '/' . \$version), \$version);") !== false);

    foreach (['ja', 'en', 'de', 'es', 'ko', 'vi', 'zh_CN'] as $loc) {
        $lines = require $dir . '/resources/lang/' . $loc . '/groupware.php';
        $check("words in $loc", !empty($lines['mail_err']['compose_failed']) && !empty($lines['office_err']['install_running']));
    }

    echo $bad === 0 ? "all passed ($ok)\n" : "$bad failed, $ok passed\n";
    exit($bad === 0 ? 0 : 1);
}
