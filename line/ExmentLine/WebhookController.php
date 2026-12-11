<?php

namespace App\Plugins\ExmentLine;

use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\RateLimiter;

/**
 * POST /exment-line/webhook/{key} (PublicRoutes). In order:
 *
 * 1. the feature "webhook" (and the app) on, the plugin set up - else 404
 * 2. an IP that sent many bad signatures waits 30 minutes - 429
 * 3. the body at most 1 MB - 413
 * 4. the channel of the key - else 404
 * 5. the signature of the raw body (Webhook::intake) - else 401 (and counted for 2.)
 * 6. the events kept once each (webhookEventId), 200 at once; they are handled after the answer
 *    (and by the batch, for any left behind)
 *
 * Nothing of the request is logged (no header, no body). Exment's maintenance mode answers 503
 * before this, and LINE sends again later when "Webhook redelivery" is on.
 */
class WebhookController extends Controller
{
    /** Bad signatures from one IP before it waits. */
    const MAX_BAD = 20;

    /** Seconds it waits. */
    const BLOCK_SECONDS = 1800;

    public function handle(Request $request, $key)
    {
        if (!Feature::on(Feature::WEBHOOK) || !Line::isInstalled()) {
            return response('', 404);
        }
        $limit = 'exment_line_webhook:' . sha1(strval($request->ip()));
        if (RateLimiter::tooManyAttempts($limit, static::MAX_BAD)) {
            return response('', 429);
        }
        if (intval($request->header('Content-Length', '0')) > Webhook::MAX_BODY) {
            return response('', 413);
        }
        $ctx = Line::context();
        $channel = $ctx->store->channelByKey(strval($key));
        if (!isset($channel)) {
            RateLimiter::hit($limit, static::BLOCK_SECONDS);

            return response('', 404);
        }
        $secret = $ctx->store->secrets(intval($channel['id']))['secret'];
        $result = Webhook::intake($ctx->store, $channel, strval($request->getContent()), $request->header('X-Line-Signature'), $secret, time());
        if ($result['status'] === 401) {
            RateLimiter::hit($limit, static::BLOCK_SECONDS);
        }
        if ($result['verify'] && $ctx->store instanceof DbStore) {
            try {
                $ctx->store->updateChannel(intval($channel['id']), ['verified_at' => DbStore::dt(time())]);
            } catch (\Throwable $e) {
                // only a note on the screen
            }
        }
        if (count($result['ids']) > 0) {
            $ids = $result['ids'];
            // after the answer is sent (PHP-FPM ends the request first); the batch takes what is left
            app()->terminating(function () use ($ctx, $ids) {
                try {
                    Events::run($ctx, $ids, time() + 50);
                } catch (\Throwable $e) {
                    \Log::warning('ExmentLine: the events after the answer: ' . get_class($e));
                }
            });
        }

        return response('', $result['status']);
    }
}
