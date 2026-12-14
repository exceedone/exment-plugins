<?php

namespace App\Plugins\ExmentHR;

use Exceedone\Exment\Services\Plugin\PluginPageBase;

/**
 * The screens of the HR app: the home (with the directory) and the page of an employee.
 *
 * Only a person with a role of the HR pack (or a system administrator) uses the app; the others
 * get 403 before anything is read. Exment stops the addresses of the plugin while its feature is
 * off (Feature::APP); the methods ask again.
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
            \Log::error('ExmentHR could not register its feature: ' . $e->getMessage());
        }
        try {
            if (Feature::available() && Feature::on()) {
                // kept between requests (Menu::ensureOnce): no query here
                Menu::ensureOnce($plugin);
            }
        } catch (\Throwable $e) {
            \Log::error('ExmentHR could not add its menu: ' . $e->getMessage());
        }
    }

    /** The home: my card, my reports, the directory (a search), my tasks; for HR the numbers. */
    public function index()
    {
        if (($stop = $this->stop()) !== null) {
            return $stop;
        }
        $request = request();
        $search = Privacy::search($request->get('q'), $request->get('department'));

        return $this->page(view(HR::view('home'), HRData::home($search) + [
            'q' => strval($request->get('q', '')),
            'department' => strval($request->get('department', '')),
            'flash' => session()->get('hr_flash'),
            'flashError' => session()->get('hr_flash_error'),
        ]));
    }

    /** The page of an employee: the directory fields; the personal fields for self, manager and HR. */
    public function employee($id)
    {
        if (($stop = $this->stop()) !== null) {
            return $stop;
        }
        $employee = Roster::find($id);
        if (!isset($employee)) {
            return response(view(HR::view('denied'), ['message' => HR::trans('error.not_found')])->render(), 404);
        }
        $full = ($employee['level'] ?? '') === 'full';
        if ($full) {
            Roster::logPersonalView(intval($employee['id']));
        }

        return $this->page(view(HR::view('employee'), [
            'employee' => $employee,
            'full' => $full,
            'procedures' => $full ? HRData::proceduresOf(intval($employee['id'])) : [],
            'type_labels' => HRData::labels(HR::T_EMPLOYEE, 'employment_type'),
            'status_labels' => HRData::labels(HR::T_EMPLOYEE, 'status'),
            'procedure_type_labels' => HRData::labels(HR::T_PROCEDURE, 'procedure_type'),
            'procedure_status_labels' => HRData::labels(HR::T_PROCEDURE, 'status'),
        ]));
    }

    /** The column "manager" added to the staff list (an administrator; a form: back to the home). */
    public function postManager()
    {
        if (($stop = $this->stop()) !== null) {
            return $stop;
        }
        $result = Manager::ensure();
        if ($result['ok']) {
            session()->flash('hr_flash', HR::trans('manager.added'));
        } else {
            session()->flash('hr_flash_error', HR::trans('error.' . $result['error']));
        }

        return redirect(HR::url());
    }

    /** The role groups of the pack given the permission to use the app (an administrator, after a confirmation). */
    public function postAccess()
    {
        if (($stop = $this->stop()) !== null) {
            return $stop;
        }
        $result = Access::grant();
        if ($result['ok']) {
            session()->flash('hr_flash', HR::trans('access.done', ['count' => strval($result['count'])]));
        } else {
            session()->flash('hr_flash_error', HR::trans('error.' . $result['error']));
        }

        return redirect(HR::url());
    }

    /** The answer when the app cannot be used now (off, no HR pack, or no role of the pack), else null. */
    protected function stop()
    {
        if (!Feature::on()) {
            return response(view(HR::view('denied'), ['message' => HR::trans('denied.off')])->render(), 403);
        }
        if (!HR::packInstalled()) {
            return $this->page(view(HR::view('denied'), [
                'message' => HR::trans('denied.no_pack'),
                'templateUrl' => \Exment::user() !== null && \Exment::user()->isAdministrator() ? admin_url('template') : null,
            ]));
        }
        if (!HR::hasPackRole()) {
            return response(view(HR::view('denied'), ['message' => HR::trans('denied.no_role')])->render(), 403);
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
        $app = HR::trans('title');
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
