<?php

declare(strict_types=1);

namespace Tests\Fuzz\Support\Susdat;

use CurlHandle;
use Tests\Fuzz\Support\Config;
use Tests\Fuzz\Support\Resp;

/**
 * A browser-like HTTP client with its own cookie jar that never follows redirects. Search requests carry the
 * Referer of the filter page, exactly as the browser sends it when a filter form is submitted, so a validation
 * redirect that goes "back" ends on the filter page.
 */
final class Http
{
    private CurlHandle $handle;

    private function __construct()
    {
        $handle = curl_init();
        curl_setopt_array($handle, [
            CURLOPT_COOKIEFILE => '',
            CURLOPT_FOLLOWLOCATION => false,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_CONNECTTIMEOUT => 5,
            CURLOPT_TIMEOUT => Config::timeout(),
            CURLOPT_ENCODING => '',
            CURLOPT_SSL_VERIFYPEER => false,
        ]);
        $this->handle = $handle;
    }

    public static function make(): self
    {
        return new self;
    }

    public function get(string $path, string $rawQuery = ''): Resp
    {
        return $this->exec('GET', $path.($rawQuery === '' ? '' : '?'.$rawQuery), null, ['Referer: '.Settings::filterUrl()]);
    }

    /**
     * @param  array<string, mixed>  $body
     * @param  list<string>  $headers
     */
    public function postJson(string $path, array $body, array $headers = []): Resp
    {
        $payload = json_encode($body, JSON_INVALID_UTF8_SUBSTITUTE | JSON_PARTIAL_OUTPUT_ON_ERROR);

        return $this->exec('POST', $path, $payload === false ? '{}' : $payload, array_merge(['Content-Type: application/json', 'Accept: application/json'], $headers));
    }

    /**
     * @param  list<string>  $extraHeaders
     */
    private function exec(string $method, string $pathAndQuery, ?string $payload, array $extraHeaders): Resp
    {
        $headers = [];
        curl_setopt_array($this->handle, [
            CURLOPT_URL => Config::baseUrl().$pathAndQuery,
            CURLOPT_HTTPHEADER => array_merge(['Host: '.Config::host(), 'Expect:'], $extraHeaders),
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
