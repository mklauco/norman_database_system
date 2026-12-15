<?php

declare(strict_types=1);

namespace Tests\Fuzz\Support;

/**
 * Reads the facts the oracle needs out of the served HTML.
 */
final class Page
{
    public static function isResults(string $body): bool
    {
        return str_contains($body, '<th>Substance</th>') && str_contains($body, 'table-standard');
    }

    /**
     * Record ids listed in the result table, in page order.
     *
     * @return list<int>
     */
    public static function ids(string $body): array
    {
        if (preg_match('#<tbody>(.*?)</tbody>#s', $body, $tbody) !== 1) {
            return [];
        }
        preg_match_all('#href="[^"]*/empodat/search/(\d+)"#', $tbody[1], $ids);

        return array_map('intval', $ids[1]);
    }

    /**
     * The "Number of matched records" of displayOption=0.
     */
    public static function count(string $body): ?int
    {
        if (preg_match('#Number of matched records:</span>\s*<span[^>]*>([^<]+)</span>#', $body, $match) !== 1) {
            return null;
        }
        $digits = preg_replace('/\D/', '', html_entity_decode($match[1]));

        return $digits === '' ? null : (int) $digits;
    }

    /**
     * Lines of the red boxes (validation list and error flash). Null when there is no red box.
     *
     * @return ?list<string>
     */
    public static function redBox(string $body): ?array
    {
        if (! str_contains($body, 'bg-red-100 border border-red-400')) {
            return null;
        }
        preg_match_all('#bg-red-100 border border-red-400[^>]*>(.*?)(?:</ul>|</div>\s*</div>)#s', $body, $matches);
        $lines = [];
        foreach ($matches[1] as $block) {
            $text = html_entity_decode(strip_tags(str_replace(['</li>', '</div>'], "\n", $block)), ENT_QUOTES | ENT_HTML5);
            foreach (preg_split('/\R/', $text) ?: [] as $line) {
                $line = trim($line);
                if ($line !== '') {
                    $lines[] = $line;
                }
            }
        }

        return $lines === [] ? [''] : $lines;
    }

    public static function csrf(string $body): string
    {
        return preg_match('#<meta name="csrf-token" content="([^"]+)"#', $body, $match) === 1 ? $match[1] : '';
    }

    /**
     * Raw snapshot JSON strings of the Livewire components in the page, keyed by component name.
     *
     * @return array<string, string>
     */
    public static function snapshots(string $body): array
    {
        preg_match_all('#wire:snapshot="([^"]*)"#', $body, $matches);
        $found = [];
        foreach ($matches[1] as $encoded) {
            $json = html_entity_decode($encoded, ENT_QUOTES | ENT_HTML5);
            $data = json_decode($json, true);
            $name = is_array($data) ? ($data['memo']['name'] ?? null) : null;
            if (is_string($name) && ! isset($found[$name])) {
                $found[$name] = $json;
            }
        }

        return $found;
    }

    /**
     * Value of the count shown by the Livewire count component (HTML of its response).
     *
     * @return array{numeric: bool, value: string}
     */
    public static function livewireCount(string $html): array
    {
        if (preg_match('#wire:loading\.remove[^>]*>\s*(.*?)\s*</div>#s', $html, $match) !== 1) {
            return ['numeric' => false, 'value' => 'count not found in component HTML'];
        }
        $text = trim(html_entity_decode(strip_tags($match[1]), ENT_QUOTES | ENT_HTML5));
        $digits = preg_replace('/[\s\x{00A0}]/u', '', $text);

        return ['numeric' => $digits !== null && ctype_digit($digits) && $digits !== '', 'value' => $digits !== null && ctype_digit($digits) ? $digits : $text];
    }

    /**
     * Lines that mean the application itself broke (stack traces, SQL errors), ignoring script blocks.
     */
    public static function errorText(string $body): ?string
    {
        $visible = (string) preg_replace('#<script\b.*?</script>#si', '', $body);
        if (preg_match('/SQLSTATE|Stack trace|Whoops|ErrorException|Undefined (variable|array key|offset)|Search failed due to a database error|Unhandled error|TypeError|Call to undefined/', $visible, $match) === 1) {
            return $match[0];
        }

        return null;
    }
}
