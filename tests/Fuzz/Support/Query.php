<?php

declare(strict_types=1);

namespace Tests\Fuzz\Support;

/**
 * Query string helpers. Pairs are raw (decoded) name/value strings and are percent-encoded exactly once here.
 */
final class Query
{
    /**
     * @param  list<array{0: string, 1: string}>  $pairs
     */
    public static function build(array $pairs): string
    {
        return implode('&', array_map(
            static fn (array $pair): string => self::encodeName($pair[0]).'='.rawurlencode($pair[1]),
            $pairs
        ));
    }

    public static function encodeName(string $name): string
    {
        return str_replace(['%5B', '%5D'], ['[', ']'], rawurlencode($name));
    }

    /**
     * Parses like PHP does for the served request.
     *
     * @return array<int|string, mixed>
     */
    public static function parse(string $queryString): array
    {
        $parsed = [];
        parse_str($queryString, $parsed);

        return $parsed;
    }

    /**
     * @param  list<array{0: string, 1: string}>  $pairs
     * @return list<array{0: string, 1: string}>
     */
    public static function without(array $pairs, string ...$names): array
    {
        return array_values(array_filter(
            $pairs,
            static fn (array $pair): bool => ! in_array($pair[0], $names, true)
        ));
    }

    /**
     * Replaces every pair of the given names by the new pairs (appended at the end when none existed).
     *
     * @param  list<array{0: string, 1: string}>  $pairs
     * @param  list<array{0: string, 1: string}>  $replacement
     * @param  list<string>  $names
     * @return list<array{0: string, 1: string}>
     */
    public static function replace(array $pairs, array $names, array $replacement): array
    {
        return array_values(array_merge(self::without($pairs, ...$names), $replacement));
    }

    /**
     * Plain-text name of a validated attribute as Laravel prints it ("year_from" becomes "year from").
     */
    public static function attribute(string $field): string
    {
        $snake = strtolower((string) preg_replace('/(?<=[a-z0-9])([A-Z])/', '_$1', $field));

        return str_replace('_', ' ', $snake);
    }

    public static function curlGet(string $path, string $queryString, bool $jar = false): string
    {
        $url = Config::baseUrl().$path.($queryString === '' ? '' : '?'.$queryString);

        return sprintf(
            "curl -sS -g %s-H 'Host: %s' -o /dev/null -w '%%{http_code} %%{redirect_url}\\n' %s",
            $jar ? '-c /tmp/fz.jar -b /tmp/fz.jar ' : '',
            Config::host(),
            escapeshellarg($url)
        );
    }

    /**
     * The command that shows the filter page error box that follows a rejected search.
     */
    public static function curlErrorBox(): string
    {
        return sprintf(
            "curl -sS -g -c /tmp/fz.jar -b /tmp/fz.jar -H 'Host: %s' %s | grep -A6 'bg-red-100'",
            Config::host(),
            escapeshellarg(Config::baseUrl().'/empodat/search/filter')
        );
    }
}
