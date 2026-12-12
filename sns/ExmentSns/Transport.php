<?php

namespace App\Plugins\ExmentSns;

/**
 * One HTTP request to an SNS. GuzzleTransport sends it; the tests give a fake LINE instead, so that
 * no test ever calls an SNS.
 */
interface Transport
{
    /**
     * @param array<string, string> $headers
     * @return array{status: int, headers: array<string, string>, body: string} status 0: no answer
     *   (a timeout, the network); header names in lower case
     */
    public function request(string $method, string $url, array $headers, ?string $body, float $timeout): array;
}
