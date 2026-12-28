<?php

namespace App\Plugins\ExmentAttendance;

use Exceedone\Exment\Services\Plugin\PluginPageBase;

/**
 * The timesheet of the person: one month, the clock-in and clock-out buttons, the days entered by
 * hand, and the application of a period (the 1st–15th and the 16th–end of the month).
 */
class Plugin extends PluginPageBase
{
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

        return $this->page(view(Att::view('timesheet'), static::sheet(Att::me(), static::month(request()->get('month'))) + ['staff' => null]));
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
        $user = \Exceedone\Exment\Model\CustomTable::getEloquent(\Exceedone\Exment\Enums\SystemTableName::USER)->getValueModel()->query()->withoutGlobalScopes()->whereKey(Att::me())->first();

        // a response of its own, so that Exment does not put the page inside its menu and header
        return response(view(Att::view('mobile'), [
            'row' => $row,
            'totals' => Timesheet::totals($days),
            'today' => $today,
            'name' => isset($user) ? strval(array_get((array) $user->value, 'user_name', '')) : '',
            'flash' => session()->get('att_flash'),
            'flashError' => session()->get('att_flash_error'),
        ])->render());
    }

    /** The places where people may clock (screen 16): an approver registers them. */
    public function places()
    {
        if (!Att::installed() || !Att::isApprover()) {
            abort(403);
        }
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
        if (!Att::installed() || !Att::isApprover() || Att::table(Att::T_PLACE) === null) {
            abort(403);
        }
        $id = request()->get('id');
        $result = Places::save(is_numeric($id) ? intval($id) : null, request()->only(['name', 'lat', 'lng', 'radius', 'note']));
        if ($result['ok']) {
            session()->flash('att_flash', Att::trans('pl.saved'));
        } else {
            session()->flash('att_flash_error', Att::trans('error.' . $result['error']));
            if (!is_numeric($id)) {
                session()->flash('att_old', request()->only(['name', 'lat', 'lng', 'radius', 'note']));
            }
        }

        return redirect(Att::url('places'));
    }

    public function postPlaceDelete()
    {
        if (!Att::installed() || !Att::isApprover() || Att::table(Att::T_PLACE) === null) {
            abort(403);
        }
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
        if (!Att::installed() || !Att::isApprover()) {
            abort(403);
        }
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
            'orgs' => static::organizations(),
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
        if (!Att::installed() || !Att::isApprover() || Att::table(Att::T_HOLIDAY) === null) {
            abort(403);
        }
        $in = request()->only(['from', 'to', 'name', 'org', 'kind']);
        $org = intval($in['org'] ?? 0);
        if ($org > 0 && !isset(static::organizations()[$org])) {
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
        if (!Att::installed() || !Att::isApprover() || Att::table(Att::T_SETTING) === null) {
            abort(403);
        }
        CompanyHolidays::saveWeeklyOff((array) request()->get('weekly', []));
        session()->flash('att_flash', Att::trans('ho.weekly_saved'));

        return redirect(Att::url('holidays') . '?year=' . intval(request()->get('year')));
    }

    public function postCloseUnit()
    {
        if (!Att::installed() || !Att::isApprover() || Att::table(Att::T_SETTING) === null) {
            abort(403);
        }
        CompanyHolidays::saveCloseUnit(strval(request()->get('unit')) === 'month' ? 'month' : 'half');
        session()->flash('att_flash', Att::trans('unit_saved'));

        return redirect(Att::url('approve') . '?month=' . static::month(request()->get('month')));
    }

    public function postOrgWeekly()
    {
        if (!Att::installed() || !Att::isApprover() || Att::table(Att::T_SETTING) === null) {
            abort(403);
        }
        $org = intval(request()->get('org'));
        if (!isset(static::organizations()[$org])) {
            abort(404);
        }
        CompanyHolidays::saveOrgWeekly($org, request()->get('same') ? null : (array) request()->get('weekly', []));
        session()->flash('att_flash', Att::trans('ho.org_saved', ['name' => static::organizations()[$org]]));

        return redirect(Att::url('holidays') . '?year=' . intval(request()->get('year')) . '#org-' . $org);
    }

    public function postMainOrg()
    {
        if (!Att::installed() || !Att::isApprover() || Att::table(Att::T_SETTING) === null) {
            abort(403);
        }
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
        foreach (\Exceedone\Exment\Model\CustomTable::getEloquent(\Exceedone\Exment\Enums\SystemTableName::USER)->getValueModel()->query()->withoutGlobalScopes()->whereNull('deleted_at')->orderBy('id')->limit(1000)->get() as $u) {
            $orgs = $u->belong_organizations->sortBy('id');
            if ($orgs->count() < 2) {
                continue;
            }
            $names = [];
            foreach ($orgs as $o) {
                $names[intval($o->id)] = strval($o->getValue('organization_name'));
            }
            $result[intval($u->id)] = ['name' => strval(array_get((array) $u->value, 'user_name', '')), 'orgs' => $names];
        }

        return $result;
    }

    /** @return array<int, string> the departments (organizations of Exment), id => name, in name order */
    protected static function organizations(): array
    {
        $result = [];
        foreach (\Exceedone\Exment\Model\CustomTable::getEloquent(\Exceedone\Exment\Enums\SystemTableName::ORGANIZATION)->getValueModel()->query()->withoutGlobalScopes()->whereNull('deleted_at')->orderBy('id')->limit(300)->get() as $o) {
            $result[intval($o->id)] = strval($o->getValue('organization_name'));
        }

        return $result;
    }

    public function postHolidayDelete()
    {
        if (!Att::installed() || !Att::isApprover() || Att::table(Att::T_HOLIDAY) === null) {
            abort(403);
        }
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
        if (!Att::installed() || !Att::isApprover()) {
            abort(403);
        }
        $id = intval($id);
        $user = \Exceedone\Exment\Model\CustomTable::getEloquent(\Exceedone\Exment\Enums\SystemTableName::USER)->getValueModel()->query()->withoutGlobalScopes()->whereNull('deleted_at')->whereKey($id)->first();
        if (!isset($user)) {
            abort(404);
        }

        return $this->page(view(Att::view('timesheet'), static::sheet($id, static::month(request()->get('month'))) + [
            'staff' => ['id' => $id, 'name' => strval(array_get((array) $user->value, 'user_name', '')), 'half' => static::half(request()->get('half'), static::month(request()->get('month')))],
        ]));
    }

    /** The list of one period for the approver (screen 7). */
    public function approve()
    {
        if (!Att::installed() || !Att::isApprover()) {
            abort(403);
        }
        static::upgrade();
        $month = static::month(request()->get('month'));
        $half = static::half(request()->get('half'), $month);
        $rows = Approval::rows($month, $half);
        $count = array_count_values(array_column($rows, 'status'));

        return $this->page(view(Att::view('approve'), [
            'month' => $month,
            'half' => $half,
            'period' => Calc::pick(Calc::periods($month), $half),
            'unit' => CompanyHolidays::closeUnit(),
            'rows' => $rows,
            'count' => $count,
            'flash' => session()->get('att_flash'),
            'flashError' => session()->get('att_flash_error'),
        ]));
    }

    public function postApprove()
    {
        if (!Att::installed() || !Att::isApprover()) {
            abort(403);
        }
        $month = static::month(request()->get('month'));
        $half = static::half(request()->get('half'), static::month(request()->get('month')));
        $users = request()->get('users');
        $result = Approval::approve(is_array($users) ? $users : [], $month, $half);
        session()->flash($result['count'] > 0 ? 'att_flash' : 'att_flash_error', Att::trans($result['count'] > 0 ? 'approved' : 'error.none_chosen', ['count' => strval($result['count'])]));

        return redirect(Att::url('approve') . '?month=' . $month . '&half=' . $half);
    }

    public function postReturn()
    {
        if (!Att::installed() || !Att::isApprover()) {
            abort(403);
        }
        $month = static::month(request()->get('month'));
        $half = static::half(request()->get('half'), static::month(request()->get('month')));
        $result = Approval::returnPeriod(intval(request()->get('user')), $month, $half, strval(request()->get('reason', '')));
        session()->flash($result['ok'] ? 'att_flash' : 'att_flash_error', Att::trans($result['ok'] ? 'returned' : 'error.' . $result['error']));

        return redirect(Att::url('approve') . '?month=' . $month . '&half=' . $half);
    }

    /** What the view of a timesheet needs. */
    protected static function sheet(int $user, string $month): array
    {
        $days = Timesheet::month($user, $month);
        $today = now()->format('Y-m-d');
        // the buttons follow the shift a punch now goes to (yesterday's night shift after midnight)
        $shift = $user === Att::me() ? Timesheet::shiftDay($user) : $today;
        $todayRow = substr($shift, 0, 7) === $month ? ($days[$shift] ?? null) : Timesheet::month($user, substr($shift, 0, 7))[$shift];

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
            'isApprover' => Att::isApprover(),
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
    protected static function half($value, string $month): int
    {
        if (CompanyHolidays::closeUnit() === 'month') {
            return 0;
        }
        if (in_array(strval($value), ['1', '2'], true)) {
            return intval($value);
        }

        // in this month the second half has not ended yet: the first; an earlier month: the second
        return now()->format('Y-m') === $month ? 1 : 2;
    }

    public function postSave()
    {
        if (!Att::installed()) {
            return redirect(Att::url());
        }
        $month = static::month(request()->get('month'));
        $input = request()->get('days');
        $result = Timesheet::save(Att::me(), $month, is_array($input) ? $input : []);
        if ($result['ok']) {
            session()->flash('att_flash', Att::trans('saved', ['count' => strval($result['saved'])]));
        } else {
            session()->flash('att_flash_error', Att::trans('error.save'));
            session()->flash('att_errors', $result['errors']);
            session()->flash('att_old', $input);
        }

        return redirect(Att::url() . '?month=' . $month);
    }

    public function postPunch()
    {
        if (!Att::installed()) {
            return redirect(Att::url());
        }
        $type = request()->get('type') === 'out' ? 'out' : 'in';
        $result = Timesheet::punch(Att::me(), $type, strval(request()->ip()), Calc::place(request()->get('lat'), request()->get('lng'), request()->get('accuracy')), request()->get('from') === 'mobile');
        if ($result['ok']) {
            session()->flash('att_flash', Att::trans('punched_' . $type, ['time' => $result['time']]));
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
        $month = static::month(request()->get('month'));
        $half = static::half(request()->get('half'), static::month(request()->get('month')));
        $result = Timesheet::apply(Att::me(), $month, $half);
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
    protected static function month($value): string
    {
        $value = strval($value ?? '');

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
