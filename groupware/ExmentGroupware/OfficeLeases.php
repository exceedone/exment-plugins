<?php

namespace App\Plugins\ExmentGroupware;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * The check outs the Office editor makes on the file server, while its page is open.
 *
 * The editor checks a file out when it opens it and checks it in when it closes. A page that
 * ends without closing (the browser or the computer stops) would leave the file checked out
 * until the user or a manager releases it on the file page. So the page tells the plugin it is
 * still open (every BEAT_SECONDS), and a check out the editor made whose page has been silent for
 * IDLE_MINUTES is released: when the file is opened in Office again, and by the plugin's batch.
 *
 * Only a check out the editor made is released, and only while it is the same one (the same user
 * and the same time of the check out): a check out made on the file page is never touched.
 */
class OfficeLeases
{
    const TABLE = 'gw_office_leases';
    const NODES = 'file_nodes';

    /** How often the open page says it is still open. */
    const BEAT_SECONDS = 120;

    /** A page silent this long is taken as closed. */
    const IDLE_MINUTES = 30;

    /** @var callable|null the clock (the tests give a fake one): returns 'Y-m-d H:i:s' */
    public static $clock = null;

    public static function ready(): bool
    {
        try {
            return Schema::hasTable(static::TABLE) && Schema::hasTable(static::NODES);
        } catch (\Throwable $e) {
            return false;
        }
    }

    protected static function now(int $minusSeconds = 0): string
    {
        $now = static::$clock !== null ? strval((static::$clock)()) : date('Y-m-d H:i:s');

        return $minusSeconds === 0 ? $now : date('Y-m-d H:i:s', intval(strtotime($now)) - $minusSeconds);
    }

    /**
     * The editor checked the file out for the user: keep it as the editor's, while the page is open.
     *
     * @return bool whether the file is checked out by this user (else nothing is kept)
     */
    public static function start(int $nodeId, int $userId): bool
    {
        $node = DB::table(static::NODES)->where('id', $nodeId)->first();
        if ($node === null || intval($node->checked_out_user_id ?? 0) !== $userId || empty($node->checked_out_at)) {
            return false;
        }
        DB::table(static::TABLE)->where('node_id', $nodeId)->delete();
        DB::table(static::TABLE)->insert([
            'node_id' => $nodeId,
            'user_id' => $userId,
            'checked_out_at' => strval($node->checked_out_at),
            'seen_at' => static::now(),
        ]);

        return true;
    }

    /**
     * The page is still open.
     *
     * @return bool false when the check out is not the editor's any more (released, or checked in)
     */
    public static function beat(int $nodeId, int $userId): bool
    {
        return DB::table(static::TABLE)->where('node_id', $nodeId)->where('user_id', $userId)->update(['seen_at' => static::now()]) > 0;
    }

    /** The page closed (it checked the file in itself). */
    public static function end(int $nodeId, int $userId): void
    {
        DB::table(static::TABLE)->where('node_id', $nodeId)->where('user_id', $userId)->delete();
    }

    /**
     * Release the check outs of the editor whose page has been silent for IDLE_MINUTES.
     *
     * @param int|null $nodeId one file only (when it is opened), or all
     * @return int how many were released
     */
    public static function releaseIdle(?int $nodeId = null): int
    {
        $q = DB::table(static::TABLE)->where('seen_at', '<', static::now(static::IDLE_MINUTES * 60));
        if ($nodeId !== null) {
            $q->where('node_id', $nodeId);
        }
        $released = 0;
        foreach ($q->get() as $lease) {
            // only the same check out: the same user, made at the same time
            $released += DB::table(static::NODES)
                ->where('id', intval($lease->node_id))
                ->where('checked_out_user_id', intval($lease->user_id))
                ->where('checked_out_at', strval($lease->checked_out_at))
                ->update(['checked_out_user_id' => null, 'checked_out_at' => null]);
            DB::table(static::TABLE)->where('node_id', intval($lease->node_id))->where('user_id', intval($lease->user_id))->delete();
        }

        return $released;
    }

    /** Whether a check out of the editor waits to be released (for the batch). */
    public static function anyIdle(): bool
    {
        return DB::table(static::TABLE)->where('seen_at', '<', static::now(static::IDLE_MINUTES * 60))->exists();
    }
}
