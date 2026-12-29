<?php

namespace App\Plugins\ExmentSupportDesk;

use Exceedone\Exment\Model\CustomValue;
use Illuminate\Support\Facades\DB;

/**
 * Tickets that are brought in from somewhere else (a CSV or Excel file, the data sync, a program that writes them with
 * the API): the customer was told what there was to tell where the ticket comes from. Such a ticket sends no mail to
 * the customer by itself, until somebody works on it here.
 */
class Import
{
    /** The action of sd_access_logs that remembers a ticket that waited for the customer when it was brought in. */
    const LOG = 'imported';

    /** What of Exment brings rows in. Exment does not say it anywhere else, and the web, a command and the queue all go through these. */
    const FROM = ['Exceedone\\Exment\\Services\\DataImportExport\\', 'Exceedone\\Exment\\Services\\Sync\\'];

    /**
     * Whether the ticket that is being saved is brought in. Asked for a ticket that turns to a state that mails only:
     * it looks at who called.
     *
     * @param bool $new the ticket was not there before: made by the API it counts as brought in too (by hand it does not)
     */
    public static function running(bool $new): bool
    {
        foreach (debug_backtrace(DEBUG_BACKTRACE_IGNORE_ARGS) as $call) {
            $class = $call['class'] ?? '';
            foreach (static::FROM as $from) {
                if (strncmp($class, $from, strlen($from)) === 0) {
                    return true;
                }
            }
            if ($new && $class === 'Exceedone\\Exment\\Controllers\\ApiDataController') {
                return true;
            }
        }

        return false;
    }

    public static function mark(CustomValue $ticket): void
    {
        Tokens::log(null, intval($ticket->id), static::LOG);
    }

    public static function forget(CustomValue $ticket): void
    {
        DB::table('sd_access_logs')->where('ticket_id', $ticket->id)->where('action', static::LOG)->delete();
    }

    /** Whether the ticket waited for the customer when it was brought in, and nobody answered the customer from here since. */
    public static function untouched(CustomValue $ticket): bool
    {
        $at = DB::table('sd_access_logs')->where('ticket_id', $ticket->id)->where('action', static::LOG)->max('created_at');

        // to the second: SQL Server adds the parts of it
        return $at !== null && strval(array_get($ticket->value, 'last_agent_at')) < substr(strval($at), 0, 19);
    }
}
