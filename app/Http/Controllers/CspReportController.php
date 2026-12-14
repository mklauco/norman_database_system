<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Log;

class CspReportController extends Controller
{
    private const MAX_BODY_BYTES = 8192;

    private const MAX_VALUE_LENGTH = 300;

    /**
     * Log a Content-Security-Policy violation report.
     */
    public function __invoke(Request $request): Response
    {
        $raw = substr((string) $request->getContent(), 0, self::MAX_BODY_BYTES);
        $data = json_decode($raw, true);

        if (is_array($data)) {
            $reports = isset($data['csp-report']) ? [$data['csp-report']] : [];

            if ($reports === [] && array_is_list($data)) {
                foreach ($data as $item) {
                    if (is_array($item) && ($item['type'] ?? null) === 'csp-violation' && is_array($item['body'] ?? null)) {
                        $reports[] = $item['body'];
                    }
                }
            }

            foreach ($reports as $report) {
                if (! is_array($report)) {
                    continue;
                }

                Log::channel('csp')->warning('csp-violation', [
                    'document' => $this->value($report, ['document-uri', 'documentURL']),
                    'directive' => $this->value($report, ['violated-directive', 'effectiveDirective']),
                    'blocked' => $this->value($report, ['blocked-uri', 'blockedURL']),
                    'source_file' => $this->value($report, ['source-file', 'sourceFile']),
                    'line' => $this->value($report, ['line-number', 'lineNumber']),
                ]);
            }
        }

        return response()->noContent();
    }

    /**
     * @param  array<string, mixed>  $report
     * @param  list<string>  $keys
     */
    private function value(array $report, array $keys): ?string
    {
        foreach ($keys as $key) {
            if (isset($report[$key]) && is_scalar($report[$key])) {
                return mb_substr((string) $report[$key], 0, self::MAX_VALUE_LENGTH);
            }
        }

        return null;
    }
}
