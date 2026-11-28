<?php

namespace App\Plugins\ExmentCRM;

use Exceedone\Exment\Services\Plugin\PluginBatchBase;

/**
 * Every hour (config.json batch_cron): a newer schema after an update of the plugin, and the
 * columns of the sales pack when the pack was installed after the setup (Schema::ensureCurrent).
 */
class PluginBatch extends PluginBatchBase
{
    /**
     * 0 (success) also when there is nothing to do: exment:batch turns true into the exit code 1.
     *
     * @return int
     */
    public function execute()
    {
        if (!Crm::isInstalled() || !Feature::on()) {
            return 0;
        }
        Schema::ensureCurrent();

        return 0;
    }
}
