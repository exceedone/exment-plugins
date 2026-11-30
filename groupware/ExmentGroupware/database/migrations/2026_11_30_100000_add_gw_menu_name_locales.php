<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * The names of the menus of the groupware (Mail, Calendar, Chat) in the language of each user.
 *
 * The menus are rows of admin_menu with one title, written in the language of the site when the
 * plugin was installed (Japanese or English). Exment 7.3 shows a menu in the user's language when
 * its options have name_locale_<locale> (MenuTitle). This adds those names, from the lines of the
 * plugin (feature_mail, feature_calendar, feature_chat), for the languages of the plugin:
 * - only while the title is still one the plugin wrote (the line of any of its languages): a menu
 *   the site renamed is the site's own and stays as it is;
 * - a name the site already gave in a language stays (only the missing ones are added);
 * - nothing on Exment 7.2 (admin_menu has no options there).
 */
return new class extends Migration
{
    /** menu_name => the key of its name in the lang files */
    protected const MENUS = [
        'exment_groupware_mail' => 'feature_mail',
        'exment_groupware_calendar' => 'feature_calendar',
        'exment_groupware_chat' => 'feature_chat',
    ];

    protected const LOCALES = ['ja', 'en', 'de', 'es', 'ko', 'vi', 'zh_CN'];

    public function up(): void
    {
        $menuTable = config('admin.database.menu_table', 'admin_menu');
        if (!Schema::hasTable($menuTable) || !Schema::hasColumn($menuTable, 'options')) {
            return;
        }
        $lines = [];
        foreach (static::LOCALES as $locale) {
            $path = __DIR__ . '/../../resources/lang/' . $locale . '/groupware.php';
            $lines[$locale] = is_file($path) ? (array) require $path : [];
        }
        $changed = false;
        foreach (static::MENUS as $menuName => $key) {
            $names = [];
            foreach (static::LOCALES as $locale) {
                $name = $lines[$locale][$key] ?? null;
                if (is_string($name) && trim($name) !== '') {
                    $names[$locale] = $name;
                }
            }
            if (count($names) === 0) {
                continue;
            }
            foreach (DB::table($menuTable)->where('menu_name', $menuName)->get() as $menu) {
                // a title the site gave is the site's own
                if (!in_array(strval($menu->title), $names, true)) {
                    continue;
                }
                $options = json_decode(strval($menu->options ?? ''), true);
                $options = is_array($options) ? $options : [];
                $before = $options;
                foreach ($names as $locale => $name) {
                    $optionKey = 'name_locale_' . $locale;
                    if (!isset($options[$optionKey]) || trim(strval($options[$optionKey])) === '') {
                        $options[$optionKey] = $name;
                    }
                }
                if ($options !== $before) {
                    DB::table($menuTable)->where('id', $menu->id)->update(['options' => json_encode($options, JSON_UNESCAPED_UNICODE), 'updated_at' => now()]);
                    $changed = true;
                }
            }
        }
        if ($changed) {
            try {
                \Exceedone\Exment\Model\System::clearCache();
            } catch (\Throwable $e) {
                // the cache of the menu is cleared at the next change
            }
        }
    }

    public function down(): void
    {
        // the names stay (the site may have changed them since)
    }
};
