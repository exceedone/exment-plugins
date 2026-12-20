<?php
// ExmentCRM: the page "today's visits and follow-ups", inside an Exment (not run by CI). On an
// Exment 7.3.x with the test data (php artisan exment:inittest), "Sales (CRM / SFA)" on, this
// plugin installed, its feature on and its setup done, run:
//   php artisan tinker path/to/check-today-e2e.php
// It adds a few rows of its own (marked "e2e-today") and removes them at the end. It checks: what
// is listed for the person (today's activities, the follow-ups, the deals without a next action),
// "done" and the moves of the next action date, and that a user without a role on the sales
// tables sees nothing and changes nothing.
use Exceedone\Exment\Model\CustomTable;
use Exceedone\Exment\Model\LoginUser;
use Exceedone\Exment\Model\System;
use App\Plugins\ExmentCRM\TodayData;

foreach (glob(storage_path('app/plugins/ExmentCRM/*.php')) as $f) {
    require_once $f;
}
$bad = 0;
$check = function (string $name, bool $ok, $extra = null) use (&$bad) {
    echo ($ok ? 'OK  ' : 'NG  ') . $name . ($ok ? '' : '  ' . json_encode($extra, JSON_UNESCAPED_UNICODE)) . PHP_EOL;
    if (!$ok) {
        $bad++;
    }
};
$login = function (LoginUser $login) {
    \Illuminate\Support\Facades\Auth::guard('admin')->logout();
    System::clearRequestSession();
    \Illuminate\Support\Facades\Auth::guard('admin')->login($login);
};
$admin = LoginUser::findOrFail(1);
$login($admin);
$me = strval(\Exment::user()->getUserId());
$made = [];
$make = function (string $table, array $values) use (&$made) {
    $row = CustomTable::getEloquent($table)->getValueModel();
    $row->setValue($values);
    $row->saveOrFail();
    $made[] = $row;

    return $row;
};
$today = now()->format('Y-m-d');
$ago = now()->subDays(3)->format('Y-m-d');
try {
    $customer = $make('sales_customer', ['customer_name' => 'e2e-today customer', 'customer_type' => 'corporation']);
    $late = $make('sales_deal', ['deal_name' => 'e2e-today late', 'customer' => $customer->id, 'stage' => 'proposal', 'next_action_date' => $ago, 'owner' => $me]);
    $none = $make('sales_deal', ['deal_name' => 'e2e-today no next', 'customer' => $customer->id, 'stage' => 'lead', 'owner' => $me]);
    $visit = $make('sales_activity', ['activity_type' => 'visit', 'subject' => 'e2e-today visit', 'activity_at' => $today . ' 23:50:00', 'status' => 'planned', 'deal' => $late->id, 'customer' => $customer->id, 'owner' => $me]);
    System::clearCache();

    $page = TodayData::load('mine');
    $check('listed: today\'s visit still to do', in_array($visit->id, array_column($page['planned'], 'id')), array_column($page['planned'], 'id'));
    $check('listed: the late deal to follow, the deal without a next action', in_array($late->id, array_column($page['overdue'], 'id')) && in_array($none->id, array_column($page['no_next'], 'id')));
    $check('the buttons are offered to the administrator', $page['can_done'] && $page['can_postpone']);

    $r = TodayData::markDone($visit->id);
    $fresh = CustomTable::getEloquent('sales_activity')->getValueModel($visit->id);
    $check('done: the activity is done', $r['ok'] && $fresh->getValue('status') === 'done', [$r, $fresh->getValue('status')]);
    $after = TodayData::load('mine');
    $check('done: it moves from "to do" to "done"', !in_array($visit->id, array_column($after['planned'], 'id')) && in_array($visit->id, array_column($after['done'], 'id')));

    $r = TodayData::postpone($late->id, 'next_week');
    $date = substr(strval(CustomTable::getEloquent('sales_deal')->getValueModel($late->id)->getValue('next_action_date')), 0, 10);
    $check('postpone: the next action date is a week from today', $r['ok'] && $date === now()->addDays(7)->format('Y-m-d'), [$r, $date]);
    $check('postpone: the deal is no longer to follow today', !in_array($late->id, array_column(TodayData::load('mine')['overdue'], 'id')));
    $check('postpone: an unknown choice changes nothing', TodayData::postpone($none->id, 'yesterday') === ['ok' => false, 'error' => 'choice']
        && CustomTable::getEloquent('sales_deal')->getValueModel($none->id)->getValue('next_action_date') === null);

    // a user without a role on the sales tables
    $base = CustomTable::getEloquent('user')->getValueModel()->query()->withoutGlobalScopes()->where(\App\Plugins\ExmentCRM\Crm::key('user', 'user_code'), 'dev0-userB')->first();
    $login(LoginUser::where('base_user_id', $base->id)->firstOrFail());
    $other = TodayData::load('mine');
    $check('another user without a role: nothing of the administrator listed', !in_array($late->id, array_merge(array_column($other['overdue'], 'id'), array_column($other['no_next'], 'id'))) && $other['planned'] === []);
    $check('... and cannot change the administrator\'s rows (not found)', TodayData::markDone($visit->id)['error'] === 'not_found' && TodayData::postpone($none->id, 'tomorrow')['error'] === 'not_found');
    $login($admin);
    $check('... the deal is unchanged (read as the administrator)', CustomTable::getEloquent('sales_deal')->getValueModel($none->id)->getValue('next_action_date') === null);
} finally {
    $login($admin);
    foreach (array_reverse($made) as $row) {
        try {
            $row->forceDelete();
        } catch (\Throwable $e) {
            echo 'could not remove ' . get_class($row) . ' ' . $row->id . ': ' . $e->getMessage() . PHP_EOL;
        }
    }
    System::clearCache();
}
echo $bad === 0 ? "all passed\n" : "$bad failed\n";
