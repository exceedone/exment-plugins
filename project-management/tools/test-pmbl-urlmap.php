<?php
// ExmentPMBacklog: the table of the old and new addresses (Backlog -> Exment) of a connection's issues,
// Wiki pages and shared files. Plain PHP, no database: the links and the addresses in Exment are fakes.
//
//   php project-management/tools/test-pmbl-urlmap.php
$fail = 0;
$pass = 0;
function ok($cond, $label, $extra = '')
{
    global $fail, $pass;
    echo ($cond ? 'ok   ' : 'FAIL ') . $label . ($cond || $extra === '' ? '' : '  ' . $extra) . "\n";
    $cond ? $pass++ : $fail++;
}

// --- fakes (eval, so PHPStan reads the real ones) -----------------------------------------------------
$GLOBALS['urlmapLinks'] = [];
eval('namespace Illuminate\Support\Facades;
class DB { public static function table($t) { return new \UrlMapFakeQuery($GLOBALS["urlmapLinks"]); } }');
eval('namespace App\Plugins\ExmentPMBacklog;
class Links { const TABLE = "pmbl_links"; }
class Pm { public static function table($role) { return null; } }');
require __DIR__ . '/../ExmentPMBacklog/GitRepos.php';
require __DIR__ . '/../ExmentPMBacklog/UrlMap.php';
use App\Plugins\ExmentPMBacklog\UrlMap;

/** The query of the links: where, whereIn and orderBy over an array. */
class UrlMapFakeQuery
{
    public $rows;
    public function __construct(array $rows) { $this->rows = $rows; }
    public function where($col, $value) { $this->rows = array_values(array_filter($this->rows, function ($r) use ($col, $value) { return $r[$col] == $value; })); return $this; }
    public function whereIn($col, array $values) { $this->rows = array_values(array_filter($this->rows, function ($r) use ($col, $values) { return in_array($r[$col], $values, true); })); return $this; }
    public $order = [];
    public function orderBy($col) { $this->order[] = $col; return $this; }
    public function get()
    {
        $order = $this->order;
        usort($this->rows, function ($a, $b) use ($order) {
            foreach ($order as $col) {
                if ($a[$col] != $b[$col]) {
                    return $a[$col] <=> $b[$col];
                }
            }
            return 0;
        });
        return array_map(function ($r) { return (object) $r; }, $this->rows);
    }
}
function link_row(int $conn, string $kind, int $bid, int $eid, ?string $key, ?string $path = null)
{
    return ['connection_id' => $conn, 'kind' => $kind, 'backlog_id' => $bid, 'exment_id' => $eid, 'backlog_key' => $key, 'backlog_path' => $path];
}

$base = 'https://example.backlog.invalid';
// --- the old addresses ---------------------------------------------------------------------------------
ok(UrlMap::oldUrls($base, 'PRJ', (object) link_row(1, 'issue', 10, 100, 'PRJ-12')) === [$base . '/view/PRJ-12'], 'an issue: /view/KEY');
ok(UrlMap::oldUrls($base, 'PRJ', (object) link_row(1, 'wiki', 21, 200, 'Manual/Setup', 'Manual/Setup guide')) === [
    $base . '/alias/wiki/21', $base . '/wiki/PRJ/Manual/Setup%20guide',
], 'a Wiki page: by its id and by its whole name (each part encoded)');
ok(UrlMap::oldUrls($base, 'PRJ', (object) link_row(1, 'wiki', 22, 201, 'Old')) === [$base . '/alias/wiki/22'], 'a Wiki page taken before its name was kept: by its id');
ok(UrlMap::oldUrls($base, 'PRJ', (object) link_row(1, 'file', 31, 300, 'Docs/仕様.pdf', 'Docs/仕様.pdf')) === [$base . '/file/PRJ/Docs/' . rawurlencode('仕様.pdf')], 'a shared file: /file/PROJECT/path');
ok(UrlMap::oldUrls($base, 'PRJ', (object) link_row(1, 'file', 32, 301, 'x')) === [], 'a file without its path: no address');
ok(UrlMap::oldUrls($base, 'PRJ', (object) link_row(1, 'attachment', 40, 400, 'a.png')) === [], 'not an attachment of an issue');

// --- the table of a connection -----------------------------------------------------------------------------
$GLOBALS['urlmapLinks'] = [
    link_row(1, 'issue', 10, 100, 'PRJ-12'),
    link_row(1, 'wiki', 21, 200, 'Manual', 'Manual'),
    link_row(1, 'file', 31, 300, 'a.txt', 'a.txt'),
    link_row(1, 'issue', 11, 101, 'PRJ-13'),
    link_row(1, 'attachment', 40, 400, 'a.png'),
    link_row(2, 'issue', 50, 500, 'OTHER-1'),
];
$conn = (object) ['id' => 1, 'space_url' => $base . '/', 'backlog_project_key' => 'prj'];
$rows = UrlMap::rows($conn, function ($kind, $id) {
    return $id === 101 ? null : 'https://exment.invalid/' . $kind . '/' . $id;
});
ok(count($rows) === 5, 'the links of this connection only, one line per old address', strval(count($rows)));
ok($rows[0] === ['file', $base . '/file/PRJ/a.txt', 'https://exment.invalid/file/300', 'a.txt'], 'a file line', json_encode($rows[0]));
ok($rows[1] === ['issue', $base . '/view/PRJ-12', 'https://exment.invalid/issue/100', 'PRJ-12'], 'an issue line');
ok($rows[2][2] === '', 'a row gone in Exment: the new address is empty');
ok($rows[3][1] === $base . '/alias/wiki/21' && $rows[4][1] === $base . '/wiki/PRJ/Manual', 'the two addresses of a Wiki page');

// --- Git: repositories and pull requests ----------------------------------------------------------------------
ok(UrlMap::oldUrls($base, 'PRJ', (object) link_row(1, 'pull_request', 101, 600, 'web#3', 'web/3')) === [$base . '/git/PRJ/web/pullRequests/3'], 'a pull request: its page in Backlog');
ok(UrlMap::oldUrls($base, 'PRJ', (object) link_row(1, 'pull_request', 102, 601, 'x', 'bad')) === [], 'a pull request without its path: no address');
$g = UrlMap::gitRows($base, 'PRJ', 'web', 'git@github.invalid:exceedone/web.git');
ok($g[0] === ['repo', $base . '/git/PRJ/web', 'https://github.invalid/exceedone/web', 'web'], 'repo: the page -> the page of the new repository', json_encode($g[0]));
ok($g[1] === ['clone', $base . '/git/PRJ/web.git', 'https://github.invalid/exceedone/web.git', 'web'], 'clone (https) -> https', json_encode($g[1]));
ok($g[2] === ['clone', 'example@example.git.backlog.invalid:/PRJ/web.git', 'git@github.invalid:exceedone/web.git', 'web'], 'clone (ssh, the form of Backlog) -> ssh', json_encode($g[2]));
ok($g[3] === ['commit', $base . '/git/PRJ/web/commit/*', 'https://github.invalid/exceedone/web/commit/*', 'web (rule: * is kept)'], 'the rule of commits', json_encode($g[3]));
ok($g[4] === ['git_file', $base . '/git/PRJ/web/blob/*', 'https://github.invalid/exceedone/web/blob/*', 'web (rule: * is kept)'], 'the rule of files (GitHub)', json_encode($g[4]));
$g = UrlMap::gitRows($base, 'PRJ', 'web', null);
ok(count($g) === 5 && $g[0][2] === '' && $g[1][2] === '' && $g[3][2] === '' && $g[4][2] === '', 'not moved yet: the old addresses, the new ones empty');
$f = UrlMap::targetForms('https://gitea.example.invalid/team/web.git');
ok($f['web'] === 'https://gitea.example.invalid/team/web' && $f['ssh'] === 'git@gitea.example.invalid:team/web.git' && $f['blob'] === '/src/branch', 'Gitea (https): the ssh form made; files under /src/branch', json_encode($f));
$f = UrlMap::targetForms('ssh://git@gitlab.example.invalid:2222/group/web.git');
ok($f['web'] === 'https://gitlab.example.invalid/group/web' && $f['ssh'] === 'ssh://git@gitlab.example.invalid:2222/group/web.git' && $f['commit'] === '/-/commit' && $f['blob'] === '/-/blob', 'GitLab (ssh with a port): its forms', json_encode($f));
ok(UrlMap::targetForms('https://github.invalid/a/web/')['https'] === 'https://github.invalid/a/web.git', 'a trailing slash, no .git: still one repository');
ok(UrlMap::targetForms('not an address') === null, 'not an address: no forms');

$GLOBALS['urlmapLinks'] = [
    link_row(1, 'issue', 10, 100, 'PRJ-12'),
    link_row(1, 'git_repo', 11, 501, 'web', 'web'),
    link_row(1, 'git_repo', 12, 502, 'api', 'api'),
    link_row(1, 'pull_request', 101, 600, 'web#3', 'web/3'),
];
$conn = (object) ['id' => 1, 'space_url' => $base, 'backlog_project_key' => 'PRJ', 'git_moves' => json_encode(['web' => 'https://github.invalid/exceedone/web.git'])];
$rows = UrlMap::rows($conn, function ($kind, $id) {
    return 'https://exment.invalid/' . $kind . '/' . $id;
});
$kinds = array_count_values(array_column($rows, 0));
ok($kinds === ['repo' => 2, 'clone' => 4, 'commit' => 2, 'git_file' => 2, 'issue' => 1, 'pr' => 1], 'the table: lines of the repositories, the pull request and the issue', json_encode($kinds));
$pr = array_values(array_filter($rows, function ($r) { return $r[0] === 'pr'; }))[0];
ok($pr === ['pr', $base . '/git/PRJ/web/pullRequests/3', 'https://exment.invalid/pull_request/600', 'web/3'], 'a pull request -> its page in Exment', json_encode($pr));
$repos = array_values(array_filter($rows, function ($r) { return $r[0] === 'repo'; }));
ok($repos[0][2] === 'https://github.invalid/exceedone/web' && $repos[1][2] === '', 'a moved repository has its new address; one not moved has none', json_encode($repos));

// --- the CSV ------------------------------------------------------------------------------------------------
$csv = UrlMap::csv([['issue', $base . '/view/PRJ-1', 'https://exment.invalid/x', 'PRJ-1'], ['wiki', 'u', '', '=HYPERLINK("x")']]);
ok(substr($csv, 0, 3) === "\xEF\xBB\xBF", 'UTF-8 with its mark (a spreadsheet reads the Japanese)');
$lines = explode("\n", trim(substr($csv, 3)));
ok($lines[0] === 'kind,backlog_url,new_url,backlog_key_or_path', 'the header');
ok(count($lines) === 3 && strpos($lines[2], "'=HYPERLINK") !== false, 'a cell that would be a formula is written as text', $lines[2] ?? '');
$csv = UrlMap::csv([['wiki', "\t=1+1", "\r=2", 'plain']]);
ok(strpos($csv, "'\t=1+1") !== false && strpos($csv, "'\r=2") !== false && strpos($csv, "'plain") === false, 'also a cell starting with a tab or a carriage return');

echo "\n" . ($fail === 0 ? "all $pass ok" : "$fail FAILED ($pass ok)") . "\n";
exit($fail === 0 ? 0 : 1);
