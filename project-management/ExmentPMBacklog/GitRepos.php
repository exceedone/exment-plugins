<?php

namespace App\Plugins\ExmentPMBacklog;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * The Git repositories of the Backlog project, and how to move each to another Git service.
 *
 * Exment keeps no code: a person moves a repository with git (clone --mirror, push --mirror), and the
 * page of the connection shows the repositories, the commands and where each one went. Where it went is
 * not known to Backlog: a person enters it (the column git_moves of the connection). ExmentPM's own
 * repository of the project, when it has one, is offered as a suggestion.
 */
class GitRepos
{
    /** A name of a repository in Backlog. */
    const NAME = '/\A[A-Za-z0-9][A-Za-z0-9._-]{0,99}\z/';

    /**
     * The repositories of a Backlog project, read from Backlog.
     *
     * @param Backlog|object $bl the client: get(), base()
     * @return array<int, array{id: int, name: string, description: string, web_url: string, http_url: string, ssh_url: string, pushed_at: string, updated: string}>
     */
    public static function list($bl, string $projectKey): array
    {
        $out = [];
        foreach ((array) $bl->get('projects/' . rawurlencode($projectKey) . '/git/repositories') as $r) {
            $r = (array) $r;
            $name = strval($r['name'] ?? '');
            if (!preg_match(static::NAME, $name)) {
                continue;
            }
            $out[] = [
                'id' => intval($r['id'] ?? 0),
                'name' => $name,
                'description' => strval($r['description'] ?? ''),
                'web_url' => $bl->base() . '/git/' . rawurlencode($projectKey) . '/' . rawurlencode($name),
                'http_url' => strval($r['httpUrl'] ?? ''),
                'ssh_url' => strval($r['sshUrl'] ?? ''),
                'pushed_at' => strval($r['pushedAt'] ?? ''),
                'updated' => strval($r['updated'] ?? ''),
            ];
        }
        usort($out, function ($a, $b) {
            return strcmp($a['name'], $b['name']);
        });

        return $out;
    }

    /**
     * An address a repository was moved to, as entered, or null when it is not one.
     *
     * Allowed: https://host/path, ssh://host/path, user@host:path (the short form of ssh).
     * Never a password or a token in it (https://user:token@host/...): the page shows it to every
     * administrator, and it is written into the table of the old and new addresses.
     */
    public static function cleanTarget(string $url): ?string
    {
        $url = trim($url);
        if ($url === '' || strlen($url) > 500 || preg_match('/[\s"\'`\\\\<>]/', $url)) {
            return null;
        }
        if (preg_match('#\A(https|ssh)://([^/?\#]+)/[^?\#]+\z#i', $url, $m)) {
            $authority = $m[2];
            $at = strrpos($authority, '@');
            if ($at !== false) {
                // a user name may be there (ssh://git@host/...), a password or a token may not
                if (strtolower($m[1]) === 'https' || strpos(substr($authority, 0, $at), ':') !== false) {
                    return null;
                }
            }

            return $url;
        }
        if (preg_match('#\A[A-Za-z0-9._-]+@[A-Za-z0-9.-]+:(?!//)[^:]+\z#', $url)) {
            return $url;
        }

        return null;
    }

    /**
     * Where the repositories went, name => address.
     *
     * @return array<string, string>
     */
    public static function moves(object $conn): array
    {
        $m = json_decode(strval($conn->git_moves ?? ''), true);
        $out = [];
        foreach (is_array($m) ? $m : [] as $name => $url) {
            if (is_string($url) && preg_match(static::NAME, strval($name)) && static::cleanTarget($url) !== null) {
                $out[strval($name)] = $url;
            }
        }

        return $out;
    }

    /**
     * The moves after a form: the names in it replace what is stored (an empty address forgets the
     * name), the others are kept.
     *
     * @param array<string, string> $stored
     * @param array<mixed, mixed> $in name => address, as posted
     * @return array{moves: array<string, string>, bad: array<int, string>} the names whose address is not one
     */
    public static function merge(array $stored, array $in): array
    {
        $bad = [];
        foreach ($in as $name => $url) {
            $name = strval($name);
            if (!preg_match(static::NAME, $name)) {
                continue;
            }
            $url = is_scalar($url) ? trim(strval($url)) : '';
            if ($url === '') {
                unset($stored[$name]);
                continue;
            }
            $clean = static::cleanTarget($url);
            if ($clean === null) {
                $bad[] = $name;
                continue;
            }
            $stored[$name] = $clean;
        }
        ksort($stored);

        return ['moves' => $stored, 'bad' => $bad];
    }

    /** @param array<string, string> $moves */
    public static function saveMoves(int $connectionId, array $moves): void
    {
        Connections::patch($connectionId, ['git_moves' => empty($moves) ? null : json_encode($moves, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE)]);
    }

    /**
     * The address of ExmentPM's repository of the Exment project, as a suggestion; null when there is
     * none (no repository asked for, not made yet, or ExmentPM older than its Git).
     */
    public static function suggestion(int $exmentProjectId): ?string
    {
        try {
            if ($exmentProjectId <= 0 || !Schema::hasTable('pm_portal_git_repos')) {
                return null;
            }
            $url = DB::table('pm_portal_git_repos')->where('project_id', $exmentProjectId)->value('remote_url');
        } catch (\Throwable $e) {
            return null;
        }

        return is_string($url) ? static::cleanTarget($url) : null;
    }

    /**
     * The commands that move one repository with its whole history (branches, tags), in order.
     * With no address yet, the place of it is written as <new-repository-url>.
     *
     * @param array{name: string, http_url: string, ssh_url?: string} $repo
     * @return array<int, string>
     */
    public static function commands(array $repo, ?string $target, bool $lfs = false): array
    {
        $dir = $repo['name'] . '.git';
        $lines = [
            'git clone --mirror ' . static::arg($repo['http_url']) . ' ' . static::arg($dir),
            'cd ' . static::arg($dir),
        ];
        if ($lfs) {
            $lines[] = 'git lfs fetch --all';
        }
        $to = $target !== null && $target !== '' ? static::arg($target) : '<new-repository-url>';
        $lines[] = 'git push --mirror ' . $to;
        if ($lfs) {
            $lines[] = 'git lfs push --all ' . $to;
        }

        return $lines;
    }

    /**
     * The command a developer runs in a copy of the repository they already have.
     */
    public static function remoteCommand(?string $target): string
    {
        return 'git remote set-url origin ' . ($target !== null && $target !== '' ? static::arg($target) : '<new-repository-url>');
    }

    /** One argument of a shell command: as is when nothing in it is special, else in single quotes. */
    public static function arg(string $s): string
    {
        if ($s !== '' && preg_match('#\A[A-Za-z0-9@%+=:,./_~-]+\z#', $s)) {
            return $s;
        }

        return "'" . str_replace("'", "'\\''", $s) . "'";
    }
}
