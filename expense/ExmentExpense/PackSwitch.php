<?php

namespace App\Plugins\ExmentExpense;

use Exceedone\Exment\Model\CustomTable;
use Exceedone\Exment\Model\Menu as MenuModel;
use Exceedone\Exment\Model\Plugin as PluginModel;
use Exceedone\Exment\Model\System;
use Exceedone\Exment\Services\FeaturePacks;
use Exceedone\Exment\Services\Features;
use Exceedone\Exment\Services\MenuVisibility;

/**
 * 申請パック when the setup of the plugin turned it on: it goes off with the feature of the plugin, and comes back with it.
 *
 * Exment keeps the menus of a pack that is turned off, so 未処理の申請 stayed in the menu of everybody. What the setup turned
 * on and the entries it brought are written down (an option of the plugin). A site that had the pack before has nothing
 * written down, and nothing of it is changed. The tables, the data, the role groups and the workflow always stay.
 */
class PackSwitch
{
    /** The option of the plugin: {"menus": [ids]} while on; {"rows": [the entries], "pack": bool} while taken back. */
    public const MADE = 'pack_made';

    /** The group of the pack in the menu stays: the site may have put something in it, and Exment does not show it empty. */
    protected const TYPES = ['system', 'table'];

    /**
     * Turn the pack on, and write down what that brought.
     *
     * @param \Closure $turnOn throws nothing
     */
    public static function record(PluginModel $plugin, \Closure $turnOn): void
    {
        $before = static::menus();
        $turnOn();
        $made = array_diff(static::menus(), $before);
        // a setup that stopped on the way and runs again: what the first one brought counts too
        $earlier = static::made($plugin)['menus'] ?? [];
        static::write($plugin, ['menus' => array_values(array_unique(array_merge($earlier, $made)))]);
    }

    /**
     * Called on every request, once the feature is registered. The options of the plugin and the features are read already:
     * no query here, but in the first request after the feature was turned on or off.
     */
    public static function follow(PluginModel $plugin, bool $on): void
    {
        if (!static::toDo(static::made($plugin), $on)) {
            return;
        }
        // one request does it; not while the setup runs
        \Cache::lock(Menu::LOCK, 60)->get(function () use ($plugin, $on) {
            $plugin = PluginModel::find($plugin->id);
            $made = is_null($plugin) ? null : static::made($plugin);
            if (is_null($plugin) || !static::toDo($made, $on)) {
                return;
            }
            if (isset($made['menus'])) {
                static::takeBack($plugin, $made['menus']);
            } elseif (static::packOn()) {
                // turned on by hand since then: Exment made its menus, and the pack is the site's own
                static::write($plugin, null);
            } else {
                static::bringBack($plugin, $made);
            }
            System::clearCache();
            MenuVisibility::forgetRows();
        });
    }

    /** @param array<string, mixed>|null $made */
    protected static function toDo(?array $made, bool $on): bool
    {
        if (is_null($made)) {
            return false;
        }
        return isset($made['menus']) ? !$on : $on || static::packOn();
    }

    /** @param array<int, int> $ids */
    protected static function takeBack(PluginModel $plugin, array $ids): void
    {
        if (static::usedBesides()) {
            // 稟議 and the others are in use: the pack is the site's own from now on
            static::write($plugin, null);
            return;
        }
        $pack = static::packOn();
        \DB::transaction(function () use ($plugin, $ids, $pack) {
            $rows = \DB::table('admin_menu')->whereIn('id', $ids)->whereIn('menu_type', static::TYPES)->orderBy('id')->get()
                ->map(fn ($row) => array_diff_key((array) $row, ['id' => 0]))->all();
            static::write($plugin, ['rows' => $rows, 'pack' => $pack]);
            \DB::table('admin_menu')->whereIn('id', $ids)->whereIn('menu_type', static::TYPES)->delete();
        });
        if ($pack) {
            FeaturePacks::turnOff(Setup::PACK);
        }
    }

    /** @param array<string, mixed> $made */
    protected static function bringBack(PluginModel $plugin, array $made): void
    {
        \DB::transaction(function () use ($plugin, $made) {
            $ids = [];
            foreach ($made['rows'] ?? [] as $row) {
                if (\DB::table('admin_menu')->where('menu_type', $row['menu_type'])->where('menu_name', $row['menu_name'])->exists()) {
                    // the site has made it again itself
                    continue;
                }
                if (intval($row['parent_id']) !== 0 && !\DB::table('admin_menu')->where('id', $row['parent_id'])->exists()) {
                    $row['parent_id'] = MenuModel::groupParentId(Menu::GROUP) ?? 0;
                }
                $ids[] = \DB::table('admin_menu')->insertGetId($row);
            }
            static::write($plugin, ['menus' => $ids]);
        });
        // not when the site had turned the pack off itself
        if (($made['pack'] ?? false) && !Features::locked(Setup::PACK)) {
            $setting = Features::setting(Setup::PACK);
            Features::save([Setup::PACK => ['enabled' => true] + $setting]);
        }
    }

    /** Whether the site uses the pack for something else than the claims: there is a row in another table of it. */
    protected static function usedBesides(): bool
    {
        foreach (['request_ringi', 'request_trip', 'request_payment', 'request_leave'] as $name) {
            $table = CustomTable::getEloquent($name);
            if (!is_null($table) && \DB::table(getDBTableName($table))->exists()) {
                return true;
            }
        }
        return false;
    }

    protected static function packOn(): bool
    {
        return Features::setting(Setup::PACK)['enabled'];
    }

    /** @return array<int, int> */
    protected static function menus(): array
    {
        return \DB::table('admin_menu')->whereIn('menu_type', static::TYPES)->pluck('id')->map(fn ($id) => intval($id))->all();
    }

    /** @return array<string, mixed>|null */
    protected static function made(PluginModel $plugin): ?array
    {
        $made = json_decode(strval($plugin->getOption(static::MADE)), true);
        return is_array($made) ? $made : null;
    }

    /** @param array<string, mixed>|null $made */
    protected static function write(PluginModel $plugin, ?array $made): void
    {
        // a text: Exment keeps it as it is
        $plugin->setOption(static::MADE, is_null($made) ? '' : json_encode($made, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR));
        $plugin->save();
    }
}
