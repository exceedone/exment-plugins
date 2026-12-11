<?php

namespace App\Plugins\ExmentLine;

/**
 * Stateless tokens in Exment's cache, encrypted (a cache on a disk or in Redis never holds a
 * token in plain text).
 */
class CacheTokenCache implements TokenCache
{
    public function get(string $key): ?string
    {
        try {
            $stored = \Cache::get($key);

            return is_string($stored) ? Line::decrypt($stored) : null;
        } catch (\Throwable $e) {
            return null;
        }
    }

    public function put(string $key, string $value, int $seconds): void
    {
        try {
            \Cache::put($key, Line::encrypt($value), $seconds);
        } catch (\Throwable $e) {
            // not kept: a new token on the next call
        }
    }

    public function forget(string $key): void
    {
        try {
            \Cache::forget($key);
        } catch (\Throwable $e) {
        }
    }
}
