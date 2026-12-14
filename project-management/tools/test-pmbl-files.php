<?php
// ExmentPMBacklog: the Backlog project's shared files into the files of the Exment project (the file
// server workspace of ExmentPM's Files tab). Plain PHP, no database and no Backlog: the client, the
// workspace, the links and Exment's classes are fakes.
//
//   php project-management/tools/test-pmbl-files.php
$fail = 0;
$pass = 0;
function ok($cond, $label, $extra = '')
{
    global $fail, $pass;
    echo ($cond ? 'ok   ' : 'FAIL ') . $label . ($cond || $extra === '' ? '' : '  ' . $extra) . "\n";
    $cond ? $pass++ : $fail++;
}
if (!function_exists('array_get')) {
    function array_get($array, $key, $default = null)
    {
        foreach (explode('.', strval($key)) as $k) {
            if (!is_array($array) || !array_key_exists($k, $array)) {
                return $default;
            }
            $array = $array[$k];
        }
        return $array;
    }
}

// --- fakes (eval, so PHPStan reads the real ones) -----------------------------------------------------
$GLOBALS['fileLinks'] = [];
eval('namespace Illuminate\Support\Facades;
class Log { public static function warning($m) { $GLOBALS["logged"][] = $m; } }');
eval('namespace App\Plugins\ExmentPMBacklog;
class Pm {
    public static function table($role) { return $GLOBALS["projects"] ?? null; }
    public static function localTime($t) { return $t === null ? null : "L:" . $t; }
}
class Links {
    public static function find($host, $kind, $id) { $r = $GLOBALS["fileLinks"][$kind . ":" . $id] ?? null; return $r ? (object) $r : null; }
    public static function put($conn, $host, $kind, $bid, $eid, $key = null, $parent = null, $path = null) {
        $k = $kind . ":" . $bid;
        $GLOBALS["fileLinksPaths"][$k] = $path;
        $GLOBALS["fileLinks"][$k] = ["id" => $GLOBALS["fileLinks"][$k]["id"] ?? count($GLOBALS["fileLinks"]) + 1, "exment_id" => $eid, "backlog_updated" => $GLOBALS["fileLinks"][$k]["backlog_updated"] ?? null];
    }
    public static function touch($id, $updated, $last) {
        foreach ($GLOBALS["fileLinks"] as $k => $r) { if ($r["id"] === $id) { $GLOBALS["fileLinks"][$k]["backlog_updated"] = $updated; } }
    }
}
class Connections { public static function apiKey($conn) { return "SECRETKEY"; } }
class Lang { public static function t($k, $r = []) { return $k . ($r ? " " . json_encode($r, JSON_UNESCAPED_UNICODE) : ""); } }
class Secrets { public static function scrub($m, $s) { return str_replace($s, "***", $m); } }
class ProjectFiles { public static function forProject($id) { return null; } }
class BacklogException extends \RuntimeException {}
class Backlog { const TOO_BIG = 413; }');
require __DIR__ . '/../ExmentPMBacklog/SharedFileImporter.php';
use App\Plugins\ExmentPMBacklog\SharedFileImporter;

/** The project table: one project with its "use_file". */
class FilesFakeProjects
{
    public $value = [];
    public function getValueModel() { return $this; }
    public function find($id) { return $id === 5 ? $this : null; }
}
/** The workspace: the folders made and the files stored (a file of the same path is a new version). */
class FilesFakeWorkspace
{
    public $folders = [];
    public $files = [];
    public $versions = [];
    public function folder($path) { $this->folders[$path] = true; return $path; }
    public function store($folder, $name, $bytes, $comment)
    {
        $path = $folder . '/' . $name;
        $this->versions[$path] = ($this->versions[$path] ?? 0) + 1;
        $this->files[$path] = ['bytes' => $bytes, 'comment' => $comment];
        return crc32($path) & 0xffff;
    }
}
/** Backlog's shared files: a tree of folders, and the calls made. */
class FilesFakeBacklog
{
    public $tree = [];
    public $calls = [];
    public $failOn = null;
    public function host() { return 'example.backlog.invalid'; }
    public function get($path, $params = [])
    {
        $this->calls[] = $path;
        $prefix = 'projects/PRJ/files/metadata/';
        $dir = rawurldecode(substr($path, strlen($prefix)));
        return $this->tree[$dir] ?? [];
    }
    public $tooBig = [];
    public function download($path, $max = 0)
    {
        $this->calls[] = 'download ' . $path;
        if (in_array($path, $this->tooBig, true)) {
            throw new \App\Plugins\ExmentPMBacklog\BacklogException('bigger than ' . $max, 413);
        }
        $id = intval(substr($path, strlen('projects/PRJ/files/')));
        if ($this->failOn === $id) {
            throw new \RuntimeException('Backlog 500 ' . $path . ' apiKey=SECRETKEY');
        }
        return 'bytes of ' . $id;
    }
}
function file_entry(int $id, string $dir, string $name, string $updated, int $size = 100)
{
    return ['id' => $id, 'type' => 'file', 'dir' => '/' . ($dir === '' ? '' : $dir . '/'), 'name' => $name, 'size' => $size,
        'created' => '2026-01-01T00:00:00Z', 'createdUser' => ['name' => 'Taro'], 'updated' => $updated, 'updatedUser' => ['name' => 'Hanako']];
}
function dir_entry(string $name)
{
    return ['id' => 900, 'type' => 'directory', 'name' => $name];
}
$conn = (object) ['id' => 1, 'exment_project_id' => 5, 'backlog_project_key' => 'PRJ'];
$problems = [];
function files_importer($conn, $bl, $ws)
{
    global $problems;
    return new SharedFileImporter($conn, $bl, function ($l) use (&$problems) { $problems[] = $l; }, $ws);
}

// --- pure parts --------------------------------------------------------------------------------------
ok(SharedFileImporter::folderPath('') === 'Backlog' && SharedFileImporter::folderPath('/Docs/2026/') === 'Backlog/Docs/2026', 'the folders go under "Backlog"');
ok(SharedFileImporter::encodePath('/設計 書/a b/') === rawurlencode('設計 書') . '/' . rawurlencode('a b'), 'each part of a folder is encoded');
ok(SharedFileImporter::comment(file_entry(1, '', 'a.pdf', 'U1')) === 'Backlog: Hanako L:U1', 'the comment: who and when in Backlog');
$v = SharedFileImporter::version(file_entry(1, '', 'a.pdf', 'U1', 10));
ok($v === 'U1|10' && SharedFileImporter::unchanged((object) ['backlog_updated' => $v], file_entry(1, '', 'a.pdf', 'U1', 10))
    && !SharedFileImporter::unchanged((object) ['backlog_updated' => $v], file_entry(1, '', 'a.pdf', 'U2', 10))
    && !SharedFileImporter::unchanged((object) ['backlog_updated' => $v], file_entry(1, '', 'a.pdf', 'U1', 11)), 'changed by its time or its size');

// --- only while the project uses Files ----------------------------------------------------------------
$GLOBALS['projects'] = new FilesFakeProjects();
$GLOBALS['projects']->value = ['use_file' => '0'];
ok(!SharedFileImporter::wanted($conn), 'the project does not use Files: not wanted');
$GLOBALS['projects']->value = ['use_file' => '1'];
ok(SharedFileImporter::wanted($conn), 'the project uses Files: wanted');

// --- no workspace: said, nothing asked of Backlog -------------------------------------------------------
$bl = new FilesFakeBacklog();
$w = new SharedFileImporter($conn, $bl, function ($l) use (&$problems) { $problems[] = $l; });
$w->run();
ok($bl->calls === [] && in_array('problem_no_workspace', $problems, true), 'no workspace: the run says so and Backlog is not asked');

// --- a first run: the tree, the folders, the files ------------------------------------------------------
$problems = [];
$bl = new FilesFakeBacklog();
$bl->tree = [
    '' => [file_entry(1, '', 'readme.txt', 'U1'), dir_entry('Docs')],
    'Docs' => [file_entry(2, 'Docs', 'spec.pdf', 'U1'), dir_entry('2026'), file_entry(3, 'Docs', 'huge.zip', 'U1', 30 * 1024 * 1024)],
    'Docs/2026' => [file_entry(4, 'Docs/2026', 'plan.xlsx', 'U1')],
];
$ws = new FilesFakeWorkspace();
$w = files_importer($conn, $bl, $ws);
$w->run();
ok(array_keys($ws->files) === ['Backlog/readme.txt', 'Backlog/Docs/spec.pdf', 'Backlog/Docs/2026/plan.xlsx'], 'the files in their folders under Backlog', json_encode(array_keys($ws->files)));
ok($w->counts['file_add'] === 3, 'three files added', json_encode($w->counts));
ok($ws->files['Backlog/Docs/spec.pdf']['bytes'] === 'bytes of 2' && $ws->files['Backlog/Docs/spec.pdf']['comment'] === 'Backlog: Hanako L:U1', 'the bytes and the comment');
ok(!in_array('download projects/PRJ/files/3', $bl->calls, true), 'the big file is not downloaded');
ok((bool) array_filter($problems, function ($p) { return strpos($p, 'huge.zip') !== false; }), 'and the run says so');
ok(in_array('projects/PRJ/files/metadata/Docs/2026', $bl->calls, true), 'the folders are walked');
ok(($GLOBALS['fileLinksPaths']['file:4'] ?? null) === 'Docs/2026/plan.xlsx', 'the link keeps the whole path (the table of the addresses)');

// --- the next run: nothing changed, nothing downloaded --------------------------------------------------
$bl->calls = [];
$w = files_importer($conn, $bl, $ws);
$w->run();
ok(!array_filter($bl->calls, function ($c) { return strpos($c, 'download') === 0; }), 'nothing changed: nothing downloaded', json_encode($bl->calls));
ok($w->counts['file_add'] === 0 && $w->counts['file_update'] === 0, 'nothing written');

// --- a file changed in Backlog: a new version of the same file ------------------------------------------
$bl->calls = [];
$bl->tree['Docs'][0] = file_entry(2, 'Docs', 'spec.pdf', 'U2', 120);
$w = files_importer($conn, $bl, $ws);
$w->run();
ok($w->counts['file_update'] === 1 && $ws->versions['Backlog/Docs/spec.pdf'] === 2, 'the changed file is a new version');
ok(array_values(array_filter($bl->calls, function ($c) { return strpos($c, 'download') === 0; })) === ['download projects/PRJ/files/2'], 'only it is downloaded');

// --- a file that fails: counted, the others go on, no secret --------------------------------------------
$GLOBALS['fileLinks'] = [];
$problems = [];
$bl = new FilesFakeBacklog();
$bl->tree = ['' => [file_entry(11, '', 'a.txt', 'U1'), file_entry(12, '', 'b.txt', 'U1')]];
$bl->failOn = 11;
$ws = new FilesFakeWorkspace();
$w = files_importer($conn, $bl, $ws);
$w->run();
ok($w->counts['error'] === 1 && $w->counts['file_add'] === 1, 'one fails, the other is written', json_encode($w->counts));
ok(!isset($GLOBALS['fileLinks']['file:11']), 'the failed file has no link, so the next run takes it again');
ok(count($problems) === 1 && strpos($problems[0], 'SECRETKEY') === false && strpos($problems[0], '***') !== false, 'the problem has no secret', $problems[0] ?? '');

// --- at most MAX_FILES a run ------------------------------------------------------------------------------
$GLOBALS['fileLinks'] = [];
$bl = new FilesFakeBacklog();
for ($i = 1; $i <= SharedFileImporter::MAX_FILES + 3; $i++) {
    $bl->tree[''][] = file_entry(100 + $i, '', sprintf('f%03d.txt', $i), 'U1');
}
$ws = new FilesFakeWorkspace();
$w = files_importer($conn, $bl, $ws);
$w->run();
ok($w->counts['file_add'] === SharedFileImporter::MAX_FILES, 'a run writes at most ' . SharedFileImporter::MAX_FILES);
$w = files_importer($conn, $bl, $ws);
$w->run();
ok($w->counts['file_add'] === 3, 'the next run writes the rest');

// --- A15's reading: a file that says no size, but is bigger than the limit --------------------------------
$GLOBALS['fileLinks'] = [];
$problems = [];
$bl = new FilesFakeBacklog();
$noSize = file_entry(81, '', 'no-size.bin', 'U1');
unset($noSize['size']);
$bl->tree = ['' => [$noSize, file_entry(82, '', 'ok.txt', 'U1')]];
$bl->tooBig = ['projects/PRJ/files/81'];
$ws = new FilesFakeWorkspace();
$w = files_importer($conn, $bl, $ws);
$w->run();
ok(!isset($ws->files['Backlog/no-size.bin']) && isset($ws->files['Backlog/ok.txt']) && $w->counts['error'] === 0, 'no size said, too big while downloading: not stored, not an error', json_encode($w->counts));
ok((bool) array_filter($problems, function ($p) { return strpos($p, 'problem_file_too_big') === 0 && strpos($p, 'no-size.bin') !== false; }), 'and the run names it');
ok(!isset($GLOBALS['fileLinks']['file:81']), 'no link: it is looked at again next run');

echo "\n" . ($fail === 0 ? "all $pass ok" : "$fail FAILED ($pass ok)") . "\n";
exit($fail === 0 ? 0 : 1);
