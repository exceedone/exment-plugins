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

    /** @var bool the feature and the menu were seen to in this request */
    protected static $registered = false;

    /**
     * Exment builds this class on every boot to read its views, which makes it the place to
     * register the feature and the menu entry.
     *
     * @param \Exceedone\Exment\Model\Plugin $plugin
     */
    public function __construct($plugin)
    {
        parent::__construct($plugin);

        // Exment builds this class on every request, and more than once in one on some
        // versions: the feature and the menu are the same each time, so once is enough.
        if (static::$registered) {
            return;
        }
        static::$registered = true;
        try {
            Feature::register($plugin);
        } catch (\Throwable $e) {
            \Log::error('ExmentRequests could not register its feature: ' . $e->getMessage());
        }
        try {
            if (Feature::available() && Feature::on()) {
                // kept between requests (Menu::ensureOnce): no query here
                Menu::ensureOnce($plugin);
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

        return $this->page(view(Requests::view('home'), RequestData::home()));
    }

    /** The approval inbox: every request the person can act on now. */
    public function inbox()
    {
        if (($stop = $this->stop()) !== null) {
            return $stop;
        }

        return $this->page(view(Requests::view('inbox'), RequestData::inboxPage()), Requests::trans('inbox.title'));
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
            return $this->page(view(Requests::view('denied'), [
                'message' => Requests::trans('denied.no_pack'),
                'templateUrl' => \Exment::user() !== null && \Exment::user()->isAdministrator() ? admin_url('template') : null,
            ]));
        }

        return null;
    }

    /**
     * A page of the app, with its name as the title of the page: the tab of the browser shows
     * "<site> | <title>" (it was "<site> |", no title). The app draws its own heading, so the
     * heading of Exment stays out of sight, as before.
     *
     * @param \Illuminate\Contracts\View\View $view
     * @param string|null $title the name of the page, when it is not the home
     * @return mixed
     */
    protected function page($view, ?string $title = null)
    {
        $app = Requests::trans('title');
        if (!isset($title) || $title === '') {
            $title = $app;
        } elseif (mb_strpos($title, $app) === false) {
            $title = $title . ' - ' . $app;
        }
        foreach (['ExmentAdminCore\Admin\Layout\Content', 'Encore\Admin\Layout\Content'] as $class) {
            if (class_exists($class)) {
                $content = new $class();
                $content->row('<style>section.content-header > h1{height:0;overflow:hidden;visibility:hidden}</style>' . $view->render());

                return response($content->header($title));
            }
        }

        return $view;
    }
}
