<?php

namespace App\Plugins\ExmentPMBacklog;

use Illuminate\Support\Facades\DB;

/**
 * The table of the old and new addresses of a connection: each Backlog issue, Wiki page and shared
 * file taken, with its address in Backlog and its address in Exment. After a move to Exment, the
 * links written to Backlog (in mails, documents, chats, other systems) can be put right with it.
 *
 * - Issues: `https://<space>/view/<KEY>` -> the issue in its project (`#issue-<KEY>`).
 * - Wiki pages: `https://<space>/alias/wiki/<id>` and `https://<space>/wiki/<PROJECT>/<name>` -> the
 *   page in its project (`#wiki-<id>`).
 * - Shared files: `https://<space>/file/<PROJECT>/<path>` -> the file in the file server.
 * - Git repositories: the page and the two clone addresses (https, ssh) in Backlog -> where the
 *   repository was moved to (GitRepos; empty until it is entered), and two rule lines, commits and
 *   files: `…/commit/*` -> the same commit in the new repository (* is kept as it is).
 * - Pull requests: `https://<space>/git/<PROJECT>/<repo>/pullRequests/<n>` -> its page in the Wiki.
 *
 * One line per old address. A row deleted in Exment since, or a Wiki page or file taken before its
 * whole name was kept, has what can be told; the new address is empty when the row is gone.
 */
class UrlMap
{
    /** The kinds of links in the table, and the word in its first column. */
    const KINDS = ['issue' => 'issue', 'wiki' => 'wiki', 'file' => 'file', 'pull_request' => 'pr'];

    /** The link of a Git repository: its lines are made by gitRows(). */
    const GIT_REPO = 'git_repo';

    /**
     * The lines of the table.
     *
     * @param \Closure(string, int): ?string $newUrl the address in Exment of a row (kind, Exment id)
     * @return array<int, array{0: string, 1: string, 2: string, 3: string}> [kind, old address, new address, Backlog key or path]
     */
    public static function rows(object $conn, \Closure $newUrl): array
    {
        $base = rtrim(trim(strval($conn->space_url)), '/');
        $project = strtoupper(strval($conn->backlog_project_key));
        $links = DB::table(Links::TABLE)
            ->where('connection_id', intval($conn->id))
            ->whereIn('kind', array_merge(array_keys(static::KINDS), [static::GIT_REPO]))
            ->orderBy('kind')->orderBy('backlog_id')
            ->get();
        $moves = GitRepos::moves($conn);

        $rows = [];
        foreach ($links as $link) {
            if ($link->kind === static::GIT_REPO) {
                $name = strval($link->backlog_path ?? '') !== '' ? strval($link->backlog_path) : strval($link->backlog_key ?? '');
                if ($name !== '') {
                    array_push($rows, ...static::gitRows($base, $project, $name, $moves[$name] ?? null));
                }
                continue;
            }
            $new = strval($newUrl(strval($link->kind), intval($link->exment_id)) ?? '');
            foreach (static::oldUrls($base, $project, $link) as $old) {
                $rows[] = [static::KINDS[$link->kind], $old, $new, strval($link->backlog_path ?? '') !== '' ? strval($link->backlog_path) : strval($link->backlog_key ?? '')];
            }
        }

        return $rows;
    }

    /**
     * The addresses of a link in Backlog.
     *
     * @return array<int, string>
     */
    public static function oldUrls(string $base, string $project, object $link): array
    {
        $key = strval($link->backlog_key ?? '');
        $path = strval($link->backlog_path ?? '');
        switch (strval($link->kind)) {
            case 'issue':
                return $key !== '' ? [$base . '/view/' . rawurlencode($key)] : [];
            case 'wiki':
                $urls = [$base . '/alias/wiki/' . intval($link->backlog_id)];
                if ($path !== '') {
                    $urls[] = $base . '/wiki/' . rawurlencode($project) . '/' . static::encodePath($path);
                }
                return $urls;
            case 'file':
                return $path !== '' ? [$base . '/file/' . rawurlencode($project) . '/' . static::encodePath($path)] : [];
            case 'pull_request':
                // the path is <repository>/<number>
                if (!preg_match('#\A([^/]+)/(\d+)\z#', $path, $m)) {
                    return [];
                }
                return [$base . '/git/' . rawurlencode($project) . '/' . rawurlencode($m[1]) . '/pullRequests/' . $m[2]];
        }

        return [];
    }

    /** Each part of a path encoded, the "/" kept. */
    public static function encodePath(string $path): string
    {
        return implode('/', array_map('rawurlencode', explode('/', trim($path, '/'))));
    }

    /**
     * The address in Exment of a row: ExmentPM's address of the issue or the Wiki page in its project,
     * and the file server's page of a file. Null when the row is gone.
     */
    public static function exmentUrl(string $kind, int $exmentId, ?int $workspaceId): ?string
    {
        if ($kind === 'file') {
            return $workspaceId ? admin_urls('file_server', $workspaceId, 'nodes', $exmentId) : null;
        }
        // a pull request is kept as a Wiki page
        $table = Pm::table(in_array($kind, ['wiki', 'pull_request'], true) ? 'wiki_table' : 'issue_table');
        $row = $table ? $table->getValueModel()->newQueryWithoutScopes()->find($exmentId) : null;
        $def = 'App\\Plugins\\ExmentPM\\PortalDefinition';
        if (!$row || !class_exists($def)) {
            return null;
        }

        return $def::portalRecordUrl($row);
    }

    /**
     * The lines of a Git repository: its page and its clone addresses in Backlog, and the rules for its
     * commits and files, each with the address where it was moved to (empty while none is entered).
     *
     * @return array<int, array{0: string, 1: string, 2: string, 3: string}>
     */
    public static function gitRows(string $base, string $project, string $name, ?string $target): array
    {
        $web = $base . '/git/' . rawurlencode($project) . '/' . rawurlencode($name);
        $host = strtolower(strval(parse_url($base, PHP_URL_HOST)));
        $dot = strpos($host, '.');
        // Backlog's ssh address: <space>@<space>.git.<domain>:/<PROJECT>/<repo>.git
        $ssh = $dot !== false ? substr($host, 0, $dot) . '@' . substr($host, 0, $dot) . '.git' . substr($host, $dot) . ':/' . $project . '/' . $name . '.git' : null;
        $to = $target !== null ? static::targetForms($target) : null;
        $rule = $name . ' (rule: * is kept)';
        $rows = [
            ['repo', $web, $to['web'] ?? '', $name],
            ['clone', $web . '.git', $to['https'] ?? '', $name],
        ];
        if ($ssh !== null) {
            $rows[] = ['clone', $ssh, $to['ssh'] ?? '', $name];
        }
        $rows[] = ['commit', $web . '/commit/*', $to ? $to['web'] . $to['commit'] . '/*' : '', $rule];
        $rows[] = ['git_file', $web . '/blob/*', $to ? $to['web'] . $to['blob'] . '/*' : '', $rule];

        return $rows;
    }

    /**
     * The forms of the address a repository was moved to: its page, its https and ssh clone addresses,
     * and how that service writes a commit and a file (GitHub, GitLab, else Gitea / Forgejo).
     *
     * @return array{web: string, https: string, ssh: string, commit: string, blob: string}|null
     */
    public static function targetForms(string $target): ?array
    {
        if (preg_match('#\Ahttps://([^/]+)/(.+?)(\.git)?/?\z#i', $target, $m)) {
            [$host, $path, $ssh] = [$m[1], $m[2], null];
        } elseif (preg_match('#\Assh://(?:[^@/]+@)?([^/:]+)(?::\d+)?/(.+?)(\.git)?/?\z#i', $target, $m)) {
            [$host, $path, $ssh] = [$m[1], $m[2], $target];
        } elseif (preg_match('#\A[^@]+@([^:]+):/?(.+?)(\.git)?/?\z#', $target, $m)) {
            [$host, $path, $ssh] = [$m[1], $m[2], $target];
        } else {
            return null;
        }
        $host = strtolower($host);
        $web = 'https://' . $host . '/' . $path;
        if (strpos($host, 'gitlab') !== false) {
            $commit = '/-/commit';
            $blob = '/-/blob';
        } elseif (strpos($host, 'github') !== false) {
            $commit = '/commit';
            $blob = '/blob';
        } else {
            $commit = '/commit';
            $blob = '/src/branch';
        }

        return ['web' => $web, 'https' => $web . '.git', 'ssh' => $ssh ?? 'git@' . $host . ':' . $path . '.git', 'commit' => $commit, 'blob' => $blob];
    }

    /**
     * The table as CSV (UTF-8 with its mark, so a spreadsheet reads the Japanese).
     *
     * @param array<int, array<int, string>> $rows
     */
    public static function csv(array $rows): string
    {
        $out = fopen('php://temp', 'r+');
        if ($out === false) {
            return '';
        }
        fwrite($out, "\xEF\xBB\xBF");
        fputcsv($out, ['kind', 'backlog_url', 'new_url', 'backlog_key_or_path'], ',', '"', '');
        foreach ($rows as $row) {
            // a cell that a spreadsheet would read as a formula is written as text (also after a tab
            // or a carriage return, which a spreadsheet may skip)
            $row = array_map(function ($cell) {
                return preg_match('/^[=+\-@\t\r]/', $cell) ? "'" . $cell : $cell;
            }, $row);
            fputcsv($out, $row, ',', '"', '');
        }
        rewind($out);
        $csv = strval(stream_get_contents($out));
        fclose($out);

        return $csv;
    }
}
