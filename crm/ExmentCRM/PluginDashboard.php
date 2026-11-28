<?php

namespace App\Plugins\ExmentCRM;

use Exceedone\Exment\Services\Plugin\PluginDashboardBase;

/**
 * The tiles of the home on a dashboard of Exment (a box of the type "plugin"): the person's own
 * numbers of this month, and a link to the app.
 */
class PluginDashboard extends PluginDashboardBase
{
    public function body()
    {
        try {
            if (!Feature::on()) {
                return e(Crm::trans('denied.off'));
            }
            if (!Crm::isInstalled() || !Crm::salesPackInstalled()) {
                return e(Crm::trans('home.no_pack'));
            }

            return view(Crm::view('dashboard'), ['home' => HomeData::home('mine', 'month')])->render();
        } catch (\Throwable $e) {
            \Log::error('ExmentCRM dashboard: ' . $e->getMessage());

            return e(Crm::trans('dashboard.failed'));
        }
    }
}
