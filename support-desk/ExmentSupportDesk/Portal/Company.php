<?php

namespace App\Plugins\ExmentSupportDesk\Portal;

/**
 * Which addresses are one company (plain PHP, so that tools/ can check it): the same domain,
 * except for the domains everybody can get an address of, where each address is by itself.
 */
class Company
{
    /** Free mail, and the mail of internet and phone companies. Their subdomains count too. */
    const SHARED = [
        'gmail.com', 'googlemail.com', 'outlook.com', 'outlook.jp', 'hotmail.com', 'hotmail.co.jp', 'live.com', 'live.jp', 'msn.com',
        'yahoo.com', 'yahoo.co.jp', 'ymail.ne.jp', 'ybb.ne.jp', 'icloud.com', 'me.com', 'mac.com', 'aol.com', 'aol.jp', 'gmx.com', 'gmx.de', 'gmx.net', 'web.de',
        'mail.com', 'zoho.com', 'proton.me', 'protonmail.com', 'pm.me', 'naver.com', 'daum.net', 'hanmail.net', 'qq.com', '163.com', '126.com', 'sina.com',
        'docomo.ne.jp', 'ezweb.ne.jp', 'au.com', 'softbank.ne.jp', 'softbank.jp', 'i.softbank.jp', 'ymobile.ne.jp', 'rakuten.jp', 'rakumail.jp', 'uqmobile.jp',
        'ocn.ne.jp', 'nifty.com', 'nifty.ne.jp', 'biglobe.ne.jp', 'so-net.ne.jp', 'plala.or.jp', 'dion.ne.jp', 'auone-net.jp', 'asahi-net.or.jp', 'eonet.ne.jp',
        'jcom.home.ne.jp', 'jcom.zaq.ne.jp', 'zaq.ne.jp', 'infoseek.jp', 'excite.co.jp', 'goo.jp', 'mail.goo.ne.jp', 'wakwak.com', 'hi-ho.ne.jp', 'tiki.ne.jp',
    ];

    /** Addresses made to be thrown away. */
    const DISPOSABLE = [
        'mailinator.com', 'guerrillamail.com', 'guerrillamail.net', 'guerrillamail.org', 'sharklasers.com', 'grr.la', '10minutemail.com', '10minutemail.net', 'temp-mail.org', 'temp-mail.io',
        'tempmail.com', 'tempmail.plus', 'tempr.email', 'yopmail.com', 'yopmail.net', 'yopmail.fr', 'trashmail.com', 'trashmail.de', 'getnada.com', 'maildrop.cc', 'mailnesia.com', 'dispostable.com',
        'throwawaymail.com', 'fakeinbox.com', 'mintemail.com', 'moakt.com', 'mohmal.com', 'emailondeck.com', 'mail.tm', 'mailcatch.com', 'spamgourmet.com', 'discard.email', 'burnermail.io',
        'sute.jp', 'instaddr.ch', 'instaddr.win', 'owlymail.com', 'via.tokyo.jp',
    ];

    /** An address anybody can get, of no company: free mail, an internet or phone company's, disposable. */
    public static function isPersonal(string $email): bool
    {
        $domain = strtolower(strval(substr(strval(strrchr($email, '@')), 1)));
        foreach (array_merge(static::SHARED, static::DISPOSABLE) as $shared) {
            if ($domain === $shared || substr($domain, -strlen($shared) - 1) === '.' . $shared) {
                return true;
            }
        }

        return false;
    }

    /** "@example.co.jp" for a company, the whole address for a shared domain. $email is normalized. */
    public static function of(string $email): string
    {
        $domain = strval(substr(strval(strrchr($email, '@')), 1));
        foreach (static::SHARED as $shared) {
            if ($domain === $shared || substr($domain, -strlen($shared) - 1) === '.' . $shared) {
                return $email;
            }
        }

        return $domain === '' ? $email : '@' . $domain;
    }
}
