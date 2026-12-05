<?php

namespace App\Plugins\ExmentPMBacklog;

use Illuminate\Support\Facades\Log;

/**
 * The Backlog project's shared files into the files of the Exment project (the file server
 * workspace of ExmentPM's Files tab), in the run of a connection, after the issues and the Wiki.
 * Only while the Exment project uses Files (its switch 「ファイル」) and has a workspace; otherwise
 * nothing is asked of Backlog.
 *
 * - The files go under the folder "Backlog" of the workspace, in Backlog's folders
 *   (/Docs/2026/a.pdf -> Backlog/Docs/2026/a.pdf), so they never land on a file of the project.
 * - Backlog is the master: a file changed in Backlog becomes a new version of the same file; a
 *   file not changed since the last run is not downloaded again. The folders are listed each run.
 * - The version's comment says who put it in Backlog and when.
 * - A file bigger than 20 MB stays in Backlog (the run says so). A file that fails is counted and
 *   tried again next run. A file deleted in Backlog stays in Exment.
 */
class SharedFileImporter
{
    /** Files written in one run at most; the rest wait for the next run. */
    const MAX_FILES = 50;

    /** Files bigger than this stay in Backlog (the run log says so). */
    const MAX_FILE_BYTES = 20 * 1024 * 1024;

    /** Folders walked in one run at most (a guard against a very deep tree). */
    const MAX_FOLDERS = 500;

    /** The folder of the workspace the files go under. */
    const TOP_FOLDER = 'Backlog';

    /** @var object the connection */
    protected $conn;

    /** @var Backlog|object the client: get(), download(), host() */
    protected $bl;

    /** @var \Closure(string): void a problem line for the run */
    protected $problem;

    /** @var ProjectFiles|object|null the workspace: folder(), store() */
    protected $files;

    /** @var array<string, int> */
    public $counts = ['file_add' => 0, 'file_update' => 0, 'error' => 0];

    /**
     * @param Backlog|object $bl
     * @param ProjectFiles|object|null $files the workspace (null: the project's own)
     */
    public function __construct(object $conn, $bl, \Closure $problem, $files = null)
    {
        $this->conn = $conn;
        $this->bl = $bl;
        $this->problem = $problem;
        $this->files = $files;
    }

    /**
     * Whether the Exment project of the connection uses Files.
     */
    public static function wanted(object $conn): bool
    {
        $projects = Pm::table('project_table');
        if (!$projects) {
            return false;
        }
        $project = $projects->getValueModel()->find(intval($conn->exment_project_id));

        return $project && in_array(strval(array_get($project->value, 'use_file')), ['1', 'true'], true);
    }

    public function run(): void
    {
        $files = $this->files ?? ProjectFiles::forProject(intval($this->conn->exment_project_id));
        if (!$files) {
            ($this->problem)(Lang::t('problem_no_workspace'));
            return;
        }
        $this->files = $files;
        $host = $this->bl->host();
        $key = rawurlencode(strval($this->conn->backlog_project_key));

        $written = 0;
        $folders = 0;
        $queue = [''];
        while ($queue && $folders < static::MAX_FOLDERS) {
            $dir = array_shift($queue);
            $folders++;
            $entries = (array) $this->bl->get('projects/' . $key . '/files/metadata/' . static::encodePath($dir));
            foreach ($entries as $entry) {
                $name = strval($entry['name'] ?? '');
                if ($name === '') {
                    continue;
                }
                if (($entry['type'] ?? '') === 'directory') {
                    $queue[] = ltrim($dir . '/' . $name, '/');
                    continue;
                }
                $id = intval($entry['id'] ?? 0);
                if (!$id) {
                    continue;
                }
                $link = Links::find($host, 'file', $id);
                if ($link && static::unchanged($link, $entry)) {
                    continue;
                }
                if ($written >= static::MAX_FILES) {
                    continue;
                }
                if (intval($entry['size'] ?? 0) > static::MAX_FILE_BYTES) {
                    ($this->problem)(Lang::t('problem_file_too_big', ['key' => 'Files /' . ltrim($dir . '/', '/'), 'name' => $name]));
                    continue;
                }
                try {
                    $this->one($entry, $dir, $link, $host, $key);
                    $written++;
                } catch (BacklogException $e) {
                    if ($e->getCode() !== Backlog::TOO_BIG) {
                        $this->failed($e, $id, $dir, $name);
                        continue;
                    }
                    // bigger than Backlog said (or it said nothing)
                    ($this->problem)(Lang::t('problem_file_too_big', ['key' => 'Files /' . ltrim($dir . '/', '/'), 'name' => $name]));
                } catch (\Throwable $e) {
                    $this->failed($e, $id, $dir, $name);
                }
            }
        }
    }

    /** A file that failed: counted, said without a secret, tried again next run. */
    protected function failed(\Throwable $e, int $id, string $dir, string $name): void
    {
        $this->counts['error']++;
        $error = Secrets::scrub($e->getMessage(), [Connections::apiKey($this->conn)]);
        ($this->problem)('Files /' . ltrim($dir . '/' . $name, '/') . ': ' . Lang::t('problem_error') . ' ' . mb_substr($error, 0, 300));
        Log::warning('pm_backlog shared file ' . $id . ': ' . $error);
    }

    /**
     * @param array<string, mixed> $entry the file as the list gives it
     */
    protected function one(array $entry, string $dir, ?object $link, string $host, string $key): void
    {
        $id = intval($entry['id']);
        $bytes = $this->bl->download('projects/' . $key . '/files/' . $id, static::MAX_FILE_BYTES);
        $folder = $this->files->folder(static::folderPath($dir));
        $nodeId = $this->files->store($folder, strval($entry['name']), $bytes, static::comment($entry));
        $path = ltrim($dir . '/' . $entry['name'], '/');
        Links::put(intval($this->conn->id), $host, 'file', $id, $nodeId, mb_substr($path, 0, 64), null, $path);
        $link2 = Links::find($host, 'file', $id);
        if ($link2) {
            Links::touch(intval($link2->id), static::version($entry), null);
        }
        $this->counts[$link ? 'file_update' : 'file_add']++;
    }

    /**
     * The file has not changed in Backlog since it was written here.
     *
     * @param array<string, mixed> $entry
     */
    public static function unchanged(object $link, array $entry): bool
    {
        return strval($link->backlog_updated ?? '') !== '' && strval($link->backlog_updated) === static::version($entry);
    }

    /**
     * What tells a file's version in Backlog: its last change (or its making), and its size.
     *
     * @param array<string, mixed> $entry
     */
    public static function version(array $entry): string
    {
        return mb_substr(strval($entry['updated'] ?? $entry['created'] ?? '') . '|' . intval($entry['size'] ?? 0), 0, 32);
    }

    /** The folder of the workspace for a Backlog folder ("Docs/2026" -> "Backlog/Docs/2026"). */
    public static function folderPath(string $dir): string
    {
        $dir = trim($dir, '/');

        return static::TOP_FOLDER . ($dir === '' ? '' : '/' . $dir);
    }

    /** A Backlog folder in the URL of the list (each part encoded). */
    public static function encodePath(string $dir): string
    {
        $parts = array_filter(explode('/', trim($dir, '/')), function ($p) {
            return $p !== '';
        });

        return implode('/', array_map('rawurlencode', $parts));
    }

    /**
     * The comment of the version: who put it in Backlog and when.
     *
     * @param array<string, mixed> $entry
     */
    public static function comment(array $entry): string
    {
        $user = (array) ($entry['updatedUser'] ?? $entry['createdUser'] ?? []);
        $when = strval($entry['updated'] ?? $entry['created'] ?? '');

        return trim('Backlog: ' . strval(array_get($user, 'name', '')) . ' ' . strval(Pm::localTime($when !== '' ? $when : null)));
    }
}
