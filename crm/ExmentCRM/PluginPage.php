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
     * Exment builds this class on every boot to read its views (ExmentServiceProvider::load),
     * which makes it the place to register the feature and the menu entry.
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
            \Log::error('ExmentCRM could not register its features: ' . $e->getMessage());
        }
        // the entry in the left menu, once the app is turned on
        try {
            if (Feature::available() && Feature::on()) {
                // kept between requests (Menu::ensureOnce): no query here
                Menu::ensureOnce($plugin);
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

        return $this->page(view(Crm::view('home'), [
            'packInstalled' => $packInstalled,
            'home' => $packInstalled ? HomeData::home($scope, $period) : null,
            'links' => $this->links(),
            'isAdmin' => Crm::isAdmin(),
        ]));
    }

    /** The page of a deal: its summary, its timeline, its quotes and contracts. */
    public function deal($id)
    {
        if (!Feature::on()) {
            return $this->denied(Crm::trans('denied.off'));
        }
        if (!Crm::isInstalled()) {
            return redirect(Crm::url('setup'));
        }
        $deal = DealData::find($id);
        if (!isset($deal)) {
            return response(view(Crm::view('denied'), ['message' => Crm::trans('deal.not_found')])->render(), 404);
        }

        return $this->page(view(Crm::view('deal'), DealData::page($deal) + [
            'flash' => session()->get('crm_flash'),
            'flashError' => session()->get('crm_flash_error'),
        ]));
    }

    /** An activity added on the page of a deal (a form: back to the page). */
    public function postDealActivity($id)
    {
        if (!Feature::on() || !Crm::isInstalled()) {
            return $this->denied(Crm::trans('denied.off'));
        }
        $deal = DealData::find($id);
        if (!isset($deal)) {
            return response(view(Crm::view('denied'), ['message' => Crm::trans('deal.not_found')])->render(), 404);
        }
        $request = request();
        $result = DealData::addActivity($deal, [
            'type' => $request->get('type'),
            'subject' => $request->get('subject'),
            'activity_at' => $request->get('activity_at'),
            'status' => $request->get('status'),
            'note' => $request->get('note'),
        ]);
        if ($result['ok']) {
            session()->flash('crm_flash', Crm::trans('deal.activity_added'));
        } else {
            session()->flash('crm_flash_error', Crm::trans('deal.error_' . $result['error']));
            session()->flashInput($request->only(['type', 'subject', 'activity_at', 'status', 'note']));
        }

        return redirect(Crm::url('deal', strval($deal->id)));
    }

    /** The pipeline: the deals by stage; a card dragged to another stage moves the deal. */
    public function pipeline()
    {
        if (!Feature::on()) {
            return $this->denied(Crm::trans('denied.off'));
        }
        if (!Crm::isInstalled()) {
            return redirect(Crm::url('setup'));
        }
        Schema::ensureCurrent();
        if (!Crm::salesPackInstalled()) {
            return $this->page(view(Crm::view('home'), ['packInstalled' => false, 'home' => null, 'links' => [], 'isAdmin' => Crm::isAdmin()]));
        }
        $request = request();

        return $this->page(view(Crm::view('pipeline'), PipelineData::board(
            strval($request->get('scope', 'mine')),
            strval($request->get('period', 'month')),
            strval($request->get('probability', ''))
        )), Crm::trans('pipeline.title'));
    }

    /** Today's visits and follow-ups: the activities of today and the next days, the deals to follow. */
    public function today()
    {
        if (!Feature::on()) {
            return $this->denied(Crm::trans('denied.off'));
        }
        if (!Crm::isInstalled()) {
            return redirect(Crm::url('setup'));
        }
        Schema::ensureCurrent();
        if (!Crm::salesPackInstalled()) {
            return $this->page(view(Crm::view('home'), ['packInstalled' => false, 'home' => null, 'links' => [], 'isAdmin' => Crm::isAdmin()]));
        }

        return $this->page(view(Crm::view('today'), [
            'today' => TodayData::load(strval(request()->get('scope', 'mine'))),
            'flash' => session('crm_flash'),
            'flashError' => session('crm_flash_error'),
        ]), Crm::trans('today.title'));
    }

    /** Mark an activity done from the page of today (a form; Exment checks the person may edit it). */
    public function postTodayDone($id)
    {
        if (!Feature::on() || !Crm::isInstalled()) {
            return $this->denied(Crm::trans('denied.off'));
        }
        $result = TodayData::markDone($id);

        return $this->backToToday($result['ok'] ? Crm::trans('today.done_ok') : null, $result['ok'] ? null : Crm::trans('today.error_' . $result['error']));
    }

    /** Move the next action date of a deal from the page of today: tomorrow, next week, next Monday. */
    public function postTodayPostpone($id)
    {
        if (!Feature::on() || !Crm::isInstalled()) {
            return $this->denied(Crm::trans('denied.off'));
        }
        $result = TodayData::postpone($id, strval(request()->get('to', '')));

        return $this->backToToday($result['ok'] ? Crm::trans('today.postpone_ok', ['date' => $result['date']]) : null, $result['ok'] ? null : Crm::trans('today.error_' . $result['error']));
    }

    protected function backToToday(?string $ok, ?string $error)
    {
        $scope = in_array(strval(request()->get('scope', 'mine')), ['mine', 'team'], true) ? strval(request()->get('scope', 'mine')) : 'mine';
        if ($ok !== null) {
            session()->flash('crm_flash', $ok);
        }
        if ($error !== null) {
            session()->flash('crm_flash_error', $error);
        }

        return redirect(Crm::url('today') . '?scope=' . $scope);
    }

    /** Target and actual (予実): by person and organization, and by month, for a period. */
    public function actuals()
    {
        if (!Feature::on()) {
            return $this->denied(Crm::trans('denied.off'));
        }
        if (!Crm::isInstalled()) {
            return redirect(Crm::url('setup'));
        }
        Schema::ensureCurrent();
        if (!Crm::salesPackInstalled()) {
            return $this->page(view(Crm::view('home'), ['packInstalled' => false, 'home' => null, 'links' => [], 'isAdmin' => Crm::isAdmin()]));
        }

        return $this->page(view(Crm::view('actuals'), ['actuals' => ActualsData::load(strval(request()->get('scope', 'mine')), strval(request()->get('period', 'month')))]), Crm::trans('actuals.title'));
    }

    /**
     * The CSV of the page "target and actual": the same rows the person sees on it. A text that a
     * spreadsheet would read as a formula gets a "'" first; the download is written to Exment's
     * operation log.
     */
    public function actualsCsv()
    {
        if (!Feature::on()) {
            return $this->denied(Crm::trans('denied.off'));
        }
        if (!Crm::isInstalled() || !Crm::salesPackInstalled()) {
            return redirect(Crm::url());
        }
        $actuals = ActualsData::load(strval(request()->get('scope', 'mine')), strval(request()->get('period', 'month')));
        $labels = [];
        foreach (['kind', 'name', 'person', 'organization', 'total', 'target', 'won', 'won_count', 'rate', 'weighted', 'gap'] as $key) {
            $labels[$key] = Crm::trans('actuals.col_' . $key);
        }
        $rows = Actuals::csvRows($actuals, $actuals['names'], $actuals['orgNames'], $labels);
        static::logCsv($actuals, count($rows) - 1);
        $file = sprintf('crm-actuals-%s-%s.csv', $actuals['scope'], $actuals['period']['from']);

        return response(Actuals::csv($rows), 200, [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'Content-Disposition' => 'attachment; filename="' . $file . '"',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    /** Write to Exment's operation log that the person downloaded the CSV of the page. */
    public static function logCsv(array $actuals, int $rows): void
    {
        $user = \Exment::user();
        if (!isset($user)) {
            return;
        }
        try {
            \Exceedone\Exment\Model\OperationLog::create([
                'user_id' => intval($user->getAuthIdentifier()),
                'path' => trim(parse_url(Crm::url('actuals', 'csv'), PHP_URL_PATH) ?: '', '/'),
                'method' => 'GET',
                'ip' => strval(request()->ip()),
                'input' => strval(json_encode([
                    'exment_crm' => 'actuals_csv',
                    'scope' => $actuals['scope'],
                    'from' => $actuals['period']['from'],
                    'to' => $actuals['period']['to'],
                    'rows' => $rows,
                ])),
            ]);
        } catch (\Throwable $e) {
            \Log::warning('ExmentCRM could not write the operation log: ' . $e->getMessage());
        }
    }

    /**
     * A move of a deal (JSON): id, stage, and won_date / amount (won) or lost_reason (lost).
     * Exment checks that the person may edit the deal; a workflow that locks it says no.
     */
    public function postPipelineMove()
    {
        if (!Feature::on() || !Crm::isInstalled()) {
            return response()->json(['ok' => false, 'message' => Crm::trans('denied.off')], 403);
        }
        $request = request();
        $result = PipelineData::move($request->get('id'), strval($request->get('stage', '')), [
            'won_date' => $request->get('won_date'),
            'amount' => $request->get('amount'),
            'lost_reason' => $request->get('lost_reason'),
        ]);
        if (!$result['ok']) {
            $status = in_array($result['error'], ['not_found'], true) ? 404 : (in_array($result['error'], ['permission', 'workflow'], true) ? 403 : 422);

            return response()->json(['ok' => false, 'error' => $result['error'], 'message' => Crm::trans('pipeline.error_' . $result['error'])], $status);
        }

        return response()->json(['ok' => true, 'deal' => $result['deal']]);
    }

    public function setup()
    {
        if (!Feature::on()) {
            return $this->denied(Crm::trans('denied.off'));
        }
        if (!Crm::isAdmin()) {
            return $this->denied(Crm::trans('denied.admin'));
        }

        return $this->page(view(Crm::view('setup'), [
            'installed' => Crm::isInstalled(),
            'state' => Crm::state(),
            'packInstalled' => Crm::salesPackInstalled(),
            'needsUpgrade' => Schema::needsUpgrade(),
            'missing' => Schema::localize(Schema::columnsToAdd(Schema::existingSalesColumns()), Schema::siteLocale()),
            'steps' => (array) session()->get('crm_setup_steps', []),
            'flash' => session()->get('crm_flash'),
            'flashError' => session()->get('crm_flash_error'),
            'featureUrl' => Feature::manageUrl(),
        ]), Crm::trans('setup.title'));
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
        $app = Crm::trans('home.title');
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
