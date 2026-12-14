<?php
// ExmentPM: the file rows of a migration bundle (Migrate\Bundle, Migrate\Importer): a uuid as
// Exment makes them, a folder and a file name that stay plain relative names, the bytes read
// only from the bundle's files folder, and on a local upload disk a path that stays inside the
// disk's folder. Plain PHP: stand-ins of PortalDefinition, Define, config(), DB and the disk; the
// folders are made under the system's temp folder and removed at the end.
//
//   php project-management/tools/test-pm-migrate-paths.php

namespace App\Plugins\ExmentPM {
    class PortalDefinition
    {
        public static function trans(string $key, ...$args)
        {
            return $key;
        }
    }
}

namespace Exceedone\Exment\Model {
    class Define
    {
        const DISKNAME_ADMIN = 'admin';
    }
}

namespace Illuminate\Support\Facades {
    class DB
    {
        public static function table($t)
        {
            return new class () {
                public function whereIn($c, $v)
                {
                    return $this;
                }

                public function count()
                {
                    return 0;
                }
            };
        }
    }
}

namespace {
    $GLOBALS['__config'] = [];
    function config($key, $default = null)
    {
        return array_key_exists($key, $GLOBALS['__config']) ? $GLOBALS['__config'][$key] : $default;
    }
    $dir = __DIR__ . '/../ExmentPM';
    require $dir . '/Migrate/MigrateException.php';
    require $dir . '/Migrate/Bundle.php';
    require $dir . '/Migrate/Importer.php';
}

namespace PmMigratePathsTest {
    use App\Plugins\ExmentPM\Migrate\Bundle;
    use App\Plugins\ExmentPM\Migrate\Importer;
    use App\Plugins\ExmentPM\Migrate\MigrateException;

    $ok = 0;
    $bad = 0;
    $check = function (string $label, bool $cond, $extra = '') use (&$ok, &$bad) {
        echo ($cond ? 'ok   ' : 'NG   '), $label, $cond ? '' : '  ' . var_export($extra, true), "\n";
        $cond ? $ok++ : $bad++;
    };

    $uuid = '0f8fad5b-d9cb-469f-a165-70867728950e';

    // ---- uuid ----------------------------------------------------------------------------
    $check('uuid: Exment form', Bundle::validUuid($uuid) && Bundle::validUuid(strtoupper($uuid)));
    foreach (['', '../x', '0f8fad5b-d9cb-469f-a165-70867728950e/../a', '0f8fad5b', '/etc/passwd', '0f8fad5b-d9cb-469f-a165-70867728950e ', null, 123] as $u) {
        $check('uuid refused: ' . var_export($u, true), !Bundle::validUuid($u));
    }

    // ---- the path on the disk ----------------------------------------------------------------
    $row = function ($dir, $name, $u = null) use ($uuid) {
        return ['uuid' => $u ?? $uuid, 'local_dirname' => $dir, 'local_filename' => $name];
    };
    $check('path: folder and name', Bundle::diskPath($row('custom_table', $uuid . '.png')) === 'custom_table/' . $uuid . '.png');
    $check('path: slashes around the folder are trimmed', Bundle::diskPath($row('/a/b/', 'f.txt')) === 'a/b/f.txt');
    $check('path: no folder', Bundle::diskPath($row('', 'f.txt')) === 'f.txt');
    foreach ([
        ['..', 'f.txt'], ['a/../../b', 'f.txt'], ['a/./b', 'f.txt'], ['a//b', 'f.txt'], ['a\\b', 'f.txt'], ['C:', 'f.txt'],
        ['a', '..'], ['a', '.'], ['a', ''], ['a', 'x/y'], ['a', 'x\\y'], ['a', "f\0.txt"], ['a', "f\n.txt"], [null, 'f.txt'], ['a', null], [['a'], 'f'],
    ] as [$d, $n]) {
        $check('path refused: ' . json_encode([$d, $n]), Bundle::diskPath($row($d, $n)) === null);
    }
    $check('path refused: a bad uuid', Bundle::diskPath($row('a', 'f.txt', '../x')) === null);

    // ---- the bytes in the bundle ---------------------------------------------------------------
    $tmp = rtrim(sys_get_temp_dir(), '/\\') . DIRECTORY_SEPARATOR . 'pm-paths-test-' . bin2hex(random_bytes(6));
    mkdir($tmp . '/bundle/files', 0700, true);
    mkdir($tmp . '/outside', 0700, true);
    mkdir($tmp . '/disk/custom_table', 0700, true);
    file_put_contents($tmp . '/bundle/files/' . $uuid, 'bytes');
    file_put_contents($tmp . '/outside/secret', 'secret');
    $linked = 'aaaaaaaa-bbbb-cccc-dddd-eeeeeeeeeeee';
    $links = function_exists('symlink') && @symlink($tmp . '/outside/secret', $tmp . '/bundle/files/' . $linked);
    $bundle = new Bundle($tmp . '/bundle');

    $check('bundle: the file of a uuid', $bundle->fileSource($uuid) === $tmp . '/bundle/files/' . $uuid);
    $check('bundle: no file, null', $bundle->fileSource('11111111-2222-3333-4444-555555555555') === null);
    $thrown = false;
    try {
        $bundle->filePath('../../outside/secret');
    } catch (MigrateException $e) {
        $thrown = true;
    }
    $check('bundle: a path for a bad uuid is refused', $thrown);
    if ($links) {
        $check('bundle: a link out of the bundle is not read', $bundle->fileSource($linked) === null);
    } else {
        echo "skip bundle: links (symlink not available)\n";
    }
    $check('inside: a path in the folder', Bundle::inside($tmp . '/bundle/files', $tmp . '/bundle/files/' . $uuid));
    $check('inside: a file not there yet', Bundle::inside($tmp . '/disk', $tmp . '/disk/new/folder/f.txt'));
    $check('inside: not with ..', !Bundle::inside($tmp . '/bundle/files', $tmp . '/bundle/files/../../outside/secret'));
    $check('inside: not a folder with the same start', !Bundle::inside($tmp . '/bundle', $tmp . '/bundle2/x'));

    // ---- the import checks the rows before anything is written ---------------------------------
    $fakeDisk = new class () {
        public $written = [];

        public function exists($p)
        {
            return false;
        }

        public function writeStream($p, $s)
        {
            $this->written[] = $p;
        }

        public function delete($p)
        {
        }
    };
    $importer = new class ($fakeDisk) extends Importer {
        public $fake;

        public function __construct($fake)
        {
            $this->fake = $fake;
        }

        protected function disk()
        {
            return $this->fake;
        }

        public function useBundle(Bundle $b): void
        {
            $this->bundle = $b;
            $this->errors = [];
        }

        public function errorsNow(): array
        {
            $this->errors = [];
            $this->checkFiles();
            return $this->errors;
        }

        public function copyNow(): void
        {
            $this->copiedPaths = [];
            $this->copyFiles();
        }

        public function allowed(string $path): bool
        {
            return $this->diskPathAllowed($path);
        }
    };

    $writeRows = function (array $rows) use ($tmp) {
        $b = new Bundle($tmp . '/bundle');
        @unlink($b->dataPath('files'));
        foreach ($rows as $r) {
            $b->append('files', $r);
        }
        $b->close();
        return $b;
    };

    $GLOBALS['__config'] = ['admin.upload.disk' => 'admin', 'filesystems.disks.admin.driver' => 'local', 'filesystems.disks.admin.root' => $tmp . '/disk'];
    $check('local disk: a plain path is allowed', $importer->allowed('custom_table/' . $uuid . '.png'));
    if (function_exists('symlink') && @symlink($tmp . '/outside', $tmp . '/disk/out')) {
        $check('local disk: a folder linked out of the disk is refused', !$importer->allowed('out/f.txt'));
    } else {
        echo "skip local disk: links (symlink not available)\n";
    }

    $importer->useBundle($writeRows([$row('custom_table', $uuid . '.png')]));
    $check('import: good rows, no error', $importer->errorsNow() === []);
    $importer->copyNow();
    $check('import: good rows are copied to the path', $fakeDisk->written === ['custom_table/' . $uuid . '.png'], $fakeDisk->written);

    foreach ([
        'folder ..' => $row('../../outside', 'f.txt'),
        'file name with a folder' => $row('custom_table', '../f.txt'),
        'uuid with a folder' => $row('custom_table', 'f.txt', '../../outside/secret'),
        'absolute folder' => $row('C:/windows', 'f.txt'),
    ] as $label => $r) {
        $importer->useBundle($writeRows([$row('custom_table', $uuid . '.png'), $r]));
        $errors = $importer->errorsNow();
        $check("import: $label is an error before writing", $errors === ['migrate.msg.bad_file_rows'], $errors);
        $fakeDisk->written = [];
        $thrown = false;
        try {
            $importer->copyNow();
        } catch (MigrateException $e) {
            $thrown = true;
        }
        $check("import: $label is never written", $thrown && !in_array('../../outside/f.txt', $fakeDisk->written, true), $fakeDisk->written);
    }

    $GLOBALS['__config'] = ['admin.upload.disk' => 'admin', 'filesystems.disks.admin.driver' => 's3'];
    $check('other disks: the plain path is enough', $importer->allowed('custom_table/f.txt'));

    // ---- the words in every language ---------------------------------------------------------
    foreach (['ja', 'en', 'de', 'es', 'ko', 'vi', 'zh_CN'] as $loc) {
        $lines = require $dir . '/resources/lang/' . $loc . '/pmportal.php';
        $text = $lines['migrate']['msg']['bad_file_rows'] ?? '';
        $check("words in $loc", is_string($text) && strpos($text, ':count') !== false);
    }

    // clean up: only the folder this test made
    if (is_link($tmp . '/disk/out')) {
        @unlink($tmp . '/disk/out');
    }
    if (is_link($tmp . '/bundle/files/' . $linked)) {
        @unlink($tmp . '/bundle/files/' . $linked);
    }
    Bundle::removeDir($tmp);

    echo $bad === 0 ? "all passed ($ok)\n" : "$bad failed, $ok passed\n";
    exit($bad === 0 ? 0 : 1);
}
