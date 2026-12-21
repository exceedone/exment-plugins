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
 * A link to a comment not on the screen (CP-2) reads that comment with 25 on each side, at any
 * distance: the screen then has gaps (「（N 件のコメント）もっと見る」), each filled 50 at a time.
 *
 * exment.pmportal.comments_page: how many comments a part holds (0 = all of them, as before).
 */
trait PortalCommentPagingTrait
{
    /** At most this many comments in one part read down to a comment (issueComments ?to=: what the reader had opened, read again). */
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
     * A part of an issue's comments, within a gap of what the screen shows: after the comment
     * "after" (not included) and before the comment "before" (not included), either may be missing
     * (the start, the end of the comments). Which comments:
     *   - around=<id>: that comment with up to 25 before and 25 after it, a link naming it (CP-2: at
     *     any distance, at the cost of one page); ['out' => true] when it is not inside the gap;
     *   - to=<id>[,<id>..]: from that comment (included; the first of them still there) up to "before",
     *     at most $commentsToMax (the screen reading again what the reader had opened);
     *   - "after" given: the 50 right after it (the gap filled from its older side);
     *   - else: the 50 right before "before".
     * With the times the history of the part lies between (lower, upper: see timelineWithin) and
     * how many comments of the gap are left before (older) and after (newer) the part.
     *
     * @param array{before?: int, after?: int, to?: array<int, int>, around?: int} $ask
     * @return array<string, mixed>|null the part, null when a comment named is not one of the issue
     */
    protected function commentWindow($issue, array $ask): ?array
    {
        $model = getModelName(SystemTableName::COMMENT);
        $issue_name = $this->issue_table->table_name;
        $of = function () use ($model, $issue, $issue_name) {
            return $model::where('parent_id', intval($issue->id))->where('parent_type', $issue_name);
        };
        $find = function (int $id) use ($of) {
            return $id > 0 ? $of()->where('id', $id)->first() : null;
        };
        // made before / after a comment: an earlier (later) time, or the same time and a smaller (bigger) id
        $earlier = function ($query, $c) {
            $at = strval($c->created_at);
            $id = intval($c->id);

            return $query->where(function ($q) use ($at, $id) {
                $q->where('created_at', '<', $at)->orWhere(function ($q2) use ($at, $id) {
                    $q2->where('created_at', '=', $at)->where('id', '<', $id);
                });
            });
        };
        $later = function ($query, $c) {
            $at = strval($c->created_at);
            $id = intval($c->id);

            return $query->where(function ($q) use ($at, $id) {
                $q->where('created_at', '>', $at)->orWhere(function ($q2) use ($at, $id) {
                    $q2->where('created_at', '=', $at)->where('id', '>', $id);
                });
            });
        };
        $cmp = function ($x, $y) {
            return strcmp(strval($x->created_at), strval($y->created_at)) ?: (intval($x->id) <=> intval($y->id));
        };
        $before = $find(intval($ask['before'] ?? 0));
        $after = $find(intval($ask['after'] ?? 0));
        if ((intval($ask['before'] ?? 0) > 0 && !isset($before)) || (intval($ask['after'] ?? 0) > 0 && !isset($after))) {
            return null;
        }
        // the gap: between the two
        $gap = function () use ($of, $before, $after, $earlier, $later) {
            $q = $of();
            if (isset($before)) {
                $earlier($q, $before);
            }
            if (isset($after)) {
                $later($q, $after);
            }

            return $q;
        };
        $page = static::commentsPage() ?: static::$commentsToMax;
        $desc = [['created_at', 'desc'], ['id', 'desc']];
        $asc = [['created_at', 'asc'], ['id', 'asc']];
        $around = intval($ask['around'] ?? 0);
        // to: the comment to read down to, or the first of several that is still there (the screen names the
        // first three it had read: one may have been deleted since)
        $target = null;
        foreach (array_slice((array) ($ask['to'] ?? []), 0, 5) as $one) {
            if (intval($one) > 0 && ($target = $find(intval($one))) !== null) {
                break;
            }
        }
        if ($around > 0) {
            $target = $find($around);
            if (!isset($target)) {
                return null;
            }
            if ((isset($before) && $cmp($target, $before) >= 0) || (isset($after) && $cmp($target, $after) <= 0)) {
                return ['out' => true];
            }
            $half = intdiv($page, 2);
            $rows = array_merge(
                array_reverse(static::sortedRows($earlier($gap(), $target), $desc, $half)),
                [$target],
                static::sortedRows($later($gap(), $target), $asc, max(0, $page - $half))
            );
        } elseif ($target !== null && (!isset($before) || $cmp($target, $before) < 0)) {
            $q = $gap();
            $q->where(function ($w) use ($target, $later) {
                $w->where('id', intval($target->id))->orWhere(function ($w2) use ($target, $later) {
                    $later($w2, $target);
                });
            });
            $rows = array_reverse(static::sortedRows($q, $desc, max($page, static::$commentsToMax)));
        } elseif (isset($after)) {
            $rows = static::sortedRows($gap(), $asc, $page);
        } else {
            $rows = array_reverse(static::sortedRows($gap(), $desc, $page));
        }
        if (empty($rows)) {
            // nothing in the gap: no history either (an empty span of time)
            return ['rows' => (new $model())->newCollection(), 'n' => null, 'more' => 0, 'older' => 0, 'newer' => 0,
                'first' => null, 'last' => null, 'before' => intval($ask['before'] ?? 0), 'lower' => '', 'upper' => ''];
        }
        $first = $rows[0];
        $last = $rows[count($rows) - 1];
        $older = $earlier($gap(), $first)->count();
        $newer = $later($gap(), $last)->count();
        // the history of the part: from its first comment (from the start when it is the first of all)
        // up to the comment after its last (to the end when it is the last of all)
        $lower = $earlier($of(), $first)->exists() ? strval($first->created_at) : null;
        $next = static::sortedRows($later($of(), $last), $asc, 1);
        $upper = !empty($next) ? strval($next[0]->created_at) : null;

        return [
            'rows' => (new $model())->newCollection($rows),
            'n' => null,
            'more' => $older,
            'older' => $older,
            'newer' => $newer,
            'first' => intval($first->id),
            'last' => intval($last->id),
            'before' => intval($first->id),
            'lower' => $lower,
            'upper' => $upper,
        ];
    }

    /**
     * GET {id}/issue/{issue_id}/comments: a part of an issue's comments with the history of their
     * time (commentWindow): ?before=<id> (the 50 before it), ?after=<id>[&before=<id>] (the 50
     * after it, within the gap), ?around=<id>[&after=..][&before=..] (a comment a link names, with
     * 25 on each side), ?before=<id>&to=<id> (down to a comment). Answers the timeline of the part,
     * its first and last comment, how many comments of the gap are left before it (older) and after
     * it (newer), and the people it names; out: true - the comment asked for is not in that gap.
     * The same rights as the issue's screen (findIssue: 404 / 403). 409 when a comment named is not
     * one of the issue (deleted, another issue's): the screen says so, or reads the issue again.
     */
    public function issueComments(Request $request, $id, $issue_id)
    {
        $project = $this->findProject($id);
        $issue = $this->findIssue($project, $issue_id);
        $ask = [];
        foreach (['before', 'after', 'around'] as $name) {
            $v = $request->query($name);
            $ask[$name] = is_scalar($v) && ctype_digit(strval($v)) ? intval($v) : 0;
        }
        $to = $request->query('to');
        $ask['to'] = is_scalar($to) && preg_match('/^\d+(,\d+){0,4}$/', strval($to)) ? array_map('intval', explode(',', strval($to))) : [];
        if ($ask['before'] <= 0 && $ask['after'] <= 0 && $ask['around'] <= 0) {
            return $this->messageError(400, 'invalid_params');
        }
        $window = $this->commentWindow($issue, $ask);
        if ($window === null) {
            return $this->messageError(409, 'not_found');
        }
        if (!empty($window['out'])) {
            return response()->json(['ok' => true, 'issue' => intval($issue->id), 'out' => true], 200, ['Cache-Control' => 'no-store, private']);
        }
        $detail = $this->detailsFor($project, collect([$issue]), \Exment::getUserId(), $window);
        $one = array_get($detail, strval($issue->id), []);
        $part = ['timeline' => (array) ($one['timeline'] ?? [])];

        return response()->json([
            'ok' => true,
            'issue' => intval($issue->id),
            'before' => $ask['before'],
            'after' => $ask['after'],
            'first' => $window['first'],
            'last' => $window['last'],
            'older' => $window['older'],
            'newer' => $window['newer'],
            'timeline' => $part['timeline'],
            'more' => $this->commentsMore($window),
            'users' => $this->usersFor($this->detailUserIds($part)),
        ], 200, ['Cache-Control' => 'no-store, private']);
    }
}
