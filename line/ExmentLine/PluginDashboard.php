<?php

namespace App\Plugins\ExmentLine;

use Exceedone\Exment\Services\Plugin\PluginDashboardBase;

/**
 * The box of Exment's dashboards (a box of the type "plugin"): for each channel, the friends, the
 * blocks and the sends of the last 30 days, and the month's messages left.
 */
class PluginDashboard extends PluginDashboardBase
{
    public function body()
    {
        try {
            if (!Line::coreReady() || !Feature::on(Feature::APP)) {
                return e(Lang::t('denied.off'));
            }
            if (!Line::isInstalled()) {
                return e(Lang::t('denied.not_setup'));
            }
            if (!Line::canUse()) {
                return e(Lang::t('denied.role'));
            }
            $ctx = Line::context();
            $channels = [];
            foreach ($ctx->store->channels() as $channel) {
                $channels[] = ['channel' => $channel, 'stats' => Stats::channel($ctx, $channel, 30)];
            }

            return view(Line::view('dashboard_box'), ['channels' => $channels, 'url' => Line::url()])->render();
        } catch (\Throwable $e) {
            \Log::error('ExmentLine dashboard: ' . get_class($e) . ': ' . $e->getMessage());

            return e(Lang::t('dashboard.error'));
        }
    }
}
