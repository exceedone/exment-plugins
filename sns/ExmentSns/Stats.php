<?php

namespace App\Plugins\ExmentSns;

use Illuminate\Support\Facades\DB;

/**
 * The numbers of the dashboard (sns_daily_stats, sns_quota, sns_messages, sns_postbacks) and the
 * keeping of the tables (the batch, once an hour): the friends of each account counted, the events
 * and the contents of the messages removed after their days.
 */
class Stats
{
    /** Days the body of a webhook event is kept. */
    const EVENT_BODY_DAYS = 30;

    /** Days a row of sns_webhook_events is kept. */
    const EVENT_ROW_DAYS = 90;

    /** Days the content of a message (what a retry sends) is kept. */
    const PAYLOAD_DAYS = 180;

    /**
     * The numbers of all the accounts together (the dashboard): the series added day by day (the
     * days of each account are those of its time zone; they are put together by their date), the
     * counts added. The month's room stays per account (each SNS and plan has its own).
     *
     * @param array<int, array<string, mixed>> $stats account() of each account
     * @return array<string, mixed>
     */
    public static function total(array $stats): array
    {
        $series = [];
        foreach ($stats as $one) {
            foreach ((array) ($one['series'] ?? []) as $day) {
                $date = strval($day['date']);
                $sum = $series[$date] ?? ['date' => $date, 'friends' => null, 'follows' => 0, 'blocks' => 0, 'sent' => 0, 'failed' => 0, 'postbacks' => 0];
                if ($day['friends'] !== null) {
                    $sum['friends'] = intval($sum['friends']) + intval($day['friends']);
                }
                foreach (['follows', 'blocks', 'sent', 'failed', 'postbacks'] as $k) {
                    $sum[$k] += intval($day[$k] ?? 0);
                }
                $series[$date] = $sum;
            }
        }
        ksort($series);
        $sum = function (string $k) use ($stats) {
            return array_sum(array_map(function ($one) use ($k) {
                return intval($one[$k] ?? 0);
            }, $stats));
        };

        return [
            'series' => array_values($series),
            'friends' => $sum('friends'),
            'blocked' => $sum('blocked'),
            'sent' => $sum('sent'),
            'failed' => $sum('failed'),
            'follows' => $sum('follows'),
            'blocks' => $sum('blocks'),
            'quota' => null,
            'waiting' => $sum('waiting'),
            'postbacks' => [],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public static function account(Context $ctx, array $account, int $days = 30): array
    {
        $id = intval($account['id']);
        $tz = strval($account['timezone'] ?? '');
        $to = Schedule::localDate($ctx->now(), $tz);
        $from = Schedule::localDate($ctx->now() - ($days - 1) * 86400, $tz);
        $rows = DB::table('sns_daily_stats')->where('account_id', $id)->whereBetween('date', [$from, $to])->orderBy('date')->get()->keyBy(function ($r) {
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
            'waiting' => intval(DB::table('sns_messages')->where('account_id', $id)->whereIn('state', ['queued', 'retry', 'sending'])->count()),
            'postbacks' => DB::table('sns_postbacks')->where('account_id', $id)->orderByDesc('count')->limit(10)->get(['label', 'action', 'count'])->map(function ($r) {
                return (array) $r;
            })->all(),
        ];
    }

    /** Once an hour (the batch): friends counted, old contents removed. */
    public static function keep(Context $ctx): void
    {
        $hour = intdiv($ctx->now(), 3600);
        if (intval(\Cache::get('exment_sns_kept')) === $hour) {
            return;
        }
        \Cache::put('exment_sns_kept', $hour, 7200);
        $store = $ctx->store;
        if ($store instanceof DbStore) {
            foreach ($store->accounts() as $account) {
                $store->setFriends(intval($account['id']), Schedule::localDate($ctx->now(), strval($account['timezone'] ?? '')), $store->countFriends(intval($account['id'])));
            }
        }
        DB::table('sns_webhook_events')->where('created_at', '<', DbStore::dt($ctx->now() - static::EVENT_BODY_DAYS * 86400))->whereNotNull('body')->update(['body' => null]);
        DB::table('sns_webhook_events')->where('created_at', '<', DbStore::dt($ctx->now() - static::EVENT_ROW_DAYS * 86400))->whereIn('state', ['done', 'failed'])->delete();
        DB::table('sns_messages')->where('created_at', '<', DbStore::dt($ctx->now() - static::PAYLOAD_DAYS * 86400))->whereNotNull('payload')
            ->whereIn('state', ['sent', 'failed', 'canceled', 'received'])->update(['payload' => null]);
    }
}
