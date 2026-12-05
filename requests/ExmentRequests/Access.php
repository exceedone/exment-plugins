<?php

namespace App\Plugins\ExmentRequests;

use Exceedone\Exment\Enums\Permission;
use Exceedone\Exment\Enums\RoleType;
use Exceedone\Exment\Model\RoleGroup;
use Exceedone\Exment\Model\RoleGroupPermission;
use Exceedone\Exment\Model\System;

/**
 * Who may open the app: Exment lets a person who is not an administrator open a page plugin
 * only with the permission "use the plugin" of one of their role groups. The role groups of the
 * request pack (申請者, 承認者) are given it once, the first time an administrator opens the app
 * after the pack is there. That it was done is kept in the options of the plugin, so a change an
 * administrator makes afterwards (taking it away, giving it to other groups) stays.
 */
class Access
{
    const ROLE_GROUPS = ['request_applicant_group', 'request_approver_group'];

    const DONE_KEY = 'requests_roles_granted';

    /** @return int the permissions made */
    public static function ensure(): int
    {
        $user = \Exment::user();
        $plugin = Requests::plugin();
        if (!isset($user, $plugin) || !$user->isAdministrator() || boolval(array_get((array) $plugin->options, static::DONE_KEY))) {
            return 0;
        }
        $groups = RoleGroup::query()->whereIn('role_group_name', static::ROLE_GROUPS)->get();
        if ($groups->isEmpty()) {
            // the pack is not there yet: ask again later
            return 0;
        }
        $made = 0;
        foreach ($groups as $group) {
            $exists = RoleGroupPermission::query()->where('role_group_id', $group->id)
                ->where('role_group_permission_type', RoleType::PLUGIN)->where('role_group_target_id', $plugin->id)->exists();
            if ($exists) {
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
        $options = (array) $plugin->options;
        $options[static::DONE_KEY] = true;
        $plugin->options = $options;
        $plugin->save();
        System::clearCache();

        return $made;
    }
}
