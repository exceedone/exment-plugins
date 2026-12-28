<?php

namespace App\Plugins\ExmentPM;

use Exceedone\Exment\Enums\SystemTableName;
use Exceedone\Exment\Model\CustomColumn;

/**
 * The space level dashboard: what one person has to deal with today, across
 * every project they can open.
 *
 * Split out of PmPortalController because that file is long enough already,
 * and because nothing here belongs to a single project - this is the only
 * part of the portal that reads across all of them at once.
 *
 * Everything is read through CustomTable::getValueModel(), so the row level
 * permission scope applies untouched: a member sees the issues of the
 * projects they were assigned to and nothing else, exactly as they do inside
 * a project. Nothing in this file decides who may see what.
 *
 * Cost, because a landing page that takes a second is a landing page nobody
 * keeps open: eight queries whatever the size of the install. Four of them
 * are grouped counts over an indexed column, three fetch one person's own
 * work, one is the feed. The lists are capped, and the caps are on the query
 * rather than on the loop, so a space with fifty thousand issues costs the
 * same as this one.
 */
trait PortalDashboardTrait
{
    /**
     * The unread tab of the top page read light: the issues as rows of the base query (not 5,000
     * models), the reads and the comments without lists of thousands of ids (Star::targetsOf).
     * false: as before (tools/test-pm-top-page-db.php compares the two pages).
     *
     * @var bool
     */
    protected $dashLight = true;

    /** Rows per "my issues" tab. */
    protected static $dash_list_limit = 40;

    /** Entries in the cross project feed. */
    protected static $dash_feed_limit = 25;

    /**
     * Build the dashboard, and fill in the per-project numbers the cards show.
     *
     * @param array<string, array<string, mixed>> $cards project id => card, by
     *        reference: each one gains done / open / overdue / mine / starred
     * @return array<string, mixed>
     */
    protected function buildDashboard(array &$cards): array
    {
        $me = intval(\Exment::getUserId());
        $is = $this->def['issue'];
        $today = PortalTime::today();

        // Status and priority are rows owned by a project, so the same label
        // exists once per project and a cross-project screen has to read the
        // whole set rather than one project's slice - that is what the null
        // scope asks for.
        list($status_meta) = $this->selectMeta($this->issue_table, array_get($is, 'status'), null);
        list($priority_meta) = $this->selectMeta($this->issue_table, array_get($is, 'priority'), null);

        $done_ids = $this->dashboardDoneIds($status_meta);
        // the parts of "top-dashboard" in the Server-Timing header
        PortalTiming::mark('dash-meta');

        $this->dashboardProjectCounts($cards, $done_ids, $today);
        PortalTiming::mark('dash-counts');
        $this->dashboardStars($cards);
        PortalTiming::mark('dash-stars');

        // the "my issues" tabs also list the issues of the user's own inbox (not the project cards)
        $rowCards = $cards + $this->ownInboxCards();
        $tabs = $this->dashboardTabs($me, $done_ids, $rowCards, $status_meta, $priority_meta, $today);
        PortalTiming::mark('dash-tabs');
        // 未読: first of the tabs, read with the page (no request of its own)
        list($unread, $unreadCount, $involved) = $this->dashboardUnread($me, $rowCards, $status_meta, $priority_meta, $today);
        $tabs = ['unread' => $unread] + $tabs;
        // the unread tab in parts (dashboardUnread): -mine, -ids, -reads, -events (only when something is
        // unread), and here the rest (its rows). The tab costs the sum of the dash-unread-* parts.
        PortalTiming::mark('dash-unread-rows');

        return [
            'me' => $me,
            'kpi' => [
                'unread' => $unreadCount,
                'open' => count($tabs['assigned']),
                'overdue' => count($tabs['overdue']),
                'soon' => count($tabs['soon']),
                'closed' => count($tabs['closed']),
            ],
            'tabs' => $tabs,
            // Kept until an issue, a comment, a file or a history line is
            // added (UX S15): it was read again on every visit.
            'feed' => $this->dashboardFeedMine($this->pmCached('dashfeed', ['iid', $this->issueStamp(), $this->feedChangeStamp(), array_keys($cards), $this->dashRights()], function () use ($cards) {
                return $this->dashboardFeed($cards);
            }), $me, $involved),
            // So the view can say "there are more of these" rather than
            // quietly showing the first forty as if they were all of them.
            'limit' => static::$dash_list_limit,
        ];
    }

    /**
     * The status rows flagged done, as the ids a query can filter on.
     *
     * @param array<string, array<string, mixed>> $status_meta from selectMeta
     * @return array<int, string>
     */
    protected function dashboardDoneIds(array $status_meta): array
    {
        $done_ids = [];
        foreach ($status_meta as $key => $meta) {
            if (array_get($meta, 'done')) {
                $done_ids[] = strval($key);
            }
        }

        return $done_ids;
    }

    /**
     * Total / done / overdue / mine per project, as grouped counts.
     *
     * Grouped rather than per project because one query that returns fifty
     * rows beats fifty queries that return one, and the status and due date
     * columns are both indexed so each is a range scan rather than a read of
     * every issue's JSON.
     *
     * @param array<string, array<string, mixed>> $cards by reference
     * @param array<int, string> $done_ids status row ids flagged done
     * @param string $today Y-m-d
     */
    protected function dashboardProjectCounts(array &$cards, array $done_ids, string $today): void
    {
        $is = $this->def['issue'];
        $parent_type = $this->project_table->table_name;
        $status_key = $this->dashboardQueryKey(array_get($is, 'status'));
        $due_key = $this->dashboardQueryKey(array_get($is, 'due'));

        foreach ($cards as $id => $card) {
            $cards[$id]['done'] = 0;
            $cards[$id]['open'] = 0;
            $cards[$id]['overdue'] = 0;
            $cards[$id]['mine'] = 0;
            $cards[$id]['starred'] = false;
            $cards[$id]['progress'] = 0;
        }

        // Kept until an issue anywhere changes (issueStamp), or the day or
        // the done statuses do.
        // (and who may see what: the counts are read through the reader's rights)
        $stamp = $this->issueStamp();
        $rights = $this->dashRights();
        $grouped = function ($apply, string $name) use ($parent_type, $stamp, $done_ids, $today, $rights) {
            return collect($this->pmCached('counts', [$name, $stamp, $done_ids, $today, $rights], function () use ($apply, $parent_type) {
                $query = $this->issue_table->getValueModel()->query()->where('parent_type', $parent_type);
                $apply($query);

                return $query->selectRaw('parent_id, count(*) as cnt')->groupBy('parent_id')->pluck('cnt', 'parent_id')->all();
            }));
        };

        $noop = function ($query) {
        };
        $totals = $grouped($noop, 'total');

        // An install that has not converted its status column yet has no rows
        // to flag as done, and every issue would count as open. Skipping the
        // done and overdue passes there is honest: the card shows a count and
        // no progress bar rather than a bar that is always empty.
        $dones = empty($done_ids) ? collect() : $grouped(function ($query) use ($status_key, $done_ids) {
            $query->whereIn($status_key, $done_ids);
        }, 'done');
        $overdues = empty($done_ids) ? collect() : $grouped(function ($query) use ($status_key, $due_key, $done_ids, $today) {
            $this->dashboardWhereOpen($query, $status_key, $done_ids)
                ->whereNotNull($due_key)
                ->where($due_key, '<', $today);
        }, 'overdue');

        // Counted here rather than off the "my issues" tab, which stops at
        // forty rows: a card that said "自分 40" on every project would be
        // wrong on exactly the installs big enough to need the number.
        $assignee_key = $this->dashboardQueryKey(array_get($is, 'assignees'));
        $me = intval(\Exment::getUserId());
        $mines = $grouped(function ($query) use ($status_key, $assignee_key, $done_ids, $me) {
            if (!empty($done_ids)) {
                $this->dashboardWhereOpen($query, $status_key, $done_ids);
            }
            $query->whereInArrayString($assignee_key, $me);
        }, 'mine');

        foreach ($cards as $id => $card) {
            $total = intval($totals->get(intval($id), 0));
            $done = intval($dones->get(intval($id), 0));
            $cards[$id]['count'] = $total;
            $cards[$id]['done'] = $done;
            $cards[$id]['open'] = max(0, $total - $done);
            $cards[$id]['overdue'] = intval($overdues->get(intval($id), 0));
            $cards[$id]['mine'] = intval($mines->get(intval($id), 0));
            $cards[$id]['progress'] = $total > 0 ? intval(round($done * 100 / $total)) : 0;
        }
    }

    /**
     * Narrow a query to the issues still open: a status that is not a done one,
     * or no status at all. An issue imported without one (CSV, the API) is
     * open work, but NOT IN alone drops it - NULL NOT IN (...) is never true
     * in SQL - so it went missing from 自分の課題 and from the counts while
     * the card's own open count, total minus done, still included it.
     *
     * @param \Illuminate\Database\Eloquent\Builder $query
     * @param string $status_key
     * @param array<int, string> $done_ids
     * @return \Illuminate\Database\Eloquent\Builder
     */
    protected function dashboardWhereOpen($query, string $status_key, array $done_ids)
    {
        return $query->where(function ($open) use ($status_key, $done_ids) {
            $open->whereNotIn($status_key, $done_ids)->orWhereNull($status_key);
        });
    }

    /**
     * Mark the projects this user starred.
     *
     * @param array<string, array<string, mixed>> $cards by reference
     */
    protected function dashboardStars(array &$cards): void
    {
        $starred = Star::where('star_type', Star::TYPE_STAR)
            ->where('target_type', $this->project_table->table_name)
            ->where('user_id', \Exment::getUserId())
            ->pluck('target_id');

        foreach ($starred as $target) {
            $id = strval(intval($target));
            if (isset($cards[$id])) {
                $cards[$id]['starred'] = true;
            }
        }
    }

    /**
     * The five lists behind the tabs.
     *
     * @param int $me
     * @param array<int, string> $done_ids
     * @param array<string, array<string, mixed>> $cards
     * @param array<string, array<string, string>> $status_meta
     * @param array<string, array<string, string>> $priority_meta
     * @param string $today Y-m-d
     * @return array<string, array<int, array<string, mixed>>>
     */
    protected function dashboardTabs(int $me, array $done_ids, array $cards, array $status_meta, array $priority_meta, string $today): array
    {
        $is = $this->def['issue'];
        $parent_type = $this->project_table->table_name;
        $status_key = $this->dashboardQueryKey(array_get($is, 'status'));
        $due_key = $this->dashboardQueryKey(array_get($is, 'due'));
        $assignee_key = $this->dashboardQueryKey(array_get($is, 'assignees'));

        $open = function () use ($parent_type, $status_key, $done_ids) {
            $query = $this->dashboardLean($this->issue_table->getValueModel()->query())->where('parent_type', $parent_type);
            if (!empty($done_ids)) {
                // Narrow on the indexed status column first: whatever follows
                // it - FIND_IN_SET over the assignee list, a LIKE - cannot use
                // an index, so the cheapest thing to do is give it less to
                // read.
                $this->dashboardWhereOpen($query, $status_key, $done_ids);
            }

            return $query;
        };

        $map = function ($issues) use ($cards, $status_meta, $priority_meta, $is, $today) {
            $out = [];
            foreach ($issues as $issue) {
                $row = $this->dashboardRow($issue, $cards, $status_meta, $priority_meta, $is, $today);
                if ($row !== null) {
                    $out[] = $row;
                }
            }

            // the parent issues: one query per list
            return $this->dashboardParents($out, $cards);
        };

        // Due first, and undated last rather than first - an issue with no due
        // date is not the most urgent thing on the list, which is what a plain
        // "order by due" would claim. The same date newest first (as the issue
        // list), so that the 40 shown do not depend on how the database reads them.
        $byDue = function ($query) use ($due_key) {
            // sorted over the ids: a row with a body of 150,000 characters does not fit MySQL's sort buffer
            return static::takeSorted($query->orderByRaw('CASE WHEN ' . PortalValueKey::emptySql($due_key) . " THEN 1 ELSE 0 END, $due_key asc")->orderBy('id', 'desc'), static::$dash_list_limit);
        };

        // Both filter every open issue on columns computed from its JSON;
        // kept until an issue changes, or the day or the cards do.
        $listKey = [$this->issueStamp(), $done_ids, $today, md5(json_encode([$cards, $status_meta, $priority_meta])), $this->dashRights()];
        $assigned = $this->pmCached('assigned2', $listKey, function () use ($map, $byDue, $open, $assignee_key, $me) {
            return $map($byDue($open()->whereInArrayString($assignee_key, $me)));
        });
        $created = $this->pmCached('created2', $listKey, function () use ($map, $byDue, $open, $me) {
            return $map($byDue($open()->where('created_user_id', $me)));
        });

        $watched = [];
        $watch_ids = array_values(array_filter(array_map('intval', $this->dashWatchIds($me))));
        if (!empty($watch_ids)) {
            $watched = $map($byDue(
                $this->dashboardLean($this->issue_table->getValueModel()->query())
                    ->where('parent_type', $parent_type)
                    ->whereIn('id', $watch_ids)
            ));
        }

        // Review requests: the issues with a comment somebody asked
        // this user to confirm and that they have not confirmed yet - open or
        // finished, since the question still stands on a closed issue. Read
        // through the comment table, so a request whose comment is gone drops
        // out; the row check in $map leaves out what the user cannot reach.
        $review = [];
        $review_comments = Star::pendingReviews('comment', $me);
        if (!empty($review_comments)) {
            $review_ids = getModelName(SystemTableName::COMMENT)::whereIn('id', $review_comments)
                ->where('parent_type', $this->issue_table->table_name)
                ->pluck('parent_id')->map(function ($id) {
                    return intval($id);
                })->filter()->unique()->values()->toArray();
            if (!empty($review_ids)) {
                $review = $map($byDue(
                    $this->dashboardLean($this->issue_table->getValueModel()->query())
                        ->where('parent_type', $parent_type)
                        ->whereIn('id', $review_ids)
                ));
            }
        }

        // "Closed this week" is read off updated_at, not off the revision that
        // actually flipped the status. Reading the revisions would cost a join
        // per row for a number nobody audits, and an issue that was closed and
        // then edited is still an issue that was closed - so the count can
        // only ever be a little generous, never short.
        // Kept like the two lists above, until an issue changes (issueStamp: any save, delete or restore
        // of an issue moves it) or the day does: it filters every finished issue on the assignee list in
        // the JSON, the slowest read of the home on a large site (160 ms on production, each visit).
        $closed = [];
        if (!empty($done_ids)) {
            $closed = $this->pmCached('closed2', $listKey, function () use ($map, $parent_type, $status_key, $assignee_key, $done_ids, $me) {
                return $map(static::takeSorted(
                    $this->dashboardLean($this->issue_table->getValueModel()->query())
                        ->where('parent_type', $parent_type)
                        ->whereIn($status_key, $done_ids)
                        ->whereInArrayString($assignee_key, $me)
                        ->where('updated_at', '>=', PortalTime::dayStartForQuery(
                            \Carbon\Carbon::parse(PortalTime::today())->startOfWeek()->format('Y-m-d')
                        ))
                        ->orderBy('updated_at', 'desc')->orderBy('id', 'desc'), static::$dash_list_limit)
                );
            });
        }

        $overdue = array_values(array_filter($assigned, function ($row) {
            return $row['late'];
        }));
        $soon = array_values(array_filter($assigned, function ($row) {
            return $row['soon'];
        }));

        return [
            'assigned' => $assigned,
            'overdue' => $overdue,
            'soon' => $soon,
            'created' => $created,
            'review' => $review,
            'watched' => $watched,
            'closed' => $closed,
        ];
    }

    /**
     * One issue, flattened for the dashboard.
     *
     * Returns null for an issue whose project is not in the card set. That
     * happens when the project row itself is out of reach while the issue is
     * not, which the portal has no sensible way to draw - there would be
     * nowhere to link it to.
     *
     * @param \Exceedone\Exment\Model\CustomValue $issue
     * @param array<string, array<string, mixed>> $cards
     * @param array<string, array<string, string>> $status_meta
     * @param array<string, array<string, string>> $priority_meta
     * @param array<string, string> $is issue column names
     * @param string $today Y-m-d
     * @return array<string, mixed>|null
     */
    protected function dashboardRow($issue, array $cards, array $status_meta, array $priority_meta, array $is, string $today)
    {
        $project_id = strval(intval($issue->parent_id));
        $card = array_get($cards, $project_id);
        if (!isset($card)) {
            return null;
        }

        $v = $issue->value;
        $due = $this->rawDate(array_get($v, array_get($is, 'due')));
        $key = ($card['key'] !== '' ? $card['key'] : '#') . '-' . $issue->id;

        return [
            'id' => $issue->id,
            'key' => $key,
            'subject' => strval(array_get(EncryptedText::of($issue), array_get($is, 'subject'), '')),
            'url' => $card['url'] . '#issue-' . rawurlencode(PortalDefinition::issueAnchor($issue)),
            'project_id' => $project_id,
            'project' => $card['name'],
            'status' => array_get($status_meta, strval(array_get($v, array_get($is, 'status'), ''))),
            'priority' => array_get($priority_meta, strval(array_get($v, array_get($is, 'priority'), ''))),
            'due' => $due,
            'due_label' => $this->dashboardDueLabel($due, $today),
            'late' => $due !== null && $due < $today,
            // "Soon" is today and tomorrow. Any wider and it stops being the
            // thing you look at before deciding what to do next.
            'soon' => $due !== null && $due >= $today && $due <= \Carbon\Carbon::parse($today)->addDay()->format('Y-m-d'),
            'progress' => is_numeric(array_get($v, array_get($is, 'progress')))
                ? intval(array_get($v, array_get($is, 'progress'))) : null,
            // the parent issue's id: dashboardParents() puts the parent itself in its place (pa)
            'pa_id' => $this->dashboardParentId($v, $is),
        ];
    }

    /**
     * The id of an issue's parent issue, or null.
     *
     * @param array<string, mixed>|mixed $v the issue's value
     * @param array<string, mixed> $is
     */
    protected function dashboardParentId($v, array $is): ?int
    {
        $column = strval(array_get($is, 'parent', ''));
        $id = $column !== '' ? array_get((array) $v, $column) : null;

        return is_scalar($id) && intval($id) > 0 ? intval($id) : null;
    }

    /**
     * The parent issues of the rows of a list (dashboardRow), put on the rows: one query for the
     * whole list. A parent is shown when the user can read it (Exment's row permissions, through
     * getValueModel()) and open its project ($cards); otherwise the row has none (pa = null).
     *
     * @param array<int, array<string, mixed>> $rows
     * @param array<string, array<string, mixed>> $cards
     * @return array<int, array<string, mixed>>
     */
    protected function dashboardParents(array $rows, array $cards): array
    {
        $ids = PortalIssueParents::ids($rows);
        $parents = [];
        if (!empty($ids)) {
            $is = $this->def['issue'];
            try {
                $found = $this->dashboardLean($this->issue_table->getValueModel()->query())
                    ->where('parent_type', $this->project_table->table_name)
                    ->whereIn('id', $ids)->get();
            } catch (\Throwable $e) {
                \Log::warning('pm_portal: the parent issues of a list could not be read: ' . $e->getMessage());
                $found = [];
            }
            foreach ($found as $parent) {
                $card = array_get($cards, strval(intval($parent->parent_id)));
                if (!isset($card)) {
                    continue;
                }
                $parents[intval($parent->id)] = [
                    'id' => intval($parent->id),
                    'k' => ($card['key'] !== '' ? $card['key'] : '#') . '-' . $parent->id,
                    's' => PortalIssueParents::short(strval(array_get(EncryptedText::of($parent), array_get($is, 'subject'), ''))),
                    'u' => $card['url'] . '#issue-' . rawurlencode(PortalDefinition::issueAnchor($parent)),
                ];
            }
        }

        return PortalIssueParents::attach($rows, $parents);
    }

    /**
     * What changed lately, anywhere this user can see.
     *
     * Issue edits come off updated_at rather than the revision table: the feed
     * wants "this moved", not a field by field diff, and updated_at is indexed
     * where a revision join is not.
     *
     * @param array<string, array<string, mixed>> $cards
     * @return array<int, array<string, mixed>>
     */
    protected function dashboardFeed(array $cards): array
    {
        $is = $this->def['issue'];
        $issue_name = $this->issue_table->table_name;
        $limit = static::$dash_feed_limit;

        $issues = static::takeSorted($this->dashboardLean($this->issue_table->getValueModel()->query())
            ->where('parent_type', $this->project_table->table_name)
            ->orderBy('updated_at', 'desc')->orderBy('id', 'desc'), $limit);

        $feed = [];
        $keys = [];
        foreach ($issues as $issue) {
            $project_id = strval(intval($issue->parent_id));
            $card = array_get($cards, $project_id);
            if (!isset($card)) {
                continue;
            }
            $key = ($card['key'] !== '' ? $card['key'] : '#') . '-' . $issue->id;
            $keys[intval($issue->id)] = ['key' => $key, 'anchor' => PortalDefinition::issueAnchor($issue), 'card' => $card, 'subject' => strval(array_get(EncryptedText::of($issue), array_get($is, 'subject'), ''))];
            $created = strval($issue->created_at);
            $updated = strval($issue->updated_at ?: $issue->created_at);
            $feed[] = [
                'iid' => intval($issue->id),
                'tp' => $updated === $created ? 'add' : 'chg',
                'by' => intval($issue->updated_user_id ?: $issue->created_user_id),
                'ts' => $updated,
                'key' => $key,
                'label' => $keys[intval($issue->id)]['subject'],
                'project' => $card['name'],
                'url' => $card['url'] . '#issue-' . rawurlencode($keys[intval($issue->id)]['anchor']),
                'extra' => '',
            ];
        }

        // Comments are fetched for the issues already in hand rather than for
        // the whole table: a comment on an issue this user cannot open must
        // not appear, and the issue list above is the permission filtered one.
        if (!empty($keys)) {
            $comments = static::takeSorted(getModelName(SystemTableName::COMMENT)::whereIn('parent_id', array_keys($keys))
                ->where('parent_type', $issue_name)
                ->orderBy('created_at', 'desc'), $limit);
            foreach ($comments as $comment) {
                $target = array_get($keys, intval($comment->parent_id));
                if (!isset($target)) {
                    continue;
                }
                $feed[] = [
                    'iid' => intval($comment->parent_id),
                    'tp' => 'cmt',
                    'by' => intval($comment->created_user_id),
                    'ts' => strval($comment->created_at),
                    'key' => $target['key'],
                    'label' => $target['subject'],
                    'project' => $target['card']['name'],
                    'url' => $target['card']['url'] . '#issue-' . rawurlencode($target['anchor']),
                    'extra' => mb_strimwidth(strval(array_get(EncryptedText::of($comment), 'comment_detail', '')), 0, 70, '…'),
                ];
            }
        }

        usort($feed, function ($a, $b) {
            return strcmp($b['ts'], $a['ts']);
        });
        $feed = array_slice($feed, 0, $limit);

        $users = $this->usersFor(collect($feed)->pluck('by')->all());
        $weekdays = (array) PortalDefinition::trans('dash.weekdays');
        foreach ($feed as $i => $entry) {
            $feed[$i]['who'] = array_get($users, strval($entry['by']), ['n' => '', 'i' => '?', 'c' => '#95a5a6']);
            $feed[$i]['at'] = $this->fmtAt($entry['ts']);
            // The view prints a header whenever this changes between two
            // neighbouring entries, which is all a date group is.
            try {
                // The day the entry falls on for the user, like its time above.
                $ts = \Carbon\Carbon::parse(PortalTime::format($entry['ts'], 'Y-m-d H:i:s'));
                $feed[$i]['day'] = $ts->format(strval(PortalDefinition::trans('dash.day_fmt')))
                    . '(' . strval(array_get($weekdays, $ts->dayOfWeek, '')) . ')';
            } catch (\Exception $e) {
                $feed[$i]['day'] = '';
            }
        }

        return $feed;
    }

    /** Changes older than this many days do not make an issue unread. */
    protected static $dash_unread_days = 30;

    /**
     * The 未読 tab: the issues that involve this user (assignee, creator, watcher, or a notice
     * about it) that somebody else changed or commented on since the user last opened them
     * (PortalUnread::pick), with one line of what happened (PortalUnread::summary).
     *
     * By indexes, as the switch of the project does (#365): the ids of the issues first, then
     * everything else by those ids - the reads (exment_stars, its unique key), the comments
     * (parent_type, parent_id), the history (revisionable_id). The one scan, the issues the user
     * is assigned to or wrote (the assignee column, created_user_id), reads three small columns
     * and is kept until an issue changes (issueStamp), like the other tabs.
     *
     * @param array<string, array<string, mixed>> $cards
     * @param array<string, array<string, string>> $status_meta
     * @param array<string, array<string, string>> $priority_meta
     * @return array{0: array<int, array<string, mixed>>, 1: int, 2: array<int, true>}
     *         rows (at most the list limit), how many are unread, the ids of the issues the user is involved in
     */
    /**
     * A time as the text the unread tab compares ("Y-m-d H:i:s"): (string) of the model's Carbon, or the
     * text of the base query's row cut to the same length (as buildIssueRow reads updated_at).
     *
     * @param mixed $time
     */
    protected function dashTimeText($time): string
    {
        return is_string($time) ? substr($time, 0, 19) : strval($time);
    }

    protected function dashboardUnread(int $me, array $cards, array $status_meta, array $priority_meta, string $today): array
    {
        if ($me <= 0) {
            return [[], 0, []];
        }
        $is = $this->def['issue'];
        $issue_name = $this->issue_table->table_name;
        $parent_type = $this->project_table->table_name;
        $assignee_key = $this->dashboardQueryKey(array_get($is, 'assignees'));
        $since = \Carbon\Carbon::now()->subDays(static::$dash_unread_days)->format('Y-m-d H:i:s');

        // assigned or written by the user, open or done: id, last change, by whom
        $mine = $this->pmCached('unread_mine', [$this->issueStamp(), $this->dashRights()], function () use ($parent_type, $assignee_key, $me) {
            $out = [];
            $rows = $this->issue_table->getValueModel()->query()
                ->where('parent_type', $parent_type)
                ->where(function ($q) use ($assignee_key, $me) {
                    $q->whereInArrayString($assignee_key, $me)->orWhere('created_user_id', $me);
                })
                ->orderBy('id', 'desc')->limit(5000);
            // rows of the base query: 5,000 models (and a Carbon for each time) cost about 80 ms
            $rows = $this->dashLight ? $rows->toBase()->get(['id', 'updated_at', 'updated_user_id', 'created_at', 'created_user_id'])
                : $rows->get(['id', 'updated_at', 'updated_user_id', 'created_at', 'created_user_id']);
            foreach ($rows as $row) {
                $out[intval($row->id)] = [
                    'at' => $this->dashTimeText($row->updated_at ?: $row->created_at),
                    'by' => intval($row->updated_user_id ?: $row->created_user_id),
                ];
            }
            return $out;
        });
        PortalTiming::mark('dash-unread-mine');

        // The reader's reads of issues, all of them in one read (MySQL / MariaDB, the light reading): the
        // issues marked unread by hand are among them (updated_at empty), and the times the tab compares
        // with. Two reads of the same rows before (the ones marked by hand, then the times).
        $myReads = null;
        if ($this->dashLight && in_array(\DB::connection()->getDriverName(), ['mysql', 'mariadb'], true)) {
            $myReads = Star::allReadTimes($issue_name, $me);
        }
        // watched, told about (a notice: a mention, a notification), marked unread by hand
        $byId = $this->dashWatchIds($me);
        try {
            $byId = array_merge($byId, \Exceedone\Exment\Model\NotifyNavbar::withoutGlobalScopes()
                ->where('target_user_id', $me)->where('parent_type', $issue_name)->where('created_at', '>=', $since)
                ->orderBy('id', 'desc')->limit(500)->pluck('parent_id')->all());
        } catch (\Throwable $e) {
            // no notices table: the other ways in still count
        }
        if ($myReads !== null) {
            $byId = array_merge($byId, array_slice(array_keys(array_filter($myReads, function ($at) {
                return $at === '';
            })), 0, 500));
        } else {
            $byId = array_merge($byId, Star::where('star_type', Star::TYPE_READ)->where('target_type', $issue_name)
                ->where('user_id', $me)->whereNull('updated_at')->limit(500)->pluck('target_id')->all());
        }
        $byId = array_values(array_diff(array_unique(array_filter(array_map(function ($v) {
            return intval($v);
        }, $byId))), array_keys($mine)));
        $issues = $mine;
        foreach (array_chunk($byId, 1000) as $chunk) {
            // through the row scope: an issue the user may not open is not theirs to read
            $rows = $this->issue_table->getValueModel()->query()->where('parent_type', $parent_type)->whereIn('id', $chunk);
            $rows = $this->dashLight ? $rows->toBase()->get(['id', 'updated_at', 'updated_user_id', 'created_at', 'created_user_id'])
                : $rows->get(['id', 'updated_at', 'updated_user_id', 'created_at', 'created_user_id']);
            foreach ($rows as $row) {
                $issues[intval($row->id)] = [
                    'at' => $this->dashTimeText($row->updated_at ?: $row->created_at),
                    'by' => intval($row->updated_user_id ?: $row->created_user_id),
                ];
            }
        }
        $involved = array_fill_keys(array_keys($issues), true);
        PortalTiming::mark('dash-unread-ids');
        if (empty($issues)) {
            return [[], 0, $involved];
        }

        // the newest comment of somebody else on each, in the window; and the user's reads
        $comment_model = getModelName(\Exceedone\Exment\Enums\SystemTableName::COMMENT);
        $comments = [];
        $reads = [];
        $all = array_keys($issues);
        if ($myReads !== null && count($all) >= Star::LONG_LIST) {
            // thousands of issues: one read each, without the list of their ids (MySQL takes about 7 ms
            // for each list of 1,000 in IN (...)), and only these issues kept after - the same comments and
            // reads. The comments of others in the window on any issue; the reads are the user's own.
            $comments = array_intersect_key($this->dashOthersComments($comment_model, $issue_name, $me, $since), array_flip($all));
            $reads = array_intersect_key($myReads, array_flip(array_map('strval', $all)));
        } else {
            foreach (array_chunk($all, 1000) as $chunk) {
                // the ids above went through the row scope already
                $comments += $comment_model::withoutGlobalScopes()->whereNull('deleted_at')
                    ->where('parent_type', $issue_name)->whereIn('parent_id', $chunk)
                    ->where('created_at', '>=', $since)->where('created_user_id', '<>', $me)
                    ->groupBy('parent_id')->selectRaw('parent_id, max(created_at) as last_at')
                    ->pluck('last_at', 'parent_id')->all();
                $reads += Star::readTimes($issue_name, $chunk, $me);
            }
        }
        $picked = PortalUnread::pick($issues, $comments, $reads, $me, $since);
        PortalTiming::mark('dash-unread-reads');
        $count = count($picked);
        $picked = array_slice($picked, 0, static::$dash_list_limit, true);
        if (empty($picked)) {
            return [[], 0, $involved];
        }
        $ids = array_keys($picked);

        // what happened to each: the comments and the history of others, in the window
        $events = [];
        foreach ($comment_model::withoutGlobalScopes()->whereNull('deleted_at')->where('parent_type', $issue_name)->whereIn('parent_id', $ids)
            ->where('created_at', '>=', $since)->where('created_user_id', '<>', $me)
            ->orderBy('id', 'desc')->limit(500)->get(['parent_id', 'created_at', 'created_user_id']) as $c) {
            $events[intval($c->parent_id)][] = ['tp' => 'cmt', 'at' => strval($c->created_at), 'by' => intval($c->created_user_id)];
        }
        $revs = \DB::table('revisions')->where('revisionable_type', $issue_name)->whereIn('revisionable_id', $ids)
            ->whereNull('deleted_at')->where('created_at', '>=', $since)->where('create_user_id', '<>', $me)
            ->orderBy('id', 'desc')->limit(200)->get()->all();
        PortalTiming::mark('dash-unread-events');
        // A change the reader saw already (at or before their reading of the issue) is not told of
        // (PortalUnread::summary skips it): its values are not compared, nor its names read.
        $revs = array_values(array_filter($revs, function ($rev) use ($reads) {
            $read = $reads[strval(intval($rev->revisionable_id))] ?? null;

            return $read === null || $read === '' || strcmp(strval($rev->created_at), strval($read)) > 0;
        }));
        $this->primeLabels($this->issue_table, $revs);
        foreach ($revs as $rev) {
            $add = intval($rev->revision_no) <= 1;
            $events[intval($rev->revisionable_id)][] = [
                'tp' => $add ? 'add' : 'chg',
                'at' => strval($rev->created_at),
                'by' => intval($rev->create_user_id),
                'changes' => $add ? [] : $this->diffRevision($this->issue_table, $rev),
            ];
        }

        $words = [
            'comments' => strval(PortalDefinition::trans('dash.unread_comments')),
            'created' => strval(PortalDefinition::trans('dash.unread_created')),
            'more' => strval(PortalDefinition::trans('dash.unread_more')),
        ];
        $rows = [];
        $who = [];
        $lean = $this->dashboardLean($this->issue_table->getValueModel()->query())->where('parent_type', $parent_type)->whereIn('id', $ids)->get()->keyBy('id');
        foreach ($picked as $id => $last) {
            $issue = $lean->get($id);
            if (!$issue) {
                continue;
            }
            $row = $this->dashboardRow($issue, $cards, $status_meta, $priority_meta, $is, $today);
            if ($row === null) {
                continue;
            }
            $read = array_key_exists(strval($id), $reads) ? strval($reads[strval($id)]) : null;
            $sum = PortalUnread::summary($events[$id] ?? [], $read, $me, $words);
            $row['chg'] = $sum['line'];
            $row['by'] = $sum['by'] > 0 ? $sum['by'] : intval($issues[$id]['by'] ?? 0);
            $row['at'] = $this->fmtAt($sum['at'] !== '' ? $sum['at'] : $last);
            $row['read_url'] = PortalDefinition::url($row['project_id'], 'issue', $id, 'read');
            $row['reads_url'] = PortalDefinition::url($row['project_id'], 'reads');
            $who[] = $row['by'];
            $rows[] = $row;
        }
        $rows = $this->dashboardParents($rows, $cards);
        $users = $this->usersFor($who);
        foreach ($rows as $i => $row) {
            $rows[$i]['who'] = strval(array_get($users, strval($row['by']) . '.n', ''));
        }

        return [$rows, $count, $involved];
    }

    /** @var array<int, array<int, string>> the issues each reader watches, read once a request */
    protected $dash_watch_ids = [];

    /**
     * The issues the reader watches (their ids as stored), read once a request: the tab of watched issues
     * and the unread tab both ask.
     *
     * @return array<int, string>
     */
    protected function dashWatchIds(int $me): array
    {
        if (!isset($this->dash_watch_ids[$me])) {
            $this->dash_watch_ids[$me] = Star::where('star_type', Star::TYPE_WATCH)->where('target_type', $this->issue_table->table_name)
                ->where('user_id', $me)->pluck('target_id')->map(function ($id) {
                    return strval($id);
                })->all();
        }

        return $this->dash_watch_ids[$me];
    }

    /** @var string|null dashRights, read once a request */
    protected $dash_rights = null;

    /**
     * Who may see what (PortalPayloadCache::rightsStamp: the shares of the issues and the projects, the
     * role groups and their rights, people and teams), for the lists of the home kept for a reader: they
     * are read through the reader's rights, so a share, a role or a team that changes ends them.
     */
    protected function dashRights(): string
    {
        if ($this->dash_rights === null) {
            $this->dash_rights = PortalPayloadCache::rightsStamp([$this->issue_table->table_name, $this->project_table->table_name]);
        }

        return $this->dash_rights;
    }

    /**
     * The newest comment of somebody else on each issue (issue id => its time), from $since on; a comment in
     * the trash does not count. Kept until a comment on an issue is added, edited, put in the trash,
     * restored or deleted for good (PortalIssueGen::comments, and the newest id), for the hour: the window
     * kept starts at the hour before $since, and what is older than $since is left out here - the same as
     * read each time. On a large site this read of the comments of the last 30 days took 45 ms on each visit.
     *
     * @param string $comment_model the class of the comments
     * @return array<int|string, string>
     */
    protected function dashOthersComments(string $comment_model, string $issue_name, int $me, string $since): array
    {
        $read = function (string $from) use ($comment_model, $issue_name, $me) {
            return $comment_model::withoutGlobalScopes()->whereNull('deleted_at')
                ->where('parent_type', $issue_name)
                ->where('created_at', '>=', $from)->where('created_user_id', '<>', $me)
                ->groupBy('parent_id')->selectRaw('parent_id, max(created_at) as last_at')
                ->pluck('last_at', 'parent_id')->all();
        };
        try {
            $newest = intval($comment_model::withoutGlobalScopes()->max('id'));
        } catch (\Throwable $e) {
            return $read($since);
        }
        $from = substr($since, 0, 13) . ':00:00';
        // the number of the changes of the comments (PortalIssueGen::comments: added, edited, put in the
        // trash, restored, deleted for good - through the portal, Exment's screens, its API or an import)
        // and the newest id (a row written past Exment's models)
        $all = (array) $this->pmCached('unread_cmts', [$issue_name, PortalIssueGen::comments(), $newest, $from], function () use ($read, $from) {
            return array_map('strval', $read($from));
        });

        return array_filter($all, function ($at) use ($since) {
            return strcmp(strval($at), $since) >= 0;
        });
    }

    /**
     * Each entry of 最近の更新 says whether its issue involves the user (the 「自分に関係」
     * switch of the panel): by the ids dashboardUnread found, read with the page.
     *
     * @param array<int, array<string, mixed>> $feed
     * @param array<int, true> $involved
     * @return array<int, array<string, mixed>>
     */
    protected function dashboardFeedMine(array $feed, int $me, array $involved): array
    {
        foreach ($feed as $i => $entry) {
            $feed[$i]['mine'] = intval($entry['by'] ?? 0) === $me || isset($involved[intval($entry['iid'] ?? 0)]);
        }

        return $feed;
    }

    /**
     * How a due date reads on the dashboard.
     *
     * A date on its own makes the reader do the arithmetic. "3 days over" and
     * "today" do not, which is the whole reason this screen exists.
     *
     * @param string|null $due Y-m-d
     * @param string $today Y-m-d
     * @return string
     */
    protected function dashboardDueLabel($due, string $today): string
    {
        if ($due === null) {
            return PortalDefinition::trans('dash.no_due');
        }

        // intval, because Carbon 3 answers diffInDays() with a float and
        // "=== 0" against 0.0 is false - which is how a due date of today
        // rendered as a plain date instead of saying so.
        $days = intval(\Carbon\Carbon::parse($today)->diffInDays(\Carbon\Carbon::parse($due), false));
        if ($days < 0) {
            return PortalDefinition::trans('dash.overdue_days', ['days' => abs($days)]);
        }
        if ($days === 0) {
            return PortalDefinition::trans('dash.today');
        }
        if ($days === 1) {
            return PortalDefinition::trans('dash.tomorrow');
        }

        return PortalDefinition::trans('dash.due_prefix') . ' ' . str_replace('-', '/', $due);
    }

    /**
     * Where a column's value can be read in SQL - the generated index column
     * when the column has one, the JSON path when it does not.
     *
     * @param string|null $column_name
     * @return string
     */
    protected function dashboardQueryKey($column_name): string
    {
        $column = is_nullorempty($column_name) ? null : CustomColumn::getEloquent($column_name, $this->issue_table);

        return isset($column) ? $column->getQueryKey() : 'value->' . strval($column_name);
    }

    /** @var array<string, array<int, string>> table => its columns, read once per request */
    protected $dash_columns = [];

    /** @var array<string, string> issue stamps read in this request */
    protected $issue_stamps = [];

    /**
     * Count and newest change of the issues - of one project, or of all of
     * them - which moves whenever an issue is added, edited, moved, deleted
     * or restored. Cheap (an index range and one column), so it can key the
     * caches of what is costly: the counts below group or filter on index
     * columns that MariaDB computes from each issue's JSON, ~0.1-0.3s each on
     * a project of 2,400 imported issues.
     */
    protected function issueStamp(?int $projectId = null): string
    {
        $k = strval($projectId ?? 'all');
        if (!isset($this->issue_stamps[$k])) {
            $query = $this->issue_table->getValueModel()->query()->where('parent_type', $this->project_table->table_name);
            if ($projectId !== null) {
                $query->where('parent_id', $projectId);
            }
            $row = $query->selectRaw('count(*) as pm_n, max(updated_at) as pm_at')->first();
            // with the number of saves (PortalIssueGen): a time in the future or two edits in one
            // second do not move the newest updated_at
            $this->issue_stamps[$k] = intval(array_get($row, 'pm_n', 0)) . '/' . substr(strval(array_get($row, 'pm_at', '')), 0, 19)
                . '/' . PortalIssueGen::get($projectId);
        }

        return $this->issue_stamps[$k];
    }

    /**
     * A costly read kept until the issues change. The key always holds the
     * reader: Exment may narrow what a user's queries see, so one user's
     * counts are never another's. Without a working cache it simply reads.
     *
     * @param array<int, mixed> $key what the result depends on (an issue stamp among them)
     * @return mixed
     */
    protected function pmCached(string $name, array $key, callable $read)
    {
        // The time zone the reader's times are shown in is part of what was
        // read ("today", formatted times): a user who changes it is not handed
        // the lists kept for the old one. Nothing is added for the time zone
        // of the site, so those keys are the ones they always were.
        // The language is part of it too: the lists hold words ("3 days overdue",
        // "Tomorrow"), so a user who changes the language does not get the old ones.
        $zone = PortalTime::zone();
        $id = 'pmportal:' . $name . ':' . md5(json_encode(array_merge([\Exment::getUserId(), strval(app()->getLocale())], $zone === '' ? [] : [$zone], $key)));
        try {
            // Only arrays and scalars are kept: Laravel 13's config/cache.php does not let the
            // cache make objects again (serializable_classes => false), so an object kept would
            // come back as __PHP_Incomplete_Class. A value with an object is read each time.
            $cached = \Illuminate\Support\Facades\Cache::get($id);
            if (!is_null($cached) && !static::pmHasObject($cached)) {
                return $cached;
            }
            $value = $read();
            if (!is_null($value) && !static::pmHasObject($value)) {
                \Illuminate\Support\Facades\Cache::put($id, $value, 86400);
            }
            return $value;
        } catch (\Throwable $e) {
            return $read();
        }
    }

    /**
     * Whether a value has an object in it (the cache keeps arrays and scalars only).
     *
     * @param mixed $value
     */
    protected static function pmHasObject($value): bool
    {
        if (is_object($value)) {
            return true;
        }
        if (is_array($value)) {
            foreach ($value as $item) {
                if (static::pmHasObject($item)) {
                    return true;
                }
            }
        }
        return false;
    }

    /**
     * Read the issues without their body. The dashboard lists show the
     * subject, status, due date and people - never the description - and the
     * description is by far the largest part of a row: on a project of long
     * documents, reading it made each list query pull most of the table's
     * size across from the database for nothing. MySQL / MariaDB only (JSON_REMOVE);
     * other databases read the whole row as before.
     *
     * @param \Illuminate\Database\Eloquent\Builder $query
     * @param array<int, string> $also more columns of value to leave out (the project page's list:
     *     PmPortalController::payloadIssues)
     * @param bool $stored also a table without the JSON copy (Exment 8.0, physical only), for rows read
     *     through dashboardLeanReader (PortalLeanIssue); else such a table is read whole
     * @return \Illuminate\Database\Eloquent\Builder
     */
    protected function dashboardLean($query, array $also = [], bool $stored = false)
    {
        $mode = $this->dashboardLeanMode($query, $stored);
        if ($mode === null) {
            return $query;
        }
        $desc = strval(array_get($this->def['issue'], 'description', ''));
        $table = $query->getModel()->getTable();
        $left = array_values(array_unique(array_merge([$desc], array_filter($also, 'strlen'))));
        // Nor the index columns (column_<hash>): generated from value, each
        // up to 768 characters, and never read - the model reads value. A
        // list of 363 issues out of 2,400 took 1.6s with the 20 of them in
        // the select and 0.11s without (MariaDB, a large site).
        // Nor the typed columns (pcol_<suuid>, value_original) of a table that keeps the JSON copy
        // (Exment 8.0): its value is the whole copy, and Exment reads a row selected without them
        // from that copy (PublicValueResolver), as on a JSON table. A table without the copy
        // ('stored'): its typed columns are read, the description's (and $also's) as NULL.
        $nulls = [];
        if ($mode === 'stored') {
            $typed = (array) array_get($this->dashboardLeanPlan(), 'typed', []);
            foreach ($left as $column) {
                $pcol = strval(array_get($typed, $column . '.pcol', ''));
                if ($pcol !== '') {
                    $nulls[$pcol] = true;
                }
            }
        }
        $columns = array_values(array_filter($this->dash_columns[$table], function ($c) use ($mode, $nulls) {
            return $c !== 'value' && strpos($c, 'column_') !== 0 && !isset($nulls[$c])
                && ($mode === 'stored' || !PlainColumns::has([$c]));
        }));
        $grammar = $query->getQuery()->getGrammar();

        $paths = [];
        foreach ($left as $column) {
            $paths[] = '$."' . addcslashes($column, '"\\') . '"';
        }

        $query->select(array_map(function ($c) use ($table) {
            return $table . '.' . $c;
        }, $columns))->selectRaw('JSON_REMOVE(' . $grammar->wrap($table . '.value') . str_repeat(', ?', count($paths)) . ') as ' . $grammar->wrap('value'), $paths);
        foreach (array_keys($nulls) as $pcol) {
            $query->selectRaw('NULL as ' . $grammar->wrap($pcol));
        }

        return $query;
    }

    /**
     * Whether dashboardLean trims the value of this query (MySQL / MariaDB, a value column, the JSON copy
     * of a table with typed columns, or with $stored a table without the copy): then a row of the base
     * query can stand for the model (PortalLeanIssue, with dashboardLeanReader for its value).
     *
     * @param \Illuminate\Database\Eloquent\Builder $query
     */
    protected function dashboardLeanApplies($query, bool $stored = false): bool
    {
        return $this->dashboardLeanMode($query, $stored) !== null;
    }

    /**
     * How dashboardLean reads the rows of the query's table: 'json', from their JSON value (a table
     * without typed columns, or one with them that keeps the JSON copy, Exment 8.0); 'stored', from
     * the typed columns as Exment puts a row together (a table without the copy, physical only; only
     * when $stored: rows read through dashboardLeanReader); null, the whole row (other databases, no
     * description, a table Exment reads in another way).
     *
     * @param \Illuminate\Database\Eloquent\Builder $query
     */
    protected function dashboardLeanMode($query, bool $stored = false): ?string
    {
        $desc = strval(array_get($this->def['issue'], 'description', ''));
        $connection = $query->getQuery()->getConnection();
        if ($desc === '' || !in_array($connection->getDriverName(), ['mysql', 'mariadb'], true)) {
            return null;
        }
        $table = $query->getModel()->getTable();
        if (!isset($this->dash_columns[$table])) {
            $this->dash_columns[$table] = static::tableColumnNames($connection->getName(), $table);
        }
        if (!in_array('value', $this->dash_columns[$table], true)) {
            return null; // no value column: nothing to trim
        }
        if (!PlainColumns::has($this->dash_columns[$table])) {
            return 'json';
        }
        if (!$this->leanTyped || !isset($this->issue_table) || getDBTableName($this->issue_table, false) !== $table) {
            return null;
        }

        // as Exment decides it (PublicValueResolver::resolveWith): a row selected without its typed
        // columns is read from the JSON copy when the table keeps it whole; else from the typed
        // columns, value_original and the JSON (publicOfStored), all of them selected
        // (once per request and table)
        if (!array_key_exists($table, $this->dash_typed)) {
            $this->dash_typed[$table] = null;
            $storage = '\\Exceedone\\Exment\\Services\\Storage\\TableStorage';
            if (class_exists($storage)) {
                try {
                    $state = $storage::installed() ? $storage::fresh($this->issue_table) : null;
                    if ($state === null || !$state->readsPhysical() || $state->hasCompleteShadow()) {
                        $this->dash_typed[$table] = 'json';
                    } else {
                        $plan = $this->dashboardLeanPlan();
                        // the encrypted columns are read by the model (decrypted): the whole row then
                        $have = array_flip($this->dash_columns[$table]);
                        $all = $plan !== null && isset($have['value_original']);
                        foreach ((array) array_get($plan, 'typed', []) as $c) {
                            $all = $all && isset($have[strval(array_get($c, 'pcol'))]);
                        }
                        if ($all && empty($plan['encrypted'])) {
                            $this->dash_typed[$table] = 'stored';
                        }
                    }
                } catch (\Throwable $e) {
                    $this->dash_typed[$table] = null;
                }
            }
        }
        $mode = $this->dash_typed[$table];

        return ($mode === 'stored' && !$stored) ? null : $mode;
    }

    /**
     * The columns of a table of the database, as Exment keeps them: Exment 8.0 keeps the list until the
     * schema changes (SchemaColumns), Exment 7.3 for the request (hasColumn() - the same list is then not
     * asked a second time by Exment). Asked of the database (information_schema) on each opening of a
     * page before: on a database of many tables, one of the slower questions of the page.
     *
     * @return array<int, string>
     */
    protected static function tableColumnNames(string $connection, string $table): array
    {
        $default = $connection === \DB::getDefaultConnection();
        $schema = '\\Exceedone\\Exment\\Services\\SchemaColumns';
        try {
            if (class_exists($schema) && method_exists($schema, 'listing')) {
                return array_values(array_map('strval', (array) $schema::listing($table, $default ? null : $connection)));
            }
            if ($default) {
                $key = sprintf(\Exceedone\Exment\Model\Define::SYSTEM_KEY_SESSION_DATABASE_COLUMN_NAMES_IN_TABLE, $table);
                $listing = \Exceedone\Exment\Model\System::requestSession($key, function () use ($table) {
                    return \DB::connection()->getSchemaBuilder()->getColumnListing($table);
                });
                if (is_array($listing)) {
                    return array_values(array_map('strval', $listing));
                }
            }
        } catch (\Throwable $e) {
            // asked of the database below
        }

        return \Illuminate\Support\Facades\Schema::connection($connection)->getColumnListing($table);
    }

    /**
     * What Exment reads a row of the issue table with (PublicValueResolver::plan: the typed columns,
     * the encrypted and the decimal ones), or null on an Exment without it.
     *
     * @return array<string, mixed>|null
     */
    protected function dashboardLeanPlan(): ?array
    {
        $resolver = '\\Exceedone\\Exment\\Services\\Storage\\PublicValueResolver';
        if (!isset($this->issue_table) || !class_exists($resolver) || !method_exists($resolver, 'publicOfStored') || !method_exists($resolver, 'plan')) {
            return null;
        }
        try {
            $plan = $resolver::plan($this->issue_table);
        } catch (\Throwable $e) {
            return null;
        }

        return is_array($plan) && is_array($plan['typed'] ?? null) ? $plan : null;
    }

    /**
     * How a row of dashboardLean's 'stored' mode gives its value (PortalLeanIssue): as the model would
     * (PublicValueResolver::publicOfStored, the decimals as plain numbers); null for the other modes
     * (the JSON decoded).
     *
     * @param \Illuminate\Database\Eloquent\Builder $query
     */
    protected function dashboardLeanReader($query, bool $stored = false): ?\Closure
    {
        if ($this->dashboardLeanMode($query, $stored) !== 'stored') {
            return null;
        }
        $table = $this->issue_table;
        $decimals = (array) array_get($this->dashboardLeanPlan(), 'decimals', []);
        $text = '\\Exceedone\\Exment\\Services\\DecimalText';
        $resolver = '\\Exceedone\\Exment\\Services\\Storage\\PublicValueResolver';

        return function (array $raw) use ($table, $decimals, $text, $resolver) {
            $value = $resolver::publicOfStored($table, $raw);
            if (is_array($value) && class_exists($text)) {
                foreach ($decimals as $name) {
                    if (isset($value[$name])) {
                        $value[$name] = $text::plainIfExponent($value[$name]);
                    }
                }
            }

            return $value;
        };
    }

    /** @var array<string, string|null> dashboardLeanMode of each table (json, stored or null) */
    protected $dash_typed = [];

    /**
     * Whether a table with typed columns (Exment 8.0) is read light too. false: the whole row, as
     * before (tools/test-pm-issues-perf-db.php compares the two pages).
     *
     * @var bool
     */
    protected $leanTyped = true;
}
