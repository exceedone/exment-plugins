<?php

namespace App\Plugins\ExmentPMBacklog;

use Carbon\Carbon;
use Exceedone\Exment\Enums\SystemTableName;
use Exceedone\Exment\Model\CustomTable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;

/**
 * One run of one connection: the Backlog issues changed since the last run,
 * and their new comments, into the Exment project. Backlog is the master;
 * an issue changed in Exment is overwritten by Backlog's text.
 *
 * - Written from inside Exment, with Exment's notifications off: a run of a
 *   thousand issues must not ring a thousand bells or send the mails.
 * - Created and updated times are Backlog's, so the project's lists and
 *   ExmentPM's archive see the issue's own age, not the import's.
 * - An assignee with no user here is kept by name (source_assignees).
 * - A failure on one issue is that issue's: it is counted, logged, and tried
 *   again next run; the cursor never passes it.
 */
class Syncer
{
    /** Issues one run takes at most; the rest wait for the next run. */
    const DEFAULT_LIMIT = 300;

    /** Problem lines kept per run. */
    const MAX_PROBLEMS = 200;

    /** Backlog changeLog field -> the words on the screen. */
    const FIELD_LABELS = [
        'summary' => '件名', 'description' => '詳細', 'status' => '状態', 'assigner' => '担当者',
        'issueType' => '種別', 'priority' => '優先度', 'component' => 'カテゴリー', 'milestone' => 'マイルストーン',
        'version' => '発生バージョン', 'resolution' => '完了理由', 'startDate' => '開始日', 'limitDate' => '期限日',
        'estimatedHours' => '予定時間', 'actualHours' => '実績時間', 'parentIssue' => '親課題',
    ];

    /** Fields whose change is noted, not copied. */
    const LONG_FIELDS = ['description'];

    /** @var object */
    protected $conn;

    /** @var Backlog */
    protected $bl;

    /** @var array<string, mixed> */
    protected $map;

    /** @var array<int, string> */
    protected $problems = [];

    /** @var array<string, int> */
    protected $counts = ['add' => 0, 'update' => 0, 'skip' => 0, 'comment' => 0, 'error' => 0];

    /** @var array<string, bool> issue columns that exist */
    protected $cols = [];

    /** @var \Exceedone\Exment\Model\CustomTable */
    protected $issueTable;

    /** @var array<string, array<string, mixed>> Backlog custom field id => ExmentPM attribute */
    protected $attrMap = [];

    public function __construct(object $conn)
    {
        $this->conn = $conn;
        $this->bl = Connections::client($conn);
        $this->map = Connections::mapping($conn);
    }

    /**
     * Run it, holding the connection's lock, and write the run log.
     *
     * @return array{status: string, counts: array<string, int>, problems: array<int, string>, message: string}
     */
    public static function runConnection(object $conn, string $trigger, int $limit = self::DEFAULT_LIMIT): array
    {
        $id = intval($conn->id);
        if (!Connections::lock($id)) {
            return ['status' => 'skipped', 'counts' => [], 'problems' => [], 'message' => Lang::t('run_locked')];
        }
        $runId = DB::table('pmbl_runs')->insertGetId([
            'connection_id' => $id, 'trigger' => $trigger, 'started_at' => Carbon::now(), 'status' => 'running',
        ]);
        $status = 'failed';
        $message = '';
        $self = null;
        try {
            // A command has no middleware to bind parent_type to a class.
            \Exceedone\Exment\Middleware\Morph::defineMorphMap();
            $self = new self($conn);
            $self->run($limit);
            $status = $self->counts['error'] > 0 ? 'partial' : 'ok';
        } catch (\Throwable $e) {
            // never a secret in the run, the log, the output or the notice
            $message = mb_substr(Secrets::scrub($e->getMessage(), [Connections::apiKey($conn)]), 0, 1000);
            Log::error('pm_backlog connection ' . $id . ' failed: ' . get_class($e) . ': ' . $message);
        } finally {
            $counts = $self ? $self->counts : [];
            $problems = $self ? array_slice($self->problems, 0, static::MAX_PROBLEMS) : [];
            if ($self) {
                $counts['calls'] = $self->bl->calls;
            }
            DB::table('pmbl_runs')->where('id', $runId)->update([
                'finished_at' => Carbon::now(),
                'status' => $status,
                'counts' => json_encode($counts),
                'problems' => json_encode($problems, JSON_UNESCAPED_UNICODE),
                'message' => $message,
            ]);
            $fails = $status === 'failed' ? intval($conn->fail_count) + 1 : 0;
            // Failing again and again: wait longer each time, up to a day.
            $wait = intval($conn->interval_minutes) * (2 ** min($fails, 5));
            Connections::patch($id, [
                'last_run_at' => Carbon::now(),
                'next_run_at' => Carbon::now()->addMinutes(min($wait, 1440)),
                'fail_count' => $fails,
                'locked_until' => null,
            ]);
            Notices::afterRun($conn, intval($conn->fail_count), $fails, $message, Connections::settingsUrl($id));
            // Keep the last 200 runs of a connection.
            $keep = DB::table('pmbl_runs')->where('connection_id', $id)->orderByDesc('id')->skip(200)->take(1)->value('id');
            if ($keep) {
                DB::table('pmbl_runs')->where('connection_id', $id)->where('id', '<=', $keep)->delete();
            }
        }

        return ['status' => $status, 'counts' => $self ? $counts : [], 'problems' => $problems, 'message' => $message];
    }

    /**
     * The mapping and the issue table of ExmentPM, before any issue is written.
     */
    public function prepare(): void
    {
        if (empty($this->map['backlog_project_id'])) {
            throw new \RuntimeException(Lang::t('error_no_mapping'));
        }
        $this->issueTable = Pm::table('issue_table');
        if (!$this->issueTable) {
            throw new \RuntimeException(Lang::t('error_no_pm'));
        }
        foreach ($this->issueTable->custom_columns as $c) {
            $this->cols[$c->column_name] = true;
        }
        $this->prepareAttributes();
    }

    /**
     * The Backlog project's custom fields as the Exment project's custom attributes,
     * and the project's switch 「カスタム属性」 on. Once a run. A failure costs the attributes of
     * this run, never the run: the fields' text (custom_fields) is still written.
     */
    protected function prepareAttributes(): void
    {
        $this->attrMap = [];
        if (!Attributes::available($this->cols)) {
            return;
        }
        $pid = intval($this->conn->exment_project_id);
        try {
            $fields = $this->bl->get('projects/' . intval($this->map['backlog_project_id']) . '/customFields');
            $this->attrMap = Attributes::sync($pid, is_array($fields) ? $fields : [], 0, function ($line) {
                $this->problem($line);
            });
            if (!empty($this->attrMap)) {
                $this->attributesOn($pid);
            }
        } catch (\Throwable $e) {
            $this->attrMap = [];
            $this->problem(Lang::t('problem_attr_fields', ['reason' => mb_substr(Secrets::scrub($e->getMessage(), [Connections::apiKey($this->conn)]), 0, 200)]));
        }
    }

    /** The project's switch 「カスタム属性」, on. */
    protected function attributesOn(int $projectId): void
    {
        $projects = Pm::table('project_table');
        if (!$projects || \Exceedone\Exment\Model\CustomColumn::getEloquent(Attributes::SWITCH, $projects) === null) {
            return;
        }
        $project = $projects->getValueModel($projectId);
        if (!$project || boolval(intval(array_get((array) $project->value, Attributes::SWITCH, 0)))) {
            return;
        }
        $this->saveQuietly($project, [Attributes::SWITCH => '1']);
    }

    /**
     * The issues changed since the cursor and not taken yet, at most $limit: [the issues, the
     * newest updated of them (the cursor when none), whether none is left].
     *
     * @return array{0: array<int, array<string, mixed>>, 1: string|null, 2: bool}
     */
    public function changed(?string $cursor, int $limit): array
    {
        $host = $this->bl->host();
        $todo = [];
        $left = false;
        foreach ($this->bl->issues(intval($this->map['backlog_project_id']), $cursor) as $issue) {
            // Backlog filters by day only; the same day's earlier changes come again.
            $link = Links::find($host, 'issue', intval($issue['id']));
            if ($link && $link->backlog_updated === $issue['updated']) {
                $this->counts['skip']++;
                continue;
            }
            if (count($todo) >= $limit) {
                $left = true;
                break;
            }
            $todo[] = $issue;
        }
        $newest = $cursor;
        foreach ($todo as $issue) {
            $newest = max(strval($newest), strval($issue['updated']));
        }
        return [$todo, $newest, !$left];
    }

    /**
     * Write one issue (the data sync of Exment 7.3, ExmentPMBacklog\BacklogConnector): 'add' or
     * 'update', the Exment id, and the parent it waits for (its Backlog id, 0: none).
     *
     * @param array<string, mixed> $issue
     * @return array{kind: string, id: int, parent: int}
     */
    public function writeOne(array $issue): array
    {
        $host = $this->bl->host();
        $before = $this->counts['add'];
        $needParent = [];
        DB::transaction(function () use ($issue, $host, &$needParent) {
            $this->one($issue, $host, $needParent);
        });
        $link = Links::find($host, 'issue', intval($issue['id']));
        return [
            'kind' => $this->counts['add'] > $before ? 'add' : 'update',
            'id' => $link ? intval($link->exment_id) : 0,
            'parent' => intval($needParent[intval($issue['id'])] ?? 0),
        ];
    }

    /**
     * The problems noted so far (and forget them).
     *
     * @return array<int, string>
     */
    public function takeProblems(): array
    {
        $problems = $this->problems;
        $this->problems = [];
        return $problems;
    }

    public function run(int $limit): void
    {
        $this->prepare();

        $cursor = $this->conn->cursor_updated ?: null;
        $host = $this->bl->host();
        [$todo] = $this->changed($cursor, $limit);

        $failed = [];
        $newest = $cursor;
        $needParent = [];
        foreach ($todo as $issue) {
            try {
                DB::transaction(function () use ($issue, $host, &$needParent) {
                    $this->one($issue, $host, $needParent);
                });
                $newest = max(strval($newest), strval($issue['updated']));
            } catch (\Throwable $e) {
                $this->counts['error']++;
                $failed[] = strval($issue['updated']);
                $error = Secrets::scrub($e->getMessage(), [Connections::apiKey($this->conn)]);
                $this->problem($issue['issueKey'] . ': ' . Lang::t('problem_error') . ' ' . mb_substr($error, 0, 300));
                Log::warning('pm_backlog ' . $issue['issueKey'] . ': ' . $error);
            }
        }

        // The cursor never passes an issue that failed: next run takes it again.
        if ($failed) {
            $newest = min(array_merge($failed, $cursor ? [$cursor] : []));
        }
        Connections::patch(intval($this->conn->id), ['cursor_updated' => $newest]);

        $this->resolveParents($needParent);

        // Once a day: the issues gone from this Backlog project. Only after a
        // run that took everything, so a half-done first import is not
        // mistaken for deletions.
        $this->dailyCheck(!$failed && count($todo) < $limit);

        $this->wiki();
        $this->pullRequests();
        $this->sharedFiles();
    }

    /**
     * The pull requests of the Backlog project's Git repositories, kept in the Wiki, while the
     * Exment project uses the Wiki. A failure here is a problem of the run, never the run.
     */
    protected function pullRequests(): void
    {
        try {
            if (!WikiImporter::wanted($this->conn)) {
                return;
            }
            static::ensureExmentPM();
            $importer = new PullRequestImporter(
                $this->conn,
                $this->bl,
                function (string $line) {
                    $this->problem($line);
                },
                function (...$args) {
                    $this->stamp(...$args);
                },
                function (int $exmentId) {
                    return UrlMap::exmentUrl('issue', $exmentId, null);
                }
            );
            $importer->run();
            foreach ($importer->counts as $key => $n) {
                $this->counts[$key] = ($this->counts[$key] ?? 0) + $n;
            }
        } catch (\Throwable $e) {
            $this->counts['error']++;
            $error = Secrets::scrub($e->getMessage(), [Connections::apiKey($this->conn)]);
            $this->problem('Git: ' . Lang::t('problem_error') . ' ' . mb_substr($error, 0, 300));
            Log::warning('pm_backlog pull requests of connection ' . intval($this->conn->id) . ': ' . $error);
        }
    }

    /**
     * The Backlog project's shared files, while the Exment project uses Files. A failure here is a
     * problem of the run, never the run.
     */
    protected function sharedFiles(): void
    {
        try {
            if (!SharedFileImporter::wanted($this->conn)) {
                return;
            }
            // the workspace of the project is ExmentPM's (PortalFiles)
            static::ensureExmentPM();
            $importer = new SharedFileImporter($this->conn, $this->bl, function (string $line) {
                $this->problem($line);
            });
            $importer->run();
            foreach ($importer->counts as $key => $n) {
                $this->counts[$key] = ($this->counts[$key] ?? 0) + $n;
            }
        } catch (\Throwable $e) {
            $this->counts['error']++;
            $error = Secrets::scrub($e->getMessage(), [Connections::apiKey($this->conn)]);
            $this->problem('Files: ' . Lang::t('problem_error') . ' ' . mb_substr($error, 0, 300));
            Log::warning('pm_backlog shared files of connection ' . intval($this->conn->id) . ': ' . $error);
        }
    }

    /** ExmentPM's classes, loaded once when Exment has not loaded them yet. */
    public static function ensureExmentPM(): void
    {
        if (!static::$pmLoadTried && !class_exists('App\Plugins\ExmentPM\PortalDefinition')) {
            static::$pmLoadTried = true;
            static::loadExmentPM();
        }
    }

    /**
     * The Backlog project's Wiki pages, while the Exment project uses the Wiki. A failure here is
     * a problem of the run, never the run: the issues are written.
     */
    protected function wiki(): void
    {
        try {
            if (!WikiImporter::wanted($this->conn)) {
                return;
            }
            $importer = new WikiImporter(
                $this->conn,
                $this->bl,
                function (string $line) {
                    $this->problem($line);
                },
                function (...$args) {
                    $this->stamp(...$args);
                }
            );
            $importer->run();
            foreach ($importer->counts as $key => $n) {
                $this->counts[$key] = ($this->counts[$key] ?? 0) + $n;
            }
        } catch (\Throwable $e) {
            $this->counts['error']++;
            $error = Secrets::scrub($e->getMessage(), [Connections::apiKey($this->conn)]);
            $this->problem('Wiki: ' . Lang::t('problem_error') . ' ' . mb_substr($error, 0, 300));
            Log::warning('pm_backlog wiki of connection ' . intval($this->conn->id) . ': ' . $error);
        }
    }

    /**
     * A child that came before its parent: its parent now.
     *
     * @param array<int, int> $needParent the Backlog id of the child => the one of its parent
     */
    public function resolveParents(array $needParent): void
    {
        $host = $this->bl->host();
        foreach ($needParent as $bid => $parentBid) {
            $child = Links::find($host, 'issue', $bid);
            $parent = Links::find($host, 'issue', $parentBid);
            if (!$child || !$parent) {
                $this->problem(Lang::t('problem_no_parent', ['key' => $child->backlog_key ?? $bid]));
                continue;
            }
            $row = $this->issueTable->getValueModel($child->exment_id);
            if (!$row) {
                continue;
            }
            try {
                $updatedAt = $row->updated_at;
                $this->saveQuietly($row, ['parent_issue' => strval($parent->exment_id)]);
                DB::table(getDBTableName($this->issueTable))->where('id', $row->id)->update(['updated_at' => $updatedAt]);
            } catch (ValidationException $e) {
                $this->problem(Lang::t('problem_parent_refused', ['key' => $child->backlog_key, 'reason' => static::firstError($e)]));
            }
        }
    }

    /**
     * Once a day: the issues gone from this Backlog project (fullCheck), when the run took
     * everything ($complete).
     */
    public function dailyCheck(bool $complete): void
    {
        $host = $this->bl->host();
        $last = $this->conn->last_full_check_at ?? null;
        if ($complete && (!$last || Carbon::parse($last)->lt(Carbon::now()->subDay()))) {
            try {
                $this->fullCheck($host);
                Connections::patch(intval($this->conn->id), ['last_full_check_at' => Carbon::now()]);
            } catch (\Throwable $e) {
                $this->problem(Lang::t('problem_full_check', ['message' => mb_substr(Secrets::scrub($e->getMessage(), [Connections::apiKey($this->conn)]), 0, 300)]));
            }
        }
    }

    /** Issues looked up one by one in a single check, at most. */
    const MAX_GONE_LOOKUPS = 50;

    /**
     * Compare every issue number in Backlog with the ones taken. One missing
     * was deleted (Backlog answers 404) or moved to another project. A moved
     * one whose new project has a connection too is left to that connection,
     * which moves it on its next run; otherwise it is marked, with a comment
     * on the Exment issue. Nothing is deleted from Exment.
     */
    protected function fullCheck(string $host): void
    {
        $present = [];
        foreach ($this->bl->issues(intval($this->map['backlog_project_id'])) as $issue) {
            $present[intval($issue['id'])] = true;
        }
        $links = DB::table('pmbl_links')->where('connection_id', $this->conn->id)
            ->where('kind', 'issue')->whereNull('gone_at')->get();
        $looked = 0;
        foreach ($links as $link) {
            if (isset($present[intval($link->backlog_id)])) {
                continue;
            }
            if (++$looked > static::MAX_GONE_LOOKUPS) {
                break;
            }
            $projectKey = null;
            try {
                $now = (array) $this->bl->get('issues/' . $link->backlog_id);
                $pid = intval($now['projectId'] ?? 0);
                if ($pid === intval($this->map['backlog_project_id'])) {
                    continue;
                }
                $other = DB::table('pmbl_connections')->where('backlog_project_id', $pid)->where('id', '!=', $this->conn->id)->get()
                    ->first(function ($c) use ($host) {
                        return strtolower(strval(parse_url($c->space_url, PHP_URL_HOST))) === $host;
                    });
                if ($other) {
                    continue;
                }
                $projectKey = explode('-', strval($now['issueKey'] ?? ''))[0];
                $reason = 'moved:' . $projectKey;
            } catch (BacklogException $e) {
                if ($e->getCode() !== 404) {
                    throw $e;
                }
                $reason = 'deleted';
            }
            DB::table('pmbl_links')->where('id', $link->id)->update(['gone_at' => Carbon::now(), 'gone_reason' => $reason]);
            $row = $this->issueTable->getValueModel($link->exment_id);
            if ($row) {
                $this->addComment($row, $reason === 'deleted'
                    ? Lang::t('comment_deleted', ['key' => $link->backlog_key, 'date' => Carbon::now()->format('Y-m-d')])
                    : Lang::t('comment_moved', ['key' => $link->backlog_key, 'project' => $projectKey]));
            }
            $k = $reason === 'deleted' ? 'deleted' : 'moved';
            $this->counts[$k] = ($this->counts[$k] ?? 0) + 1;
        }
    }

    /**
     * @param array<string, mixed> $issue
     * @param array<int, int> $needParent
     */
    protected function one(array $issue, string $host, array &$needParent): void
    {
        $bid = intval($issue['id']);
        $link = Links::find($host, 'issue', $bid);
        $value = $this->mapIssue($issue);
        if (!empty($issue['parentIssueId']) && empty($value['parent_issue'])) {
            $needParent[$bid] = intval($issue['parentIssueId']);
        }

        $row = $link ? $this->issueTable->getValueModel($link->exment_id) : null;
        if ($link && !$row) {
            // Deleted in Exment: Backlog is the master, so it comes back.
            Links::forget($link->id);
            $link = null;
        }
        if ($row && intval($link->connection_id) !== intval($this->conn->id)) {
            // Moved in Backlog from another connection's project to this
            // one's: the Exment issue follows, with this project's statuses,
            // types, categories and milestones (mapped above).
            $this->problem(Lang::t('problem_moved_in', ['key' => $issue['issueKey'], 'id' => $row->id]));
            $row->parent_type = Pm::name('project_table');
            $row->parent_id = intval($this->conn->exment_project_id);
            DB::table('pmbl_links')->where('id', $link->id)->update(['connection_id' => $this->conn->id]);
            $this->counts['moved_in'] = ($this->counts['moved_in'] ?? 0) + 1;
        }
        if ($link && $link->gone_at) {
            // Back in Backlog (restored, or moved back).
            DB::table('pmbl_links')->where('id', $link->id)->update(['gone_at' => null, 'gone_reason' => null]);
        }
        if ($row) {
            $action = 'update';
        } else {
            $row = $this->issueTable->getValueModel();
            $row->parent_type = Pm::name('project_table');
            $row->parent_id = intval($this->conn->exment_project_id);
            $value['progress'] = $value['progress'] ?? 0;
            $action = 'add';
        }
        // the custom fields as the project's custom attributes; the others the issue has stay
        if (!empty($this->attrMap)) {
            $value[Attributes::COLUMN] = Attributes::values($issue, $this->attrMap, $row->exists ? array_get((array) $row->value, Attributes::COLUMN) : '');
        }
        $this->saveIssue($row, $value, $issue, $action === 'add');

        if (!$link) {
            Links::put(intval($this->conn->id), $host, 'issue', $bid, intval($row->id), strval($issue['issueKey']));
            $link = Links::find($host, 'issue', $bid);
        }
        $this->counts[$action]++;

        // Files first, so the images the text points at have somewhere to point.
        $this->attachments($issue, $row);
        $images = new ImageLinks($this->issueTable, intval($row->id));
        $desc = strval($value['description'] ?? '');
        $fixed = $images->replace($desc);
        if ($fixed !== $desc) {
            $this->saveQuietly($row, ['description' => $fixed]);
        }

        $lastComment = $this->comments($issue, $row, $link, $images);
        Links::touch(intval($link->id), strval($issue['updated']), $lastComment);

        // Backlog's times and people, after every save of this run.
        $this->stamp($this->issueTable, intval($row->id), $issue['created'] ?? null, $issue['updated'] ?? null,
            $issue['createdUser'] ?? null, $issue['updatedUser'] ?? null);
    }

    /**
     * Save, and when ExmentPM refuses the assignee (not on the project), save
     * again without it - with no assignee on a new issue, keeping the current
     * one on an update - and say so.
     *
     * @param array<string, mixed> $value
     * @param array<string, mixed> $issue
     */
    protected function saveIssue($row, array $value, array $issue, bool $isNew): void
    {
        for ($try = 0; ; $try++) {
            try {
                $this->saveQuietly($row, $value, $isNew);

                return;
            } catch (ValidationException $e) {
                $errors = $e->errors();
                if ($try < 2 && !empty($value['assignees']) && array_key_exists('value.assignees', $errors)) {
                    $this->problem(Lang::t($isNew ? 'problem_assignee_not_member_new' : 'problem_assignee_not_member_keep', [
                        'key' => $issue['issueKey'],
                    ]));
                    if ($isNew) {
                        $value['assignees'] = [];
                    } else {
                        unset($value['assignees']);
                    }
                    continue;
                }
                // ExmentPM refused the custom attributes (a value its rules do not take): the
                // issue without them, said so
                if ($try < 3 && array_key_exists(Attributes::COLUMN, $value) && array_key_exists('value.' . Attributes::COLUMN, $errors)) {
                    $this->problem(Lang::t('problem_attr_refused', ['key' => $issue['issueKey'], 'reason' => static::firstError($e)]));
                    unset($value[Attributes::COLUMN]);
                    continue;
                }
                // The project has sub-issues switched off, or the parent is
                // somewhere this issue may not hang from: keep it unparented.
                if ($try < 2 && !empty($value['parent_issue']) && array_key_exists('value.parent_issue', $errors)) {
                    $this->problem(Lang::t('problem_parent_refused', ['key' => $issue['issueKey'], 'reason' => static::firstError($e)]));
                    $value['parent_issue'] = null;
                    continue;
                }
                throw $e;
            }
        }
    }

    protected static function firstError(ValidationException $e): string
    {
        foreach ($e->errors() as $messages) {
            foreach ((array) $messages as $m) {
                return strval($m);
            }
        }

        return $e->getMessage();
    }

    /**
     * @param array<string, mixed> $value
     * @param bool $isNew a new issue: saved by newIssueSaver() when there is one
     */
    protected function saveQuietly($row, array $value, bool $isNew = false): void
    {
        $row->saved_notify(false);
        $row->setValue($value);
        $save = $isNew ? static::newIssueSaver() : null;
        if ($save !== null) {
            $save($row);

            return;
        }
        $row->save();
    }

    /** ExmentPM's save of a row a run makes by itself (ExmentPM 1.7.26 or later). */
    const RUN_SHARES = 'App\\Plugins\\ExmentPM\\PortalRunShares';

    /**
     * How a new issue is saved. A run of 「今すぐ同期」 happens in the request of the admin who
     * pressed it, and Exment gives the user of the request (and, by the setting of the automatic
     * share, their organizations) a share on every row made in it. An imported issue is Backlog's,
     * not theirs: ExmentPM's PortalRunShares::saveNew() keeps that share off, so the issue gets the
     * shares of its share settings, the same as when the batch imports it with nobody logged in.
     * The project's members reach it through the project.
     *
     * ExmentPM's classes load once Exment has registered ExmentPM's folder, which a request of
     * this plugin's page does not always do (a cached route, say): then ExmentPM's folder is
     * registered here, once. With an older ExmentPM, or when it cannot be loaded, a plain save as
     * before, and a warning in the log once.
     */
    public static function newIssueSaver(): ?callable
    {
        $class = static::RUN_SHARES;
        if (!class_exists($class) && !static::$pmLoadTried) {
            static::$pmLoadTried = true;
            static::loadExmentPM();
        }
        if (class_exists($class) && method_exists($class, 'saveNew')) {
            return [$class, 'saveNew'];
        }
        if (!static::$plainSaveWarned) {
            static::$plainSaveWarned = true;
            try {
                Log::warning('pm_backlog: ExmentPM\'s PortalRunShares::saveNew() is not available (ExmentPM 1.7.26 or later is needed), so the new issues of a run in a user\'s request are saved with a plain save and get the creator\'s share of that user.');
            } catch (\Throwable $e) {
                // no log (outside Exment)
            }
        }

        return null;
    }

    /** @var bool whether newIssueSaver() tried to register ExmentPM's folder */
    protected static $pmLoadTried = false;

    /** @var bool whether newIssueSaver() logged that it falls back to the plain save */
    protected static $plainSaveWarned = false;

    /** Register ExmentPM's folder with Exment's class loader, as Exment does for a plugin it runs. */
    protected static function loadExmentPM(): void
    {
        $model = 'Exceedone\\Exment\\Model\\Plugin';
        if (!class_exists($model) || !method_exists($model, 'getPluginByName')) {
            return;
        }
        try {
            $plugin = $model::getPluginByName('ExmentPM');
            if ($plugin && method_exists($plugin, 'requirePlugin')) {
                $plugin->requirePlugin();
            }
        } catch (\Throwable $e) {
            try {
                Log::warning('pm_backlog: ExmentPM could not be loaded: ' . $e->getMessage());
            } catch (\Throwable $e2) {
                // no log (outside Exment)
            }
        }
    }

    /**
     * Comments after the last one taken. Saved with the saved events off as
     * well: saved_notify(false) does not stop the @mention notices, and a
     * Backlog comment's "@name" is not meant for anybody here.
     *
     * @param array<string, mixed> $issue
     * @return int|null the last Backlog comment id taken
     */
    protected function comments(array $issue, $row, object $link, ImageLinks $images): ?int
    {
        $last = $link->last_comment_id ? intval($link->last_comment_id) : null;
        $table = CustomTable::getEloquent(SystemTableName::COMMENT);
        foreach ($this->bl->comments(intval($issue['id']), $last) as $c) {
            $text = static::commentText($c);
            if ($text !== null) {
                $text = $images->replace($text);
                $model = $table->getValueModel();
                $model->saved_notify(false);
                $model->disable_saved_event(true);
                $model->parent_id = $row->id;
                $model->parent_type = $this->issueTable->table_name;
                $model->setValue(['comment_detail' => $text]);
                $model->save();
                $this->stamp($table, intval($model->id), $c['created'] ?? null, $c['updated'] ?? ($c['created'] ?? null),
                    $c['createdUser'] ?? null, $c['createdUser'] ?? null);
                $this->counts['comment']++;
            }
            $last = intval($c['id']);
        }

        return $last;
    }

    /** A note from the connector on an issue, quietly. */
    protected function addComment($row, string $text): void
    {
        $model = CustomTable::getEloquent(SystemTableName::COMMENT)->getValueModel();
        $model->saved_notify(false);
        $model->disable_saved_event(true);
        $model->parent_id = $row->id;
        $model->parent_type = $this->issueTable->table_name;
        $model->setValue(['comment_detail' => $text]);
        $model->save();
    }

    /** Files bigger than this stay in Backlog (the run log says so). */
    const MAX_FILE_BYTES = 20 * 1024 * 1024;

    /**
     * The issue's Backlog attachments not taken yet, as Exment documents of
     * the issue. Saved quietly: Exment's own saveDocumentModel() rings the
     * issue's notifications.
     *
     * @param array<string, mixed> $issue
     */
    protected function attachments(array $issue, $row): void
    {
        $host = $this->bl->host();
        $docTable = CustomTable::getEloquent(SystemTableName::DOCUMENT);
        foreach ((array) ($issue['attachments'] ?? []) as $a) {
            $aid = intval($a['id'] ?? 0);
            if (!$aid || Links::find($host, 'attachment', $aid)) {
                continue;
            }
            $name = strval($a['name'] ?? ('attachment-' . $aid));
            if (intval($a['size'] ?? 0) > static::MAX_FILE_BYTES) {
                $this->problem(Lang::t('problem_file_too_big', ['key' => $issue['issueKey'], 'name' => $name]));
                continue;
            }
            try {
                $bytes = $this->bl->download('issues/' . intval($issue['id']) . '/attachments/' . $aid, static::MAX_FILE_BYTES);
            } catch (BacklogException $e) {
                if ($e->getCode() !== Backlog::TOO_BIG) {
                    throw $e;
                }
                // bigger than Backlog said (or it said nothing)
                $this->problem(Lang::t('problem_file_too_big', ['key' => $issue['issueKey'], 'name' => $name]));
                continue;
            }
            $file = \Exceedone\Exment\Model\File::storeAs(
                \Exceedone\Exment\Enums\FileType::CUSTOM_VALUE_DOCUMENT, $bytes, $this->issueTable->table_name, $name
            )->saveCustomValue($row->id, null, $this->issueTable);
            $doc = $docTable->getValueModel();
            $doc->saved_notify(false);
            $doc->parent_id = $row->id;
            $doc->parent_type = $this->issueTable->table_name;
            $doc->setValue(['file_uuid' => $file->uuid, 'document_name' => $name]);
            $doc->save();
            $this->stamp($docTable, intval($doc->id), $a['created'] ?? null, $a['created'] ?? null, $a['createdUser'] ?? null, $a['createdUser'] ?? null);
            Links::put(intval($this->conn->id), $host, 'attachment', $aid, intval($doc->id), $name, intval($issue['id']));
            $this->counts['file'] = ($this->counts['file'] ?? 0) + 1;
        }
    }

    /**
     * created_at / updated_at and the people, straight in the table: a model
     * save would stamp now and the run's user over them.
     *
     * @param mixed $createdUser Backlog user
     * @param mixed $updatedUser Backlog user
     */
    protected function stamp($table, int $id, ?string $created, ?string $updated, $createdUser, $updatedUser): void
    {
        $set = [];
        if ($t = Pm::localTime($created)) {
            $set['created_at'] = $t;
        }
        if ($t = Pm::localTime($updated)) {
            $set['updated_at'] = $t;
        }
        if ($u = $this->userId($createdUser)) {
            $set['created_user_id'] = $u;
        }
        if ($u = $this->userId($updatedUser)) {
            $set['updated_user_id'] = $u;
        }
        if ($set) {
            DB::table(getDBTableName($table))->where('id', $id)->update($set);
        }
    }

    /** @param mixed $u Backlog user */
    protected function userId($u): ?int
    {
        if (!is_array($u) || !isset($u['id'])) {
            return null;
        }
        $id = $this->map['users'][strval($u['id'])] ?? null;

        return $id ? intval($id) : null;
    }

    /**
     * Backlog issue -> pm_issue value (backlog_sync's map_issue).
     *
     * @param array<string, mixed> $issue
     * @return array<string, mixed>
     */
    protected function mapIssue(array $issue): array
    {
        $key = strval($issue['issueKey']);
        $m = $this->map;
        $pick = function (string $kind, string $name, string $defaultKey) use ($key, $m) {
            $v = $m[$kind][$name] ?? null;
            if (!$v) {
                $v = $m[$defaultKey] ?? null;
                $this->problem(Lang::t('problem_no_map', ['key' => $key, 'kind' => Lang::t('kind_' . $kind), 'name' => $name]));
            }

            return $v ? strval($v) : null;
        };
        $value = [
            'subject' => strval($issue['summary'] ?? ''),
            'issue_type' => $pick('issue_type', strval($issue['issueType']['name'] ?? ''), 'default_issue_type'),
            'status' => $pick('status', strval($issue['status']['name'] ?? ''), 'default_status'),
            'priority' => !empty($issue['priority']['name']) && !empty($m['priority'][$issue['priority']['name']])
                ? strval($m['priority'][$issue['priority']['name']]) : null,
            'description' => strval($issue['description'] ?? ''),
            'start_date' => substr(strval($issue['startDate'] ?? ''), 0, 10) ?: null,
            'due_date' => substr(strval($issue['dueDate'] ?? ''), 0, 10) ?: null,
            'estimate_h' => $issue['estimatedHours'] ?? null,
            'actual_h' => $issue['actualHours'] ?? null,
        ];
        $res = $issue['resolution'] ?? null;
        if (isset($this->cols['resolution'])) {
            $value['resolution'] = $res && !empty($m['resolution'][$res['name']]) ? strval($m['resolution'][$res['name']]) : null;
            if ($res && $value['resolution'] === null) {
                $this->problem(Lang::t('problem_no_map', ['key' => $key, 'kind' => Lang::t('kind_resolution'), 'name' => $res['name']]));
            }
        }
        if (isset($this->cols['source_key'])) {
            $value += [
                'source_key' => $key,
                'source_url' => $this->bl->issueUrl($key),
                'source_created_by' => static::userLabel($issue['createdUser'] ?? null),
                'source_created_at' => Pm::localTime($issue['created'] ?? null),
                'source_updated_by' => !empty($issue['updatedUser']) ? static::userLabel($issue['updatedUser']) : null,
                'source_updated_at' => Pm::localTime($issue['updated'] ?? null),
                'custom_fields' => static::customFieldsText($issue) ?: null,
            ];
        }
        $a = $issue['assignee'] ?? null;
        if (isset($this->cols['source_assignees'])) {
            $value['source_assignees'] = $a ? static::userLabel($a) : null;
        }
        $value['assignees'] = [];
        if ($a) {
            $uid = $m['users'][strval($a['id'])] ?? null;
            if ($uid) {
                $value['assignees'] = [strval($uid)];
            } else {
                $this->problem(Lang::t('problem_no_user', ['key' => $key, 'name' => static::userLabel($a)]));
            }
        }
        $ids = function (string $kind, $list) use ($m) {
            $out = [];
            foreach ((array) $list as $x) {
                $id = $m[$kind][$x['name'] ?? ''] ?? null;
                if ($id) {
                    $out[] = strval($id);
                }
            }

            return $out;
        };
        $value['category'] = $ids('category', $issue['category'] ?? []);
        $ms = $ids('milestone', $issue['milestone'] ?? []);
        // Exment PM has one milestone; the others are kept in custom_fields.
        $value['milestone'] = $ms[0] ?? null;
        $value['versions'] = $ids('milestone', $issue['versions'] ?? []);
        $value['parent_issue'] = null;
        if (!empty($issue['parentIssueId'])) {
            $parent = Links::find($this->bl->host(), 'issue', intval($issue['parentIssueId']));
            $value['parent_issue'] = $parent ? strval($parent->exment_id) : null;
        }

        return $value;
    }

    /** @param mixed $u */
    public static function userLabel($u): string
    {
        return is_array($u) && !empty($u['name']) ? strval($u['name']) : '（不明）';
    }

    /**
     * @param array<string, mixed> $issue
     */
    public static function customFieldsText(array $issue): string
    {
        $lines = [];
        foreach ((array) ($issue['customFields'] ?? []) as $f) {
            $v = $f['value'] ?? null;
            if ($v === null || $v === '' || $v === []) {
                continue;
            }
            if (is_array($v) && array_key_exists(0, $v)) {
                $v = implode(', ', array_map(function ($x) {
                    return is_array($x) ? strval($x['name'] ?? '') : strval($x);
                }, $v));
            } elseif (is_array($v)) {
                $v = strval($v['name'] ?? ($v['id'] ?? ''));
            }
            $lines[] = ($f['name'] ?? '') . ': ' . $v;
        }
        $extra = array_map(function ($x) {
            return strval($x['name'] ?? '');
        }, array_slice((array) ($issue['milestone'] ?? []), 1));
        if ($extra) {
            $lines[] = 'マイルストーン（2 つ目から）: ' . implode(', ', $extra);
        }

        return implode("\n", $lines);
    }

    /**
     * A Backlog comment as text: who and when, what changed, what was said.
     * null when there is nothing to show (an attachment or notice only).
     *
     * @param array<string, mixed> $c
     */
    public static function commentText(array $c): ?string
    {
        $head = '【Backlog】' . static::userLabel($c['createdUser'] ?? null) . ' ' . substr(strval(Pm::localTime($c['created'] ?? null)), 0, 16);
        $changes = [];
        foreach ((array) ($c['changeLog'] ?? []) as $ch) {
            $f = strval($ch['field'] ?? '');
            if ($f === 'attachment' || $f === 'notification') {
                continue;
            }
            // The whole text before and after is on Backlog and in the issue
            // itself; repeating it made one thread of 132 comments 4MB.
            if (in_array($f, static::LONG_FIELDS, true)) {
                $changes[] = '- ' . (static::FIELD_LABELS[$f] ?? $f) . ': 変更しました';
                continue;
            }
            $changes[] = '- ' . (static::FIELD_LABELS[$f] ?? $f) . ': '
                . (strval($ch['originalValue'] ?? '') ?: '（なし）') . ' → ' . (strval($ch['newValue'] ?? '') ?: '（なし）');
        }
        $body = trim(strval($c['content'] ?? ''));
        if ($body === '' && !$changes) {
            return null;
        }
        $parts = [$head];
        if ($changes) {
            $parts[] = implode("\n", $changes);
        }
        if ($body !== '') {
            $parts[] = $body;
        }

        return implode("\n\n", $parts);
    }

    protected function problem(string $line): void
    {
        if (count($this->problems) < static::MAX_PROBLEMS) {
            $this->problems[] = $line;
        }
    }
}
