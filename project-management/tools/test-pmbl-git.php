<?php
// ExmentPMBacklog: the Git repositories of the Backlog project and how to move them (GitRepos).
// Plain PHP, no database: Backlog and the table of ExmentPM's repositories are fakes.
//
//   php project-management/tools/test-pmbl-git.php
$fail = 0;
$pass = 0;
function ok($cond, $label, $extra = '')
{
    global $fail, $pass;
    echo ($cond ? 'ok   ' : 'FAIL ') . $label . ($cond || $extra === '' ? '' : '  ' . $extra) . "\n";
    $cond ? $pass++ : $fail++;
}

// --- fakes (eval, so PHPStan reads the real ones) -----------------------------------------------------
$GLOBALS['gitHasTable'] = true;
$GLOBALS['gitRemoteUrls'] = [];
eval('namespace Illuminate\Support\Facades;
class Schema { public static function hasTable($t) { return $GLOBALS["gitHasTable"]; } }
class DB { public static function table($t) { return new \GitFakeQuery(); } }');
require __DIR__ . '/../ExmentPMBacklog/BacklogException.php';
require __DIR__ . '/../ExmentPMBacklog/Backlog.php';
require __DIR__ . '/../ExmentPMBacklog/GitRepos.php';
use App\Plugins\ExmentPMBacklog\Backlog;
use App\Plugins\ExmentPMBacklog\GitRepos;

/** ExmentPM's repositories: project_id => remote_url. */
class GitFakeQuery
{
    public $project;
    public function where($col, $value) { $this->project = $value; return $this; }
    public function value($col) { return $GLOBALS['gitRemoteUrls'][$this->project] ?? null; }
}

/** Backlog answering the list of repositories. */
class GitFakeBacklog extends Backlog
{
    public $answer = [];
    public $asked = [];
    public function get(string $path, array $params = [])
    {
        $this->asked[] = $path;
        return $this->answer;
    }
}

// --- the list ---------------------------------------------------------------------------------------------
$bl = new GitFakeBacklog('https://example.backlog.invalid/', 'KEY');
$bl->answer = [
    ['name' => 'web', 'description' => 'the site', 'httpUrl' => 'https://example.backlog.invalid/git/PRJ/web.git', 'sshUrl' => 'example@example.git.backlog.invalid:/PRJ/web.git', 'pushedAt' => '2026-11-30T10:00:00Z'],
    ['name' => 'api', 'httpUrl' => 'https://example.backlog.invalid/git/PRJ/api.git'],
    ['name' => '../etc', 'httpUrl' => 'x'],
];
$repos = GitRepos::list($bl, 'PRJ');
ok($bl->asked === ['projects/PRJ/git/repositories'], 'asks Backlog for the repositories of the project', json_encode($bl->asked));
ok(array_column($repos, 'name') === ['api', 'web'], 'by name; a name that is not one is left out', json_encode(array_column($repos, 'name')));
ok($repos[1]['web_url'] === 'https://example.backlog.invalid/git/PRJ/web', 'the page of the repository in Backlog', $repos[1]['web_url']);
ok($repos[1]['ssh_url'] === 'example@example.git.backlog.invalid:/PRJ/web.git' && $repos[0]['ssh_url'] === '' && $repos[0]['description'] === '', 'ssh and description kept, missing ones empty');
ok(strpos(json_encode($repos), 'KEY') === false, 'the API key is in no address');

// --- the address a repository went to -----------------------------------------------------------------------
$good = [
    'https://github.invalid/exceedone/web.git',
    'https://gitea.example.invalid/team/web',
    'ssh://git@github.invalid/exceedone/web.git',
    'git@github.invalid:exceedone/web.git',
    'example@example.git.backlog.invalid:/PRJ/web.git',
];
foreach ($good as $u) {
    ok(GitRepos::cleanTarget($u) === $u, 'an address: ' . $u);
}
ok(GitRepos::cleanTarget('  https://github.invalid/a/b.git ') === 'https://github.invalid/a/b.git', 'spaces around are taken off');
$bad = [
    'https://user:token@github.invalid/a/b.git' => 'a token in it',
    'https://token@github.invalid/a/b.git' => 'a user (a token) in an https address',
    'ssh://git:secret@github.invalid/a/b.git' => 'a password in an ssh address',
    'http://github.invalid/a/b.git' => 'plain http',
    'https://github.invalid' => 'no path',
    'https://github.invalid/a b' => 'a space',
    'https://github.invalid/a;rm -rf' => 'a space (a command)',
    "https://github.invalid/a'b" => 'a quote',
    'file:///etc/passwd' => 'a file',
    'git@github.invalid://a' => 'not the short form',
    '-oProxyCommand=x' => 'an option',
    '' => 'empty',
    'https://github.invalid/' . str_repeat('a', 600) => 'too long',
];
foreach ($bad as $u => $why) {
    ok(GitRepos::cleanTarget(strval($u)) === null, 'not an address: ' . $why);
}

// --- what is stored -----------------------------------------------------------------------------------------
$stored = GitRepos::moves((object) ['git_moves' => json_encode(['web' => 'https://github.invalid/a/web.git', 'bad name!' => 'https://github.invalid/a/x.git', 'old' => 'https://user:t@github.invalid/a/old.git'])]);
ok($stored === ['web' => 'https://github.invalid/a/web.git'], 'stored moves: only good names and addresses come back', json_encode($stored));
ok(GitRepos::moves((object) ['git_moves' => null]) === [] && GitRepos::moves((object) []) === [], 'nothing stored, or no column yet: none');

$r = GitRepos::merge(['web' => 'https://github.invalid/a/web.git', 'gone' => 'https://github.invalid/a/gone.git'], [
    'api' => ' git@github.invalid:a/api.git ',
    'web' => '',
    'docs' => 'https://user:token@github.invalid/a/docs.git',
    '../x' => 'https://github.invalid/a/x.git',
    'arr' => ['https://github.invalid/a/arr.git'],
]);
ok($r['moves'] === ['api' => 'git@github.invalid:a/api.git', 'gone' => 'https://github.invalid/a/gone.git'], 'merge: new one added, emptied one forgotten, one not in the form kept', json_encode($r['moves']));
ok($r['bad'] === ['docs'], 'merge: the one with a token is refused and named', json_encode($r['bad']));

// --- the suggestion from ExmentPM -------------------------------------------------------------------------
$GLOBALS['gitRemoteUrls'] = [7 => 'https://gitea.example.invalid/team/prj.git', 8 => 'prj', 9 => 'https://u:p@gitea.example.invalid/team/prj.git'];
ok(GitRepos::suggestion(7) === 'https://gitea.example.invalid/team/prj.git', 'the project\'s repository in ExmentPM is suggested');
ok(GitRepos::suggestion(8) === null && GitRepos::suggestion(9) === null && GitRepos::suggestion(5) === null, 'not an address, a password in it, or none: no suggestion');
$GLOBALS['gitHasTable'] = false;
ok(GitRepos::suggestion(7) === null, 'ExmentPM without Git: no suggestion');

// --- the commands -------------------------------------------------------------------------------------------
$web = ['name' => 'web', 'http_url' => 'https://example.backlog.invalid/git/PRJ/web.git'];
$c = GitRepos::commands($web, 'git@github.invalid:exceedone/web.git');
ok($c === [
    'git clone --mirror https://example.backlog.invalid/git/PRJ/web.git web.git',
    'cd web.git',
    'git push --mirror git@github.invalid:exceedone/web.git',
], 'clone --mirror, then push --mirror to where it went', json_encode($c));
$c = GitRepos::commands($web, null, true);
ok($c[2] === 'git lfs fetch --all' && $c[3] === 'git push --mirror <new-repository-url>' && $c[4] === 'git lfs push --all <new-repository-url>', 'no address yet: a place for it; LFS when asked', json_encode($c));
ok(GitRepos::remoteCommand('https://github.invalid/a/web.git') === 'git remote set-url origin https://github.invalid/a/web.git', 'the command for a copy a developer has');
ok(GitRepos::arg("a b'c") === "'a b'\\''c'" && GitRepos::arg('') === "''", 'an argument with special characters is quoted');

echo "\n" . ($fail === 0 ? "all $pass ok" : "$fail FAILED ($pass ok)") . "\n";
exit($fail === 0 ? 0 : 1);
