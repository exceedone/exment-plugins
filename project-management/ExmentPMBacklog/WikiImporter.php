<?php

namespace App\Plugins\ExmentPMBacklog;

use Exceedone\Exment\Enums\SystemTableName;
use Exceedone\Exment\Model\CustomTable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * The Backlog project's Wiki pages into the Wiki of the Exment project, in the run of a connection,
 * after its issues. Only while the Exment project uses the Wiki (its switch 「Wiki」); otherwise
 * nothing is asked of Backlog.
 *
 * - Backlog is the master, as for the issues: a page changed in Backlog is written again; a page
 *   not changed since the last run is not read again (one list call, then one call per changed page).
 * - A name with "/" is a page under another page ("Manual/Setup" is "Setup" under "Manual"). Its
 *   parent is the nearest page above it that Backlog has; with none, it is a top page and keeps its
 *   whole name.
 * - The text is kept as Backlog wrote it (as the issues' descriptions are). Its images
 *   (![image][name]) point at the page's attachments, which are taken as the page's documents.
 * - The tags, Backlog's URL of the page, its author and its time are kept in the page's tags and
 *   "where it came from" columns (ExmentPM schema 26), and its created and updated times are
 *   Backlog's.
 * - Saved with Exment's notifications off. A page that fails is that page's: it is counted and
 *   tried again next run.
 * - A page deleted in Backlog stays in Exment.
 */
class WikiImporter
{
    /** Pages written in one run at most; the rest wait for the next run. */
    const MAX_PAGES = 100;

    /** Files bigger than this stay in Backlog (the run log says so). */
    const MAX_FILE_BYTES = 20 * 1024 * 1024;

    /** @var object the connection */
    protected $conn;

    /** @var Backlog|object the client: get(), download(), host() */
    protected $bl;

    /** @var \Closure(string): void a problem line for the run */
    protected $problem;

    /** @var \Closure the Syncer's stamp(): created/updated times and people, straight in the table */
    protected $stamp;

    /** @var CustomTable|null */
    protected $table;

    /** @var array<string, bool> the wiki columns that exist */
    protected $cols = [];

    /** @var array<string, int> Backlog page name => Exment row id, of this run */
    protected $byName = [];

    /** @var array<int, object> the files stored for the page being written (removed if it rolls back) */
    protected $storedFiles = [];

    /** @var array<string, int> */
    public $counts = ['wiki_add' => 0, 'wiki_update' => 0, 'wiki_file' => 0, 'error' => 0];

    /**
     * @param Backlog|object $bl
     */
    public function __construct(object $conn, $bl, \Closure $problem, \Closure $stamp)
    {
        $this->conn = $conn;
        $this->bl = $bl;
        $this->problem = $problem;
        $this->stamp = $stamp;
    }

    /**
     * Whether the Exment project of the connection uses the Wiki.
     */
    public static function wanted(object $conn): bool
    {
        $projects = Pm::table('project_table');
        if (!$projects || !Pm::table('wiki_table')) {
            return false;
        }
        $project = $projects->getValueModel()->find(intval($conn->exment_project_id));
        if (!$project) {
            return false;
        }

        return in_array(strval(array_get($project->value, 'use_wiki')), ['1', 'true'], true);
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
        $host = $this->bl->host();
        $map = Connections::mapping($this->conn);
        $pages = (array) $this->bl->get('wikis', ['projectIdOrKey' => $map['backlog_project_id'] ?? $this->conn->backlog_project_key]);
        // a parent before its children ("A" before "A/B")
        usort($pages, function ($a, $b) {
            return strcmp(strval($a['name'] ?? ''), strval($b['name'] ?? ''));
        });

        $listed = [];
        foreach ($pages as $page) {
            $listed[strval($page['name'] ?? '')] = true;
        }

        $written = 0;
        foreach ($pages as $page) {
            $id = intval($page['id'] ?? 0);
            $name = strval($page['name'] ?? '');
            if (!$id || $name === '') {
                continue;
            }
            $link = Links::find($host, 'wiki', $id);
            if ($link && static::unchanged($link, $page)) {
                $this->byName[$name] = intval($link->exment_id);
                continue;
            }
            if ($written >= static::MAX_PAGES) {
                // the next run goes on; a parent written later is found by its name then
                continue;
            }
            // its parent in Backlog not written yet (it failed, or waits for the next run): the page
            // waits too, so it is never written without its parent
            $up = static::listedParent($name, $listed);
            if ($up !== null && !isset($this->byName[$up])) {
                continue;
            }
            $this->storedFiles = [];
            try {
                DB::transaction(function () use ($page, $link, $host) {
                    $this->one($page, $link, $host);
                });
                $written++;
            } catch (\Throwable $e) {
                $this->removeStoredFiles();
                $this->counts['error']++;
                $error = Secrets::scrub($e->getMessage(), [Connections::apiKey($this->conn)]);
                ($this->problem)('Wiki ' . $name . ': ' . Lang::t('problem_error') . ' ' . mb_substr($error, 0, 300));
                Log::warning('pm_backlog wiki ' . $id . ': ' . $error);
            }
        }
    }

    /**
     * The nearest page above a page that Backlog has, by name.
     *
     * @param array<string, bool> $listed the names of the pages of the list
     */
    public static function listedParent(string $name, array $listed): ?string
    {
        $parts = explode('/', $name);
        while (count($parts) > 1) {
            array_pop($parts);
            $up = implode('/', $parts);
            if (isset($listed[$up])) {
                return $up;
            }
        }

        return null;
    }

    /** The files stored for a page whose rows rolled back: not left behind. */
    protected function removeStoredFiles(): void
    {
        foreach ($this->storedFiles as $file) {
            try {
                \Exceedone\Exment\Model\File::deleteFileInfo($file);
            } catch (\Throwable $e) {
                Log::warning('pm_backlog wiki: a stored file could not be removed: ' . $e->getMessage());
            }
        }
        $this->storedFiles = [];
    }

    /**
     * The page has not changed in Backlog since it was written here.
     *
     * @param array<string, mixed> $page
     */
    public static function unchanged(object $link, array $page): bool
    {
        return strval($link->backlog_updated ?? '') !== '' && strval($link->backlog_updated) === strval($page['updated'] ?? '');
    }

    /**
     * @param array<string, mixed> $summary the page as the list gives it (no text)
     */
    protected function one(array $summary, ?object $link, string $host): void
    {
        $id = intval($summary['id']);
        $wiki = (array) $this->bl->get('wikis/' . $id);
        $name = strval($wiki['name'] ?? $summary['name']);
        [$parentName, $parentId] = static::parentOf($name, $this->byName);

        $row = $link ? $this->table->getValueModel()->find(intval($link->exment_id)) : null;
        $isNew = !$row;
        if ($isNew) {
            $row = $this->table->getValueModel();
            $row->parent_id = intval($this->conn->exment_project_id);
            $row->parent_type = strval(Pm::name('project_table'));
        }
        $value = array_intersect_key(
            static::mapWiki($wiki, $parentName, $parentId, $this->pageUrl($id)),
            $this->cols
        );
        $row->saved_notify(false);
        $row->setValue($value);
        $save = $isNew ? Syncer::newIssueSaver() : null;
        $save !== null ? $save($row) : $row->save();

        $rowId = intval($row->id);
        Links::put(intval($this->conn->id), $host, 'wiki', $id, $rowId, mb_substr($name, 0, 64), null, $name);
        $this->byName[$name] = $rowId;

        // files first, so the images the text points at have somewhere to point
        $this->attachments($wiki, $rowId, $host);
        $images = new ImageLinks($this->table, $rowId);
        $content = strval($value['content'] ?? '');
        $fixed = $images->replace($content);
        if ($fixed !== $content) {
            $row->saved_notify(false);
            $row->setValue(['content' => $fixed])->save();
        }
        ($this->stamp)($this->table, $rowId, $wiki['created'] ?? null, $wiki['updated'] ?? null, $wiki['createdUser'] ?? null, $wiki['updatedUser'] ?? null);
        $link = Links::find($host, 'wiki', $id);
        if ($link) {
            Links::touch(intval($link->id), strval($wiki['updated'] ?? $summary['updated'] ?? ''), null);
        }
        $this->counts[$isNew ? 'wiki_add' : 'wiki_update']++;
    }

    /**
     * The parent of a page by its name: the nearest page above it written in this run (or before),
     * and the name of that page.
     *
     * @param array<string, int> $byName
     * @return array{0: string|null, 1: int|null} [parent page name, Exment row id]
     */
    public static function parentOf(string $name, array $byName): array
    {
        $parts = explode('/', $name);
        while (count($parts) > 1) {
            array_pop($parts);
            $up = implode('/', $parts);
            if (isset($byName[$up])) {
                return [$up, $byName[$up]];
            }
        }

        return [null, null];
    }

    /**
     * A Backlog Wiki page as the value of an ExmentPM wiki row.
     *
     * @param array<string, mixed> $wiki the page (GET wikis/:id)
     * @return array<string, mixed>
     */
    public static function mapWiki(array $wiki, ?string $parentName, ?int $parentId, string $url): array
    {
        $name = strval($wiki['name'] ?? '');
        $title = $parentName !== null && str_starts_with($name, $parentName . '/') ? substr($name, strlen($parentName) + 1) : $name;
        $tags = [];
        foreach ((array) ($wiki['tags'] ?? []) as $tag) {
            $t = trim(strval(is_array($tag) ? ($tag['name'] ?? '') : $tag));
            if ($t !== '') {
                $tags[] = $t;
            }
        }
        $value = [
            'title' => $title,
            'content' => strval($wiki['content'] ?? ''),
            'parent_page' => $parentId,
            'tags' => implode(', ', $tags),
            'source_url' => $url,
            'source_created_by' => strval(array_get((array) ($wiki['createdUser'] ?? []), 'name', '')),
            'source_created_at' => Pm::localTime(isset($wiki['created']) ? strval($wiki['created']) : null),
        ];

        return $value;
    }

    /** Backlog's page of a Wiki page. */
    protected function pageUrl(int $id): string
    {
        return 'https://' . $this->bl->host() . '/alias/wiki/' . $id;
    }

    /**
     * The page's attachments not taken yet, as Exment documents of the page, saved quietly.
     *
     * @param array<string, mixed> $wiki
     */
    protected function attachments(array $wiki, int $rowId, string $host): void
    {
        $docTable = CustomTable::getEloquent(SystemTableName::DOCUMENT);
        foreach ((array) ($wiki['attachments'] ?? []) as $a) {
            $aid = intval($a['id'] ?? 0);
            if (!$aid || Links::find($host, 'wiki_file', $aid)) {
                continue;
            }
            $name = strval($a['name'] ?? ('attachment-' . $aid));
            if (intval($a['size'] ?? 0) > static::MAX_FILE_BYTES) {
                ($this->problem)(Lang::t('problem_file_too_big', ['key' => 'Wiki ' . strval($wiki['name'] ?? ''), 'name' => $name]));
                continue;
            }
            try {
                $bytes = $this->bl->download('wikis/' . intval($wiki['id']) . '/attachments/' . $aid, static::MAX_FILE_BYTES);
            } catch (BacklogException $e) {
                if ($e->getCode() !== Backlog::TOO_BIG) {
                    throw $e;
                }
                // bigger than Backlog said (or it said nothing)
                ($this->problem)(Lang::t('problem_file_too_big', ['key' => 'Wiki ' . strval($wiki['name'] ?? ''), 'name' => $name]));
                continue;
            }
            $file = \Exceedone\Exment\Model\File::storeAs(
                \Exceedone\Exment\Enums\FileType::CUSTOM_VALUE_DOCUMENT, $bytes, $this->table->table_name, $name
            );
            $this->storedFiles[] = $file;
            $file->saveCustomValue($rowId, null, $this->table);
            $doc = $docTable->getValueModel();
            $doc->saved_notify(false);
            $doc->parent_id = $rowId;
            $doc->parent_type = $this->table->table_name;
            $doc->setValue(['file_uuid' => $file->uuid, 'document_name' => $name]);
            $doc->save();
            ($this->stamp)($docTable, intval($doc->id), $a['created'] ?? null, $a['created'] ?? null, $a['createdUser'] ?? null, $a['createdUser'] ?? null);
            Links::put(intval($this->conn->id), $host, 'wiki_file', $aid, intval($doc->id), mb_substr($name, 0, 64), intval($wiki['id']));
            $this->counts['wiki_file']++;
        }
    }
}
