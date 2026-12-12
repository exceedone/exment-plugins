<?php

namespace App\Plugins\ExmentSns\Providers\Line;

/**
 * The signature LINE puts on every webhook request (X-Line-Signature): the base64 of the
 * HMAC-SHA256 of the raw body, with the channel secret as the key.
 *
 * The same computation as Exment's LineMessagingClient::verifySignature (Exment 7.4), which is an
 * instance method bound to the one channel of the system settings; this plugin has a secret per
 * channel, so it does the same check here. The body is the raw bytes of the request: it is read as
 * JSON only after this check.
 */
class Signature
{
    public static function sign(string $body, string $secret): string
    {
        return base64_encode(hash_hmac('sha256', $body, $secret, true));
    }

    public static function valid(string $body, ?string $signature, ?string $secret): bool
    {
        if ($secret === null || $secret === '' || $signature === null || $signature === '') {
            return false;
        }

        return hash_equals(static::sign($body, $secret), trim($signature));
    }
}
