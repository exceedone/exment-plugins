<?php

namespace App\Plugins\ExmentPM;

use Exceedone\Exment\Enums\SystemTableName;
use Illuminate\Http\Request;

/**
 * CP-1: the comments of an issue a page at a time.
 *
 * An issue's screen carries its latest comments only (commentsPage, 50 by default) and how many
 * there are; 「前のコメントをもっと見る」 reads the 50 before them (issueComments), as many times as
 * it is pressed. An issue of 20,000 comments sent and drew them all: about 17 s to open it in the
 * panel, 15 of them the browser drawing the comments.
 *
 * The history around the comments (the changes, the files, the commits) goes with them by time:
 * a part of the timeline holds what happened from its oldest comment on (until the newer part
 * begins), so the parts put one before the other are the whole timeline in its order, nothing
 * twice and nothing left out. The part with the first comment holds the rest (the issue made).
 *
 * exment.pmportal.comments_page: how many comments a part holds (0 = all of them, as before).
 */
trait PortalCommentPagingTrait
{
    /** At most this many comments in one part read down to a comment a link names (issueComments ?to=). */
    public static $commentsToMax = 5000;

    /** How many of an issue's comments its screen carries, and each 「もっと見る」 reads: 0 = all. */
    public static function commentsPage(): int
    {
        return max(0, intval(config('exment.pmportal.comments_page', 50)));
    }

    /**
     * The latest comments of these issues (commentsPage each), in the order they were made, and of
     * each issue that has more of them than that, the part sent: [rows, [issue id => part]] (part:
     * n - how many it has, more - how many earlier ones were not sent, before - the oldest one sent,
     * lower - its time: the history before it waits for the earlier comments, upper - null, rv - a
     * confirmation asked of the reader is waiting on one of its comments).
     * Queries: one for all of them when no issue has more than a page; else one for the numbers,
     * one for the issues that have no more than a page, one for each issue that has more (at most
     * the issues asked for - thirty at a time - whatever the number of comments) and one for the
     * confirmations.
     *
     * @param array<int, int> $ids
     * @return array{0: \Illuminate\Support\Collection, 1: array<int, array<string, mixed>>}
     */
    protected function pagedComments(string $issue_name, array $ids): array
    {
        $model = getModelName(SystemTableName::COMMENT);
        $limit = static::commentsPage();
        if ($limit <= 0 || empty($ids)) {
            return [$model::whereIn('parent_id', $ids)->where('parent_type', $issue_name)->get(), []];
        }
        // how many comments each issue has (the same rows the screen reads: Exment's scopes applied)
        $counts = [];
        foreach ($model::whereIn('parent_id', $ids)->where('parent_type', $issue_name)->toBase()
            ->groupBy('parent_id')->select('parent_id')->selectRaw('count(*) as n')->get() as $row) {
            $counts[intval($row->parent_id)] = intval($row->n);
        }
        $small = [];
        $big = [];
        foreach ($ids as $id) {
            $n = $counts[intval($id)] ?? 0;
            if ($n > $limit) {
                $big[] = intval($id);
            } elseif ($n > 0) {
                $small[] = intval($id);
            }
        }
        $rows = !empty($small)
            ? $model::whereIn('parent_id', $small)->where('parent_type', $issue_name)->get()
            : (new $model())->newCollection();
        $pages = [];
        foreach ($big as $id) {
            // the latest, newest first (sorted over the ids only: sortedRows), then in their order
            $latest = array_reverse(static::sortedRows(
                $model::where('parent_id', $id)->where('parent_type', $issue_name),
                [['created_at', 'desc'], ['id', 'desc']],
                $limit
            ));
            if (empty($latest)) {
                continue;
            }
            $rows = $rows->concat($latest);
            $oldest = $latest[0];
            $pages[$id] = [
                'n' => $counts[$id],
                'more' => max(0, $counts[$id] - count($latest)),
                'before' => intval($oldest->id),
                'lower' => strval($oldest->created_at),
                'upper' => null,
            ];
        }
        if (!empty($pages)) {
            // a confirmation asked of the reader may wait on a comment not sent: the list's 確認待ち
            foreach (array_keys($this->reviewPendingIssues(array_keys($pages), \Exment::getUserId())) as $id) {
                $pages[intval($id)]['rv'] = true;
            }
        }

        return [$rows->values(), $pages];
    }

    /**
     * What the screen is told of the comments not sent: how many, which comment they come before,
     * whether a confirmation asked of the reader waits on one of the issue's comments; null when
     * every comment was sent.
     *
     * @param array<string, mixed>|null $page
     * @return array<string, mixed>|null
     */
    protected function commentsMore(?array $page): ?array
    {
        if ($page === null || intval($page['more'] ?? 0) <= 0) {
            return null;
        }

        return ['n' => intval($page['more']), 'before' => intval($page['before']), 'rv' => !empty($page['rv'])];
    }

    /**
     * The timeline of a part: its comments, and the rest of the history from the time of its
     * oldest comment (lower, included) until the newer part begins (upper, not included). Every
     * line without a part (all the comments were sent).
     *
     * @param array<int, array<string, mixed>> $timeline sorted, each line with its ts
     * @param array<string, mixed>|null $page
     * @return array<int, array<string, mixed>>
     */
    protected static function timelineWithin(array $timeline, ?array $page): array
    {
        $lower = $page['lower'] ?? null;
        $upper = $page['upper'] ?? null;
        if ($lower === null && $upper === null) {
            return $timeline;
        }

        return array_values(array_filter($timeline, function ($line) use ($lower, $upper) {
            if (($line['tp'] ?? '') === 'cmt') {
                return true;
            }
            $ts = strval($line['ts'] ?? '');
            if ($lower !== null && strcmp($ts, strval($lower)) < 0) {
                return false;
            }

            return $upper === null || strcmp($ts, strval($upper)) < 0;
        }));
    }

    /**
     * The rows of a query between two times (created_at): from (included), to (not included);
     * either may be null (no bound).
     *
     * @param \Illuminate\Database\Query\Builder|\Illuminate\Database\Eloquent\Builder $query
     * @return \Illuminate\Database\Query\Builder|\Illuminate\Database\Eloquent\Builder
     */
    protected static function betweenTimes($query, ?string $from, ?string $to)
    {
        if ($from !== null) {
            $query->where('created_at', '>=', $from);
        }
        if ($to !== null) {
            $query->where('created_at', '<', $to);
        }

        return $query;
    }

    /**
     * The comments of an issue made before one of them (before), newest first: the next part to
     * show above it. ?to=<comment id>: down to that comment, a link to it naming it (at most
     * $commentsToMax); a comment of another issue, or one already shown, is not followed.
     *
     * @return array<string, mixed>|null the part (commentWindow), null when "before" is not a comment of the issue
     */
    protected function commentWindow($issue, int $before, int $to = 0): ?array
    {
        $model = getModelName(SystemTableName::COMMENT);
        $issue_name = $this->issue_table->table_name;
        $of = function () use ($model, $issue, $issue_name) {
            return $model::where('parent_id', intval($issue->id))->where('parent_type', $issue_name);
        };
        $cursor = $before > 0 ? $of()->where('id', $before)->first() : null;
        if (!isset($cursor)) {
            return null;
        }
        $upper = strval($cursor->created_at);
        // made before a comment: an earlier time, or the same time and a smaller id
        $earlier = function ($query, string $at, int $id) {
            return $query->where(function ($q) use ($at, $id) {
                $q->where('created_at', '<', $at)->orWhere(function ($q2) use ($at, $id) {
                    $q2->where('created_at', '=', $at)->where('id', '<', $id);
                });
            });
        };
        $limit = static::commentsPage() ?: static::$commentsToMax;
        $query = $earlier($of(), $upper, intval($cursor->id));
        $target = $to > 0 && $to !== $before ? $of()->where('id', $to)->first() : null;
        if (isset($target)) {
            $at = strval($target->created_at);
            $older = strcmp($at, $upper) < 0 || ($at === $upper && intval($target->id) < intval($cursor->id));
            if ($older) {
                // from that comment on: its time and later, not one of the same time made before it
                $query->where(function ($q) use ($at, $target) {
                    $q->where('created_at', '>', $at)->orWhere(function ($q2) use ($at, $target) {
                        $q2->where('created_at', '=', $at)->where('id', '>=', intval($target->id));
                    });
                });
                $limit = max($limit, static::$commentsToMax);
            }
        }
        $rows = array_reverse(static::sortedRows($query, [['created_at', 'desc'], ['id', 'desc']], $limit));
        $more = 0;
        $lower = null;
        if (!empty($rows)) {
            $oldest = $rows[0];
            $more = $earlier($of(), strval($oldest->created_at), intval($oldest->id))->count();
            $lower = $more > 0 ? strval($oldest->created_at) : null;
        }

        return [
            'rows' => (new $model())->newCollection($rows),
            'n' => null,
            'more' => $more,
            'before' => !empty($rows) ? intval($rows[0]->id) : $before,
            'lower' => $lower,
            'upper' => $upper,
        ];
    }

    /**
     * GET {id}/issue/{issue_id}/comments?before=<comment id>[&to=<comment id>]: the part of an
     * issue's timeline before the comment the screen shows first - the 50 comments before it and
     * the history of their time (or the comments down to "to", a link naming an older one) - with
     * what is left (more) and the people it names. The same rights as the issue's screen
     * (findIssue: 404 / 403). 409 when "before" is no longer a comment of the issue (deleted):
     * the screen reads the issue again.
     */
    public function issueComments(Request $request, $id, $issue_id)
    {
        $project = $this->findProject($id);
        $issue = $this->findIssue($project, $issue_id);
        $before = $request->query('before');
        $to = $request->query('to');
        $before = is_scalar($before) && ctype_digit(strval($before)) ? intval($before) : 0;
        $to = is_scalar($to) && ctype_digit(strval($to)) ? intval($to) : 0;
        if ($before <= 0) {
            return $this->messageError(400, 'invalid_params');
        }
        $window = $this->commentWindow($issue, $before, $to);
        if ($window === null) {
            return $this->messageError(409, 'not_found');
        }
        $detail = $this->detailsFor($project, collect([$issue]), \Exment::getUserId(), $window);
        $one = array_get($detail, strval($issue->id), []);
        $part = ['timeline' => (array) ($one['timeline'] ?? [])];

        return response()->json([
            'ok' => true,
            'issue' => intval($issue->id),
            'before' => $before,
            'timeline' => $part['timeline'],
            'more' => $this->commentsMore($window),
            'users' => $this->usersFor($this->detailUserIds($part)),
        ], 200, ['Cache-Control' => 'no-store, private']);
    }
}
