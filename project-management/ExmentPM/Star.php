<?php

namespace App\Plugins\ExmentPM;

use Exceedone\Exment\Model\ModelBase;

/**
 * A star (いいね) or a watch, put by one user on one thing.
 *
 * The thing is named the same way comments name theirs: target_type is a
 * table name ("pm_issue", "pm_wiki"...) or "comment", target_id the row id.
 *
 * @property mixed $star_type
 * @property mixed $target_type
 * @property mixed $target_id
 * @property mixed $user_id
 * @phpstan-consistent-constructor
 */
class Star extends ModelBase
{
    /** A list of target ids this long is read through a subquery when there is one (targetsOf). */
    public const LONG_LIST = 300;

    public const TYPE_STAR = 'star';
    public const TYPE_WATCH = 'watch';
    /**
     * A favorite issue: the user's own bookmark. Never counted nor shown to anybody
     * else, unlike TYPE_STAR (注目), which is a count everybody sees.
     */
    public const TYPE_FAV = 'fav';
    /**
     * "This user has opened this issue", kept by the time of the last opening
     * (updated_at). Read receipts and the list's unread mark come from it.
     */
    public const TYPE_READ = 'read';

    protected $table = 'exment_stars';

    /**
     * Reactions: one row per user, kind and target, stored as
     * star_type "r:<kind>" (the column holds 10 characters). Several kinds
     * per user, the way Slack and Teams do it: 👀 when you start reading,
     * ✅ when it is done.
     */
    public const REACTION_PREFIX = 'r:';

    /** The kinds, in the order the picker shows them. */
    public const REACTIONS = ['like', 'heart', 'haha', 'wow', 'sad', 'angry', 'thanks', 'clap', 'party', 'eyes', 'ok'];

    /**
     * Review requests: "please confirm this comment", one row per
     * asked person and comment. The row is TYPE_REVIEW while the person has
     * not confirmed and TYPE_REVIEW_OK once they have - the same row, its
     * star_type flipped, so updated_at is when they confirmed and the two
     * states can never both exist for one person. Who asked is not stored:
     * it is the comment's writer.
     */
    public const TYPE_REVIEW = 'rv';
    public const TYPE_REVIEW_OK = 'rv:ok';

    /**
     * who a comment was also sent to by mail / by Teams, one row a person, shown under
     * the comment (「メールで知らせた: 山田」). Written when the comment is posted; no notice of
     * its own.
     */
    public const TYPE_NOTICE_MAIL = 'nt:mail';
    public const TYPE_NOTICE_TEAMS = 'nt:teams';

    /**
     * Ask people to confirm one target. Somebody already asked is left as
     * they are (a confirmation given is not taken back by asking again).
     *
     * @param string $target_type
     * @param mixed $target_id
     * @param array<int, mixed> $user_ids
     * @return void
     */
    public static function askReview(string $target_type, $target_id, array $user_ids): void
    {
        // a mark changes what the person's page of that project shows: its kept data is not used again
        PortalPayloadCache::markChanged($target_type, $target_id);
        $have = static::where('target_type', $target_type)
            ->where('target_id', strval($target_id))
            ->whereIn('star_type', [self::TYPE_REVIEW, self::TYPE_REVIEW_OK])
            ->pluck('user_id')->map(function ($v) {
                return intval($v);
            })->all();
        foreach (array_unique(array_map('intval', $user_ids)) as $user_id) {
            if ($user_id <= 0 || in_array($user_id, $have, true)) {
                continue;
            }
            try {
                static::create([
                    'star_type' => self::TYPE_REVIEW,
                    'target_type' => $target_type,
                    'target_id' => strval($target_id),
                    'user_id' => $user_id,
                ]);
            } catch (\Illuminate\Database\QueryException $e) {
                // Written by a parallel request meanwhile: it is there.
            }
        }
    }

    /**
     * Confirm a review request, or take the confirmation back.
     *
     * @param string $target_type
     * @param mixed $target_id
     * @param mixed $user_id
     * @param bool $ok
     * @return bool false when this user was never asked
     */
    public static function setReview(string $target_type, $target_id, $user_id, bool $ok): bool
    {
        // a mark changes what the person's page of that project shows: its kept data is not used again
        PortalPayloadCache::markChanged($target_type, $target_id);
        $from = $ok ? self::TYPE_REVIEW : self::TYPE_REVIEW_OK;
        $to = $ok ? self::TYPE_REVIEW_OK : self::TYPE_REVIEW;
        // updated_at moves with the flip: it is the time of the confirmation.
        if (static::target($from, $target_type, $target_id)->where('user_id', $user_id)->update(['star_type' => $to]) > 0) {
            return true;
        }

        // Already in the state asked for (a second tab, a double click).
        return static::target($to, $target_type, $target_id)->where('user_id', $user_id)->exists();
    }

    /**
     * Keep who a target was also sent to by mail / by Teams.
     *
     * @param mixed $target_id
     * @param array<int, mixed> $mail_ids
     * @param array<int, mixed> $teams_ids
     */
    public static function noticeLog(string $target_type, $target_id, array $mail_ids, array $teams_ids): void
    {
        // a mark changes what the person's page of that project shows: its kept data is not used again
        PortalPayloadCache::markChanged($target_type, $target_id);
        foreach ([self::TYPE_NOTICE_MAIL => $mail_ids, self::TYPE_NOTICE_TEAMS => $teams_ids] as $type => $ids) {
            foreach (array_unique(array_map('intval', $ids)) as $user_id) {
                if ($user_id <= 0) {
                    continue;
                }
                try {
                    static::firstOrCreate([
                        'star_type' => $type,
                        'target_type' => $target_type,
                        'target_id' => strval($target_id),
                        'user_id' => $user_id,
                    ]);
                } catch (\Illuminate\Database\QueryException $e) {
                    // written by a parallel request meanwhile: it is there
                }
            }
        }
    }

    /**
     * Who each of these comments was also sent to: id => ['mail' => [user ids], 'teams' => [...]].
     *
     * @param array<int, mixed> $target_ids
     * @return array<string, array{mail: array<int, int>, teams: array<int, int>}>
     */
    public static function notices(string $target_type, array $target_ids): array
    {
        if (empty($target_ids)) {
            return [];
        }
        $rows = static::whereIn('star_type', [self::TYPE_NOTICE_MAIL, self::TYPE_NOTICE_TEAMS])
            ->where('target_type', $target_type)
            ->whereIn('target_id', array_map('strval', $target_ids))
            ->orderBy('id')
            ->get(['star_type', 'target_id', 'user_id']);
        $out = [];
        foreach ($rows as $row) {
            $id = strval($row->target_id);
            if (!isset($out[$id])) {
                $out[$id] = ['mail' => [], 'teams' => []];
            }
            $out[$id][strval($row->star_type) === self::TYPE_NOTICE_MAIL ? 'mail' : 'teams'][] = intval($row->user_id);
        }

        return $out;
    }

    /**
     * Who was asked to confirm which target, over many targets at once, in
     * the order they were asked.
     *
     * @param string $target_type
     * @param array<int, mixed> $target_ids
     * @return array<string, array<int, array{by: int, ok: bool, ts: string}>> target_id => asked people
     */
    public static function reviews(string $target_type, array $target_ids): array
    {
        if (empty($target_ids)) {
            return [];
        }
        $rows = static::whereIn('star_type', [self::TYPE_REVIEW, self::TYPE_REVIEW_OK])
            ->where('target_type', $target_type)
            ->whereIn('target_id', array_map('strval', $target_ids))
            ->orderBy('id')
            ->get(['star_type', 'target_id', 'user_id', 'updated_at']);
        $out = [];
        foreach ($rows as $row) {
            $out[strval($row->target_id)][] = [
                'by' => intval($row->user_id),
                'ok' => strval($row->star_type) === self::TYPE_REVIEW_OK,
                'ts' => strval($row->updated_at),
            ];
        }

        return $out;
    }

    /**
     * The targets one user has been asked to confirm and has not yet.
     *
     * @param string $target_type
     * @param mixed $user_id
     * @return array<int, string>
     */
    public static function pendingReviews(string $target_type, $user_id): array
    {
        return static::where('star_type', self::TYPE_REVIEW)
            ->where('target_type', $target_type)
            ->where('user_id', $user_id)
            ->pluck('target_id')
            ->map(function ($v) {
                return strval($v);
            })
            ->all();
    }

    /**
     * Whether a star_type is one of the reactions.
     */
    public static function isReaction(string $star_type): bool
    {
        return strpos($star_type, self::REACTION_PREFIX) === 0
            && in_array(substr($star_type, strlen(self::REACTION_PREFIX)), self::REACTIONS, true);
    }

    /**
     * Who reacted with what, over many targets at once:
     * target id => kind => user ids, in the order they reacted.
     *
     * @param string $target_type
     * @param array<int, mixed> $target_ids
     * @return array<string, array<string, array<int, int>>>
     */
    public static function reactions(string $target_type, array $target_ids): array
    {
        if (empty($target_ids)) {
            return [];
        }
        $rows = static::where('star_type', 'like', self::REACTION_PREFIX . '%')
            ->where('target_type', $target_type)
            ->whereIn('target_id', array_map('strval', $target_ids))
            ->orderBy('id')
            ->get(['star_type', 'target_id', 'user_id']);

        $out = [];
        foreach ($rows as $row) {
            if (!static::isReaction(strval($row->star_type))) {
                continue;
            }
            $kind = substr(strval($row->star_type), strlen(self::REACTION_PREFIX));
            $out[strval($row->target_id)][$kind][] = intval($row->user_id);
        }

        return $out;
    }

    /**
     * Base query for one target.
     *
     * @param string $star_type
     * @param string $target_type
     * @param mixed $target_id
     * @return \Illuminate\Database\Eloquent\Builder
     */
    protected static function target(string $star_type, string $target_type, $target_id)
    {
        return static::where('star_type', $star_type)
            ->where('target_type', $target_type)
            ->where('target_id', strval($target_id));
    }

    /**
     * Flip a star / watch of one user, and answer the new state.
     *
     * @param string $star_type
     * @param string $target_type
     * @param mixed $target_id
     * @param mixed $user_id
     * @return array{on: bool, count: int}
     */
    public static function toggle(string $star_type, string $target_type, $target_id, $user_id): array
    {
        // a mark changes what the person's page of that project shows: its kept data is not used again
        PortalPayloadCache::markChanged($target_type, $target_id);
        $query = static::target($star_type, $target_type, $target_id)->where('user_id', $user_id);
        if ($query->exists()) {
            $query->delete();
            $on = false;
        } else {
            static::create([
                'star_type' => $star_type,
                'target_type' => $target_type,
                'target_id' => strval($target_id),
                'user_id' => $user_id,
            ]);
            $on = true;
        }

        return [
            'on' => $on,
            'count' => static::target($star_type, $target_type, $target_id)->count(),
        ];
    }

    /**
     * Drop every star and watch on one target.
     *
     * Called when the target itself goes away: a deleted comment leaves its
     * stars behind otherwise, and they are counted by target id, so the next
     * comment to take that id would inherit them.
     *
     * @param string $target_type
     * @param mixed $target_id
     * @return int
     */
    public static function purge(string $target_type, $target_id): int
    {
        // a mark changes what the person's page of that project shows: its kept data is not used again
        PortalPayloadCache::markChanged($target_type, $target_id);
        return static::where('target_type', $target_type)
            ->where('target_id', strval($target_id))
            ->delete();
    }

    /**
     * target_id => count over many targets at once.
     *
     * @param string $star_type
     * @param string $target_type
     * @param array<int, mixed> $target_ids
     * @param \Illuminate\Database\Query\Builder|bool|null $within see targetsOf
     * @return array<string, int>
     */
    public static function counts(string $star_type, string $target_type, array $target_ids, $within = null): array
    {
        if (empty($target_ids)) {
            return [];
        }

        $query = static::where('star_type', $star_type)
            ->where('target_type', $target_type);
        $keep = static::targetsOf($query, $target_ids, $within);
        $counts = $query
            ->selectRaw('target_id, count(*) as cnt')
            ->groupBy('target_id')
            ->pluck('cnt', 'target_id')
            ->map(function ($v) {
                return intval($v);
            })
            ->toArray();
        return $keep === null ? $counts : array_intersect_key($counts, $keep);
    }

    /**
     * The targets of a query: the given ids, or - a long list (a project of thousands of issues)
     * with a subquery of where they come from - that subquery, and the ids kept after: MySQL takes
     * about 35 ms to read a list of 5,000 ids in IN (...), the subquery a few. The result is the
     * same either way.
     *
     * @param \Illuminate\Database\Eloquent\Builder $query
     * @param array<int, mixed> $target_ids
     * @param \Illuminate\Database\Query\Builder|bool|null $within the target ids the given ones are among; true:
     *     no filter at all, the given ids kept after (a query of one person's own rows - their reads)
     * @param string $column the column of the target (target_id, kept as text; or another, as it is)
     * @return array<string, int>|null the ids to keep afterwards (null: the query has them already)
     */
    public static function targetsOf($query, array $target_ids, $within, string $column = 'target_id'): ?array
    {
        if ($within === null || count($target_ids) < self::LONG_LIST
            || !in_array($query->getQuery()->getConnection()->getDriverName(), ['mysql', 'mariadb'], true)) {
            $query->whereIn($column, $column === 'target_id' ? array_map('strval', $target_ids) : $target_ids);
            return null;
        }
        if ($within !== true) {
            $query->whereIn($column, $within);
        }
        return array_flip(array_map('strval', $target_ids));
    }

    /**
     * The target ids, out of the given ones, this user has marked.
     *
     * @param string $star_type
     * @param string $target_type
     * @param array<int, mixed> $target_ids
     * @param mixed $user_id
     * @param \Illuminate\Database\Query\Builder|bool|null $within see targetsOf
     * @return array<int, string>
     */
    public static function mine(string $star_type, string $target_type, array $target_ids, $user_id, $within = null): array
    {
        if (empty($target_ids)) {
            return [];
        }

        $query = static::where('star_type', $star_type)
            ->where('target_type', $target_type)
            ->where('user_id', $user_id);
        $keep = static::targetsOf($query, $target_ids, $within);
        $ids = $query->pluck('target_id')->toArray();
        return $keep === null ? $ids : array_values(array_filter($ids, function ($id) use ($keep) {
            return isset($keep[strval($id)]);
        }));
    }

    /**
     * Everyone who marked one target - the watchers a change notifies.
     *
     * @param string $star_type
     * @param string $target_type
     * @param mixed $target_id
     * @return array<int, int>
     */
    public static function userIds(string $star_type, string $target_type, $target_id): array
    {
        return static::target($star_type, $target_type, $target_id)
            ->pluck('user_id')
            ->map(function ($v) {
                return intval($v);
            })
            ->toArray();
    }

    /**
     * Note that the user has read the target now, or mark it unread again.
     *
     * One row per user and target: reading again moves its time on. "Unread"
     * keeps the row with no time, the way a mail client keeps a message it
     * was told to show as new - the list then shows it unread however old
     * its last change is.
     *
     * @param string $target_type
     * @param mixed $target_id
     * @param mixed $user_id
     * @param bool $read
     * @return void
     */
    public static function markRead(string $target_type, $target_id, $user_id, bool $read = true): void
    {
        $query = static::target(self::TYPE_READ, $target_type, $target_id)->where('user_id', $user_id);
        // The kept data of the project's page: the reader's own (their "unread" marks). Everybody's
        // only when who has read changes and the page shows the readers (PortalPayloadCache::readChanged).
        try {
            $before = (clone $query)->first(['updated_at']);
            $wasRead = isset($before) && $before->updated_at !== null;
        } catch (\Throwable $e) {
            $wasRead = !$read;
        }
        PortalPayloadCache::readChanged($target_type, $target_id, $user_id, $wasRead !== $read);
        $at = $read ? \Carbon\Carbon::now() : null;
        if ($query->update(['updated_at' => $at]) > 0) {
            return;
        }
        try {
            $row = new static();
            $row->star_type = self::TYPE_READ;
            $row->target_type = $target_type;
            $row->target_id = strval($target_id);
            $row->user_id = $user_id;
            $row->save();
            if (!$read) {
                static::target(self::TYPE_READ, $target_type, $target_id)->where('user_id', $user_id)->update(['updated_at' => null]);
            }
        } catch (\Illuminate\Database\QueryException $e) {
            // Two tabs opening the same issue at once: the other one wrote it.
            static::target(self::TYPE_READ, $target_type, $target_id)->where('user_id', $user_id)->update(['updated_at' => $at]);
        }
    }

    /**
     * Mark many targets read now, or unread, for one user ("mark all read",
     * the list's right-click on checked rows): one update for the rows
     * already there and one insert per chunk for the rest, instead of two
     * queries per target.
     *
     * @param string $target_type
     * @param array<int, mixed> $target_ids
     * @param mixed $user_id
     * @param bool $read
     * @return int how many targets were marked
     */
    public static function markReadMany(string $target_type, array $target_ids, $user_id, bool $read = true): int
    {
        // a mark changes what the person's page of that project shows: its kept data is not used again
        // (everybody's only when the page shows who has read, PortalPayloadCache::readChanged)
        PortalPayloadCache::readChanged($target_type, !empty($target_ids) ? reset($target_ids) : null, $user_id);
        $ids = array_values(array_unique(array_map('strval', $target_ids)));
        $now = \Carbon\Carbon::now();
        $at = $read ? $now : null;
        foreach (array_chunk($ids, 500) as $chunk) {
            $base = static::where('star_type', self::TYPE_READ)
                ->where('target_type', $target_type)
                ->where('user_id', $user_id)
                ->whereIn('target_id', $chunk);
            $have = (clone $base)->pluck('target_id')->map(function ($v) {
                return strval($v);
            })->all();
            (clone $base)->update(['updated_at' => $at]);
            $missing = array_values(array_diff($chunk, $have));
            if (empty($missing)) {
                continue;
            }
            $rows = array_map(function ($id) use ($target_type, $user_id, $now, $at) {
                return [
                    'star_type' => self::TYPE_READ,
                    'target_type' => $target_type,
                    'target_id' => $id,
                    'user_id' => $user_id,
                    'created_at' => $now,
                    'updated_at' => $at,
                ];
            }, $missing);
            try {
                static::insert($rows);
            } catch (\Illuminate\Database\QueryException $e) {
                // Another tab opened one of them meanwhile: go one by one.
                foreach ($missing as $id) {
                    static::markRead($target_type, $id, $user_id, $read);
                }
            }
        }

        return count($ids);
    }

    /**
     * Every reading of this user of targets of a type: target_id => when ('' = marked unread by hand), as
     * readTimes gives them. One read of the user's rows, for a page that wants most of them anyway.
     *
     * @param mixed $user_id
     * @return array<string, string>
     */
    public static function allReadTimes(string $target_type, $user_id): array
    {
        return static::where('star_type', self::TYPE_READ)
            ->where('target_type', $target_type)
            ->where('user_id', $user_id)
            ->toBase()
            ->pluck('updated_at', 'target_id')
            ->map(function ($v) {
                return ($v === null || $v === '') ? '' : substr(strval($v), 0, 19);
            })
            ->toArray();
    }

    /**
     * target_id => when this user last read it, over many targets at once;
     * '' for one marked unread by hand, nothing for one never opened.
     *
     * @param string $target_type
     * @param array<int, mixed> $target_ids
     * @param mixed $user_id
     * @param \Illuminate\Database\Query\Builder|bool|null $within see targetsOf
     * @return array<string, string>
     */
    public static function readTimes(string $target_type, array $target_ids, $user_id, $within = null): array
    {
        if (empty($target_ids)) {
            return [];
        }

        $query = static::where('star_type', self::TYPE_READ)
            ->where('target_type', $target_type)
            ->where('user_id', $user_id);
        $keep = static::targetsOf($query, $target_ids, $within);
        $times = $query
            // From the base query: Eloquent's pluck made a Carbon of each updated_at (the reads of
            // a project of 5,000 issues: about 130 ms). The text is cut to
            // "Y-m-d H:i:s", what strval() of the Carbon gave (SQL Server adds a fraction).
            ->toBase()
            ->pluck('updated_at', 'target_id')
            ->map(function ($v) {
                // '' = marked unread by hand
                return ($v === null || $v === '') ? '' : substr(strval($v), 0, 19);
            })
            ->toArray();
        return $keep === null ? $times : array_intersect_key($times, $keep);
    }

    /**
     * Who read which target and when, over many targets at once.
     *
     * @param string $target_type
     * @param array<int, mixed> $target_ids
     * @return array<string, array<int, array{by: int, ts: string}>> target_id => readers, latest first
     */
    public static function readers(string $target_type, array $target_ids): array
    {
        if (empty($target_ids)) {
            return [];
        }
        $out = [];
        $rows = static::where('star_type', self::TYPE_READ)
            ->where('target_type', $target_type)
            ->whereIn('target_id', array_map('strval', $target_ids))
            ->whereNotNull('updated_at')
            ->orderBy('updated_at', 'desc')
            ->get(['target_id', 'user_id', 'updated_at']);
        foreach ($rows as $row) {
            $out[strval($row->target_id)][] = ['by' => intval($row->user_id), 'ts' => strval($row->updated_at)];
        }

        return $out;
    }
}
