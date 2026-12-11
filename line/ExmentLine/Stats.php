<?php

namespace App\Plugins\ExmentLine;

use Illuminate\Support\Facades\DB;

/**
 * The numbers of the dashboard (lin_daily_stats, lin_quota, lin_messages, lin_postbacks) and the
 * keeping of the tables (the batch, once an hour): the friends of each channel counted, the events
 * and the contents of the messages removed after their days.
 */
class Stats
{
    /** Days the body of a webhook event is kept. */
    const EVENT_BODY_DAYS = 30;

    /** Days a row of lin_webhook_events is kept. */
    const EVENT_ROW_DAYS = 90;

    /** Days the content of a message (what a retry sends) is kept. */
    const PAYLOAD_DAYS = 180;

    /**
     * @return array<string, mixed>
     */
    public static function channel(Context $ctx, array $channel, int $days = 30): array
    {
        $id = intval($channel['id']);
        $tz = strval($channel['timezone'] ?? '');
        $to = Schedule::localDate($ctx->now(), $tz);
        $from = Schedule::localDate($ctx->now() - ($days - 1) * 86400, $tz);
        $rows = DB::table('lin_daily_stats')->where('channel_id', $id)->whereBetween('date', [$from, $to])->orderBy('date')->get()->keyBy(function ($r) {
            return substr(strval($r->date), 0, 10);
        });
        $series = [];
        for ($i = $days - 1; $i >= 0; $i--) {
            $date = Schedule::localDate($ctx->now() - $i * 86400, $tz);
            $r = $rows->get($date);
            $series[] = [
                'date' => $date,
                'friends' => isset($r) && $r->friends !== null ? intval($r->friends) : null,
                'follows' => isset($r) ? intval($r->follows) + intval($r->unblocks) : 0,
                'blocks' => isset($r) ? intval($r->blocks) : 0,
                'sent' => isset($r) ? intval($r->sent) : 0,
                'failed' => isset($r) ? intval($r->failed) : 0,
                'postbacks' => isset($r) ? intval($r->postbacks) : 0,
            ];
        }
        $store = $ctx->store;
        $quota = $store->quota($id, Quota::month($ctx->now(), $tz));

        return [
            'series' => $series,
            'friends' => $store instanceof DbStore ? $store->countFriends($id) : 0,
            'blocked' => $store instanceof DbStore ? $store->countFriends($id, 'blocked') : 0,
            'sent' => array_sum(array_column($series, 'sent')),
            'failed' => array_sum(array_column($series, 'failed')),
            'follows' => array_sum(array_column($series, 'follows')),
            'blocks' => array_sum(array_column($series, 'blocks')),
            'quota' => $quota,
            'waiting' => intval(DB::table('lin_messages')->where('channel_id', $id)->whereIn('state', ['queued', 'retry', 'sending'])->count()),
            'postbacks' => DB::table('lin_postbacks')->where('channel_id', $id)->orderByDesc('count')->limit(10)->get(['label', 'action', 'count'])->map(function ($r) {
                return (array) $r;
            })->all(),
        ];
    }

    /** Once an hour (the batch): friends counted, old contents removed. */
    public static function keep(Context $ctx): void
    {
        $hour = intdiv($ctx->now(), 3600);
        if (intval(\Cache::get('exment_line_kept')) === $hour) {
            return;
        }
        \Cache::put('exment_line_kept', $hour, 7200);
        $store = $ctx->store;
        if ($store instanceof DbStore) {
            foreach ($store->channels() as $channel) {
                $store->setFriends(intval($channel['id']), Schedule::localDate($ctx->now(), strval($channel['timezone'] ?? '')), $store->countFriends(intval($channel['id'])));
            }
        }
        DB::table('lin_webhook_events')->where('created_at', '<', DbStore::dt($ctx->now() - static::EVENT_BODY_DAYS * 86400))->whereNotNull('body')->update(['body' => null]);
        DB::table('lin_webhook_events')->where('created_at', '<', DbStore::dt($ctx->now() - static::EVENT_ROW_DAYS * 86400))->whereIn('state', ['done', 'failed'])->delete();
        DB::table('lin_messages')->where('created_at', '<', DbStore::dt($ctx->now() - static::PAYLOAD_DAYS * 86400))->whereNotNull('payload')
            ->whereIn('state', ['sent', 'failed', 'canceled', 'received'])->update(['payload' => null]);
    }
}
