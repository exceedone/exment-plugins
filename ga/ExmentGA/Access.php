<?php

namespace App\Plugins\ExmentGA;

use Exceedone\Exment\Enums\Permission;
use Exceedone\Exment\Enums\RoleType;
use Exceedone\Exment\Model\RoleGroup;
use Exceedone\Exment\Model\RoleGroupPermission;
use Exceedone\Exment\Model\System;

/**
 * Who may open the app: Exment lets a person who is not an administrator open a page plugin
 * only with the permission "use the plugin" of one of their role groups. Nothing is given by
 * itself: the home shows the administrators the role groups of the general affairs pack (総務, 社員) and of the contract pack that
 * do not have it yet, with a button that gives it to them after a confirmation. The request is
 * written to Exment's operation log, as every change made on an admin page. An administrator
 * changes it afterwards on the page of the role group, as any permission.
 */
class Access
{
    const ROLE_GROUPS = ['general_admin_group', 'general_member_group', 'legal_admin_group', 'legal_member_group'];

    /**
     * The role groups of the pack that are there and cannot use the plugin yet: name => label.
     *
     * @return array<string, string>
     */
    public static function missing(): array
    {
        $plugin = GA::plugin();
        if (!isset($plugin)) {
            return [];
        }
        $out = [];
        foreach (RoleGroup::query()->whereIn('role_group_name', static::ROLE_GROUPS)->orderBy('id')->get() as $group) {
            $exists = RoleGroupPermission::query()->where('role_group_id', $group->id)
                ->where('role_group_permission_type', RoleType::PLUGIN)->where('role_group_target_id', $plugin->id)->exists();
            if (!$exists) {
                $out[strval($group->role_group_name)] = strval($group->role_group_view_name);
            }
        }

        return $out;
    }

    /** Whether the person is an administrator who should see the button. */
    public static function offer(): bool
    {
        $user = \Exment::user();

        return isset($user) && $user->isAdministrator() && count(static::missing()) > 0;
    }

    /**
     * Give the role groups of the pack the permission (an administrator only).
     *
     * @return array{ok: bool, error?: string, count?: int}
     */
    public static function grant(): array
    {
        $user = \Exment::user();
        $plugin = GA::plugin();
        if (!isset($user, $plugin) || !$user->isAdministrator()) {
            return ['ok' => false, 'error' => 'permission'];
        }
        $made = 0;
        foreach (array_keys(static::missing()) as $name) {
            $group = RoleGroup::query()->where('role_group_name', $name)->first();
            if (!isset($group)) {
                continue;
            }
            $permission = new RoleGroupPermission();
            $permission->role_group_id = $group->id;
            $permission->role_group_permission_type = RoleType::PLUGIN;
            $permission->role_group_target_id = $plugin->id;
            $permission->permissions = [Permission::PLUGIN_ACCESS];
            $permission->save();
            $made++;
        }
        System::clearCache();

        return ['ok' => true, 'count' => $made];
    }
}
