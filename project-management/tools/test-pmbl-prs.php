<?php
// ExmentPMBacklog: the pull requests of the Backlog project's Git repositories, kept in the Wiki of the
// Exment project (PullRequestImporter). Plain PHP, no database and no Backlog: the client, the table,
// the links and Exment's classes are fakes.
//
//   php project-management/tools/test-pmbl-prs.php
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
$GLOBALS['prLinks'] = [];
$GLOBALS['prTables'] = [];
eval('namespace Illuminate\Support\Facades;
class DB { public static function transaction($f) { return $f(); } }
class Log { public static function warning($m) { $GLOBALS["prLogged"][] = $m; } }
class Schema { public static function hasTable($t) { return false; } }');
eval('namespace App\Plugins\ExmentPMBacklog;
class Pm {
    public static function table($role) { return $GLOBALS["prTables"][$role] ?? null; }
    public static function name($role) { return $role === "project_table" ? "project" : $role; }
    public static function localTime($t) { return $t === null ? null : "L:" . $t; }
}
class Links {
    public static function find($host, $kind, $id) { $r = $GLOBALS["prLinks"][$kind . ":" . $id] ?? null; return $r ? (object) $r : null; }
    public static function put($conn, $host, $kind, $bid, $eid, $key = null, $parent = null, $path = null) {
        $k = $kind . ":" . $bid;
        $GLOBALS["prLinks"][$k] = ["id" => $GLOBALS["prLinks"][$k]["id"] ?? count($GLOBALS["prLinks"]) + 1, "exment_id" => $eid,
            "backlog_updated" => $GLOBALS["prLinks"][$k]["backlog_updated"] ?? null, "key" => $key, "parent" => $parent, "path" => $path];
    }
    public static function touch($id, $updated, $last) {
        foreach ($GLOBALS["prLinks"] as $k => $r) { if ($r["id"] === $id) { $GLOBALS["prLinks"][$k]["backlog_updated"] = $updated; } }
    }
}
class Connections { public static function apiKey($conn) { return "SECRETKEY"; } }
class Lang { public static function t($k, $r = []) { return $k . ($r ? " " . json_encode($r, JSON_UNESCAPED_UNICODE) : ""); } }
class Secrets { public static function scrub($m, $s) { return str_replace($s, "***", $m); } }
class Syncer { public static function newIssueSaver() { return null; } }
class BacklogException extends \RuntimeException {}');
require __DIR__ . '/../ExmentPMBacklog/GitRepos.php';
require __DIR__ . '/../ExmentPMBacklog/PullRequestImporter.php';
use App\Plugins\ExmentPMBacklog\PullRequestImporter;

/** A row of the wiki table. */
class PrFakeRow
{
    public static $next = 500;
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
class PrFakeTable
{
    public $rows = [];
    public $table_name = 'pm_wiki';
    public $custom_columns;
    public function __construct(array $cols) { $this->custom_columns = array_map(function ($c) { return (object) ['column_name' => $c]; }, $cols); }
    public function getValueModel() { return new PrFakeValueModel($this); }
}
class PrFakeValueModel extends PrFakeRow
{
    public function find($id) { return $this->table->rows[$id] ?? null; }
}
/** Backlog: repositories, their pull requests and comments; the calls made. */
class PrFakeBacklog
{
    public $repos = [];
    public $prs = [];      // repo name => [pr, ...]
    public $comments = []; // "repo/number" => [comment, ...]
    public $calls = [];
    public $failOn = null; // "repo/number" whose comments fail
    public $reposFail = null;
    public function host() { return 'example.backlog.invalid'; }
    public function base() { return 'https://example.backlog.invalid'; }
    public function get($path, $params = [])
    {
        $this->calls[] = $path . (isset($params['offset']) ? '@' . $params['offset'] : '') . (isset($params['minId']) ? '>' . $params['minId'] : '');
        if ($path === 'projects/PRJ/git/repositories') {
            if ($this->reposFail) {
                throw new \App\Plugins\ExmentPMBacklog\BacklogException('Backlog ' . $this->reposFail, $this->reposFail);
            }
            return $this->repos;
        }
        if (preg_match('#^projects/PRJ/git/repositories/([^/]+)/pullRequests$#', $path, $m)) {
            return array_slice($this->prs[$m[1]] ?? [], intval($params['offset'] ?? 0), intval($params['count']));
        }
        if (preg_match('#^projects/PRJ/git/repositories/([^/]+)/pullRequests/(\d+)/comments$#', $path, $m)) {
            $k = $m[1] . '/' . $m[2];
            if ($this->failOn === $k) {
                throw new \RuntimeException('Backlog 500 ' . $path . '?apiKey=SECRETKEY');
            }
            $min = intval($params['minId'] ?? 0);
            $all = array_values(array_filter($this->comments[$k] ?? [], function ($c) use ($min) { return $c['id'] >= $min; }));
            return array_slice($all, 0, intval($params['count']));
        }
        throw new \RuntimeException('unexpected ' . $path);
    }
}

function pr_entry($id, $number, $summary, $updated, array $more = [])
{
    return $more + ['id' => $id, 'number' => $number, 'summary' => $summary, 'description' => 'desc ' . $number, 'base' => 'main', 'branch' => 'feature/' . $number,
        'status' => ['id' => 1, 'name' => 'Open'], 'createdUser' => ['id' => 1, 'name' => 'Taro'], 'created' => '2026-11-01T00:00:00Z', 'updated' => $updated];
}
function pr_setup()
{
    $GLOBALS['prLinks'] = [];
    $GLOBALS['prLogged'] = [];
    $GLOBALS['prTables'] = ['wiki_table' => new PrFakeTable(['title', 'content', 'parent_page', 'tags', 'source_url', 'source_created_by', 'source_created_at'])];
}
function pr_importer($bl, array &$problems, array &$stamps, $conn = null)
{
    $conn = $conn ?: (object) ['id' => 4, 'backlog_project_key' => 'PRJ', 'exment_project_id' => 9, 'git_moves' => json_encode(['web' => 'git@github.invalid:exceedone/web.git'])];
    return new PullRequestImporter($conn, $bl,
        function ($line) use (&$problems) { $problems[] = $line; },
        function ($table, $id, $created, $updated, $cu, $uu) use (&$stamps) { $stamps[$id] = [$created, $updated]; },
        function ($exmentId) { return '/plugins/exment_pm/PRJ#issue-' . $exmentId; }
    );
}
function pr_row_by_title($title)
{
    foreach ($GLOBALS['prTables']['wiki_table']->rows as $r) {
        if (($r->value['title'] ?? null) === $title) {
            return $r;
        }
    }
    return null;
}

// --- the first run ----------------------------------------------------------------------------------------
pr_setup();
$bl = new PrFakeBacklog();
$bl->repos = [
    ['id' => 11, 'name' => 'web', 'description' => 'the | site', 'httpUrl' => 'https://example.backlog.invalid/git/PRJ/web.git', 'sshUrl' => 'example@example.git.backlog.invalid:/PRJ/web.git', 'updated' => '2026-11-02T00:00:00Z'],
    ['id' => 12, 'name' => 'api', 'httpUrl' => 'https://example.backlog.invalid/git/PRJ/api.git', 'updated' => '2026-11-02T00:00:00Z'],
];
$bl->prs['web'] = [
    pr_entry(101, 1, 'Add login', '2026-11-03T00:00:00Z', ['issue' => ['id' => 7001, 'issueKey' => 'PRJ-5'], 'mergeAt' => '2026-11-04T00:00:00Z', 'status' => ['id' => 3, 'name' => 'Merged']]),
    pr_entry(102, 2, 'Fix | pipe', '2026-11-05T00:00:00Z', ['issue' => ['id' => 7002, 'issueKey' => 'PRJ-6']]),
];
$bl->comments['web/1'] = [
    ['id' => 1, 'content' => 'Looks good', 'createdUser' => ['name' => 'Hanako'], 'created' => '2026-11-03T01:00:00Z'],
    ['id' => 2, 'content' => '', 'changeLog' => [['field' => 'status', 'originalValue' => 'Open', 'newValue' => 'Merged']], 'createdUser' => ['name' => 'Taro'], 'created' => '2026-11-04T00:00:00Z'],
    ['id' => 3, 'content' => '', 'changeLog' => [], 'createdUser' => ['name' => 'Bot'], 'created' => '2026-11-04T00:00:01Z'],
];
$GLOBALS['prLinks']['issue:7001'] = ['id' => 900, 'exment_id' => 31, 'backlog_updated' => 'x'];
$problems = [];
$stamps = [];
$w = pr_importer($bl, $problems, $stamps);
$w->run();
$web = pr_row_by_title('Git: web');
$api = pr_row_by_title('Git: api');
$p1 = pr_row_by_title('#1 Add login');
$p2 = pr_row_by_title('#2 Fix | pipe');
ok($web && $api && $p1 && $p2, 'a page per repository and per pull request', json_encode(array_map(function ($r) { return $r->value['title']; }, array_values($GLOBALS['prTables']['wiki_table']->rows))));
ok($w->counts['pr_add'] === 2 && $w->counts['error'] === 0 && $problems === [], 'counted: 2 added, no error', json_encode([$w->counts, $problems]));
ok($p1->value['parent_page'] === $web->id && $p2->value['parent_page'] === $web->id && $web->value['parent_page'] === null, 'pull requests under their repository; the repository a top page');
ok($p1->parent_id === 9 && $p1->parent_type === 'project' && $p1->notify === false && $web->notify === false, 'in the project, quietly');
ok($p1->value['source_url'] === 'https://example.backlog.invalid/git/PRJ/web/pullRequests/1' && $p1->value['source_created_by'] === 'Taro' && $p1->value['source_created_at'] === 'L:2026-11-01T00:00:00Z', 'where it came from, who made it and when');
ok($p1->value['tags'] === 'Git, web' && $web->value['tags'] === 'Git', 'tags');
$c1 = $p1->value['content'];
ok(strpos($c1, '| pr_status | Merged |') !== false && strpos($c1, '`feature/1` → `main`') !== false && strpos($c1, '| pr_merged | L:2026-11-04T00:00:00Z |') !== false, 'state, branches and merge time', $c1);
ok(strpos($c1, '[PRJ-5](/plugins/exment_pm/PRJ#issue-31)') !== false, 'the issue taken: linked to the issue in Exment');
ok(strpos($p2->value['content'], '| pr_issue | PRJ-6 |') !== false, 'the issue not taken: its key only');
ok(strpos($c1, "desc 1") !== false && strpos($c1, '### Hanako（L:2026-11-03T01:00:00Z）') !== false && strpos($c1, 'Looks good') !== false, 'description and comments, with who and when');
ok(strpos($c1, '- status: Open → Merged') !== false && strpos($c1, 'Bot') === false, 'a change of state shown; an empty comment left out');
ok(strpos($c1, 'Looks good') < strpos($c1, 'Open → Merged'), 'comments oldest first');
ok(strpos($p2->value['content'], 'pr_no_comments') !== false, 'no comments: said so');
ok(strpos($web->value['content'], '| pr_description | the \| site |') !== false, 'a "|" in a cell does not break the table', $web->value['content']);
ok(strpos($web->value['content'], '`git@github.invalid:exceedone/web.git`') !== false && strpos($api->value['content'], 'pr_not_moved') !== false, 'where it was moved to, or not yet');
ok(strpos($web->value['content'], '`example@example.git.backlog.invalid:/PRJ/web.git`') !== false, 'the clone addresses');
$l = $GLOBALS['prLinks']['pull_request:101'];
ok($l['exment_id'] === $p1->id && $l['key'] === 'web#1' && $l['parent'] === 11 && $l['path'] === 'web/1' && $l['backlog_updated'] === '2026-11-03T00:00:00Z', 'the link of a pull request', json_encode($l));
ok($GLOBALS['prLinks']['git_repo:11']['backlog_updated'] === '2026-11-02T00:00:00Z|git@github.invalid:exceedone/web.git' && $GLOBALS['prLinks']['git_repo:11']['path'] === 'web', 'the link of a repository, with its version');
ok($stamps[$p1->id] === ['2026-11-01T00:00:00Z', '2026-11-03T00:00:00Z'], 'created and updated as in Backlog');

// --- the next run: only what changed ---------------------------------------------------------------------
$bl->calls = [];
$bl->prs['web'][1]['updated'] = '2026-11-06T00:00:00Z';
$bl->comments['web/2'] = [['id' => 9, 'content' => 'New remark', 'createdUser' => ['name' => 'Jiro'], 'created' => '2026-11-06T00:00:00Z']];
$problems = [];
$w = pr_importer($bl, $problems, $stamps);
$w->run();
$commentCalls = array_values(array_filter($bl->calls, function ($c) { return strpos($c, '/comments') !== false; }));
ok($commentCalls === ['projects/PRJ/git/repositories/web/pullRequests/2/comments'], 'only the changed pull request is read again', json_encode($bl->calls));
ok($w->counts['pr_update'] === 1 && $w->counts['pr_add'] === 0 && count($GLOBALS['prTables']['wiki_table']->rows) === 4, 'written again in its page, no new page');
ok(strpos(pr_row_by_title('#2 Fix | pipe')->value['content'], 'New remark') !== false, 'with the new comment');
$webBefore = $web->value['content'];

// --- a move entered: the repository page is written again -------------------------------------------------
$conn = (object) ['id' => 4, 'backlog_project_key' => 'PRJ', 'exment_project_id' => 9, 'git_moves' => json_encode(['web' => 'git@github.invalid:exceedone/web.git', 'api' => 'https://github.invalid/exceedone/api.git'])];
$w = pr_importer($bl, $problems, $stamps, $conn);
$w->run();
ok(strpos(pr_row_by_title('Git: api')->value['content'], '`https://github.invalid/exceedone/api.git`') !== false && pr_row_by_title('Git: web')->value['content'] === $webBefore, 'the page of a repository whose move changed is written again; the other is not');

// --- many comments, paged ---------------------------------------------------------------------------------
pr_setup();
$bl = new PrFakeBacklog();
$bl->repos = [['id' => 11, 'name' => 'web', 'httpUrl' => 'h', 'updated' => 'u']];
$bl->prs['web'] = [pr_entry(101, 1, 'Big', 'u1')];
for ($i = 1; $i <= 150; $i++) {
    $bl->comments['web/1'][] = ['id' => $i, 'content' => 'c' . $i . '.', 'createdUser' => ['name' => 'T'], 'created' => 't'];
}
$problems = [];
$w = pr_importer($bl, $problems, $stamps);
$w->run();
$c = pr_row_by_title('#1 Big')->value['content'];
ok(strpos($c, 'c1.') !== false && strpos($c, 'c150.') !== false && in_array('projects/PRJ/git/repositories/web/pullRequests/1/comments>101', $bl->calls, true), '150 comments: read in two pages, all kept', json_encode($bl->calls));

// --- many pull requests: paged, and the limit of a run ----------------------------------------------------
pr_setup();
$bl = new PrFakeBacklog();
$bl->repos = [['id' => 11, 'name' => 'web', 'httpUrl' => 'h', 'updated' => 'u']];
for ($i = 1; $i <= 130; $i++) {
    $bl->prs['web'][] = pr_entry(1000 + $i, $i, 'P' . $i, 'u');
}
$problems = [];
$w = pr_importer($bl, $problems, $stamps);
$w->run();
ok($w->counts['pr_add'] === PullRequestImporter::MAX_PAGES - 1, 'a run writes at most its limit (the repository page counts)', json_encode($w->counts));
$w = pr_importer($bl, $problems, $stamps);
$w->run();
ok($w->counts['pr_add'] === 130 - (PullRequestImporter::MAX_PAGES - 1) && in_array('projects/PRJ/git/repositories/web/pullRequests@100', $bl->calls, true), 'the next run goes on with the rest (the second page read)', json_encode($w->counts));

// --- a pull request that fails ----------------------------------------------------------------------------
pr_setup();
$bl = new PrFakeBacklog();
$bl->repos = [['id' => 11, 'name' => 'web', 'httpUrl' => 'h', 'updated' => 'u']];
$bl->prs['web'] = [pr_entry(101, 1, 'Bad', 'u1'), pr_entry(102, 2, 'Good', 'u2')];
$bl->failOn = 'web/1';
$problems = [];
$w = pr_importer($bl, $problems, $stamps);
$w->run();
ok($w->counts['error'] === 1 && $w->counts['pr_add'] === 1 && pr_row_by_title('#2 Good') && !pr_row_by_title('#1 Bad'), 'one that fails is that one\'s; the others are written');
ok(count($problems) === 1 && strpos($problems[0], 'Git web #1') === 0 && strpos($problems[0], 'SECRETKEY') === false && strpos(implode(' ', $GLOBALS['prLogged']), 'SECRETKEY') === false, 'the run names it, without the key', json_encode($problems));
ok(!isset($GLOBALS['prLinks']['pull_request:101']), 'no link: tried again next run');

// --- a project without Git --------------------------------------------------------------------------------
foreach ([403, 404] as $code) {
    pr_setup();
    $bl = new PrFakeBacklog();
    $bl->reposFail = $code;
    $problems = [];
    $w = pr_importer($bl, $problems, $stamps);
    $w->run();
    ok($problems === [] && $w->counts['error'] === 0 && $GLOBALS['prTables']['wiki_table']->rows === [], 'Backlog answers ' . $code . ' for the repositories: nothing, quietly');
}
pr_setup();
$bl = new PrFakeBacklog();
$bl->reposFail = 500;
$problems = [];
$threw = false;
try {
    pr_importer($bl, $problems, $stamps)->run();
} catch (\Throwable $e) {
    $threw = true;
}
ok($threw, 'another error reading the repositories goes up to the run (a problem of the run there)');

echo "\n" . ($fail === 0 ? "all $pass ok" : "$fail FAILED ($pass ok)") . "\n";
exit($fail === 0 ? 0 : 1);
