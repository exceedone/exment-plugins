<?php

namespace App\Plugins\ExmentLine;

use Exceedone\Exment\Services\Plugin\PluginBatchBase;

/**
 * Every minute (config.json batch_cron), at most 50 seconds:
 * - the webhook events left behind (not handled after the answer within a minute)
 * - the due steps, the sends waiting for a retry, the scheduled broadcasts
 * - once an hour: the friends counted, old contents removed (Stats::keep)
 */
class PluginBatch extends PluginBatchBase
{
    /** Seconds one run may take (Exment's QueueByCron gives a minute). */
    const BUDGET = 50;

    /**
     * Whether there is something to do: Exment's scheduler asks before it starts the batch.
     *
     * @param mixed $plugin
     */
    public static function scheduleDue($plugin = null): bool
    {
        try {
            return Line::isInstalled() && Feature::on(Feature::APP);
        } catch (\Throwable $e) {
            return true;
        }
    }

    /**
     * @return int 0 also when there is nothing to do (exment:batch turns true into exit code 1)
     */
    public function execute()
    {
        if (!Line::coreReady() || !Line::isInstalled() || !Feature::on(Feature::APP)) {
            return 0;
        }
        Schema::ensureCurrent();
        $ctx = Line::context();
        $deadline = time() + static::BUDGET;
        if (Feature::on(Feature::WEBHOOK)) {
            Events::run($ctx, null, $deadline);
        }
        if ($ctx->sendBlocked() === null) {
            Steps::runDue($ctx, $deadline);
            Sender::runRetries($ctx, $deadline);
        }
        Broadcasts::runDue($ctx, $deadline);
        Stats::keep($ctx);

        return 0;
    }
}
