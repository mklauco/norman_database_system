<?php

declare(strict_types=1);

namespace Tests\Fuzz\Support\Susdat;

/**
 * Reads the facts the SUSDAT oracle needs out of the served HTML.
 */
final class Html
{
    public static function isResults(string $body): bool
    {
        return str_contains($body, 'id="displaySubstancesDiv"') && str_contains($body, 'Number of matched records');
    }

    /**
     * The "Number of matched records" figure.
     */
    public static function matched(string $body): ?int
    {
        if (preg_match('#Number of matched records:\s*<span class="font-bold">([^<]*)</span>#', $body, $match) !== 1) {
            return null;
        }

        return self::digits(html_entity_decode($match[1]));
    }

    /**
     * The total after "of" in the same sentence.
     */
    public static function total(string $body): ?int
    {
        if (preg_match('#Number of matched records:\s*<span class="font-bold">[^<]*</span>\s*of\s+([\d\x{00A0} ]+)#u', $body, $match) !== 1) {
            return null;
        }

        return self::digits($match[1]);
    }

    /**
     * Substance ids and codes of the result table, in page order.
     *
     * @return list<array{id: int, code: string}>
     */
    public static function rows(string $body): array
    {
        if (preg_match('#<tbody>(.*?)</tbody>#s', $body, $tbody) !== 1) {
            return [];
        }
        preg_match_all('#href="[^"]*/susdat/substances/(\d+)"[^>]*aria-label="Show substance NS([^"]*)"#', $tbody[1], $matches, PREG_SET_ORDER);

        return array_map(static fn (array $m): array => ['id' => (int) $m[1], 'code' => html_entity_decode($m[2])], $matches);
    }

    /**
     * Ids of the checkboxes of the interactive substance suggestions, in order.
     *
     * @return list<int>
     */
    public static function suggestions(string $html): array
    {
        preg_match_all('#name="substancesSearch\[\]"\s+value="(\d+)"#', $html, $matches);

        return array_map('intval', $matches[1]);
    }

    /**
     * Lines of the visible red error boxes (validation list or error flash). The hidden client-side box of the
     * category form is not an error box. Null when there is no red box.
     *
     * @return ?list<string>
     */
    public static function redBox(string $body): ?array
    {
        preg_match_all('#<div\b[^>]*\bclass="[^"]*bg-red-100 border border-red-400[^"]*"[^>]*>#', $body, $opens, PREG_OFFSET_CAPTURE);
        $lines = [];
        $found = false;
        foreach ($opens[0] as [$tag, $offset]) {
            if (str_contains($tag, 'id="categoryError"') || preg_match('#class="[^"]*\bhidden\b#', $tag) === 1) {
                continue;
            }
            $found = true;
            $inner = self::innerOfDiv($body, $offset + strlen($tag));
            $text = html_entity_decode(strip_tags(str_replace(['</li>', '</div>', '<br>'], "\n", $inner)), ENT_QUOTES | ENT_HTML5);
            foreach (preg_split('/\R/', $text) ?: [] as $line) {
                $line = trim($line);
                if ($line !== '') {
                    $lines[] = $line;
                }
            }
        }
        if (! $found) {
            return null;
        }

        return $lines === [] ? [''] : $lines;
    }

    private static function innerOfDiv(string $body, int $start): string
    {
        $rest = substr($body, $start, 20000);
        preg_match_all('#<(/?)div\b[^>]*>#', $rest, $tags, PREG_OFFSET_CAPTURE);
        $depth = 1;
        foreach ($tags[0] as $i => [$tag, $offset]) {
            $depth += $tags[1][$i][0] === '/' ? -1 : 1;
            if ($depth === 0) {
                return substr($rest, 0, $offset);
            }
        }

        return $rest;
    }

    private static function digits(string $text): ?int
    {
        $digits = preg_replace('/\D/u', '', $text);

        return $digits === null || $digits === '' ? null : (int) $digits;
    }
}
