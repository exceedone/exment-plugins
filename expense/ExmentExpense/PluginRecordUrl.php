<?php

namespace App\Plugins\ExmentExpense;

use Exceedone\Exment\Model\CustomValue;

/**
 * Where a claim opens from a notification, a mail or the list of the tasks: the screen of the
 * plugin, where the approver sees 領収書なし, its reason and the receipts (the standard page does
 * not show them). Exment asks this class (Services\RecordUrl).
 */
class PluginRecordUrl
{
    public static function recordUrl(CustomValue $value): ?string
    {
        if (optional($value->custom_table)->table_name !== Claims::CLAIM || !Pack::ready()) {
            return null;
        }
        // given to some role groups only: the reader may not be one of them, the standard page is for everybody
        $plugin = Pack::plugin();
        return !is_null($plugin) && boolval($plugin->getOption('all_user_enabled')) ? Pack::url('claim/' . $value->id) : null;
    }
}
