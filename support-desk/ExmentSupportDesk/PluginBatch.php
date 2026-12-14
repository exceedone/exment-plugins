<?php

namespace App\Plugins\ExmentSupportDesk;

use Exceedone\Exment\Services\Plugin\PluginBatchBase;

/**
 * Every five minutes (config.json batch_cron): read the mailbox, update the
 * SLA, chase and close tickets, warn about assets. See Automation.
 */
class PluginBatch extends PluginBatchBase
{
    /**
     * Whether the batch has something to do now. Exment's scheduler asks it before it starts the
     * batch (each run is a PHP process of its own), and does not start it when it says false:
     * the desk is not set up, or not used. When it cannot tell, true. An older Exment does not
     * ask, and starts it every time.
     *
     * @param mixed $plugin
     */
    public static function scheduleDue($plugin = null): bool
    {
        try {
            return Its::isInstalled() && Feature::on(Feature::DESK);
        } catch (\Throwable $e) {
            return true;
        }
    }

    /**
     * 0 (success) also when there is nothing to do: exment:batch turns true into the exit
     * code 1. An error is thrown, and fails the batch.
     *
     * @return int
     */
    public function execute()
    {
        if (!Its::isInstalled() || !Feature::on(Feature::DESK)) {
            return 0;
        }
        Schema::ensureCurrent();
        Automation::run();

        return 0;
    }
}
