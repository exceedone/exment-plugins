<?php

namespace App\Plugins\ExmentAttendance;

use Exceedone\Exment\Services\Plugin\PluginPageBase;

/**
 * The timesheet of the person: one month, the clock-in and clock-out buttons, the days entered by
 * hand, and the application of a period (the 1st–15th and the 16th–end of the month).
 */
class Plugin extends PluginPageBase
{
    /**
     * Exment builds this class on every request: the place to register what guards the rows on the
     * other screens, the row of the app in Feature management and its entry in the left menu.
     *
     * @param \Exceedone\Exment\Model\Plugin $plugin
     */
    public function __construct($plugin)
    {
        parent::__construct($plugin);
        // also while the app is off: a period applied for stays locked
        Guard::listen();
        try {
            Feature::register($plugin);
            if (Feature::available() && Feature::on() && !boolval($plugin->getOption(Menu::MADE))) {
                Menu::ensure();
            }
        } catch (\Throwable $e) {
            \Log::error('ExmentAttendance could not register its feature or its menu: ' . $e->getMessage());
        }
    }

    /** The app draws its own title. */
    public function _showHeader()
    {
        return false;
    }

    public function index()
    {
        if (!Att::installed()) {
            return $this->page(view(Att::view('setup'), ['isAdmin' => Att::isAdmin(), 'flashError' => session()->get('att_flash_error')]));
        }
        static::upgrade();

        return $this->page(view(Att::view('timesheet'), static::sheet(Att::me(), static::month(), true) + ['staff' => null]));
    }

    /**
     * The punch page for a phone (screen 6): the page alone, without the menu of Exment, with one
     * big button and the place of the phone when the person allows it.
     */
    public function mobile()
    {
        if (!Att::installed()) {
            return redirect(Att::url());
        }
        // after midnight, a night shift not ended yet is still the day shown (and the button is 退勤)
        $today = Timesheet::shiftDay(Att::me());
        $days = Timesheet::month(Att::me(), substr($today, 0, 7));
        $row = $days[$today];

        // a response of its own, so that Exment does not put the page inside its menu and header
        return response(view(Att::view('mobile'), [
            'row' => $row,
            'totals' => Timesheet::totals($days),
            'today' => $today,
            'forgotten' => Timesheet::forgotten(Att::me()),
            'name' => Att::names([Att::me()])[Att::me()] ?? '',
            'flash' => session()->get('att_flash'),
            'flashError' => session()->get('att_flash_error'),
        ])->render());
    }

    /** The places where people may clock (screen 16): an approver registers them. */
    public function places()
    {
        if (!Att::installed()) {
            return static::first();
        }
        abort_unless(Att::isApprover(), 403);
        static::upgrade();

        return $this->page(view(Att::view('places'), [
            'places' => Places::all(),
            'old' => session()->get('att_old', []),
            'flash' => session()->get('att_flash'),
            'flashError' => session()->get('att_flash_error'),
        ]));
    }

    public function postPlace()
    {
        static::ask(Att::T_PLACE);
        $id = request()->get('id');
        $result = Places::save(is_numeric($id) ? intval($id) : null, array_map([Att::class, 'text'], request()->only(['name', 'lat', 'lng', 'radius', 'note'])));
        if ($result['ok']) {
            session()->flash('att_flash', Att::trans('pl.saved'));
        } else {
            session()->flash('att_flash_error', Att::trans('error.' . $result['error']));
            if (!is_numeric($id)) {
                session()->flash('att_old', array_map([Att::class, 'text'], request()->only(['name', 'lat', 'lng', 'radius', 'note'])));
            }
        }

        return redirect(Att::url('places'));
    }

    public function postPlaceDelete()
    {
        static::ask(Att::T_PLACE);
        if (Places::delete(intval(request()->get('id')))) {
            session()->flash('att_flash', Att::trans('pl.deleted'));
        } else {
            session()->flash('att_flash_error', Att::trans('error.not_found'));
        }

        return redirect(Att::url('places'));
    }

    /** The days off of the company (年末年始など), by year, besides the national holidays. */
    public function holidays()
    {
        if (!Att::installed()) {
            return static::first();
        }
        abort_unless(Att::isApprover(), 403);
        static::upgrade();
        $year = intval(request()->get('year', now()->format('Y')));
        if ($year < JapaneseHolidays::FIRST_YEAR || $year > JapaneseHolidays::LAST_YEAR) {
            $year = intval(now()->format('Y'));
        }

        return $this->page(view(Att::view('holidays'), [
            'year' => $year,
            'days' => CompanyHolidays::forYear($year),
            'national' => JapaneseHolidays::forYear($year),
            'weekly' => CompanyHolidays::companyWeekly(),
            'orgs' => Orgs::names(),
            'orgWeekly' => CompanyHolidays::orgWeekly(),
            'multi' => static::peopleInSeveral(),
            'mains' => CompanyHolidays::mainOrgs(),
            'ready' => Att::table(Att::T_HOLIDAY) !== null && Att::table(Att::T_SETTING) !== null,
            'old' => session()->get('att_old', []),
            'flash' => session()->get('att_flash'),
            'flashError' => session()->get('att_flash_error'),
        ]));
    }

    public function postHoliday()
    {
        static::ask(Att::T_HOLIDAY);
        $in = array_map([Att::class, 'text'], request()->only(['from', 'to', 'name', 'org', 'kind']));
        $org = intval($in['org'] ?? 0);
        if ($org > 0 && !isset(Orgs::names()[$org])) {
            abort(404);
        }
        $result = CompanyHolidays::add(strval($in['from'] ?? ''), strval($in['to'] ?? ''), strval($in['name'] ?? ''), $org, strval($in['kind'] ?? 'off'));
        if ($result['ok']) {
            session()->flash('att_flash', Att::trans('ho.added', ['count' => $result['added']]));
        } else {
            session()->flash('att_flash_error', Att::trans('error.' . $result['error']));
            session()->flash('att_old', $in);
        }

        return redirect(Att::url('holidays') . '?year=' . substr(strval($in['from'] ?? ''), 0, 4));
    }

    public function postWeekly()
    {
        static::ask(Att::T_SETTING);
        CompanyHolidays::saveWeeklyOff((array) request()->get('weekly', []));
        session()->flash('att_flash', Att::trans('ho.weekly_saved'));

        return redirect(Att::url('holidays') . '?year=' . intval(request()->get('year')));
    }

    public function postOrgWeekly()
    {
        static::ask(Att::T_SETTING);
        $org = intval(request()->get('org'));
        if (!isset(Orgs::names()[$org])) {
            abort(404);
        }
        CompanyHolidays::saveOrgWeekly($org, request()->get('same') ? null : (array) request()->get('weekly', []));
        session()->flash('att_flash', Att::trans('ho.org_saved', ['name' => Orgs::names()[$org]]));

        return redirect(Att::url('holidays') . '?year=' . intval(request()->get('year')) . '#org-' . $org);
    }

    public function postMainOrg()
    {
        static::ask(Att::T_SETTING);
        $user = intval(request()->get('user'));
        $people = static::peopleInSeveral();
        if (!isset($people[$user])) {
            abort(404);
        }
        $org = intval(request()->get('org'));
        if ($org > 0 && !isset($people[$user]['orgs'][$org])) {
            abort(404);
        }
        CompanyHolidays::saveMainOrg($user, $org > 0 ? $org : null);
        session()->flash('att_flash', Att::trans('ho.main_saved', ['name' => $people[$user]['name']]));

        return redirect(Att::url('holidays') . '?year=' . intval(request()->get('year')) . '#main');
    }

    /** @return array<int, array{name: string, orgs: array<int, string>}> the people in two or more departments */
    protected static function peopleInSeveral(): array
    {
        $result = [];
        $orgs = Orgs::names();
        $several = Orgs::inSeveral();
        foreach (Att::names(array_keys($several)) as $user => $name) {
            $result[$user] = ['name' => $name, 'orgs' => array_intersect_key($orgs, array_flip($several[$user]))];
        }

        return $result;
    }

    public function postHolidayDelete()
    {
        static::ask(Att::T_HOLIDAY);
        if (CompanyHolidays::delete(intval(request()->get('id')))) {
            session()->flash('att_flash', Att::trans('pl.deleted'));
        } else {
            session()->flash('att_flash_error', Att::trans('error.not_found'));
        }

        return redirect(Att::url('holidays') . '?year=' . intval(request()->get('year')));
    }

    /** The timesheet of another person, to be read (an approver). */
    public function staff($id)
    {
        if (!Att::installed()) {
            return static::first();
        }
        abort_unless(Att::isChecker(), 403);
        $id = intval($id);
        $name = Att::names([$id])[$id] ?? null;
        // of a department the person does not approve: as if there were none
        abort_unless(isset($name) && Approval::mayCheck($id), 404);
        $month = static::month();

        return $this->page(view(Att::view('timesheet'), static::sheet($id, $month, false) + [
            'staff' => ['id' => $id, 'name' => $name, 'back' => static::listUrl($month, static::half($month)), 'filter' => (Att::input('half') !== '' ? ['half' => Att::input('half')] : []) + static::filter()],
        ]));
    }

    /** The list of one period for the approver (screen 7). */
    public function approve()
    {
        if (!Att::installed()) {
            return static::first();
        }
        abort_unless(Att::isChecker(), 403);
        static::upgrade();
        $month = static::month();
        $half = static::half($month);
        $filter = static::filter();
        $list = Approval::rows($month, $half, intval($filter['org'] ?? 0), $filter['status'] ?? '', intval($filter['page'] ?? 1));

        return $this->page(view(Att::view('approve'), $list + [
            'month' => $month,
            'half' => $half,
            'period' => Calc::pick(Calc::periods($month), $half),
            'unit' => Rules::closeUnit($month),
            'filter' => $filter,
            'per' => Approval::PER_PAGE,
            'orgs' => Orgs::names(),
            'flash' => session()->get('att_flash'),
            'flashError' => session()->get('att_flash_error'),
        ]));
    }

    public function postApprove()
    {
        abort_unless(Att::installed() && Att::isChecker(), 403);
        $month = static::month();
        $half = static::half($month);
        $users = request()->get('users');
        $result = Approval::approve(is_array($users) ? $users : [], $month, $half);
        if ($result['count'] > 0) {
            session()->flash('att_flash', Att::trans('approved', ['count' => strval($result['count'])]));
        }
        if ($result['own'] || $result['busy'] > 0 || $result['count'] === 0) {
            session()->flash('att_flash_error', Att::trans('error.' . ($result['own'] ? 'own' : ($result['busy'] > 0 ? 'busy' : 'none_chosen'))));
        }

        return redirect(static::listUrl($month, $half));
    }

    public function postReturn()
    {
        abort_unless(Att::installed() && Att::isChecker(), 403);
        $month = static::month();
        $half = static::half($month);
        try {
            $result = Approval::returnPeriod(intval(Att::input('user')), $month, $half, Att::input('reason'));
        } catch (Busy $e) {
            $result = ['ok' => false, 'error' => 'busy'];
        }
        session()->flash($result['ok'] ? 'att_flash' : 'att_flash_error', Att::trans($result['ok'] ? 'returned' : 'error.' . $result['error']));

        return redirect(static::listUrl($month, $half));
    }

    /** What is chosen on the list of the approver, only what is set. @return array<string, string> */
    protected static function filter(): array
    {
        $filter = [];
        foreach (['org' => '/^[1-9]\d{0,9}$/', 'status' => '/^(applied|approved|open)$/', 'page' => '/^[1-9]\d{0,5}$/'] as $name => $form) {
            if (preg_match($form, Att::input($name))) {
                $filter[$name] = Att::input($name);
            }
        }

        return $filter;
    }

    /** The list as it was, after something was done on it. */
    protected static function listUrl(string $month, int $half): string
    {
        return Att::url('approve') . '?' . http_build_query(['month' => $month, 'half' => $half] + static::filter());
    }

    /** The settings: who approves, the closing unit and how the hours are counted (an approver of the whole company). */
    public function settings()
    {
        if (!Att::installed()) {
            return static::first();
        }
        abort_unless(Att::isApprover(), 403);
        static::upgrade();
        $approvers = Rules::approvers();
        ksort($approvers);

        return $this->page(view(Att::view('settings'), [
            'ready' => Att::table(Att::T_SETTING) !== null,
            'orgs' => Orgs::names(),
            'approvers' => $approvers,
            'names' => Att::names(array_values(array_unique(array_merge([], ...array_values($approvers))))),
            'unit' => Rules::closeUnit(),
            'units' => Rules::units(),
            'unitFrom' => static::unitFrom(),
            'legal' => Rules::legalOff(),
            'old' => session()->get('att_old', []),
            'flash' => session()->get('att_flash'),
            'flashError' => session()->get('att_flash_error'),
        ]));
    }

    public function postCloseUnit()
    {
        static::ask(Att::T_SETTING);
        $from = static::unitFrom();
        Rules::saveCloseUnit(Att::input('unit') === 'month' ? 'month' : 'half', $from);
        session()->flash('att_flash', Att::trans('unit_saved', ['y' => substr($from, 0, 4), 'm' => intval(substr($from, 5, 2))]));

        return redirect(Att::url('settings'));
    }

    /**
     * The first month a new closing unit counts for: this one, or the one after the last month
     * somebody has applied for. An application further ahead than now allowed (Timesheet::lastMonth)
     * keeps its own period and does not hold back the company.
     */
    protected static function unitFrom(): string
    {
        $month = now()->format('Y-m');
        $key = Att::key(Att::T_PERIOD, 'period_from');
        $last = Att::table(Att::T_PERIOD)->getValueModel()->query()->withoutGlobalScopes()->whereNull('deleted_at')
            ->where($key, '>=', $month . '-01')->where($key, '<=', date('Y-m-t', strtotime(Timesheet::lastMonth() . '-01')))->orderByDesc($key)->first();
        if (!isset($last)) {
            return $month;
        }

        return date('Y-m', strtotime(substr(Timesheet::range($last)[0], 0, 7) . '-01 +1 month'));
    }

    public function postRules()
    {
        static::ask(Att::T_SETTING);
        $legal = request()->get('legal_off');
        $legal = Att::input('legal') === '1' && is_array($legal) ? CompanyHolidays::clean($legal) : [];
        $hours = intval(Att::input('shift_hours'));
        $error = Att::input('legal') === '1' && count($legal) === 0 ? 'legal_none' : ($hours < 8 || $hours > 36 ? 'shift_hours' : null);
        if (isset($error)) {
            session()->flash('att_flash_error', Att::trans('error.' . $error));

            return redirect(Att::url('settings'));
        }
        Rules::saveSelfApprove(Att::input('self_approve') === '1');
        Settings::set(Rules::AUTO_BREAK, Att::input('auto_break') === '0' ? '0' : null);
        Settings::set(Rules::LEGAL_OFF, count($legal) > 0 ? implode(',', $legal) : null);
        Settings::set(Rules::MIDNIGHT, Att::input('midnight') === 'start' ? 'start' : null);
        Settings::set(Rules::SHIFT_HOURS, $hours !== Rules::SHIFT_HOURS_DEFAULT ? strval($hours) : null);
        session()->flash('att_flash', Att::trans('se.saved'));

        return redirect(Att::url('settings'));
    }

    /** An approver added (by the name or the code of the person), or taken away. */
    public function postApprover()
    {
        static::ask(Att::T_SETTING);
        $org = intval(Att::input('org'));
        abort_unless($org === 0 || isset(Orgs::names()[$org]) || Att::input('remove') === '1', 404);
        if (Att::input('remove') === '1') {
            Rules::removeApprover($org, intval(Att::input('user')));
            session()->flash('att_flash', Att::trans('pl.deleted'));

            return redirect(Att::url('settings'));
        }
        $found = static::people(trim(Att::input('person')));
        if (count($found) === 1) {
            Rules::addApprover($org, array_keys($found)[0]);
            session()->flash('att_flash', Att::trans('se.approver_added', ['name' => array_values($found)[0]]));
        } else {
            session()->flash('att_flash_error', Att::trans(count($found) === 0 ? 'error.person_none' : 'error.person_many', ['names' => implode('、', array_slice($found, 0, 5))]));
            session()->flash('att_old', ['org' => $org, 'person' => Att::input('person')]);
        }

        return redirect(Att::url('settings'));
    }

    /** @return array<int, string> the people with exactly this code or name, else with a name that has it in it (a few) */
    protected static function people(string $text): array
    {
        if ($text === '') {
            return [];
        }
        $user = \Exceedone\Exment\Enums\SystemTableName::USER;
        $like = '%' . addcslashes($text, '%_\\') . '%';
        foreach ([['user_code', '=', $text], ['user_name', '=', $text], ['user_name', 'like', $like]] as [$column, $how, $value]) {
            $ids = \Exceedone\Exment\Model\CustomTable::getEloquent($user)->getValueModel()->query()->withoutGlobalScopes()->whereNull('deleted_at')
                ->where(Att::key($user, $column), $how, $value)->orderBy('id')->limit(6)->pluck('id')->map(function ($id) {
                    return intval($id);
                })->all();
            if (count($ids) > 0) {
                return Att::names($ids);
            }
        }

        return [];
    }

    /** What the view of a timesheet needs. $own: with the buttons of the punch, which the page of another person has not. */
    protected static function sheet(int $user, string $month, bool $own): array
    {
        $today = now()->format('Y-m-d');
        if ($own) {
            Timesheet::loadBoth($user, $month, substr($today, 0, 7));
        }
        $days = Timesheet::month($user, $month);
        $todayRow = null;
        if ($own) {
            // the buttons follow the shift a punch now goes to (yesterday's night shift after midnight)
            $shift = Timesheet::shiftDay($user);
            $todayRow = substr($shift, 0, 7) === $month ? ($days[$shift] ?? null) : Timesheet::month($user, substr($shift, 0, 7))[$shift];
        }

        return [
            'month' => $month,
            'prev' => date('Y-m', strtotime($month . '-01 -1 month')),
            'next' => date('Y-m', strtotime($month . '-01 +1 month')),
            'days' => $days,
            'periods' => Timesheet::periods($user, $month),
            'totals' => Timesheet::totals($days),
            'today' => $today,
            'todayRow' => $todayRow,
            'old' => session()->get('att_old', []),
            'errors' => session()->get('att_errors', []),
            'flash' => session()->get('att_flash'),
            'flashError' => session()->get('att_flash_error'),
            'isApprover' => Att::isChecker(),
            'forgotten' => $own ? Timesheet::forgotten($user) : null,
        ];
    }

    /** What a newer version added (columns, the menu entry), made when an administrator opens the app. */
    protected static function upgrade(): void
    {
        if (!Att::isAdmin()) {
            return;
        }
        if (Schema::needsUpgrade()) {
            Schema::install();
        }
        Menu::ensure();
    }

    /** The half of the month asked for; by default the last one that has ended (the one to check). */
    protected static function half(string $month): int
    {
        if (Rules::closeUnit($month) === 'month') {
            return 0;
        }
        if (in_array(Att::input('half'), ['1', '2'], true)) {
            return intval(Att::input('half'));
        }

        // in this month the second half has not ended yet: the first; an earlier month: the second
        return now()->format('Y-m') === $month ? 1 : 2;
    }

    /** To the first page of the app, which offers to make the tables. */
    protected static function first()
    {
        return redirect(Att::url());
    }

    /** What an approver of the whole company may write: 403 for the others, and before the table is made. */
    protected static function ask(string $table): void
    {
        abort_unless(Att::installed() && Att::isApprover() && Att::table($table) !== null, 403);
    }

    public function postSave()
    {
        if (!Att::installed()) {
            return redirect(Att::url());
        }
        $month = static::month();
        $input = request()->get('days');
        try {
            $result = Timesheet::save(Att::me(), $month, is_array($input) ? $input : []);
        } catch (Busy $e) {
            session()->flash('att_flash_error', Att::trans('error.busy'));
            session()->flash('att_old', static::old($input));

            return redirect(Att::url() . '?month=' . $month);
        }
        if ($result['ok']) {
            if ($result['saved'] > 0 || $result['locked'] === 0) {
                session()->flash('att_flash', Att::trans('saved', ['count' => strval($result['saved'])]));
            }
            // the page was open since before the application
            if ($result['locked'] > 0) {
                session()->flash('att_flash_error', Att::trans('error.saved_locked', ['count' => strval($result['locked'])]));
            }
        } else {
            session()->flash('att_flash_error', Att::trans('error.save'));
            session()->flash('att_errors', $result['errors']);
            session()->flash('att_old', static::old($input));
        }

        return redirect(Att::url() . '?month=' . $month);
    }

    /** What was entered, to be shown again: rows of texts only. @return array<string, array<string, string>> */
    protected static function old($input): array
    {
        return array_map(function ($row) {
            return array_map([Att::class, 'text'], $row);
        }, array_filter(is_array($input) ? $input : [], 'is_array'));
    }

    public function postPunch()
    {
        if (!Att::installed()) {
            return redirect(Att::url());
        }
        $type = request()->get('type') === 'out' ? 'out' : 'in';
        try {
            $result = Timesheet::punch(Att::me(), $type, strval(request()->ip()), Calc::place(request()->get('lat'), request()->get('lng'), request()->get('accuracy')), request()->get('from') === 'mobile');
        } catch (Busy $e) {
            $result = ['ok' => false, 'error' => 'busy'];
        }
        if ($result['ok']) {
            session()->flash('att_flash', Att::trans('punched_' . $type, ['time' => $result['time']])
                . (isset($result['kept']) ? Att::trans('punched_kept', ['time' => $result['kept']]) : ''));
        } else {
            session()->flash('att_flash_error', Att::trans('error.' . $result['error']));
        }

        return redirect(request()->get('from') === 'mobile' ? Att::url('mobile') : Att::url());
    }

    public function postApply()
    {
        if (!Att::installed()) {
            return redirect(Att::url());
        }
        $month = static::month();
        $half = static::half($month);
        try {
            $result = Timesheet::apply(Att::me(), $month, $half);
        } catch (Busy $e) {
            $result = ['ok' => false, 'error' => 'busy'];
        }
        if ($result['ok']) {
            session()->flash('att_flash', Att::trans('applied'));
        } elseif ($result['error'] === 'missing') {
            session()->flash('att_flash_error', Att::trans('error.missing', ['days' => implode('、', $result['days'])]));
        } else {
            session()->flash('att_flash_error', Att::trans('error.' . $result['error']));
        }

        return redirect(Att::url() . '?month=' . $month);
    }

    /** The two tables made (an administrator). */
    public function postSetup()
    {
        if (!Att::isAdmin()) {
            abort(403);
        }
        $result = Schema::install();
        if ($result['ok']) {
            Menu::ensure();
        }
        session()->flash($result['ok'] ? 'att_flash' : 'att_flash_error', $result['message']);

        return redirect(Att::url());
    }

    /** "2026-12" from the request; this month when missing or wrong. */
    protected static function month(): string
    {
        $value = Att::input('month');

        return preg_match('/^(20\d{2})-(0[1-9]|1[0-2])$/', $value) ? $value : now()->format('Y-m');
    }

    /**
     * @param \Illuminate\Contracts\View\View $view
     * @return mixed
     */
    protected function page($view)
    {
        $title = Att::trans('title');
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
