<?php

namespace App\Plugins\ExmentSns;

use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\RateLimiter;

/**
 * POST /exment-sns/webhook/{provider}/{key} (PublicRoutes). What it answers is decided by
 * Webhook::receive (in order: set up, 1 MB, the feature "webhook", 429 for an address that sent
 * many bad requests, the account of the key and the provider, its secret, the signature of the
 * raw body, JSON); this does what that says:
 *
 * - the rows of the custom tables are read as the system (DbStore::$system): an SNS has no login,
 *   and Exment finds no row of a custom table for a web request without a user
 * - an unknown key or a bad signature is counted for the address (30 minutes, 20 of them: 429)
 * - every answer that is not 2xx writes one warning line with a short reason
 *   ("exment_sns webhook refused: signature_mismatch status=401 provider=line account=1"), and
 *   the reason and the time are noted on the account (its page shows them), so its owner sees why
 *   without the server. Nothing of the request is logged (no header, no body), never a secret.
 * - the events kept are handled after the answer (and by the batch, for any left behind)
 *
 * Exment's maintenance mode answers 503 before this, and LINE sends again later when "Webhook
 * redelivery" is on.
 */
class WebhookController extends Controller
{
    /** Bad requests from one address before it waits. */
    const MAX_BAD = 20;

    /** Seconds it waits. */
    const BLOCK_SECONDS = 1800;

    public function handle(Request $request, $provider, $key)
    {
        DbStore::$system = true;
        $now = time();
        $limit = static::limitKey(strval($request->ip()));
        $result = null;
        $providerKey = strval($provider);
        try {
            $installed = Sns::isInstalled();
            $result = Webhook::receive(
                $installed ? Sns::context() : null,
                $installed,
                Feature::on(Feature::WEBHOOK),
                function () use ($limit) {
                    return RateLimiter::tooManyAttempts($limit, static::MAX_BAD);
                },
                $providerKey,
                strval($key),
                intval($request->header('Content-Length', '0')),
                strval($request->getContent()),
                $request->headers->all(),
                $now
            );
        } catch (\Throwable $e) {
            // logged with its class only (a message may hold a value of the request)
            static::refused('error', 500, $providerKey, null, $limit, get_class($e) . ' at ' . basename($e->getFile()) . ':' . $e->getLine());

            return response('', 500);
        }

        $accountId = isset($result['account']) ? intval($result['account']['id']) : null;
        if ($result['count']) {
            RateLimiter::hit($limit, static::BLOCK_SECONDS);
        }
        if ($result['status'] >= 300) {
            static::refused($result['reason'], $result['status'], $providerKey, $accountId, $limit);
            if ($accountId !== null) {
                Accounts::noteWebhook($accountId, $providerKey, $result['reason'], $now);
            }

            return response('', $result['status']);
        }

        if ($accountId !== null) {
            Accounts::noteWebhook($accountId, $providerKey, null, $now);
        }
        if ($result['verify']) {
            try {
                Sns::context()->store->updateAccount(intval($accountId), ['verified_at' => DbStore::dt($now)]);
            } catch (\Throwable $e) {
                \Log::warning('exment_sns webhook: the time of "Verify" not saved on account=' . intval($accountId) . ': ' . get_class($e));
            }
        }
        if (count($result['ids']) > 0) {
            $ids = $result['ids'];
            $ctx = Sns::context();
            // after the answer is sent (PHP-FPM ends the request first); the batch takes what is left
            app()->terminating(function () use ($ctx, $ids) {
                DbStore::$system = true;
                try {
                    Events::run($ctx, $ids, time() + 50);
                } catch (\Throwable $e) {
                    \Log::warning('ExmentSns: the events after the answer: ' . get_class($e));
                }
            });
        }

        return response('', $result['status']);
    }

    /**
     * The key of the counter of bad requests of an address (RateLimiter, in Laravel's cache). The
     * site is in it: sites that share a cache store (a SaaS) do not share the counter.
     */
    public static function limitKey(string $ip): string
    {
        $site = strval(config('database.connections.' . strval(config('database.default')) . '.database')) . '|' . strval(config('app.url'));

        return 'exment_sns_webhook:' . sha1($site . '|' . $ip);
    }

    /**
     * One warning line for an answer that is not 2xx. While an address waits (429) it is written
     * once a minute, not for each request.
     */
    protected static function refused(string $reason, int $status, string $providerKey, ?int $accountId, string $limit, string $more = ''): void
    {
        try {
            if ($reason === 'rate_limited' && !\Cache::add($limit . ':logged', 1, 60)) {
                return;
            }
            \Log::warning('exment_sns webhook refused: ' . $reason . ' status=' . $status . ' provider=' . $providerKey . ' account=' . ($accountId ?? '-') . ($more !== '' ? ' ' . $more : ''));
        } catch (\Throwable $e) {
            // the log itself failed: the answer is still given
        }
    }
}
