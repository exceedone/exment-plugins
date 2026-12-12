<?php

namespace App\Plugins\ExmentSns;

/**
 * The requests to the SNS with Guzzle (which Exment has). Nothing of a request is logged here, and
 * an error gives no message (Guzzle's messages can carry the request): status 0 only.
 */
class GuzzleTransport implements Transport
{
    /** @var \GuzzleHttp\Client|null */
    protected $client;

    public function request(string $method, string $url, array $headers, ?string $body, float $timeout): array
    {
        if (!isset($this->client)) {
            $this->client = new \GuzzleHttp\Client(['http_errors' => false, 'allow_redirects' => false]);
        }
        $options = ['headers' => $headers, 'timeout' => $timeout, 'connect_timeout' => min(5.0, $timeout)];
        if ($body !== null) {
            $options['body'] = $body;
        }
        try {
            $response = $this->client->request($method, $url, $options);
        } catch (\Throwable $e) {
            return ['status' => 0, 'headers' => [], 'body' => ''];
        }
        $out = [];
        foreach ($response->getHeaders() as $name => $values) {
            $out[strtolower(strval($name))] = implode(', ', (array) $values);
        }

        return ['status' => $response->getStatusCode(), 'headers' => $out, 'body' => strval($response->getBody())];
    }
}
