<?php

namespace App\Plugins\ExmentSupportDesk\Portal;

use App\Plugins\ExmentSupportDesk\Its;
use App\Plugins\ExmentSupportDesk\Mailer;
use Illuminate\Support\Facades\Mail;

/** A plain mail from the support address. */
class PortalMail
{
    public static function send(string $to, string $subject, string $text): bool
    {
        if (!Its::isEmail($to)) {
            return false;
        }
        try {
            Mail::raw($text, function ($m) use ($to, $subject) {
                $from = Mailer::fromAddress();
                if (Its::isEmail($from)) {
                    $m->from($from, strval(Its::setting('support_name', '')) ?: null);
                }
                $m->to($to)->subject($subject);
            });

            return true;
        } catch (\Throwable $e) {
            \Log::warning('ExmentSupportDesk portal mail failed: ' . $e->getMessage());

            return false;
        }
    }
}
