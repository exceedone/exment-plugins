<?php

namespace App\Plugins\ExmentGA;

use Exceedone\Exment\Services\Plugin\PluginPageBase;

/**
 * The home of general affairs: the deadlines of the contracts and documents, the inspections and
 * the maintenance of the assets, and the ways to the other apps.
 */
class Plugin extends PluginPageBase
{
    /**
     * @param \Exceedone\Exment\Model\Plugin $plugin
     */
    public function __construct($plugin)
    {
        parent::__construct($plugin);

        try {
            Feature::register($plugin);
        } catch (\Throwable $e) {
            \Log::error('ExmentGA could not register its feature: ' . $e->getMessage());
        }
        try {
            if (Feature::available() && Feature::on()) {
                Menu::ensure();
            }
        } catch (\Throwable $e) {
            \Log::error('ExmentGA could not add its menu: ' . $e->getMessage());
        }
    }

    /** The app draws its own title. */
    public function _showHeader()
    {
        return false;
    }

    public function index()
    {
        if (!Feature::on()) {
            return response(view(GA::view('denied'), ['message' => GA::trans('denied.off')])->render(), 403);
        }

        return view(GA::view('home'), GAData::home() + [
            'flash' => session()->get('ga_flash'),
            'flashError' => session()->get('ga_flash_error'),
        ]);
    }

    /** The role groups of the pack given the permission to use the app (an administrator, after a confirmation). */
    public function postAccess()
    {
        if (!Feature::on()) {
            return response(view(GA::view('denied'), ['message' => GA::trans('denied.off')])->render(), 403);
        }
        $result = Access::grant();
        if ($result['ok']) {
            session()->flash('ga_flash', GA::trans('access.done', ['count' => strval($result['count'])]));
        } else {
            session()->flash('ga_flash_error', GA::trans('error.' . $result['error']));
        }

        return redirect(GA::url());
    }
}
