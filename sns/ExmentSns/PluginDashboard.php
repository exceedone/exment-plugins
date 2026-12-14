<?php

namespace App\Plugins\ExmentSns;

use Exceedone\Exment\Services\Plugin\PluginDashboardBase;

/**
 * The box of Exment's dashboards (a box of the type "plugin"): all the accounts together (the
 * friends, the blocks and the sends of the last 30 days), then each account with the month's
 * messages left.
 */
class PluginDashboard extends PluginDashboardBase
{
    public function body()
    {
        try {
            if (!Sns::coreReady() || !Feature::on(Feature::APP)) {
                return e(Lang::t('denied.off'));
            }
            if (!Sns::isInstalled()) {
                return e(Lang::t('denied.not_setup'));
            }
            if (!Sns::canUse()) {
                return e(Lang::t('denied.role'));
            }
            $ctx = Sns::context();
            $accounts = [];
            foreach ($ctx->store->accounts() as $account) {
                $accounts[] = [
                    'account' => $account,
                    'provider' => $ctx->provider(strval($account['provider'])),
                    'stats' => Stats::account($ctx, $account, 30),
                ];
            }

            return view(Sns::view('dashboard_box'), [
                'accounts' => $accounts,
                'total' => count($accounts) > 1 ? Stats::total(array_column($accounts, 'stats')) : null,
                'url' => Sns::url(),
            ])->render();
        } catch (\Throwable $e) {
            \Log::error('ExmentSns dashboard: ' . get_class($e) . ': ' . $e->getMessage());

            return e(Lang::t('dashboard.error'));
        }
    }
}
