<?php
// Exment Plugin Groupware: the menu 「チャット」 in the group 「グループウェア」, just after 「メール」.
// Run it in the folder of an Exment (7.2.1 or later) where the plugin is installed:
//   php /path/to/groupware/tools/test-gw-chat-menu.php
// Everything is done in a transaction and rolled back at the end (the site does not change).
require getcwd() . '/vendor/autoload.php';
$app = require getcwd() . '/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

use Illuminate\Support\Facades\DB;

$ok = 0;
$bad = 0;
$check = function (string $label, bool $cond, $extra = '') use (&$ok, &$bad) {
    echo ($cond ? 'OK  ' : 'NG  '), $label, $cond ? '' : '  ' . var_export($extra, true), "\n";
    $cond ? $ok++ : $bad++;
};

if (!method_exists(\Exceedone\Exment\Model\Menu::class, 'groupParentId')) {
    echo "this Exment has no groups of the menu (7.2.1 or later is needed)\n";
    exit(1);
}
$dir = __DIR__ . '/../ExmentGroupware/database/migrations/';
$add = require $dir . '2026_11_27_100100_add_gw_chat_menu.php';
$move = require $dir . '2026_11_30_000000_put_gw_chat_menu_in_its_group.php';
$table = config('admin.database.menu_table', 'admin_menu');
$chat = function () use ($table) {
    return DB::table($table)->where('menu_name', 'exment_groupware_chat')->first();
};
$group = function () use ($table) {
    return DB::table($table)->where('menu_type', 'parent_node')->where('menu_name', 'groupware')->value('id');
};
// the mail, in the group as its migrations put it (made here when the site has none)
$withMail = function () use ($table, $group) {
    $g = intval(\Exceedone\Exment\Model\Menu::groupParentId('groupware'));
    $mail = DB::table($table)->where('menu_name', 'exment_groupware_mail')->first();
    if (!isset($mail)) {
        // after what the group has, as its migration does
        $last = intval(DB::table($table)->where('parent_id', $g)->max('order'));
        DB::table($table)->insert(['parent_id' => $g, 'order' => $last + 1, 'title' => 'メール', 'icon' => 'fa-envelope', 'uri' => 'plugins/exment_groupware/mail',
            'menu_type' => 'custom', 'menu_name' => 'exment_groupware_mail', 'menu_target' => 'plugins/exment_groupware/mail', 'created_at' => now(), 'updated_at' => now()]);
    } else {
        DB::table($table)->where('id', $mail->id)->update(['parent_id' => $g]);
    }
    return DB::table($table)->where('menu_name', 'exment_groupware_mail')->first();
};
$afterMail = function () use ($table, $chat) {
    $c = $chat();
    $mail = DB::table($table)->where('menu_name', 'exment_groupware_mail')->first();
    $siblings = DB::table($table)->where('parent_id', $c->parent_id)->orderBy('order')->orderBy('id')->pluck('menu_name')->all();
    $at = array_search('exment_groupware_mail', $siblings, true);
    return intval($c->parent_id) === intval($mail->parent_id) && $at !== false && ($siblings[$at + 1] ?? null) === 'exment_groupware_chat';
};

DB::beginTransaction();
try {
    // 1. a fresh install: made in the group, just after the mail
    $withMail();
    DB::table($table)->where('menu_name', 'exment_groupware_chat')->delete();
    $add->up();
    $check('fresh: in the group', intval($chat()->parent_id) === intval($group()), $chat());
    $check('fresh: just after the mail', $afterMail());
    $check('fresh: one only', DB::table($table)->where('menu_name', 'exment_groupware_chat')->count() === 1);

    // 2. an update: the first version put it at the top; the new migration moves it
    $top = intval(DB::table($table)->where('parent_id', 0)->max('order')) + 1;
    DB::table($table)->where('menu_name', 'exment_groupware_chat')->update(['parent_id' => 0, 'order' => $top]);
    $move->up();
    $check('update: moved into the group', intval($chat()->parent_id) === intval($group()), $chat());
    $check('update: just after the mail', $afterMail());
    $orders = DB::table($table)->where('parent_id', $group())->pluck('order')->all();
    $check('update: no two items with the same order in the group', count($orders) === count(array_unique($orders)), $orders);

    // 3. moved by hand somewhere else: stays there
    $elsewhere = DB::table($table)->where('menu_type', 'parent_node')->where('id', '<>', $group())->value('id');
    if (isset($elsewhere)) {
        DB::table($table)->where('menu_name', 'exment_groupware_chat')->update(['parent_id' => $elsewhere]);
        $move->up();
        $check('moved by hand: stays', intval($chat()->parent_id) === intval($elsewhere));
    }

    // 4. at the top, and the group deleted by an administrator: stays at the top, no group made
    DB::table($table)->where('menu_name', 'exment_groupware_chat')->update(['parent_id' => 0]);
    DB::table($table)->where('parent_id', $group())->update(['parent_id' => 0]);
    DB::table($table)->where('id', $group())->delete();
    $move->up();
    $check('no group: stays at the top', intval($chat()->parent_id) === 0);
    $check('no group: none made', $group() === null);

    // 5. run again: nothing more
    $withMail();
    DB::table($table)->where('menu_name', 'exment_groupware_chat')->update(['parent_id' => 0]);
    $move->up();
    $before = (array) $chat();
    $move->up();
    $add->up();
    $check('again: nothing changes', (array) $chat() == $before && DB::table($table)->where('menu_name', 'exment_groupware_chat')->count() === 1);
} finally {
    DB::rollBack();
    \Exceedone\Exment\Model\System::clearCache();
}

echo "\n$ok OK, $bad NG\n";
exit($bad === 0 ? 0 : 1);
