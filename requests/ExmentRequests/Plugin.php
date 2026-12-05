<?php

namespace App\Plugins\ExmentRequests;

use Exceedone\Exment\Services\Plugin\PluginPageBase;

/**
 * The screens of the request app: the home and the approval inbox.
 *
 * Exment stops the addresses of the plugin while its feature is off (Feature::APP); the methods
 * ask again, so a site without feature management behaves the same. Making, approving and
 * sending back a request are Exment's own pages and workflow.
 */
class Plugin extends PluginPageBase
{
    /**
     * The app draws its own title (the box with the name of the app): no header of Exment with
     * the name of the plugin in the plugin list and its pencil icon above it.
     */
    public function _showHeader()
    {
        return false;
    }

    /**
     * Exment builds this class on every boot to read its views, which makes it the place to
     * register the feature and the menu entry.
     *
     * @param \Exceedone\Exment\Model\Plugin $plugin
     */
    public function __construct($plugin)
    {
        parent::__construct($plugin);

        try {
            Feature::register($plugin);
        } catch (\Throwable $e) {
            \Log::error('ExmentRequests could not register its feature: ' . $e->getMessage());
        }
        try {
            if (Feature::available() && Feature::on()) {
                Menu::ensure();
            }
        } catch (\Throwable $e) {
            \Log::error('ExmentRequests could not add its menu: ' . $e->getMessage());
        }
    }

    /** The home: the person's requests by status, the approval inbox, new requests, expenses. */
    public function index()
    {
        if (($stop = $this->stop()) !== null) {
            return $stop;
        }

        return view(Requests::view('home'), RequestData::home());
    }

    /** The approval inbox: every request the person can act on now. */
    public function inbox()
    {
        if (($stop = $this->stop()) !== null) {
            return $stop;
        }

        return view(Requests::view('inbox'), RequestData::inboxPage());
    }

    /** The role groups of the pack given the permission to use the app (an administrator, after a confirmation). */
    public function postAccess()
    {
        if (($stop = $this->stop()) !== null) {
            return $stop;
        }
        $result = Access::grant();
        if ($result['ok']) {
            session()->flash('requests_access_flash', Requests::trans('access.done', ['count' => strval($result['count'])]));
        } else {
            session()->flash('requests_access_error', Requests::trans('error.' . $result['error']));
        }

        return redirect(Requests::url());
    }

    /** The answer when the app cannot be used now (off, or no request pack), else null. */
    protected function stop()
    {
        if (!Feature::on()) {
            return response(view(Requests::view('denied'), ['message' => Requests::trans('denied.off')])->render(), 403);
        }
        if (!Requests::packInstalled()) {
            return view(Requests::view('denied'), [
                'message' => Requests::trans('denied.no_pack'),
                'templateUrl' => \Exment::user() !== null && \Exment::user()->isAdministrator() ? admin_url('template') : null,
            ]);
        }

        return null;
    }
}
