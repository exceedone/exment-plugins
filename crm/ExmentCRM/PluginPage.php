<?php

namespace App\Plugins\ExmentCRM;

use Exceedone\Exment\Services\Plugin\PluginPageBase;

/**
 * The screens of the sales app, packaged as a page plugin.
 *
 * Called PluginPage, not Plugin: with a list in plugin_type, Exment looks for Plugin{Type}.
 * Exment stops the addresses of the plugin while its feature is off (Feature::APP); the
 * methods ask again, so a site without feature management behaves the same.
 */
class PluginPage extends PluginPageBase
{
    /**
     * Exment builds this class on every boot to read its views (ExmentServiceProvider::load),
     * which makes it the place to register the feature and the menu entry.
     *
     * @param \Exceedone\Exment\Model\Plugin $plugin
     */
    public function __construct($plugin)
    {
        parent::__construct($plugin);

        try {
            Feature::register($plugin);
        } catch (\Throwable $e) {
            \Log::error('ExmentCRM could not register its features: ' . $e->getMessage());
        }
        // the entry in the left menu, once the app is turned on
        try {
            if (Feature::available() && Feature::on()) {
                Menu::ensure();
            }
        } catch (\Throwable $e) {
            \Log::error('ExmentCRM could not add its menu: ' . $e->getMessage());
        }
    }

    public function index()
    {
        if (!Feature::on()) {
            return $this->denied(Crm::trans('denied.off'));
        }
        if (!Crm::isInstalled()) {
            return redirect(Crm::url('setup'));
        }
        Schema::ensureCurrent();
        $packInstalled = Crm::salesPackInstalled();
        $scope = strval(request()->get('scope', 'mine'));
        $period = strval(request()->get('period', 'month'));

        return view(Crm::view('home'), [
            'packInstalled' => $packInstalled,
            'home' => $packInstalled ? HomeData::home($scope, $period) : null,
            'links' => $this->links(),
            'isAdmin' => Crm::isAdmin(),
        ]);
    }

    public function setup()
    {
        if (!Feature::on()) {
            return $this->denied(Crm::trans('denied.off'));
        }
        if (!Crm::isAdmin()) {
            return $this->denied(Crm::trans('denied.admin'));
        }

        return view(Crm::view('setup'), [
            'installed' => Crm::isInstalled(),
            'state' => Crm::state(),
            'packInstalled' => Crm::salesPackInstalled(),
            'needsUpgrade' => Schema::needsUpgrade(),
            'missing' => Schema::localize(Schema::columnsToAdd(Schema::existingSalesColumns()), Schema::siteLocale()),
            'steps' => (array) session()->get('crm_setup_steps', []),
            'flash' => session()->get('crm_flash'),
            'flashError' => session()->get('crm_flash_error'),
            'featureUrl' => Feature::manageUrl(),
        ]);
    }

    public function postSetup()
    {
        if (!Feature::on()) {
            return $this->denied(Crm::trans('denied.off'));
        }
        if (!Crm::isAdmin()) {
            return $this->denied(Crm::trans('denied.admin'));
        }
        $result = Schema::install();
        session()->flash('crm_setup_steps', $result['steps']);
        session()->flash($result['ok'] ? 'crm_flash' : 'crm_flash_error', $result['message']);

        return redirect(Crm::url('setup'));
    }

    /**
     * The tables of the sales pack the person may open (Exment's own screens of the tables, at
     * the bottom of the home).
     *
     * @return array<int, array{label: string, url: string, icon: string}>
     */
    protected function links(): array
    {
        $links = [];
        $tables = [
            Crm::T_DEAL => 'fa-handshake-o', Crm::T_CUSTOMER => 'fa-building-o', Crm::T_ACTIVITY => 'fa-calendar-check-o',
            Crm::T_QUOTE => 'fa-file-text-o', Crm::T_CONTRACT => 'fa-file-o', Crm::T_TARGET => 'fa-bullseye',
        ];
        foreach ($tables as $name => $icon) {
            $table = Crm::table($name);
            if (!isset($table) || !$table->hasPermission()) {
                continue;
            }
            $links[] = ['label' => strval($table->table_view_name), 'url' => admin_url('data/' . $name), 'icon' => $icon];
        }

        return $links;
    }

    /**
     * @return \Illuminate\Http\Response
     */
    protected function denied(string $message)
    {
        return response(view(Crm::view('denied'), ['message' => $message])->render(), 403);
    }
}
