<?php

namespace App\Plugins\ExmentPMBacklog;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * The pull requests of the Backlog project's Git repositories, kept readable in the Wiki of the Exment
 * project, in the run of a connection after its Wiki pages. Only while the Exment project uses the Wiki.
 *
 * The code moves to another Git service (GitRepos); a pull request cannot move with it, so what was
 * said in it is kept here:
 * - One page per repository ("Git: <name>"): its description, its addresses in Backlog and where it
 *   was moved to. Under it, one page per pull request ("#<number> <summary>"): its state, branches,
 *   author, times, the issue it is about (linked to the issue in Exment when that was taken), its
 *   description and its comments, oldest first. No diff: the code is read in the new repository.
 * - Backlog is the master: a pull request changed in Backlog is written again (all its comments read
 *   again); one not changed since the last run is not read again.
 * - Saved with Exment's notifications off. A page that fails is that page's: it is counted and tried
 *   again next run. A pull request deleted in Backlog stays in Exment.
 */
class PullRequestImporter
{
    /** Pages written in one run at most; the rest wait for the next run. */
    const MAX_PAGES = 100;

    /** @var object the connection */
    protected $conn;

    /** @var Backlog|object the client: get(), host(), base() */
    protected $bl;

    /** @var \Closure(string): void a problem line for the run */
    protected $problem;

    /** @var \Closure the Syncer's stamp(): created/updated times and people, straight in the table */
    protected $stamp;

    /** @var \Closure(int): ?string the address in Exment of an issue taken (its Exment id) */
    protected $issueUrl;

    /** @var \Illuminate\Database\Eloquent\Model|object|null the wiki table */
    protected $table;

    /** @var array<string, bool> the wiki columns that exist */
    protected $cols = [];

    /** @var int pages written in this run */
    protected $written = 0;

    /** @var array<string, int> */
    public $counts = ['pr_add' => 0, 'pr_update' => 0, 'error' => 0];

    /**
     * @param Backlog|object $bl
     */
    public function __construct(object $conn, $bl, \Closure $problem, \Closure $stamp, \Closure $issueUrl)
    {
        $this->conn = $conn;
        $this->bl = $bl;
        $this->problem = $problem;
        $this->stamp = $stamp;
        $this->issueUrl = $issueUrl;
    }

    public function run(): void
    {
        $this->table = Pm::table('wiki_table');
        if (!$this->table) {
            return;
        }
        foreach ($this->table->custom_columns as $c) {
            $this->cols[$c->column_name] = true;
        }
        $key = strval($this->conn->backlog_project_key);
        $moves = GitRepos::moves($this->conn);
        try {
            $repos = GitRepos::list($this->bl, $key);
        } catch (BacklogException $e) {
            // Git not used in the Backlog project (or not allowed to this key): nothing to keep
            if (in_array($e->getCode(), [403, 404], true)) {
                return;
            }
            throw $e;
        }
        foreach ($repos as $repo) {
            try {
                $repoRowId = $this->repoPage($repo, $moves[$repo['name']] ?? null);
                if ($repoRowId === null) {
                    // waits for the next run (the limit of the run)
                    continue;
                }
                $this->pullRequests($repo, $repoRowId);
            } catch (\Throwable $e) {
                $this->failed('Git ' . $repo['name'], $e);
            }
        }
    }

    /**
     * The page of a repository: written when new or changed, else its row id as it is.
     *
     * @param array{id: int, name: string, description: string, web_url: string, http_url: string, ssh_url: string, updated: string} $repo
     */
    protected function repoPage(array $repo, ?string $target): ?int
    {
        $host = $this->bl->host();
        $link = Links::find($host, 'git_repo', $repo['id']);
        $version = $repo['updated'] . '|' . strval($target);
        $row = $link ? $this->table->getValueModel()->find(intval($link->exment_id)) : null;
        if ($row && strval($link->backlog_updated ?? '') === $version) {
            return intval($row->id);
        }
        if ($this->written >= static::MAX_PAGES) {
            return $row ? intval($row->id) : null;
        }
        $rowId = null;
        DB::transaction(function () use ($repo, $target, $row, $host, $version, &$rowId) {
            $rowId = $this->save($row, [
                'title' => 'Git: ' . $repo['name'],
                'content' => static::repoContent($repo, $target),
                'parent_page' => null,
                'tags' => 'Git',
                'source_url' => $repo['web_url'],
            ]);
            Links::put(intval($this->conn->id), $host, 'git_repo', $repo['id'], $rowId, $repo['name'], null, $repo['name']);
            $this->touch($host, 'git_repo', $repo['id'], $version);
        });
        $this->written++;

        return $rowId;
    }

    /**
     * The pull requests of a repository, page by page; the changed ones written.
     *
     * @param array{id: int, name: string, web_url: string} $repo
     */
    protected function pullRequests(array $repo, int $repoRowId): void
    {
        $host = $this->bl->host();
        $path = 'projects/' . rawurlencode(strval($this->conn->backlog_project_key)) . '/git/repositories/' . rawurlencode($repo['name']) . '/pullRequests';
        for ($offset = 0; ; $offset += 100) {
            $page = (array) $this->bl->get($path, ['count' => 100, 'offset' => $offset]);
            foreach ($page as $pr) {
                $pr = (array) $pr;
                $id = intval($pr['id'] ?? 0);
                $number = intval($pr['number'] ?? 0);
                if (!$id || !$number) {
                    continue;
                }
                $link = Links::find($host, 'pull_request', $id);
                if ($link && strval($link->backlog_updated ?? '') !== '' && strval($link->backlog_updated) === strval($pr['updated'] ?? '')) {
                    continue;
                }
                if ($this->written >= static::MAX_PAGES) {
                    return;
                }
                try {
                    DB::transaction(function () use ($pr, $link, $repo, $repoRowId, $path, $host, $id, $number) {
                        $comments = $this->comments($path . '/' . $number . '/comments');
                        $row = $link ? $this->table->getValueModel()->find(intval($link->exment_id)) : null;
                        $isNew = !$row;
                        $rowId = $this->save($row, [
                            'title' => '#' . $number . ' ' . strval($pr['summary'] ?? ''),
                            'content' => static::prContent($pr, $comments, $repo['web_url'] . '/pullRequests/' . $number, $this->issueLink($pr)),
                            'parent_page' => $repoRowId,
                            'tags' => 'Git, ' . $repo['name'],
                            'source_url' => $repo['web_url'] . '/pullRequests/' . $number,
                            'source_created_by' => strval(array_get((array) ($pr['createdUser'] ?? []), 'name', '')),
                            'source_created_at' => Pm::localTime(isset($pr['created']) ? strval($pr['created']) : null),
                        ]);
                        ($this->stamp)($this->table, $rowId, $pr['created'] ?? null, $pr['updated'] ?? null, $pr['createdUser'] ?? null, $pr['updatedUser'] ?? null);
                        Links::put(intval($this->conn->id), $host, 'pull_request', $id, $rowId, mb_substr($repo['name'] . '#' . $number, 0, 64), $repo['id'], $repo['name'] . '/' . $number);
                        $this->touch($host, 'pull_request', $id, strval($pr['updated'] ?? ''));
                        $this->counts[$isNew ? 'pr_add' : 'pr_update']++;
                    });
                    $this->written++;
                } catch (\Throwable $e) {
                    $this->failed('Git ' . $repo['name'] . ' #' . $number, $e);
                }
            }
            if (count($page) < 100) {
                return;
            }
        }
    }

    /**
     * The comments of a pull request, oldest first.
     *
     * @return array<int, array<string, mixed>>
     */
    protected function comments(string $path): array
    {
        $out = [];
        $minId = null;
        while (true) {
            $params = ['count' => 100, 'order' => 'asc'];
            if ($minId !== null) {
                $params['minId'] = $minId;
            }
            $page = (array) $this->bl->get($path, $params);
            foreach ($page as $c) {
                $out[] = (array) $c;
            }
            if (count($page) < 100) {
                return $out;
            }
            $minId = intval(((array) end($page))['id'] ?? 0) + 1;
        }
    }

    /**
     * The issue a pull request is about, as [key, address in Exment or null]; null when it names none.
     *
     * @param array<string, mixed> $pr
     * @return array{0: string, 1: string|null}|null
     */
    protected function issueLink(array $pr): ?array
    {
        $issue = (array) ($pr['issue'] ?? []);
        $key = strval($issue['issueKey'] ?? '');
        if ($key === '') {
            return null;
        }
        $link = isset($issue['id']) ? Links::find($this->bl->host(), 'issue', intval($issue['id'])) : null;

        return [$key, $link ? ($this->issueUrl)(intval($link->exment_id)) : null];
    }

    /**
     * Write a wiki row of the project, quietly.
     *
     * @param mixed $row the row there is, or null for a new one
     * @param array<string, mixed> $value
     */
    protected function save($row, array $value): int
    {
        if (!$row) {
            $row = $this->table->getValueModel();
            $row->parent_id = intval($this->conn->exment_project_id);
            $row->parent_type = strval(Pm::name('project_table'));
            $isNew = true;
        } else {
            $isNew = false;
        }
        $row->saved_notify(false);
        $row->setValue(array_intersect_key($value, $this->cols));
        $save = $isNew ? Syncer::newIssueSaver() : null;
        $save !== null ? $save($row) : $row->save();

        return intval($row->id);
    }

    protected function touch(string $host, string $kind, int $backlogId, string $version): void
    {
        $link = Links::find($host, $kind, $backlogId);
        if ($link) {
            Links::touch(intval($link->id), $version, null);
        }
    }

    protected function failed(string $what, \Throwable $e): void
    {
        $this->counts['error']++;
        $error = Secrets::scrub($e->getMessage(), [Connections::apiKey($this->conn)]);
        ($this->problem)($what . ': ' . Lang::t('problem_error') . ' ' . mb_substr($error, 0, 300));
        Log::warning('pm_backlog pull requests: ' . $what . ': ' . $error);
    }

    /**
     * The text of a repository's page.
     *
     * @param array{name: string, description: string, web_url: string, http_url: string, ssh_url: string} $repo
     */
    public static function repoContent(array $repo, ?string $target): string
    {
        $lines = [Lang::t('pr_repo_intro', ['name' => $repo['name']]), '', '| | |', '|---|---|'];
        if ($repo['description'] !== '') {
            $lines[] = static::cells(Lang::t('pr_description'), $repo['description']);
        }
        $lines[] = static::cells('Backlog', $repo['web_url']);
        foreach (array_filter([$repo['http_url'], $repo['ssh_url']]) as $url) {
            $lines[] = static::cells(Lang::t('pr_clone'), '`' . str_replace('`', '', $url) . '`');
        }
        $lines[] = static::cells(Lang::t('pr_moved_to'), $target !== null && $target !== '' ? '`' . str_replace('`', '', $target) . '`' : Lang::t('pr_not_moved'));

        return implode("\n", $lines) . "\n";
    }

    /**
     * The text of a pull request's page: a table of what it is, its description, its comments.
     *
     * @param array<string, mixed> $pr
     * @param array<int, array<string, mixed>> $comments
     * @param array{0: string, 1: string|null}|null $issue
     */
    public static function prContent(array $pr, array $comments, string $url, ?array $issue): string
    {
        $who = function ($u) {
            return strval(array_get((array) ($u ?? []), 'name', ''));
        };
        $lines = ['| | |', '|---|---|'];
        $lines[] = static::cells(Lang::t('pr_status'), strval(array_get((array) ($pr['status'] ?? []), 'name', '')));
        $lines[] = static::cells(Lang::t('pr_branches'), '`' . str_replace('`', '', strval($pr['branch'] ?? '')) . '` → `' . str_replace('`', '', strval($pr['base'] ?? '')) . '`');
        $lines[] = static::cells(Lang::t('pr_author'), $who($pr['createdUser'] ?? null));
        if (!empty($pr['assignee'])) {
            $lines[] = static::cells(Lang::t('pr_assignee'), $who($pr['assignee']));
        }
        $lines[] = static::cells(Lang::t('pr_created'), strval(Pm::localTime(isset($pr['created']) ? strval($pr['created']) : null)));
        if (!empty($pr['mergeAt'])) {
            $lines[] = static::cells(Lang::t('pr_merged'), strval(Pm::localTime(strval($pr['mergeAt']))));
        } elseif (!empty($pr['closeAt'])) {
            $lines[] = static::cells(Lang::t('pr_closed'), strval(Pm::localTime(strval($pr['closeAt']))));
        }
        if ($issue !== null) {
            $lines[] = static::cells(Lang::t('pr_issue'), $issue[1] !== null ? '[' . static::linkText($issue[0]) . '](' . $issue[1] . ')' : $issue[0]);
        }
        $lines[] = static::cells('Backlog', $url);
        $description = trim(strval($pr['description'] ?? ''));
        if ($description !== '') {
            $lines[] = '';
            $lines[] = $description;
        }
        $lines[] = '';
        $lines[] = '## ' . Lang::t('pr_comments');
        $any = false;
        foreach ($comments as $c) {
            $body = trim(strval($c['content'] ?? ''));
            $changes = [];
            foreach ((array) ($c['changeLog'] ?? []) as $ch) {
                $ch = (array) $ch;
                $changes[] = '- ' . strval($ch['field'] ?? '') . ': ' . strval($ch['originalValue'] ?? '') . ' → ' . strval($ch['newValue'] ?? '');
            }
            if ($body === '' && !$changes) {
                continue;
            }
            $any = true;
            $lines[] = '';
            $lines[] = '### ' . $who($c['createdUser'] ?? null) . '（' . strval(Pm::localTime(isset($c['created']) ? strval($c['created']) : null)) . '）';
            if ($body !== '') {
                $lines[] = '';
                $lines[] = $body;
            }
            if ($changes) {
                $lines[] = '';
                array_push($lines, ...$changes);
            }
        }
        if (!$any) {
            $lines[] = '';
            $lines[] = Lang::t('pr_no_comments');
        }

        return implode("\n", $lines) . "\n";
    }

    /** One line of a two-column table: a "|" or a line break in a cell does not break it. */
    protected static function cells(string $a, string $b): string
    {
        $esc = function (string $s) {
            return str_replace(['|', "\r\n", "\n", "\r"], ['\\|', ' ', ' ', ' '], $s);
        };

        return '| ' . $esc($a) . ' | ' . $esc($b) . ' |';
    }

    /** The text of a link: its brackets taken out. */
    protected static function linkText(string $s): string
    {
        return str_replace(['[', ']'], '', $s);
    }
}
