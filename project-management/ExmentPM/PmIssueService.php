<?php

namespace App\Plugins\ExmentPM;

use Exceedone\Exment\ColumnItems\CustomColumns\Editor;
use Exceedone\Exment\Enums\ColumnType;
use Exceedone\Exment\Enums\ErrorCode;
use Exceedone\Exment\Enums\NotifySavedType;
use Exceedone\Exment\Enums\RelationType;
use Exceedone\Exment\Enums\SystemTableName;
use Exceedone\Exment\Model\CustomRelation;
use Exceedone\Exment\Model\CustomTable;
use Exceedone\Exment\Model\Define;
use Exceedone\Exment\Model\NotifyNavbar;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

/**
 * One stable way in for writing issues and comments: making an issue, changing an issue, and a
 * comment (with a change of status). For the code that writes for a person without the screens: an
 * AI assistant, a provider of a chat, an import. It replaces calling the controllers directly.
 *
 * - The user is the login user (\Exment::user()), as on the screens: the same permissions, the same
 *   rules of the project (archived, workflow lock, sub-issues), the same read receipt of the writer,
 *   the same bells, mails, Teams and chat channels.
 * - Plain values in, a plain array out: ['ok' => bool, 'status' => HTTP status, 'data' => the answer
 *   of the screens (the row, the detail of the issue...)]. A refusal is ['ok' => false, 'status' =>
 *   403, 'data' => ['error' => ..., 'message' => ...]] and nothing is written.
 * - $options['via'] = 'ai' marks what is written as done through an AI, in the operation log and the
 *   change history of Exment (7.3.1 or later, \Exceedone\Exment\Services\AiVia; older: nothing).
 *
 * The calls below run the same actions as the screens (LightApiController::create and update,
 * PmPortalController::postComment) with the values they are given, and give their answer. The work
 * of those actions - the permissions, the checks, the save and the notices - is in this class
 * (saveNew, saveChange, comment and their steps); the controllers find the table, the project and
 * the issue, call it, and shape the answer. So a screen and a caller of this class go through the
 * same code, and nothing is checked or told twice.
 */
class PmIssueService
{
    /**
     * A new issue in a project. The columns not given get the values the form of a new issue starts
     * with (the first status and type of the project, the other defaults of its settings), so a
     * subject alone makes an issue, as on the screen; a value given is kept.
     *
     * @param array<string, mixed> $value the columns of the issue (subject, description, status, ...)
     * @param array{notify_mail?: bool, via?: string|null} $options
     * @return array{ok: bool, status: int, data: array<string, mixed>}
     */
    public static function createIssue(int $projectId, array $value, array $options = []): array
    {
        $def = PortalDefinition::config();
        // the values the form of a new issue starts with (the first status and type of the project and
        // the other defaults of its settings), under the values given: a subject alone makes an issue,
        // as on the screen
        $form = static::run('GET', ['parent_id' => $projectId], [], function (Request $request) use ($def) {
            return app(LightApiController::class)->createForm($request, strval($def['issue_table']));
        });
        $defaults = $form['ok'] ? array_get($form['data'], 'row.value', []) : [];
        if (is_array($defaults)) {
            $value = array_merge($defaults, $value);
        }
        $input = [
            'value' => $value,
            'parent_id' => $projectId,
            'parent_type' => strval($def['project_table']),
        ];
        if (!empty($options['notify_mail'])) {
            $input['notify_mail'] = '1';
        }

        return static::run('POST', $input, $options, function (Request $request) use ($def) {
            return app(LightApiController::class)->create($request, strval($def['issue_table']));
        });
    }

    /**
     * Change the columns given of an issue (the others stay).
     *
     * @param array<string, mixed> $value
     * @param string|null $updatedAt the version that was read: refused with 409 "stale" when the
     *                               issue changed since (null: not checked)
     * @param array{via?: string|null} $options
     * @return array{ok: bool, status: int, data: array<string, mixed>}
     */
    public static function updateIssue(int $issueId, array $value, ?string $updatedAt = null, array $options = []): array
    {
        $def = PortalDefinition::config();
        $input = ['value' => $value];
        if ($updatedAt !== null) {
            $input['updated_at'] = $updatedAt;
        }

        return static::run('PATCH', $input, $options, function (Request $request) use ($def, $issueId) {
            return app(LightApiController::class)->update($request, strval($def['issue_table']), $issueId);
        });
    }

    /**
     * A comment on an issue, and/or a change of its status.
     *
     * @param array{status_to?: string, status_from?: string, review?: bool, notify_users?: array<int, int|string>, notify_mail?: bool, notify_teams?: bool, via?: string|null} $options
     *        status_to: the new status (its key); status_from: the status that was read (refused
     *        with 409 "stale" when it moved since); review: ask notify_users to confirm the comment;
     *        notify_users: the people to tell; notify_mail / notify_teams: also by mail / Teams
     * @return array{ok: bool, status: int, data: array<string, mixed>}
     */
    public static function addComment(int $projectId, int $issueId, string $comment, array $options = []): array
    {
        $input = ['comment' => $comment];
        foreach (['status_to', 'status_from'] as $key) {
            if (array_key_exists($key, $options)) {
                $input[$key] = strval($options[$key]);
            }
        }
        if (!empty($options['review'])) {
            $input['review'] = '1';
        }
        if (!empty($options['notify_users']) && is_array($options['notify_users'])) {
            $input['notify_users'] = array_values($options['notify_users']);
        }
        foreach (['notify_mail', 'notify_teams'] as $key) {
            if (!empty($options[$key])) {
                $input[$key] = '1';
            }
        }

        return static::run('POST', $input, $options, function (Request $request) use ($projectId, $issueId) {
            return app(PmPortalController::class)->postComment($request, $projectId, $issueId);
        });
    }

    /**
     * Run an action with a request made of the values, as the current request of the application
     * while it runs (the code below it reads request() too), and give its answer as an array.
     *
     * @param array<string, mixed> $input
     * @param array<string, mixed> $options
     * @return array{ok: bool, status: int, data: array<string, mixed>}
     */
    protected static function run(string $method, array $input, array $options, \Closure $action): array
    {
        $outer = app()->bound('request') ? app('request') : null;
        $request = Request::create('/', $method, $input);
        $request->headers->set('Accept', 'application/json');
        $request->setUserResolver(function () {
            return \Exment::user();
        });
        if ($outer instanceof Request) {
            $request->server->set('REMOTE_ADDR', strval($outer->getClientIp()));
        }
        $via = $options['via'] ?? null;
        if (is_string($via) && $via !== '' && class_exists(\Exceedone\Exment\Services\AiVia::class)) {
            // the request of the action, and the one of the application (the operation log of it)
            \Exceedone\Exment\Services\AiVia::mark($request, $via);
            if ($outer instanceof Request) {
                \Exceedone\Exment\Services\AiVia::mark($outer, $via);
            }
        }

        app()->instance('request', $request);
        try {
            $response = $action($request);
        } catch (HttpExceptionInterface $e) {
            return static::result($e->getStatusCode(), ['error' => 'http_' . $e->getStatusCode(), 'message' => $e->getMessage()]);
        } finally {
            if ($outer instanceof Request) {
                app()->instance('request', $outer);
            }
        }

        if ($response instanceof JsonResponse) {
            $data = $response->getData(true);
            return static::result($response->getStatusCode(), is_array($data) ? $data : []);
        }

        return static::result(500, ['error' => 'unexpected_response']);
    }

    /**
     * @param array<string, mixed> $data
     * @return array{ok: bool, status: int, data: array<string, mixed>}
     */
    protected static function result(int $status, array $data): array
    {
        $ok = $status >= 200 && $status < 300 && (!array_key_exists('ok', $data) || $data['ok'] === true);

        return ['ok' => $ok, 'status' => $status, 'data' => $data];
    }

    // ---------------------------------------------------------------- the work, shared with the screens
    // The controllers (LightApiController::create / update, PmPortalController::postComment) find the
    // table, the project and the issue, and shape the answer; what is checked, saved and told is here.

    /** The most people one write may pick to tell (and to ask for a review). */
    public const NOTIFY_PICK_LIMIT = 100;

    /** The issue table of the portal. */
    protected static function issueTable(): CustomTable
    {
        return CustomTable::getEloquent(PortalDefinition::config()['issue_table']);
    }

    /**
     * The work of a new row (LightApiController::create): the permission, the columns that may be
     * written, the checks, the parent, the save, and the notices of a new issue. The table is the
     * controller's (resolveTable), and so is the answer.
     *
     * @return JsonResponse|array{row: \Exceedone\Exment\Model\CustomValue, images: array<string, mixed>}
     *         a refusal, or the row saved (read again) and the URLs of its pasted images
     */
    public static function saveNew(Request $request, CustomTable $table)
    {
        // A link is the portal's to judge (guardIssueLink below): the role
        // grants on the link table were taken away so that Exment's own
        // screens stop listing and deleting every link in the space.
        if (!static::isIssueLinkTable($table)) {
            $canCreate = $table->enableCreate(true);
            if ($canCreate !== true) { return static::err(403, 'forbidden', $canCreate); }
        }

        $input = $request->input('value');
        if (!is_array($input)) { $input = []; }
        $filtered = array_intersect_key($input, static::writableColumns($table));
        if (($long = static::tooLong($filtered)) !== null) { return $long; }

        $parent = static::resolveParent($request, $table);
        if ($parent instanceof JsonResponse) { return $parent; }
        if (!$parent && static::livesInProject($table)) { return static::err(400, 'parent_required'); }

        $row = $table->getValueModel();
        if ($parent) {
            $row->parent_id = $parent['id'];
            $row->parent_type = $parent['type'];
        }
        $filtered = static::acceptLegacyValues($table, $filtered, $row->parent_id);
        if ($deny = static::guardIssueLink($table, $filtered)) { return $deny; }
        // "Also by e-mail" on a new issue: the bells the save rings are the
        // rows past this mark, and their people get the mail.
        $mail = static::wantsIssueMail($request, $table);
        // The mail and Teams of a new issue: the people of the bells, as each chose
        $notices = $table->table_name === strval(array_get(PortalDefinition::config(), 'issue_table'));
        $bellMark = $notices ? intval(NotifyNavbar::withoutGlobalScopes()->max('id')) : 0;
        try {
            $images = static::persistRow($table, $row, $filtered);
        } catch (ValidationException $e) {
            return static::invalid($e);
        } catch (\Throwable $e) {
            return static::failed('save_failed', $e);
        }

        $row->refresh();
        static::markWriterRead($table, $row);
        if ($notices) {
            static::mailNewIssue($table, $row, $bellMark, $mail);
        }

        return ['row' => $row, 'images' => $images];
    }

    /**
     * The work of a change of a row (LightApiController::update): the permission, the version that
     * was read, the columns that may be written, the checks, the save. The table and the row are the
     * controller's (resolveTable, findRow), and so is the answer.
     *
     * @param \Exceedone\Exment\Model\CustomValue $row
     * @return JsonResponse|array{row: \Exceedone\Exment\Model\CustomValue, images: array<string, mixed>}
     */
    public static function saveChange(Request $request, CustomTable $table, $row)
    {
        // A link is judged on what it joins, in guardIssueLink() below.
        if (!static::isIssueLinkTable($table)) {
            $canEdit = PortalDefinition::enableEdit($row, true);
            if ($canEdit !== true) { return static::err(403, 'forbidden', $canEdit); }
        }

        // A form is a photograph of a row taken when it opened. Saving it back
        // writes every changed field from that photograph, so a colleague who
        // saved in between has their work quietly undone - and nothing on
        // either screen ever says so. A caller that tells us which version it
        // read is told when that version is no longer the current one; a
        // caller that says nothing keeps the old behaviour.
        $since = $request->input('updated_at');
        if (!is_nullorempty($since) && $row->updated_at
            && strval($row->updated_at) !== strval($since)) {
            return PortalDefinition::jsonError(409, 'stale', [
                'updated_at' => (string) $row->updated_at,
                'updated_at_shown' => PortalTime::format($row->updated_at, 'Y-m-d H:i:s'),
                'updated_by' => static::rowUpdaterLabel($row),
            ]);
        }

        $input = $request->input('value');
        if (!is_array($input)) { $input = []; }
        $filtered = array_intersect_key($input, static::writableColumns($table));
        if (($long = static::tooLong($filtered)) !== null) { return $long; }

        $parent = static::resolveParent($request, $table);
        if ($parent instanceof JsonResponse) { return $parent; }
        if ($parent && !is_nullorempty($row->parent_id)) {
            // A row stays in the project it was filed in. Moving an issue
            // carries the old project's statuses, types and milestones along
            // and strands its sub-issues; the portal never sends a move, and
            // PortalRules refuses one on every other path too. The row's own
            // parent sent back unchanged is no move at all.
            if (intval($row->parent_id) !== $parent['id'] || strval($row->parent_type) !== $parent['type']) {
                return static::err(400, 'parent_locked');
            }
            $parent = null;
        }
        if (!$filtered && !$parent) { return static::err(400, 'no_known_columns'); }

        if ($parent) {
            $row->parent_id = $parent['id'];
            $row->parent_type = $parent['type'];
        }
        $filtered = EncryptedText::changed($row, $filtered);
        // a text with a masked value in it is not saved: the person enters it whole
        if (count($refused = EncryptedText::refused()) > 0) {
            $message = strval(PortalDefinition::trans('message.enter_whole', ['names' => implode(', ', $refused)]));

            return response()->json(['ok' => false, 'error' => 'validation', 'message' => $message, 'fields' => array_fill_keys(array_keys($refused), [$message])], 422);
        }
        $filtered = static::acceptLegacyValues($table, $filtered, $row->parent_id);
        if ($deny = static::guardIssueLink($table, $filtered, $row)) { return $deny; }
        try {
            $images = static::persistRow($table, $row, $filtered);
        } catch (ValidationException $e) {
            return static::invalid($e);
        } catch (\Throwable $e) {
            return static::failed('save_failed', $e);
        }

        $row->refresh();
        static::markWriterRead($table, $row);

        return ['row' => $row, 'images' => $images];
    }

    /**
     * The work of a comment and/or a change of status (PmPortalController::postComment): the checks,
     * the status and the comment saved, the review request, and the notices (the table's notifies,
     * the chat channels, the portal's bells, the read receipt of the writer, mail and Teams). The
     * project, the issue, the archive and the version read are the controller's, before this.
     *
     * @param \Exceedone\Exment\Model\CustomValue $project
     * @param \Exceedone\Exment\Model\CustomValue $issue
     * @param \Closure $statusMeta the statuses the issue may take: fn(): array (key => meta)
     * @param \Closure $statusLabel the name of a status: fn(array $statusMeta, $key): string
     * @return JsonResponse|array{notice_to: array{mail: array<int, string>, teams: array<int, string>}}
     *         a refusal, or who was told by mail and by Teams
     */
    public static function comment(PmPortalController $portal, Request $request, $project, $issue, \Closure $statusMeta, \Closure $statusLabel)
    {
        $def = PortalDefinition::config();
        $issue_name = static::issueTable()->table_name;
        $comment = $request->get('comment', '');
        $comment = is_scalar($comment) ? trim(strval($comment)) : '';
        $status_to = $request->get('status_to', '');
        $status_to = is_scalar($status_to) ? strval($status_to) : '';
        $status_column = array_get($def['issue'], 'status');
        $status_old = strval(array_get($issue->value, $status_column, ''));

        $changed = $status_to !== '' && $status_to !== $status_old;
        if ($comment === '' && !$changed) {
            return static::messageError(400, 'comment_empty');
        }
        if (mb_strlen($comment) > PortalDefinition::maxBody()) {
            return static::messageError(422, 'too_long', ['max' => number_format(PortalDefinition::maxBody())]);
        }
        $status_meta = [];
        if ($changed) {
            if (PortalDefinition::enableEdit($issue, true) !== true) {
                return static::messageError(403, 'no_permission');
            }
            $status_meta = $statusMeta();
            if (!array_key_exists($status_to, $status_meta)) {
                return static::messageError(400, 'invalid_params');
            }
        }

        // The same comment again: a post whose answer did not come back (a slow mail or
        // Teams notice, a lost connection) keeps its text in the box, and the person sends it once
        // more - or the button is pressed twice. The same author, the same issue and the same text
        // within PmPortalController::DUPLICATE_SECONDS make no second comment: nothing is written,
        // nobody is told, and the caller answers with the issue as it stands.
        if ($comment !== '' && !$changed && static::recentSameComment($issue, $issue_name, $comment)) {
            return ['notice_to' => [], 'duplicate' => true];
        }

        // Review request: with "review" ticked, the people picked to
        // be told are also asked to confirm the comment. It hangs off the
        // comment, so a status change alone asks nobody; and only people who
        // can read the issue can be asked - anybody else could never open it
        // to confirm, and would stand there as pending for ever.
        $reviewers = [];
        if ($comment !== '' && static::wantsReview($request)) {
            $reviewers = array_values(array_diff(
                PortalMembership::filterReaders($issue, static::pickedUsers($request)),
                [intval(\Exment::getUserId())]
            ));
        }

        // Every bell Exment rings for this write - the table's notify for the
        // status change and for the comment, the @mention pipeline - is a row
        // past this mark. The portal's own bell then skips whoever got one.
        $bell_mark = intval(NotifyNavbar::withoutGlobalScopes()->max('id'));

        if ($changed) {
            try {
                $issue->setValue([$status_column => $status_to])->save();
            } catch (ValidationException $e) {
                // PortalRules refused it (a sub-issue where sub-issues are
                // off, say); its sentence says what to change.
                return static::validationError($e);
            } catch (\Throwable $e) {
                Log::error('pm_portal status change of issue ' . $issue->id . ' failed: ' . $e->getMessage(), ['exception' => $e]);

                return PortalDefinition::jsonError(500, 'save_failed');
            }
        }

        // The address the bells, the mail and Teams link to: the comment
        // itself once there is one (the screen scrolls to it), else the issue.
        $notice_url = $portal->issueUrl($project, $issue);
        $comment_id = null;
        if ($comment !== '') {
            try {
                $model = CustomTable::getEloquent(SystemTableName::COMMENT)->getValueModel();
                $model->parent_id = $issue->id;
                $model->parent_type = $issue_name;
                $model->setValue(['comment_detail' => $comment]);
                $model->save();
            } catch (\Throwable $e) {
                // A status changed just before stays changed; posting again
                // finds it moved and answers "stale" with the fresh issue,
                // rather than moving it twice.
                Log::error('pm_portal comment on issue ' . $issue->id . ' failed: ' . $e->getMessage(), ['exception' => $e]);

                return PortalDefinition::jsonError(500, 'save_failed');
            }

            // Stars are kept by comment id, and an id comes round again after
            // Exment's refreshdata empties the comment table. A comment this
            // new cannot have been starred yet.
            Star::purge('comment', $model->id);
            $comment_id = $model->id;
            $notice_url = PmPortalController::commentUrl($notice_url, $model->id);

            // Review request: the picked people are asked to
            // confirm this comment. After the purge above, which would take
            // these rows with it. A failure here costs the request, never the
            // comment: it is saved, and an error answer would get it posted
            // twice.
            if (!empty($reviewers)) {
                try {
                    Star::askReview('comment', $model->id, $reviewers);
                } catch (\Throwable $e) {
                    $reviewers = [];
                    Log::error('pm_portal review request on comment ' . $model->id . ' failed: ' . $e->getMessage(), ['exception' => $e]);
                }
            }

            // What Exment's own comment form does next (DefaultShow::addComment):
            // the issue table's notifications for a comment - its assignees,
            // notified users and creator - which a portal comment never rang.
            // (as Exment shows it, from here on: masked where the site keeps the comments encrypted)
            $comment = strval(array_get(EncryptedText::of($model), 'comment_detail', ''));
            static::runTableNotifies($issue, NotifySavedType::COMMENT, ['comment' => $comment]);
            // the project's chat channels that take comments, after the answer
            PortalChannels::commented($issue, $comment);
        }

        // ---- the portal's own bell: picked people + watchers.
        // @mentions are NOT handled here: saving the comment already runs the
        // core mention pipeline (notifyMentionedUsersInComment), and the mark
        // above keeps the people it told from being told twice.
        $lines = [];
        if ($changed) {
            // the names of the statuses, as the portal shows them
            $label = function ($key) use ($statusLabel, $status_meta) {
                return $statusLabel($status_meta, $key);
            };
            $lines[] = strval(PortalDefinition::trans('message.status_changed_body', [
                'from' => $label($status_old),
                'to' => $label($status_to),
            ]));
        }
        if ($comment !== '') {
            $lines[] = $comment;
        }
        if (!empty($reviewers)) {
            // First, and with the names: the bell and the mail are where the
            // asked person learns that this one is theirs to answer.
            array_unshift($lines, strval(PortalDefinition::trans('message.review_request_body', [
                'names' => implode('、', array_column($portal->usersFor($reviewers), 'n')),
            ])));
        }
        try {
            static::ringPortalBells($portal, $request, $project, $issue, $bell_mark, implode("\n", $lines), $notice_url);
        } catch (\Throwable $e) {
            // Saved is saved: an error answer now would only get the comment
            // posted a second time.
            Log::error('pm_portal bells for issue ' . $issue->id . ' failed: ' . $e->getMessage(), ['exception' => $e]);
        }

        // The writer has seen what they wrote: their read receipt moves on.
        Star::markRead($issue_name, $issue->id, \Exment::getUserId());

        // The mail and Teams: everyone who got a bell for this write, as each of them
        // chose (or the default of the site); "also by e-mail" mails all of them. After the
        // answer has gone out.
        PortalTeams::afterResponse(
            $issue_name,
            $issue,
            $bell_mark,
            \Exment::getUserId(),
            'updated',
            $portal->issueKey($project, $issue->id),
            strval(array_get(EncryptedText::of($issue), array_get($def['issue'], 'subject'), '')),
            $lines,
            $notice_url,
            static::wantsMail($request)
        );
        // "also by Teams" - to the people of these bells who would not get it anyway.
        if (static::wantsTeams($request)) {
            PortalNotifyTo::teamsAfterResponse(
                $issue_name,
                $issue,
                $bell_mark,
                \Exment::getUserId(),
                'updated',
                $portal->issueKey($project, $issue->id),
                strval(array_get(EncryptedText::of($issue), array_get($def['issue'], 'subject'), '')),
                $lines,
                $notice_url,
                intval($project->id)
            );
        }

        return ['notice_to' => static::noticeTo($portal, $issue_name, $issue, $bell_mark, $request, intval($project->id), $comment_id)];
    }

    // ---------------------------------------------------------------- the steps

    /**
     * Whether the login user wrote this very text on the issue within
     * PmPortalController::DUPLICATE_SECONDS.
     *
     * @param \Exceedone\Exment\Model\CustomValue $issue
     */
    public static function recentSameComment($issue, string $issue_name, string $comment): bool
    {
        $rows = getModelName(SystemTableName::COMMENT)::withoutGlobalScopes()
            ->where('parent_id', $issue->id)
            ->where('parent_type', $issue_name)
            ->where('created_user_id', \Exment::getUserId())
            ->where('created_at', '>=', now()->subSeconds(PmPortalController::DUPLICATE_SECONDS))
            ->orderByDesc('id')
            ->limit(10)
            ->get();
        foreach ($rows as $row) {
            if (trim(strval(array_get($row->value, 'comment_detail', ''))) === $comment) {
                return true;
            }
        }
        return false;
    }

    /**
     * A refusal: the code in `error` for the client to branch on, the
     * Japanese sentence in `message` for it to show. `detail` is data - a
     * count, an id - and never the text of an exception.
     *
     * @param ErrorCode|string|true|null $detail
     */
    public static function err(int $code, string $key, $detail = null): JsonResponse
    {
        $extra = [];
        // An ErrorCode cast to a string is a bare number such as "101".
        if ($detail instanceof ErrorCode) {
            $extra['code'] = strval($detail);
            // A core refusal more precise than "no permission" - a workflow
            // lock, a missing row - is already a Japanese sentence; keep it
            // over the generic one for the code.
            if (strval($detail) !== ErrorCode::PERMISSION_DENY) {
                $extra['message'] = static::reasonText($detail);
            }
        }
        if ($detail !== null && $detail !== true) { $extra['detail'] = static::reasonText($detail); }

        $count = is_scalar($detail) ? strval($detail) : '';
        return PortalDefinition::jsonError($code, $key, $extra, ['count' => $count]);
    }

    /**
     * @param ErrorCode|string|mixed $reason
     */
    public static function reasonText($reason): string
    {
        return $reason instanceof ErrorCode ? strval($reason->getMessage()) : strval($reason);
    }

    /**
     * A 500 for a failure nobody planned for. The exception text goes to the
     * log only: a QueryException prints the SQL, the host and the database
     * name, and none of it is anything a person on the screen can act on.
     */
    public static function failed(string $key, \Throwable $e): JsonResponse
    {
        // Exment's editor column reads every markdown image
        // "![..](src)" and asks the storage whether src exists; a src such as
        // "..." becomes the filename ".." and Flysystem throws. Until Exment
        // itself is fixed, say what to change instead of a bare 500.
        if ($e instanceof \League\Flysystem\PathTraversalDetected
            || stripos($e->getMessage(), 'Path traversal detected') !== false) {
            Log::warning('pm_portal lightapi ' . $key . ': markdown image with an invalid location: ' . $e->getMessage());
            $message = strval(PortalDefinition::trans('message.image_location'));

            return response()->json([
                'ok' => false,
                'error' => 'validation',
                'message' => $message,
                'fields' => ['description' => [$message]],
            ], 422);
        }

        Log::error('pm_portal lightapi ' . $key . ': ' . $e->getMessage(), ['exception' => $e]);

        return static::err(500, $key);
    }

    /**
     * A write to the issue-link table, judged on the issues it joins.
     *
     * A link row names two issues but belongs to no project, so no role or
     * share can say who may touch it. Members used to hold edit_all on the
     * table, which let Exment's own grid and REST API list, repoint and
     * delete every link in the space; those grants are gone, and the portal
     * applies PortalRules::linkRefusal() here instead - the same rule the
     * saving event and the destroy validator apply on every other path.
     *
     * Returns null for every other table, so callers can apply it blindly.
     *
     * @param array<string, mixed>|null $value the columns about to be written;
     *        null for a delete
     * @param mixed $row the link being changed or deleted; null on create
     */
    public static function guardIssueLink(CustomTable $table, ?array $value, $row = null): ?JsonResponse
    {
        if (!static::isIssueLinkTable($table)) {
            return null;
        }

        $old = $row ? (array) $row->value : null;
        $new = $value === null ? null : array_merge($old ?? [], $value);
        $refusal = PortalRules::linkRefusal(PortalDefinition::config(), $old, $new);
        if ($refusal !== null) {
            return static::err($refusal === 'link_invalid' ? 400 : 403, $refusal);
        }
        if ($new !== null && PortalRules::linkTaken($table, $new, $row ? intval($row->id) : null)) {
            return static::err(409, 'link_duplicate');
        }

        return null;
    }

    /**
     * The display key of an issue that does not belong to the project on
     * screen: its own project's key, plus its id.
     *
     * Mirrors PmPortalController::issueKey. An issue is tied to its project
     * by Exment's parent relation, so one extra lookup is all it takes; an
     * orphan row falls back to the same '#' the controller uses.
     */
    public static function issueCardKey($row): string
    {
        $key = '';
        $def = PortalDefinition::config();
        $project_table = CustomTable::getEloquent(array_get($def, 'project_table'));
        if (isset($project_table) && !is_nullorempty($row->parent_id)) {
            $project = $project_table->getValueModel()->find($row->parent_id);
            if ($project) {
                $key = strtoupper(strval(array_get($project->value, array_get($def['project'], 'key'), '')));
            }
        }

        return ($key !== '' ? $key : '#') . '-' . $row->id;
    }

    /**
     * Is this the issue-link table? Asked by the endpoints that have no row to
     * check against, and so can only refuse the table outright.
     */
    public static function isIssueLinkTable(CustomTable $table): bool
    {
        return $table->table_name === strval(array_get(PortalDefinition::config(), 'related_table'));
    }

    /**
     * A 422 for a text longer than the portal takes (PortalDefinition::maxBody()), or null.
     *
     * @param array<string, mixed> $values
     */
    public static function tooLong(array $values): ?JsonResponse
    {
        foreach ($values as $name => $v) {
            if (is_string($v) && mb_strlen($v) > PortalDefinition::maxBody()) {
                $message = strval(PortalDefinition::trans('message.too_long', ['max' => number_format(PortalDefinition::maxBody())]));

                return response()->json(['ok' => false, 'error' => 'validation', 'message' => $message, 'fields' => [$name => [$message]]], 422);
            }
        }

        return null;
    }

    /**
     * The 422 for a value the table's validator refused, with the per-field
     * sentences the form puts under each input.
     */
    public static function invalid(ValidationException $e): JsonResponse
    {
        $fields = static::validationFields($e);
        $extra = ['fields' => $fields];

        // The first field's own sentence says more than "the input is wrong",
        // and a screen with no input for that field - the dock, a quick add
        // box - shows nothing else.
        foreach ($fields as $messages) {
            $first = is_array($messages) ? reset($messages) : null;
            if (is_string($first) && $first !== '') {
                $extra['message'] = $first;
                break;
            }
        }

        return PortalDefinition::jsonError(422, 'validation', $extra);
    }

    /**
     * Key validation messages by column name.
     *
     * Two validators guard a save and they disagree on naming. Exment's own
     * rules report against the payload path, so a bad project key arrives as
     * "value.project_code", while PortalRules reports the plain column name.
     * The client looks a field up by its column name alone, so a prefixed key
     * matches nothing: the input is never marked and the message is dropped,
     * leaving only a generic error toast. Normalise here, at the boundary, so
     * every consumer sees one shape.
     *
     * @return array<string, array<int, string>>
     */
    public static function validationFields(ValidationException $e): array
    {
        $out = [];
        foreach ($e->validator->errors()->toArray() as $key => $messages) {
            $name = preg_replace('/^value\./', '', strval($key));
            // A multi-value column reports per index ("category.0"); the form
            // has one input for the column, so fold the indexes together.
            $name = explode('.', $name)[0];
            $out[$name] = array_merge($out[$name] ?? [], (array) $messages);
        }

        return $out;
    }

    /**
     * The columns a client may write: every custom column but the ones the
     * system fills in. An auto number keeps whatever value it is handed -
     * Exment numbers only a row whose field is empty - so a client could
     * pick an issue key of its own, or copy another issue's.
     *
     * @return array<string, bool>
     */
    public static function writableColumns(CustomTable $table): array
    {
        $names = [];
        foreach ($table->custom_columns as $c) {
            if ($c->column_type !== ColumnType::AUTO_NUMBER) {
                $names[$c->column_name] = true;
            }
        }

        return $names;
    }

    /**
     * Read an optional parent relation from the request body.
     *
     * Returns null when the caller did not ask for one, an error
     * response when the pair is incomplete or points at something that
     * does not exist, and ['id' => int, 'type' => string] otherwise. The
     * parent table has to be a real custom table and the parent row has
     * to be one the caller may write under - editable, or merely readable
     * when the table turns editable_with_parent off - so this cannot be
     * used to attach a row to data the user may only look at.
     *
     * Readable is not on its own enough, though: the pair arrives in the
     * request body, so without the relation check below a caller could
     * file an issue under a wiki page, or any other row they happen to
     * be able to read. Nothing rejects that afterwards and no screen
     * lists it, because every portal list looks for rows whose parent is
     * a project - so the row is simply lost. Only a declared one-to-many
     * parent of this table is accepted.
     *
     * @return array<string, mixed>|JsonResponse|null
     */
    public static function resolveParent(Request $request, CustomTable $table)
    {
        $parentId = $request->input('parent_id', $request->input('value.parent_id'));
        $parentType = $request->input('parent_type', $request->input('value.parent_type'));
        if (is_nullorempty($parentId) && is_nullorempty($parentType)) {
            return null;
        }
        if (is_nullorempty($parentId) || is_nullorempty($parentType)) {
            // parent_id and parent_type only make sense together.
            return static::err(400, 'parent_incomplete');
        }

        $parentTable = CustomTable::getEloquent($parentType);
        if (!$parentTable) {
            return static::err(400, 'parent_table_not_found', strval($parentType));
        }
        if (!CustomRelation::getRelationByParentChild($parentTable, $table, RelationType::ONE_TO_MANY)) {
            return static::err(400, 'parent_not_related', $parentTable->table_name . ' -> ' . $table->table_name);
        }
        $parentRow = $parentTable->getValueModel()->find($parentId);
        if (!$parentRow) {
            return static::err(404, 'parent_not_found', $parentType . ':' . $parentId);
        }
        if (!$parentTable->hasPermissionData($parentRow)) {
            return static::err(403, 'parent_forbidden', ErrorCode::PERMISSION_DENY());
        }

        // Readable is the floor, not the rule. Exment creates, edits and
        // deletes a child row only where its parent is editable, unless the
        // table turns editable_with_parent off - the admin grid and show
        // screens drop those actions otherwise. The parent arrives in the
        // body here, so without the same check a project's viewer could file
        // issues and wiki pages into it, or move a row of their own into it.
        $allowed = boolval($table->getOption('editable_with_parent') ?? 1)
            ? PortalDefinition::enableEdit($parentRow, true)
            : $parentRow->enableAccess();
        if ($allowed !== true) {
            return static::err(403, 'parent_forbidden', $allowed instanceof ErrorCode ? $allowed : ErrorCode::PERMISSION_DENY());
        }

        return ['id' => intval($parentRow->id), 'type' => $parentTable->table_name];
    }

    /**
     * Whether rows of this table live inside a project: issues and wiki
     * pages. A new one needs a project to go in (PortalRules::placement()).
     */
    public static function livesInProject(CustomTable $table): bool
    {
        $def = PortalDefinition::config();

        return in_array($table->table_name, [strval(array_get($def, 'issue_table')), strval(array_get($def, 'wiki_table'))], true);
    }

    /**
     * Let a caller keep using the words a column accepted before the schema
     * upgrade turned it into a table pointer.
     *
     * Only word-shaped values on a select_table column are touched, and only
     * when the upgrade recorded a translation for them; anything else is passed
     * through untouched so a genuinely wrong value still fails validation
     * rather than being quietly swallowed.
     *
     * @param CustomTable $table
     * @param array<string, mixed> $values
     * @param string|int|null $parent_id
     * @return array<string, mixed>
     */
    public static function acceptLegacyValues(CustomTable $table, array $values, $parent_id = null): array
    {
        foreach ($table->custom_columns as $column) {
            $name = $column->column_name;
            if ($column->column_type != ColumnType::SELECT_TABLE || !array_key_exists($name, $values)) {
                continue;
            }

            $value = $values[$name];
            if (!is_string($value) || $value === '' || ctype_digit($value)) {
                continue;
            }

            $id = PortalUpgrade::legacyValue($name, $value, $parent_id);
            if (isset($id)) {
                $values[$name] = $id;
            }
        }

        return $values;
    }

    public static function persistRow(CustomTable $table, $row, array $value): array
    {
        $editors = [];
        $before = [];
        // A date and time the user typed is in the user's time zone; the
        // database keeps the time of the site. (A date alone, and a time
        // alone, are kept as typed.)
        if (PortalTime::differs()) {
            foreach ($table->custom_columns_cache as $column) {
                if ($column->column_type === ColumnType::DATETIME && isset($value[$column->column_name])) {
                    $value[$column->column_name] = PortalTime::fromUser($value[$column->column_name]);
                }
            }
        }
        foreach ($table->custom_columns_cache as $column) {
            if ($column->column_type !== ColumnType::EDITOR
                || !isset($value[$column->column_name]) || !is_string($value[$column->column_name])
                || !str_contains($value[$column->column_name], admin_urls('tmpfiles'))) {
                continue;
            }
            $item = $column->column_item;
            if ($item instanceof Editor) {
                $editors[$column->column_name] = $item;
                $before += $item->getPastedImageFiles($row);
            }
        }
        if (!$editors) {
            $row->setValueStrictly($value);
            $row->save();
            return [];
        }

        try {
            $row->getConnection()->transaction(function () use ($row, $value) {
                $row->setValueStrictly($value);
                $row->save();
            });
        } catch (\Throwable $error) {
            foreach ($editors as $item) {
                foreach ($item->getPastedImageFiles($row) as $uuid => $image) {
                    if (isset($before[$uuid])) { continue; }
                    try {
                        $temp = Storage::disk(Define::DISKNAME_TEMP_UPLOAD);
                        $uploads = Storage::disk(config('admin.upload.disk'));
                        if (!$temp->exists($image['temp_name'])
                            && !$temp->put($image['temp_name'], $uploads->get($image['file']->path))) {
                            throw new \RuntimeException('Could not restore a rolled-back clipboard image.');
                        }
                        if (!$uploads->delete($image['file']->path)) {
                            throw new \RuntimeException('Could not remove a rolled-back clipboard image.');
                        }
                    } catch (\Throwable $cleanupError) {
                        Log::error('PMPortal clipboard image rollback cleanup failed.', ['exception' => $cleanupError]);
                    }
                }
            }
            throw $error;
        }
        $urls = [];
        foreach ($editors as $name => $item) { $urls[$name] = $item->getPastedImageUrls($row); }
        return $urls;
    }

    /**
     * Who saved a row last, for the message that refuses to write over them.
     *
     * Decorative: a name that cannot be resolved leaves the message saying
     * only when the row moved, which is still the useful half.
     *
     * @param mixed $row
     * @return string|null
     */
    public static function rowUpdaterLabel($row)
    {
        if (is_nullorempty($row->updated_user_id)) { return null; }
        try {
            $userTable = CustomTable::getEloquent(SystemTableName::USER);
            if (!$userTable) { return null; }
            $user = $userTable->getValueModel()->find($row->updated_user_id);

            return $user ? (string) $user->getLabel() : null;
        } catch (\Throwable $e) {
            return null;
        }
    }

    /**
     * Whether a new row is an issue whose writer ticked "also send by e-mail".
     */
    public static function wantsIssueMail(Request $request, CustomTable $table): bool
    {
        if ($table->table_name !== strval(array_get(PortalDefinition::config(), 'issue_table'))) {
            return false;
        }
        $flag = $request->input('notify_mail');

        return is_scalar($flag) && in_array(strval($flag), ['1', 'true', 'on'], true);
    }

    /**
     * Whoever saved an issue has seen it as it now stands: their read receipt
     * moves on, so the list does not show them their own edit as unread news
     * and the issue does not list them as having read an older version.
     *
     * @param mixed $row
     */
    public static function markWriterRead(CustomTable $table, $row): void
    {
        if ($table->table_name !== strval(array_get(PortalDefinition::config(), 'issue_table'))) {
            return;
        }
        try {
            Star::markRead($table->table_name, $row->id, \Exment::getUserId());
        } catch (\Throwable $e) {
            Log::warning('pm_portal read mark for issue ' . $row->id . ' failed: ' . $e->getMessage());
        }
    }

    /**
     * Mail the people a new issue's bells went to (PortalMail), after the
     * answer is out. A failure here is logged: the issue is saved.
     *
     * @param mixed $row
     */
    public static function mailNewIssue(CustomTable $table, $row, int $bellMark, bool $mail = true): void
    {
        try {
            $def = PortalDefinition::config();
            $key = static::issueCardKey($row);
            $subject = strval(array_get(EncryptedText::of($row), array_get($def['issue'], 'subject'), ''));
            $description = strval(array_get(EncryptedText::of($row), array_get($def['issue'], 'description'), ''));
            // The description is editor HTML; the mail carries its text.
            $description = trim(html_entity_decode(strip_tags(preg_replace('/<br\s*\/?>|<\/p>/i', "\n", $description) ?? ''), ENT_QUOTES, 'UTF-8'));
            $body = strval(PortalDefinition::trans('mail_new_issue')) . ($description !== '' ? "\n\n" . $description : '');
            // The project by its code and the issue by its key, like the
            // other mails (PmPortalController::issueUrl()).
            $url = PortalDefinition::issueLinkUrl(PortalDefinition::projectUrlById($row->parent_id), PortalDefinition::issueAnchor($row));
            PortalTeams::afterResponse($table->table_name, $row, $bellMark, \Exment::getUserId(), 'new', $key, $subject, $description !== '' ? [mb_substr($description, 0, 500)] : [], $url, $mail);
        } catch (\Throwable $e) {
            Log::error('pm_portal mail for new issue ' . $row->id . ' failed: ' . $e->getMessage(), ['exception' => $e]);
        }
    }

    /**
     * What Exment's detail screen does after it stores a comment or a file
     * (DefaultShow::addComment, fileupload): every notification of the issue
     * table that listens for this kind of save gets to run. Without it the
     * issue's own "comment" notification never heard about anything posted
     * through the portal.
     *
     * One that fails is logged and skipped - what it reports on is saved.
     *
     * @param \Exceedone\Exment\Model\CustomValue $issue
     * @param string $saved_type NotifySavedType::COMMENT or ::ATTACHMENT
     * @param array<string, mixed> $options what Exment passes along: comment / attachment
     */
    public static function runTableNotifies($issue, string $saved_type, array $options): void
    {
        foreach (static::issueTable()->notifies as $notify) {
            try {
                $notify->notifyCreateUpdateUser($issue, $saved_type, $options);
            } catch (\Throwable $e) {
                Log::error('pm_portal ' . $saved_type . ' notify ' . $notify->id . ' failed for issue ' . $issue->id . ': ' . $e->getMessage(), ['exception' => $e]);
            }
        }
    }

    /**
     * A save that PortalRules refused, as a 422 worded by the rule itself. Its
     * sentence is already Japanese and names what to change, which beats the
     * generic line; that one is only the fallback.
     */
    public static function validationError(ValidationException $e): JsonResponse
    {
        $text = static::validationText($e);

        return PortalDefinition::jsonError(422, 'validation', $text !== null ? ['message' => $text] : []);
    }

    /**
     * The first sentence a ValidationException carries, or null.
     */
    public static function validationText(ValidationException $e): ?string
    {
        foreach ($e->errors() as $messages) {
            foreach ((array) $messages as $message) {
                if (is_string($message) && trim($message) !== '' && !PortalDefinition::isUnresolved($message)) {
                    return $message;
                }
            }
        }

        return null;
    }

    /**
     * A refusal in the shape every portal screen reads - ok false, the code in
     * `error`, the sentence to show in `message` - worded by the portal's own
     * message.* line of the same name. A key with no such line still reads as
     * Japanese, through api_error.
     *
     * @param array<string, mixed> $replace
     */
    public static function messageError(int $status, string $key, array $replace = []): JsonResponse
    {
        $text = PortalDefinition::trans('message.' . $key, $replace);
        $extra = PortalDefinition::isUnresolved($text) ? [] : ['message' => strval($text)];

        return PortalDefinition::jsonError($status, $key, $extra, $replace);
    }

    /**
     * The people the writer picked in the dock (notify_users), as user ids:
     * who the bell rings for, and who a review request asks. Capped, see
     * NOTIFY_PICK_LIMIT; whether each may read the issue is the caller's to
     * check (filterReaders).
     *
     * @return array<int, int>
     */
    public static function pickedUsers(Request $request): array
    {
        return collect((array) $request->get('notify_users', []))
            ->filter(function ($v) {
                return is_numeric($v) && intval($v) > 0;
            })
            ->map(function ($v) {
                return intval($v);
            })
            ->unique()
            ->take(static::NOTIFY_PICK_LIMIT)
            ->values()
            ->all();
    }

    /**
     * The portal's own bell for one update: whoever the poster picked, plus
     * everyone watching the issue - but only people who can read the issue.
     *
     * A bell carries the issue's title and the comment, and Exment's
     * notification page shows both without asking whether the reader may open
     * the issue. A watcher taken off the project, or any user id typed into
     * the request, would otherwise go on reading. Whoever Exment already rang
     * for this same write (rows past $bell_mark) is skipped as well: one
     * comment is one event, and one bell.
     *
     * Each bell is its own insert in its own try. The comment is saved by now,
     * and a failed bell must cost neither the other bells nor the answer - an
     * error here would only invite posting the same comment again.
     *
     * @param \Exceedone\Exment\Model\CustomValue $project
     * @param \Exceedone\Exment\Model\CustomValue $issue
     */
    public static function ringPortalBells(PmPortalController $portal, Request $request, $project, $issue, int $bell_mark, string $body, ?string $url = null): void
    {
        $me = intval(\Exment::getUserId());
        $issue_name = static::issueTable()->table_name;

        $watchers = Star::userIds(Star::TYPE_WATCH, $issue_name, $issue->id);
        $candidates = collect(static::pickedUsers($request))->merge($watchers)->unique()->values()->all();
        if (empty($candidates)) {
            return;
        }

        $rung = NotifyNavbar::withoutGlobalScopes()
            ->where('id', '>', $bell_mark)
            ->where('parent_type', $issue_name)
            ->where('parent_id', $issue->id)
            ->where('trigger_user_id', $me)
            ->pluck('target_user_id')
            ->map(function ($v) {
                return intval($v);
            })
            ->all();

        $targets = array_diff(PortalMembership::filterReaders($issue, $candidates), [$me], $rung);
        if (empty($targets)) {
            return;
        }

        $subject = PortalDefinition::notifySubject('[' . $portal->issueKey($project, $issue->id) . '] '
            . strval(array_get(EncryptedText::of($issue), array_get(PortalDefinition::config()['issue'], 'subject'), '')));
        // the issue's address under the text: on the notification's own page
        // it is the way to the issue
        $body = PortalDefinition::notifyBodyWithLink($body, $url ?? $portal->issueUrl($project, $issue));
        foreach ($targets as $target_user_id) {
            try {
                $notify = new NotifyNavbar();
                $notify->fill([
                    'notify_id' => 0,
                    'parent_id' => $issue->id,
                    'parent_type' => $issue_name,
                    'target_user_id' => $target_user_id,
                    'notify_subject' => $subject,
                    'notify_body' => $body,
                    'trigger_user_id' => $me,
                ]);
                $notify->save();
            } catch (\Throwable $e) {
                Log::warning('pm_portal bell to user ' . $target_user_id . ' on issue ' . $issue->id . ' failed: ' . $e->getMessage(), ['exception' => $e]);
            }
        }
    }

    /**
     * Who of the people the bells of this write went to gets it by mail and
     * who by Teams, by name. Empty lists when nobody does, or when it cannot
     * be told (the write is saved either way).
     *
     * @param \Exceedone\Exment\Model\CustomValue $issue
     * @return array{mail: array<int, string>, teams: array<int, string>}
     */
    public static function noticeTo(PmPortalController $portal, string $issue_name, $issue, int $bell_mark, Request $request, int $project_id, $comment_id = null): array
    {
        try {
            $targets = PortalMail::bellTargets($issue_name, intval($issue->id), $bell_mark, \Exment::getUserId());
            $plan = PortalNotifyTo::plan($targets, static::wantsMail($request), static::wantsTeams($request), $project_id);
            // kept under the comment (「メールで知らせた: 山田」), read back with the
            // detail drawn after this. A post with no comment has no line to keep it on.
            if (!is_null($comment_id) && (!empty($plan['mail']) || !empty($plan['teams']))) {
                Star::noticeLog('comment', $comment_id, $plan['mail'], $plan['teams']);
            }
            $names = $portal->usersFor(array_merge($plan['mail'], $plan['teams']));
            $name = function ($id) use ($names) {
                return strval(array_get($names, strval($id) . '.n', ''));
            };

            return [
                'mail' => array_values(array_filter(array_map($name, $plan['mail']))),
                'teams' => array_values(array_filter(array_map($name, $plan['teams']))),
            ];
        } catch (\Throwable $e) {
            Log::warning('pm_portal notice list for issue ' . $issue->id . ' failed: ' . $e->getMessage());

            return ['mail' => [], 'teams' => []];
        }
    }

    /**
     * Whether the writer ticked "ask them to confirm".
     */
    public static function wantsReview(Request $request): bool
    {
        $flag = $request->input('review');

        return is_scalar($flag) && in_array(strval($flag), ['1', 'true', 'on'], true);
    }

    /**
     * Whether the writer ticked "also send by e-mail".
     */
    public static function wantsMail(Request $request): bool
    {
        $flag = $request->input('notify_mail');

        return is_scalar($flag) && in_array(strval($flag), ['1', 'true', 'on'], true);
    }

    /**
     * Whether the writer ticked "also send by Teams".
     */
    public static function wantsTeams(Request $request): bool
    {
        $flag = $request->input('notify_teams');

        return PortalTeams::teamsAvailable() && is_scalar($flag) && in_array(strval($flag), ['1', 'true', 'on'], true);
    }
}
