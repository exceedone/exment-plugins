<?php

namespace App\Plugins\ExmentGA;

use Exceedone\Exment\Services\Plugin\PluginPageBase;

/**
 * The home of general affairs: the deadlines of the contracts and documents, the inspections and
 * the maintenance of the assets, and the ways to the other apps.
 */
class Plugin extends PluginPageBase
{
    /** @var bool the feature and the menu were seen to in this request */
    protected static $registered = false;

    /**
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
            \Log::error('ExmentGA could not register its feature: ' . $e->getMessage());
        }
        try {
            if (Feature::available() && Feature::on()) {
                // kept between requests (Menu::ensureOnce): no query here
                Menu::ensureOnce($plugin);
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

        return $this->page(view(GA::view('home'), GAData::home() + [
            'flash' => session()->get('ga_flash'),
            'flashError' => session()->get('ga_flash_error'),
        ]));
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
        $app = GA::trans('title');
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
