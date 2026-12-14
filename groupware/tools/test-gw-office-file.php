<?php
// ExmentGroupware: the bytes of an attachment for the Office editor (file/{uuid}). The editor reads
// them with fetch(); Exment's files/{uuid} redirects to the storage when it has temporary URLs
// (Amazon S3), and the storage refuses the site (CORS). The plugin's address sends them from the
// site itself: who may read it (as Exment's download, only stricter), the headers, the file read
// piece by piece (a large file is never whole in memory), and the editor's page reading that
// address. Plain PHP: stand-ins of Exment's File and CustomTable and of a disk.
//
//   php groupware/tools/test-gw-office-file.php

namespace Exceedone\Exment\Model {
    class File
    {
        /** @var array<string, object> */
        public static $rows = [];
        /** @var array<int, mixed> */
        public static $asked = [];

        public static function getData($uuid)
        {
            static::$asked[] = $uuid;
            foreach ((array) $uuid as $u) {
                if (isset(static::$rows[$u])) {
                    return static::$rows[$u];
                }
            }
            return null;
        }
    }

    class CustomTable
    {
        /** @var array<string, CustomTable> */
        public static $tables = [];
        /** @var array<int, int> the records the login user may read */
        public $readable = [];

        public static function getEloquent($name)
        {
            return static::$tables[$name] ?? null;
        }

        public function hasPermissionData($id)
        {
            return in_array(intval($id), $this->readable, true);
        }

        public function getValueModel($id = null)
        {
            return (object) ['id' => $id];
        }
    }
}

namespace GwOfficeFileTest {
    class Disk
    {
        /** @var array<string, string> path => a file on this machine */
        public $files = [];
        public $gets = 0;

        public function exists($path)
        {
            return isset($this->files[$path]);
        }

        public function size($path)
        {
            return filesize($this->files[$path]);
        }

        public function readStream($path)
        {
            return isset($this->files[$path]) ? fopen($this->files[$path], 'rb') : null;
        }

        public function get($path)
        {
            $this->gets++;
            return file_get_contents($this->files[$path]);
        }
    }
}

namespace {
    $dir = __DIR__ . '/../ExmentGroupware';
    require $dir . '/GwText.php';
    require $dir . '/IbisOffice.php';
    require $dir . '/OfficeAttachment.php';
}

namespace GwOfficeFileTest {
    use App\Plugins\ExmentGroupware\OfficeAttachment;
    use Exceedone\Exment\Model\CustomTable;
    use Exceedone\Exment\Model\File;

    $dir = __DIR__ . '/../ExmentGroupware';
    $ok = 0;
    $bad = 0;
    $check = function (string $label, bool $cond, $extra = '') use (&$ok, &$bad) {
        echo ($cond ? 'ok   ' : 'NG   '), $label, $cond ? '' : '  ' . var_export($extra, true), "\n";
        $cond ? $ok++ : $bad++;
    };

    // ---- who may read it (OfficeAttachment::find, the check of view/, edit/ and file/) --------
    $issues = new CustomTable();
    $issues->readable = [10];
    CustomTable::$tables = ['pm_issues' => $issues];
    $uuid = '0f8fad5b-d9cb-469f-a165-70867728950e';
    File::$rows = [
        $uuid => (object) ['uuid' => $uuid, 'path' => 'pm_issues/a.docx', 'filename' => '見積書.docx', 'parent_id' => 10, 'parent_type' => 'pm_issues'],
        'aaaaaaaa-0000-0000-0000-000000000001' => (object) ['uuid' => 'x1', 'path' => 'pm_issues/b.docx', 'filename' => 'b.docx', 'parent_id' => 11, 'parent_type' => 'pm_issues'],
        'aaaaaaaa-0000-0000-0000-000000000002' => (object) ['uuid' => 'x2', 'path' => 'system/logo.docx', 'filename' => 'logo.docx', 'parent_id' => null, 'parent_type' => null],
        'aaaaaaaa-0000-0000-0000-000000000003' => (object) ['uuid' => 'x3', 'path' => 'gone/c.docx', 'filename' => 'c.docx', 'parent_id' => 10, 'parent_type' => 'deleted_table'],
        'aaaaaaaa-0000-0000-0000-000000000004' => (object) ['uuid' => 'x4', 'path' => 'pm_issues/d.pdf', 'filename' => 'd.pdf', 'parent_id' => 10, 'parent_type' => 'pm_issues'],
    ];

    $found = OfficeAttachment::find($uuid);
    $check('a readable record\'s Word file: found with its record', is_array($found) && $found[0]->path === 'pm_issues/a.docx' && $found[1]->id === 10);
    $check('the uuid with an extension (as Exment\'s links): found', OfficeAttachment::find($uuid . '.docx') !== null);
    $check('a record the user may not read: not found', OfficeAttachment::find('aaaaaaaa-0000-0000-0000-000000000001') === null);
    $check('a file of no record (system files): not found', OfficeAttachment::find('aaaaaaaa-0000-0000-0000-000000000002') === null);
    $check('a file of a table that is gone: not found', OfficeAttachment::find('aaaaaaaa-0000-0000-0000-000000000003') === null);
    $check('a file the editor does not open (pdf): not found', OfficeAttachment::find('aaaaaaaa-0000-0000-0000-000000000004') === null);
    $check('an unknown uuid: not found', OfficeAttachment::find('bbbbbbbb-0000-0000-0000-000000000000') === null);
    File::$asked = [];
    foreach (['../../.env', 'pm_issues/a.docx', '..%2F.env', $uuid . '/../x', '', str_repeat('a', 200), "$uuid\0"] as $evil) {
        $check('not a uuid (' . json_encode($evil) . '): not found', OfficeAttachment::find($evil) === null);
    }
    $check('not a uuid: never asked of the database', File::$asked === []);

    // ---- headers ----------------------------------------------------------------------------
    $h = OfficeAttachment::headers('見積書 "v2";.docx', 1234);
    $check('headers: the Word type', $h['Content-Type'] === 'application/vnd.openxmlformats-officedocument.wordprocessingml.document');
    $check('headers: xlsx and pptx types', strpos(OfficeAttachment::headers('a.XLSX', 1)['Content-Type'], 'spreadsheetml') !== false
        && strpos(OfficeAttachment::headers('a.pptx', 1)['Content-Type'], 'presentationml') !== false);
    $check('headers: another kind as octet-stream', OfficeAttachment::headers('a.html', 1)['Content-Type'] === 'application/octet-stream');
    $check('headers: nosniff', ($h['X-Content-Type-Options'] ?? '') === 'nosniff');
    $check('headers: a download, never shown in the page', strpos($h['Content-Disposition'], 'attachment;') === 0);
    $check('headers: the name in UTF-8', strpos($h['Content-Disposition'], "filename*=UTF-8''" . rawurlencode('見積書 "v2";.docx')) !== false);
    $check('headers: the plain name without quotes or semicolons', (bool) preg_match('/filename="([^"]*)";/', $h['Content-Disposition'], $m) && strpos($m[1], ';') === false && strpos($m[1], '"') === false, $h['Content-Disposition']);
    $check('headers: the length', ($h['Content-Length'] ?? '') === '1234');
    $check('headers: no length when the disk cannot tell', !isset(OfficeAttachment::headers('a.docx', null)['Content-Length']));
    $check('headers: not kept by the browser', ($h['Cache-Control'] ?? '') === 'private, no-store');
    $check('headers: no redirect, no Location', !isset($h['Location']));

    // ---- the bytes, piece by piece -----------------------------------------------------------
    $tmp = tempnam(sys_get_temp_dir(), 'gwof');
    $fh = fopen($tmp, 'wb');
    $block = random_bytes(1024 * 1024);
    $size = 40 * 1024 * 1024;
    $ctx = hash_init('sha256');
    for ($i = 0; $i < 40; $i++) {
        fwrite($fh, $block);
        hash_update($ctx, $block);
    }
    fclose($fh);
    $want = hash_final($ctx);

    $disk = new Disk();
    $disk->files['pm_issues/a.docx'] = $tmp;
    $check('size: from the disk', OfficeAttachment::size($disk, 'pm_issues/a.docx') === $size);
    $check('size: null when the disk cannot tell', OfficeAttachment::size(new class () {
        public function size($p)
        {
            throw new \RuntimeException('no');
        }
    }, 'x') === null);

    $sent = 0;
    $sentHash = hash_init('sha256');
    $largest = 0;
    $before = memory_get_usage();
    $peak = 0;
    ob_start(function ($chunk) use (&$sent, $sentHash, &$largest, &$peak) {
        $sent += strlen($chunk);
        hash_update($sentHash, $chunk);
        $largest = max($largest, strlen($chunk));
        $peak = max($peak, memory_get_usage());
        return '';
    }, 1);
    OfficeAttachment::send($disk, 'pm_issues/a.docx', false);
    ob_end_clean();
    $check('send: every byte, unchanged', $sent === $size && hash_final($sentHash) === $want, $sent);
    $check('send: in pieces of at most 1 MB', $largest > 0 && $largest <= 1024 * 1024, $largest);
    $check('send: the file is never whole in memory', $peak - $before < 8 * 1024 * 1024, $peak - $before);
    $check('send: never read whole (no get)', $disk->gets === 0);
    $check('send: a file the disk does not give: nothing', (function () use ($disk) {
        ob_start();
        OfficeAttachment::send($disk, 'none.docx', false);
        return ob_get_clean() === '';
    })());

    $check('hash: the SHA-256 of the file, read in pieces', OfficeAttachment::hash($disk, 'pm_issues/a.docx') === $want && $disk->gets === 0);
    unlink($tmp);

    // ---- the page and the route --------------------------------------------------------------
    $page = file_get_contents($dir . '/PluginPage.php');
    $office = file_get_contents($dir . '/resources/views/office.blade.php');
    $config = json_decode(file_get_contents($dir . '/config.json'), true);
    $check('route file/{uuid} is a GET to officeFile', in_array(['method' => 'get', 'uri' => 'file/{uuid}', 'function' => 'officeFile'], $config['route'], true));
    preg_match('/public function officeFile\(\$uuid\)\s*\{(.*?)\n    \}/s', $page, $m);
    $body = $m[1] ?? '';
    $check('officeFile: the readers of view/ (attachment)', strpos($body, '$this->attachment($uuid)') !== false);
    $check('officeFile: streamed from the disk, no redirect', strpos($body, 'response()->stream(') !== false && strpos($body, 'OfficeAttachment::send(') !== false
        && strpos($body, 'redirect') === false && strpos($body, 'temporaryUrl') === false && strpos($body, '->get(') === false);
    $check('attachment(): through OfficeAttachment::find', (bool) preg_match('/function attachment\(\$uuid\): array\s*\{\s*\$found = OfficeAttachment::find\(\$uuid\);/', $page));
    $check('the editor\'s page gets the plugin\'s address', strpos($page, "'content' => \$this->plugin->getFullUrl('file', \$uuid)") !== false);
    $check('the editor reads cfg.file.content', strpos($office, 'download: cfg.file.content || cfg.file.download') !== false);
    $check('the starting version: hashed in pieces', strpos($page, 'OfficeAttachment::hash(') !== false);

    echo $bad === 0 ? "all passed ($ok)\n" : "$bad failed, $ok passed\n";
    exit($bad === 0 ? 0 : 1);
}
