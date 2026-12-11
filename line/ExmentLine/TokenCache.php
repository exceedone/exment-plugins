<?php

namespace App\Plugins\ExmentLine;

/**
 * Where a stateless token is kept for its 15 minutes (14, to be safe). CacheTokenCache keeps it
 * encrypted in Exment's cache; the tests keep it in an array.
 */
interface TokenCache
{
    public function get(string $key): ?string;

    public function put(string $key, string $value, int $seconds): void;

    public function forget(string $key): void;
}
