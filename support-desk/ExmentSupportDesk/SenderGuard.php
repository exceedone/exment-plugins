<?php

namespace App\Plugins\ExmentSupportDesk;

use App\Plugins\ExmentSupportDesk\Portal\Company;

/**
 * Requests from addresses anybody can get (free mail, disposable mail) are refused when the
 * setting company_mail_only is on. An address the desk knows - a contact, or a domain of a
 * customer - is always let in, and a reply in a ticket is not asked.
 */
class SenderGuard
{
    public static function refuses(string $email): bool
    {
        $email = Its::normalizeEmail($email);
        if (Its::setting('company_mail_only', '0') !== '1' || !Company::isPersonal($email)) {
            return false;
        }
        [$customer, $contact] = Tickets::identify($email, '', null, false);
        if (isset($customer) || isset($contact)) {
            return false;
        }
        Tokens::log(null, null, 'free_mail');

        return true;
    }

    /** For the forms: the message beside the address. */
    public static function check(string $email, string $field = 'email'): void
    {
        if (static::refuses($email)) {
            throw \Illuminate\Validation\ValidationException::withMessages([$field => Lang::t('guard.company_mail_only')]);
        }
    }
}
