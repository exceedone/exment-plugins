<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * The menu 「チャット」: a custom menu to the chat's page, like the mail's. The
 * page itself answers as Feature management says (off at first).
 */
return new class extends Migration
{
    protected const MENU_NAME = 'exment_groupware_chat';
    protected const URI = 'plugins/exment_groupware/chat';

    public function up(): void
    {
        $menuTable = config('admin.database.menu_table', 'admin_menu');
        if (!Schema::hasTable($menuTable) || !Schema::hasColumn($menuTable, 'menu_type')) {
            return;
        }
        $exists = DB::table($menuTable)
            ->where(function ($query) {
                $query->where('menu_name', static::MENU_NAME)
                    ->orWhere('uri', static::URI)
                    ->orWhere('uri', '/' . static::URI);
            })
            ->exists();
        if ($exists) {
            return;
        }
        // in the group "Groupware" (Exment 7.2.1 and later) after the mail, else at the top
        // (2026_11_30_000000_put_gw_chat_menu_in_its_group moves the one made at the top before)
        $parent = 0;
        if (method_exists(\Exceedone\Exment\Model\Menu::class, 'groupParentId')) {
            $parent = intval(\Exceedone\Exment\Model\Menu::groupParentId('groupware') ?? 0);
        }
        $order = intval(DB::table($menuTable)->where('parent_id', $parent)->max('order')) + 1;
        $mail = $parent === 0 ? null : DB::table($menuTable)->where('parent_id', $parent)->where('menu_name', 'exment_groupware_mail')->first();
        if (isset($mail)) {
            // just after the mail: what comes after it goes one down
            $order = intval($mail->order) + 1;
            DB::table($menuTable)->where('parent_id', $parent)->where('order', '>=', $order)->increment('order');
        }
        DB::table($menuTable)->insert([
            'parent_id' => $parent,
            'order' => $order,
            'title' => str_starts_with(strval(app()->getLocale()), 'ja') ? 'チャット' : 'Chat',
            'icon' => 'fa-comments',
            'uri' => static::URI,
            'menu_type' => 'custom',
            'menu_name' => static::MENU_NAME,
            'menu_target' => static::URI,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $this->clearCache();
    }

    public function down(): void
    {
        $menuTable = config('admin.database.menu_table', 'admin_menu');
        if (!Schema::hasTable($menuTable)) {
            return;
        }
        DB::table($menuTable)->where('menu_name', static::MENU_NAME)->delete();
        $this->clearCache();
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
