<?php

namespace App\Plugins\ExmentPM;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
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
 * The first version runs the same actions as the screens (LightApiController::create and update,
 * PmPortalController::postComment) with the values it is given, so that nothing a screen checks is
 * missed. The work moves into this class later without changing how it is called.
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
}
