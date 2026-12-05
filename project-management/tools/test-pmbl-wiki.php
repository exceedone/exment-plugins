<?php
// ExmentPMBacklog: the Backlog project's Wiki pages into the Wiki of the Exment project. Plain PHP,
// no database and no Backlog: the client, the tables, the links and Exment's classes are fakes.
//
//   php project-management/tools/test-pmbl-wiki.php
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

// --- fakes of Exment and Laravel (eval, so PHPStan reads the real ones) --------------------------------
eval('namespace Illuminate\Support\Facades;
class DB { public static function transaction($f) { return $f(); } }
class Log { public static function warning($m) { $GLOBALS["logged"][] = $m; } }');
eval('namespace Exceedone\Exment\Enums;
class SystemTableName { const DOCUMENT = "document"; }
class FileType { const CUSTOM_VALUE_DOCUMENT = "doc"; }');
eval('namespace Exceedone\Exment\Model;
class CustomTable { public static function getEloquent($name) { return $GLOBALS["tables"][$name] ?? null; } }
class File {
    public $uuid;
    public static function storeAs($type, $bytes, $table, $name) { $f = new self(); $f->uuid = "u-" . $name; $GLOBALS["stored"][] = [$name, $bytes]; return $f; }
    public function saveCustomValue($id, $col, $table) { return $this; }
    public static function deleteFileInfo($file) { $GLOBALS["deletedFiles"][] = $file->uuid; }
}');
$GLOBALS['wikiLinks'] = [];
eval('namespace App\Plugins\ExmentPMBacklog;
class Pm {
    public static function table($role) { return $GLOBALS["tables"][$role === "wiki_table" ? "pm_wiki" : $role] ?? null; }
    public static function name($role) { return $role === "project_table" ? "project" : $role; }
    public static function localTime($t) { return $t === null ? null : "L:" . $t; }
}
class Links {
    
    public static function find($host, $kind, $id) { $r = $GLOBALS["wikiLinks"][$kind . ":" . $id] ?? null; return $r ? (object) $r : null; }
    public static function put($conn, $host, $kind, $bid, $eid, $key = null, $parent = null, $path = null) {
        $k = $kind . ":" . $bid;
        $GLOBALS["wikiLinksPaths"][$k] = $path;
        $GLOBALS["wikiLinks"][$k] = ["id" => $GLOBALS["wikiLinks"][$k]["id"] ?? count($GLOBALS["wikiLinks"]) + 1, "exment_id" => $eid, "backlog_updated" => $GLOBALS["wikiLinks"][$k]["backlog_updated"] ?? null];
    }
    public static function touch($id, $updated, $last) {
        foreach ($GLOBALS["wikiLinks"] as $k => $r) { if ($r["id"] === $id) { $GLOBALS["wikiLinks"][$k]["backlog_updated"] = $updated; } }
    }
}
class Connections {
    public static function mapping($conn) { return ["backlog_project_id" => 77]; }
    public static function apiKey($conn) { return "SECRETKEY"; }
}
class Lang { public static function t($k, $r = []) { return $k . ($r ? " " . json_encode($r, JSON_UNESCAPED_UNICODE) : ""); } }
class Secrets { public static function scrub($m, $s) { return str_replace($s, "***", $m); } }
class ImageLinks {
    public function __construct($t, $id) { $this->id = $id; }
    public $id;
    public function replace($text) { return str_replace("![image][a.png]", "![image](/files/u-a.png)", $text); }
}
class Syncer { public static function newIssueSaver() { return null; } }
class BacklogException extends \RuntimeException {}
class Backlog { const TOO_BIG = 413; }');
require __DIR__ . '/../ExmentPMBacklog/WikiImporter.php';
use App\Plugins\ExmentPMBacklog\WikiImporter;

/** A row of a table: it keeps its value and how it was saved. */
class WikiFakeRow
{
    public static $next = 100;
    public $id;
    public $value = [];
    public $parent_id;
    public $parent_type;
    public $notify = true;
    public $table;
    public function __construct($table) { $this->table = $table; }
    public function saved_notify($on) { $this->notify = $on; }
    public function setValue(array $v) { $this->value = $v + $this->value; return $this; }
    public function save() { if (!$this->id) { $this->id = self::$next++; } $this->table->rows[$this->id] = $this; return true; }
}
class WikiFakeTable
{
    public $rows = [];
    public $table_name;
    public $custom_columns;
    public function __construct($name, array $cols) { $this->table_name = $name; $this->custom_columns = array_map(function ($c) { return (object) ['column_name' => $c]; }, $cols); }
    public function getValueModel() { return new WikiFakeValueModel($this); }
}
class WikiFakeValueModel extends WikiFakeRow
{
    public function find($id) { return $this->table->rows[$id] ?? null; }
}
/** Backlog: the pages of a project, and the calls made. */
class WikiFakeBacklog
{
    public $pages = [];
    public $calls = [];
    public $failOn = null;
    public function host() { return 'example.backlog.invalid'; }
    public function get($path, $params = [])
    {
        $this->calls[] = $path;
        if ($path === 'wikis') {
            return array_map(function ($p) { return ['id' => $p['id'], 'name' => $p['name'], 'updated' => $p['updated']]; }, array_values($this->pages));
        }
        $id = intval(substr($path, strlen('wikis/')));
        if ($this->failOn === $id) {
            throw new \RuntimeException('Backlog 500 wikis/' . $id . ' apiKey=SECRETKEY');
        }
        return $this->pages[$id];
    }
    public $tooBig = [];
    public function download($path, $max = 0)
    {
        $this->calls[] = 'download ' . $path;
        if (in_array($path, $this->tooBig, true)) {
            throw new \App\Plugins\ExmentPMBacklog\BacklogException('bigger than ' . $max, 413);
        }
        return 'bytes of ' . $path;
    }
}

$wikiCols = ['title', 'content', 'parent_page', 'tags', 'source_url', 'source_created_by', 'source_created_at'];
function setup(bool $useWiki = true)
{
    global $wikiCols;
    $GLOBALS['wikiLinks'] = [];
    $GLOBALS['stored'] = [];
    $GLOBALS['logged'] = [];
    $project = new WikiFakeTable('project', ['use_wiki']);
    $p = $project->getValueModel();
    $p->id = 5;
    $p->value = ['use_wiki' => $useWiki ? '1' : '0'];
    $project->rows[5] = $p;
    $GLOBALS['tables'] = ['project_table' => $project, 'pm_wiki' => new WikiFakeTable('pm_wiki', $wikiCols), 'document' => new WikiFakeTable('document', ['file_uuid', 'document_name'])];
}
function page(int $id, string $name, string $updated, array $extra = [])
{
    return $extra + ['id' => $id, 'name' => $name, 'updated' => $updated, 'created' => '2026-01-0' . ($id % 9 + 1) . 'T00:00:00Z',
        'content' => 'Text of ' . $name, 'tags' => [['id' => 1, 'name' => 'manual'], ['id' => 2, 'name' => 'ops']],
        'createdUser' => ['id' => 9, 'name' => 'Taro'], 'updatedUser' => ['id' => 9, 'name' => 'Taro'], 'attachments' => []];
}
$conn = (object) ['id' => 1, 'exment_project_id' => 5, 'backlog_project_key' => 'PRJ'];
$stamps = [];
$problems = [];
function importer($conn, $bl)
{
    global $stamps, $problems;
    return new WikiImporter($conn, $bl, function ($l) use (&$problems) { $problems[] = $l; }, function (...$a) use (&$stamps) { $stamps[] = $a; });
}

// --- pure parts --------------------------------------------------------------------------------------
ok(WikiImporter::parentOf('Manual/Setup/Linux', ['Manual' => 3, 'Manual/Setup' => 4]) === ['Manual/Setup', 4], 'the nearest page above is the parent');
ok(WikiImporter::parentOf('Manual/Setup/Linux', ['Manual' => 3]) === ['Manual', 3], 'a missing page in between: the next one up');
ok(WikiImporter::parentOf('Home', ['Manual' => 3]) === [null, null], 'a top page has no parent');
$v = WikiImporter::mapWiki(page(7, 'Manual/Setup', 'u1'), 'Manual', 3, 'https://x/alias/wiki/7');
ok($v['title'] === 'Setup' && $v['parent_page'] === 3, 'under its parent: the last part of the name');
ok($v['tags'] === 'manual, ops', 'the tags', $v['tags']);
ok($v['source_url'] === 'https://x/alias/wiki/7' && $v['source_created_by'] === 'Taro' && $v['source_created_at'] === 'L:2026-01-08T00:00:00Z', 'where it came from');
$v = WikiImporter::mapWiki(page(8, 'Old/Note', 'u1'), null, null, 'u');
ok($v['title'] === 'Old/Note' && $v['parent_page'] === null, 'no parent in Backlog: the whole name');
ok(WikiImporter::unchanged((object) ['backlog_updated' => 'u1'], ['updated' => 'u1']) && !WikiImporter::unchanged((object) ['backlog_updated' => 'u1'], ['updated' => 'u2'])
    && !WikiImporter::unchanged((object) ['backlog_updated' => null], ['updated' => 'u1']), 'unchanged only with the same time');

// --- only while the project uses the Wiki ------------------------------------------------------------
setup(false);
ok(!WikiImporter::wanted($conn), 'the Exment project does not use the Wiki: not wanted');
setup(true);
ok(WikiImporter::wanted($conn), 'the Exment project uses the Wiki: wanted');

// --- a first run: parents before children, files, images, stamps, links ------------------------------
$bl = new WikiFakeBacklog();
$bl->pages = [
    12 => page(12, 'Manual/Setup', 'u1', ['content' => 'See ![image][a.png]', 'attachments' => [['id' => 501, 'name' => 'a.png', 'size' => 10, 'created' => 'c'], ['id' => 502, 'name' => 'big.zip', 'size' => 30 * 1024 * 1024]]]),
    11 => page(11, 'Manual', 'u1'),
    13 => page(13, 'Home', 'u1'),
];
$w = importer($conn, $bl);
$w->run();
$wiki = $GLOBALS['tables']['pm_wiki'];
$byTitle = [];
foreach ($wiki->rows as $r) {
    $byTitle[$r->value['title']] = $r;
}
ok(count($wiki->rows) === 3 && $w->counts['wiki_add'] === 3, 'three pages written', json_encode($w->counts));
ok(isset($byTitle['Setup']) && $byTitle['Setup']->value['parent_page'] === $byTitle['Manual']->id, 'Setup is under Manual (the child listed first in Backlog)');
ok($byTitle['Home']->parent_id === 5 && $byTitle['Home']->parent_type === 'project', 'in the Exment project');
ok(!$byTitle['Home']->notify, 'saved with the notifications off');
ok($byTitle['Setup']->value['content'] === 'See ![image](/files/u-a.png)', 'the image points at the attachment', $byTitle['Setup']->value['content']);
ok(count($GLOBALS['stored']) === 1 && $GLOBALS['stored'][0][0] === 'a.png' && $w->counts['wiki_file'] === 1, 'the small file is taken');
ok(in_array('download wikis/12/attachments/501', $bl->calls, true) && !in_array('download wikis/12/attachments/502', $bl->calls, true), 'the big one is not downloaded');
ok((bool) array_filter($problems, function ($p) { return strpos($p, 'big.zip') !== false; }), 'and the run says so');
ok(count($stamps) === 4, "Backlog's times on the pages and the file", strval(count($stamps)));
ok(($GLOBALS['wikiLinksPaths']['wiki:12'] ?? null) === 'Manual/Setup', 'the link keeps the whole name (the table of the addresses)');
ok(isset($GLOBALS['wikiLinks']['wiki:12']) && $GLOBALS['wikiLinks']['wiki:12']['backlog_updated'] === 'u1', 'the link keeps the time of the page');

// --- the next run: nothing changed, nothing read ---------------------------------------------------------
$bl->calls = [];
$w = importer($conn, $bl);
$w->run();
ok($bl->calls === ['wikis'], 'nothing changed: only the list is read', json_encode($bl->calls));
ok($w->counts['wiki_add'] === 0 && $w->counts['wiki_update'] === 0, 'nothing written');

// --- a page changed in Backlog: written again in place ------------------------------------------------
$bl->calls = [];
$bl->pages[13] = page(13, 'Home', 'u2', ['content' => 'New text']);
$w = importer($conn, $bl);
$w->run();
ok($w->counts['wiki_update'] === 1 && $bl->calls === ['wikis', 'wikis/13'], 'only the changed page is read', json_encode($bl->calls));
ok(count($wiki->rows) === 3 && $byTitle['Home']->value['content'] === 'New text', 'the same row, the new text');

// --- a new page under an existing one, found by its link -------------------------------------------------
$bl->pages[14] = page(14, 'Manual/FAQ', 'u1');
$w = importer($conn, $bl);
$w->run();
$faq = null;
foreach ($wiki->rows as $r) {
    if ($r->value['title'] === 'FAQ') {
        $faq = $r;
    }
}
ok($faq && $faq->value['parent_page'] === $byTitle['Manual']->id, 'a new page under a page of an earlier run');

// --- a page that fails: counted, the others go on, no secret in the problem --------------------------
setup(true);
$problems = [];
$bl = new WikiFakeBacklog();
$bl->pages = [21 => page(21, 'A', 'u1'), 22 => page(22, 'B', 'u1')];
$bl->failOn = 21;
$w = importer($conn, $bl);
$w->run();
ok($w->counts['error'] === 1 && $w->counts['wiki_add'] === 1, 'one fails, the other is written', json_encode($w->counts));
ok(!isset($GLOBALS['wikiLinks']['wiki:21']), 'the failed page has no link, so the next run takes it again');
ok(count($problems) === 1 && strpos($problems[0], 'SECRETKEY') === false && strpos($problems[0], '***') !== false, 'the problem has no secret', $problems[0] ?? '');

// --- at most MAX_PAGES a run ----------------------------------------------------------------------------
setup(true);
$bl = new WikiFakeBacklog();
for ($i = 1; $i <= WikiImporter::MAX_PAGES + 5; $i++) {
    $bl->pages[1000 + $i] = page(1000 + $i, sprintf('P%03d', $i), 'u1');
}
$w = importer($conn, $bl);
$w->run();
ok($w->counts['wiki_add'] === WikiImporter::MAX_PAGES, 'a run writes at most ' . WikiImporter::MAX_PAGES);
$w = importer($conn, $bl);
$w->run();
ok($w->counts['wiki_add'] === 5, 'the next run writes the rest');

// --- A15's reading: a file bigger than Backlog says, a parent that failed, a page that rolled back ---------
setup(true);
$problems = [];
$GLOBALS['deletedFiles'] = [];
$bl = new WikiFakeBacklog();
$bl->pages = [
    41 => page(41, 'Lies', 'u1', ['attachments' => [['id' => 601, 'name' => 'says-small.bin', 'size' => 10], ['id' => 602, 'name' => 'no-size.bin']]]),
];
$bl->tooBig = ['wikis/41/attachments/601', 'wikis/41/attachments/602'];
$w = importer($conn, $bl);
$w->run();
ok($w->counts['wiki_add'] === 1 && $w->counts['wiki_file'] === 0, 'files bigger than they said are not taken; the page is', json_encode($w->counts));
ok(count(array_filter($problems, function ($p) { return strpos($p, 'problem_file_too_big') === 0; })) === 2, 'and the run names both', json_encode($problems));

// the parent fails: its child waits (not written without its parent), and is written with it next run
setup(true);
$problems = [];
$bl = new WikiFakeBacklog();
$bl->pages = [51 => page(51, 'Top', 'u1'), 52 => page(52, 'Top/Child', 'u1')];
$bl->failOn = 51;
$w = importer($conn, $bl);
$w->run();
ok($w->counts['wiki_add'] === 0 && !isset($GLOBALS['wikiLinks']['wiki:52']), 'the parent failed: the child waits', json_encode($w->counts));
$bl->failOn = null;
$w = importer($conn, $bl);
$w->run();
$top = null;
$child = null;
foreach ($GLOBALS['tables']['pm_wiki']->rows as $r) {
    if ($r->value['title'] === 'Top') { $top = $r; }
    if ($r->value['title'] === 'Child') { $child = $r; }
}
ok($top && $child && $child->value['parent_page'] === $top->id, 'next run: the child under its parent');

// a page that rolls back after its file was stored: the file is removed
setup(true);
$problems = [];
$GLOBALS['deletedFiles'] = [];
$bl = new WikiFakeBacklog();
$bl->pages = [61 => page(61, 'Broken', 'u1', ['attachments' => [['id' => 701, 'name' => 'kept.png', 'size' => 10]]])];
$w = new WikiImporter($conn, $bl, function ($l) use (&$problems) { $problems[] = $l; }, function () { throw new \RuntimeException('the stamp failed'); });
$w->run();
ok($w->counts['error'] === 1 && $GLOBALS['deletedFiles'] === ['u-kept.png'], 'the stored file of a page that failed is removed', json_encode($GLOBALS['deletedFiles']));

echo "\n" . ($fail === 0 ? "all $pass ok" : "$fail FAILED ($pass ok)") . "\n";
exit($fail === 0 ? 0 : 1);
