<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Vite;
use Symfony\Component\HttpFoundation\Response;

class ContentSecurityPolicy
{
    /**
     * Add the Content-Security-Policy (or Report-Only) header to the response.
     */
    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);

        if (! config('csp.enabled')) {
            return $response;
        }

        $headerName = config('csp.report_only')
            ? 'Content-Security-Policy-Report-Only'
            : 'Content-Security-Policy';

        if ($response->headers->has($headerName)) {
            return $response;
        }

        $response->headers->set('Reporting-Endpoints', 'csp="'.route('csp.report').'"');
        $response->headers->set($headerName, $this->policy());

        return $response;
    }

    /**
     * Build the policy string.
     */
    public function policy(): string
    {
        $devHttp = [];
        $devWs = [];

        if (Vite::isRunningHot()) {
            $hot = trim((string) @file_get_contents(public_path('hot')));

            if ($hot !== '') {
                $devHttp[] = $hot;
                $devWs[] = preg_replace('#^http#', 'ws', $hot);
            }
        }

        $analytics = [
            'https://www.googletagmanager.com',
            'https://www.google-analytics.com',
            'https://*.google-analytics.com',
            'https://*.analytics.google.com',
            'https://*.googletagmanager.com',
        ];

        $directives = [
            'default-src' => ["'self'"],
            'script-src' => array_merge([
                "'self'", "'unsafe-inline'", "'unsafe-eval'",
                'https://unpkg.com',
                'https://cdn.jsdelivr.net',
                'https://code.jquery.com',
                'https://cdn.tailwindcss.com',
                'https://www.googletagmanager.com',
            ], $devHttp),
            'style-src' => array_merge([
                "'self'", "'unsafe-inline'",
                'https://fonts.bunny.net',
                'https://cdnjs.cloudflare.com',
                'https://unpkg.com',
                'https://cdn.jsdelivr.net',
            ], $devHttp),
            'img-src' => array_merge([
                "'self'", 'data:', 'blob:',
                'https://*.tile.openstreetmap.org',
                'https://unpkg.com',
            ], $analytics),
            'font-src' => [
                "'self'", 'data:',
                'https://fonts.bunny.net',
                'https://cdnjs.cloudflare.com',
            ],
            'connect-src' => array_merge(["'self'"], $analytics, $devHttp, $devWs),
            'frame-src' => ["'none'"],
            'frame-ancestors' => ["'self'"],
            'object-src' => ["'none'"],
            'base-uri' => ["'self'"],
            'form-action' => ["'self'"],
            'report-uri' => [route('csp.report')],
            'report-to' => ['csp'],
        ];

        $parts = [];

        foreach ($directives as $name => $sources) {
            $parts[] = $name.' '.implode(' ', $sources);
        }

        return implode('; ', $parts);
    }
}
