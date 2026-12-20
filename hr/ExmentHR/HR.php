<?php

namespace App\Plugins\ExmentHR;

use Exceedone\Exment\Enums\Permission;
use Exceedone\Exment\Model\CustomTable;
use Exceedone\Exment\Model\Plugin;

/**
 * What the screens share: the plugin row, the addresses, the names of its views and words, the
 * tables of Exment's HR pack (7.3.0 and later), and who the person is for the app.
 */
class HR
{
    const PLUGIN_NAME = 'ExmentHR';

    /** The namespace of the words (Exment: "exment_" + snake_case of the plugin name). */
    const LANG = 'exment_exment_h_r::hr.';

    const T_EMPLOYEE = 'hr_employee';
    const T_PROCEDURE = 'hr_procedure';
    const T_TASK = 'hr_procedure_task';

    /** The role groups of the pack: only their members (and system administrators) use the app. */
    const PACK_ROLE_GROUPS = ['hr_admin_group', 'hr_member_group'];

    /** @var Plugin|false|null */
    protected static $plugin = false;

    public static function plugin(): ?Plugin
    {
        if (static::$plugin === false) {
            static::$plugin = Plugin::where('plugin_name', static::PLUGIN_NAME)->first();
        }

        return static::$plugin ?: null;
    }

    public static function forget(): void
    {
        static::$plugin = false;
    }

    public static function packInstalled(): bool
    {
        return static::table(static::T_EMPLOYEE) !== null;
    }

    public static function table(string $name): ?CustomTable
    {
        $table = CustomTable::getEloquent($name);

        return $table instanceof CustomTable ? $table : null;
    }

    /**
     * The SQL key of a single-valued column of a table, for where and order by. Exment 8.0: the
     * typed column when the table keeps no JSON copy of the single values (physical-only), else
     * the JSON path. Older versions: the JSON path, as before. The rows are read whole (not
     * ['id', 'value']) so that the value of a row is complete on such a table.
     */
    public static function key(string $table, string $column): string
    {
        if (class_exists(\Exceedone\Exment\Services\Storage\ValueKey::class)) {
            return \Exceedone\Exment\Services\Storage\ValueKey::of($table, $column);
        }

        return 'value->' . $column;
    }

    /** The user id of the person (0: none). */
    public static function me(): int
    {
        $user = \Exment::user();

        return isset($user) ? intval($user->getUserId()) : 0;
    }

    /**
     * Whether the person may use the app at all: a system administrator, or a member (directly or
     * through an organization) of a role group of the pack.
     */
    public static function hasPackRole(): bool
    {
        $user = \Exment::user();
        if (!isset($user)) {
            return false;
        }
        if ($user->isAdministrator()) {
            return true;
        }
        $base = $user->base_user;
        if (!isset($base) || !method_exists($base, 'belong_role_groups_all')) {
            return false;
        }

        return collect($base->belong_role_groups_all())->contains(function ($group) {
            return in_array(strval($group->role_group_name), static::PACK_ROLE_GROUPS, true);
        });
    }

    /** HR staff: those who may edit every employee (人事・総務, or a system administrator). */
    public static function isHrAdmin(): bool
    {
        $user = \Exment::user();
        if (!isset($user)) {
            return false;
        }
        if ($user->isAdministrator()) {
            return true;
        }
        $table = static::table(static::T_EMPLOYEE);

        return isset($table) && boolval($table->hasPermission(Permission::CUSTOM_VALUE_EDIT_ALL));
    }

    public static function url(string ...$parts): string
    {
        $plugin = static::plugin();
        if (!isset($plugin)) {
            return admin_url(implode('/', array_merge(['plugins', 'exment_hr'], $parts)));
        }

        return admin_url($plugin->getRouteUri(...$parts));
    }

    public static function view(string $name): string
    {
        return 'exment_' . snake_case(static::PLUGIN_NAME) . '::' . $name;
    }

    /**
     * A word of the plugin.
     *
     * @param array<string, mixed> $replace
     */
    public static function trans(string $key, array $replace = []): string
    {
        return strval(trans(static::LANG . $key, $replace));
    }

    public static function today(): string
    {
        return now()->format('Y-m-d');
    }
}
