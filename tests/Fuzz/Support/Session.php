<?php

declare(strict_types=1);

namespace Tests\Fuzz\Support;

use CurlHandle;

/**
 * A browser-like HTTP client with its own cookie jar. It never follows redirects.
 */
final class Session
{
    private CurlHandle $handle;

    public function __construct(
        private readonly string $baseUrl,
        private readonly string $host,
        private readonly int $timeout,
    ) {
        $handle = curl_init();
        curl_setopt_array($handle, [
            CURLOPT_COOKIEFILE => '',
            CURLOPT_FOLLOWLOCATION => false,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_CONNECTTIMEOUT => 5,
            CURLOPT_TIMEOUT => $timeout,
            CURLOPT_ENCODING => '',
            CURLOPT_SSL_VERIFYPEER => false,
        ]);
        $this->handle = $handle;
    }

    public static function make(): self
    {
        return new self(Config::baseUrl(), Config::host(), Config::timeout());
    }

    public function get(string $path, string $rawQuery = '', bool $json = false): Resp
    {
        return $this->exec('GET', $path.($rawQuery === '' ? '' : '?'.$rawQuery), null, $json ? ['Accept: application/json'] : []);
    }

    /**
     * @param  array<string, mixed>|string  $body
     * @param  list<string>  $headers
     */
    public function postJson(string $path, array|string $body, array $headers = []): Resp
    {
        $payload = is_string($body) ? $body : json_encode($body, JSON_THROW_ON_ERROR | JSON_INVALID_UTF8_SUBSTITUTE);

        return $this->exec('POST', $path, $payload, array_merge(['Content-Type: application/json', 'Accept: application/json'], $headers));
    }

    /**
     * @param  array<string, string>  $fields
     */
    public function postForm(string $path, array $fields): Resp
    {
        return $this->exec('POST', $path, http_build_query($fields), ['Content-Type: application/x-www-form-urlencoded']);
    }

    /**
     * @param  list<string>  $extraHeaders
     */
    private function exec(string $method, string $pathAndQuery, ?string $payload, array $extraHeaders): Resp
    {
        $headers = [];
        curl_setopt_array($this->handle, [
            CURLOPT_URL => $this->baseUrl.$pathAndQuery,
            CURLOPT_HTTPHEADER => array_merge(['Host: '.$this->host, 'Expect:'], $extraHeaders),
            CURLOPT_HEADERFUNCTION => static function ($curl, string $line) use (&$headers): int {
                $parts = explode(':', $line, 2);
                if (count($parts) === 2) {
                    $headers[strtolower(trim($parts[0]))][] = trim($parts[1]);
                }

                return strlen($line);
            },
        ]);
        if ($method === 'GET') {
            curl_setopt($this->handle, CURLOPT_HTTPGET, true);
        } else {
            curl_setopt($this->handle, CURLOPT_POST, true);
            curl_setopt($this->handle, CURLOPT_POSTFIELDS, $payload ?? '');
        }

        $body = curl_exec($this->handle);
        $elapsed = (float) curl_getinfo($this->handle, CURLINFO_TOTAL_TIME);
        $status = (int) curl_getinfo($this->handle, CURLINFO_RESPONSE_CODE);

        if ($body === false) {
            return new Resp(0, '', $headers, $elapsed, curl_error($this->handle));
        }

        return new Resp($status, (string) $body, $headers, $elapsed);
    }
}
