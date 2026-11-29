<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * The menu "チャット" goes into the group "グループウェア" of the left menu, just after "メール",
 * as 2026_11_23_000000_put_gw_mail_menu_in_its_group did for the mail. The first version of
 * 2026_11_27_100100_add_gw_chat_menu put it at the top level.
 *
 * Only a menu still at the top level moves: a menu an administrator moved somewhere stays there.
 * Nothing changes without the group (an older core, or a group an administrator deleted).
 */
return new class extends Migration
{
    protected const MENU_NAME = 'exment_groupware_chat';

    public function up(): void
    {
        $menuTable = config('admin.database.menu_table', 'admin_menu');
        if (!Schema::hasTable($menuTable) || !Schema::hasColumn($menuTable, 'menu_type')) {
            return;
        }
        if (!method_exists(\Exceedone\Exment\Model\Menu::class, 'groupParentId')) {
            return;
        }
        $chat = DB::table($menuTable)->where('menu_name', static::MENU_NAME)->first();
        if (!isset($chat) || intval($chat->parent_id) !== 0) {
            return;
        }
        // the group as it is (Menu::groupParentId() would make it again): an administrator who
        // deleted it keeps the menu without it
        $group = DB::table($menuTable)->where('menu_type', 'parent_node')->where('menu_name', 'groupware')->value('id');
        if (!isset($group)) {
            return;
        }
        $group = intval($group);
        $mail = DB::table($menuTable)->where('parent_id', $group)->where('menu_name', 'exment_groupware_mail')->first();
        if (isset($mail)) {
            // just after the mail: what comes after it goes one down
            $order = intval($mail->order) + 1;
            DB::table($menuTable)->where('parent_id', $group)->where('order', '>=', $order)->increment('order');
        } else {
            $order = intval(DB::table($menuTable)->where('parent_id', $group)->max('order')) + 1;
        }
        DB::table($menuTable)->where('id', $chat->id)->update(['parent_id' => $group, 'order' => $order, 'updated_at' => now()]);
        $this->clearCache();
    }

    public function down(): void
    {
        // the menu stays where it is
    }

    protected function clearCache(): void
    {
        try {
            if (class_exists(\Exceedone\Exment\Model\System::class)) {
                \Exceedone\Exment\Model\System::clearCache();
            }
        } catch (\Throwable $e) {
            // the menu shows on the next cache
        }
    }
};
