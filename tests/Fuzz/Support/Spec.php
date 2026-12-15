<?php

declare(strict_types=1);

namespace Tests\Fuzz\Support;

/**
 * The independent statement of what is good and bad input (plan section 3). It reads the request the way PHP
 * parses it and never looks at the application code.
 */
final class Spec
{
    /**
     * @var list<string>
     */
    public const LIST_FIELDS = [
        'countrySearch', 'matrixSearch', 'sourceSearch', 'categoriesSearch', 'concentrationIndicatorSearch',
        'typeDataSourcesSearch', 'dataSourceOrganisationSearch', 'dataSourceLaboratorySearch',
        'analyticalMethodSearch', 'qualityAnalyticalMethodsSearch', 'fileSearch',
    ];

    /**
     * @var list<string>
     */
    public const CHECKED_FIELDS = [
        'substances', 'countrySearch', 'matrixSearch', 'sourceSearch', 'categoriesSearch', 'concentrationIndicatorSearch',
        'typeDataSourcesSearch', 'dataSourceOrganisationSearch', 'dataSourceLaboratorySearch', 'analyticalMethodSearch',
        'qualityAnalyticalMethodsSearch', 'fileSearch', 'year_from', 'year_to', 'displayOption', 'id_from', 'id_to', 'id_type',
    ];

    private const ID_PATTERN = '/^(0|[1-9][0-9]{0,18})\z/';

    private const INT64_MAX = '9223372036854775807';

    /**
     * @param  list<array{0: string, 1: string}>  $pairs
     */
    public static function classify(array $pairs, Pools $pools): Verdict
    {
        $parsed = Query::parse(Query::build($pairs));

        $page = self::pageVerdict($parsed);
        if ($page instanceof Verdict) {
            return $page;
        }

        $raw = self::evaluate($parsed, $pools);
        $trimmed = self::evaluate(self::trimAll($parsed), $pools);

        if ($trimmed['faults'] !== []) {
            $optional = array_values(array_diff($raw['faults'], $trimmed['faults']));
            $anyOf = in_array('year_from', $trimmed['faults'], true) && in_array('year_to', $trimmed['faults'], true) && $trimmed['cross'];

            return new Verdict('bad', $trimmed['faults'], $optional, [], implode('; ', $trimmed['reasons']), $anyOf);
        }
        if ($raw['faults'] !== []) {
            return new Verdict('either', [], $raw['faults'], $trimmed['sem'], 'only surrounding whitespace is wrong: '.implode('; ', $raw['reasons']));
        }

        return new Verdict('good', [], [], $raw['sem']);
    }

    /**
     * @param  array<int|string, mixed>  $parsed
     */
    private static function pageVerdict(array $parsed): ?Verdict
    {
        if (! array_key_exists('page', $parsed)) {
            return null;
        }
        $page = $parsed['page'];
        if (! is_string($page) || ! ctype_digit($page)) {
            return new Verdict('page', [], [], [], 'page is not a string of digits', false, 1, false);
        }
        $digits = ltrim($page, '0');
        if ($digits === '') {
            return new Verdict('page', [], [], [], 'page is zero', false, 1, false);
        }
        if (strlen($digits) > 9 || (int) $digits > Config::MAX_PAGE) {
            return new Verdict('page', [], [], [], 'page beyond the limit', false, Config::MAX_PAGE, true);
        }

        return null;
    }

    /**
     * @param  array<int|string, mixed>  $value
     * @return array<int|string, mixed>
     */
    private static function trimAll(array $value): array
    {
        $out = [];
        foreach ($value as $key => $item) {
            $out[$key] = is_array($item) ? self::trimAll($item) : (is_string($item) ? self::trimString($item) : $item);
        }

        return $out;
    }

    private static function trimString(string $value): string
    {
        $trimmed = preg_replace('/^[\s\x{FEFF}\x{200B}\x{200E}]+|[\s\x{FEFF}\x{200B}\x{200E}]+$/u', '', $value);

        return $trimmed ?? $value;
    }

    /**
     * @param  array<int|string, mixed>  $parsed
     * @return array{faults: list<string>, reasons: list<string>, sem: array<string, mixed>, cross: bool}
     */
    private static function evaluate(array $parsed, Pools $pools): array
    {
        $faults = [];
        $reasons = [];
        $sem = ['lists' => [], 'substances' => [], 'year_from' => null, 'year_to' => null, 'display' => 0, 'page' => 1, 'page_present' => array_key_exists('page', $parsed), 'id_from' => null, 'id_to' => null];

        foreach (self::LIST_FIELDS as $field) {
            $result = self::listCheck($field, $parsed[$field] ?? null, $pools);
            if ($result['reason'] !== '') {
                $faults[] = $field;
                $reasons[] = $field.': '.$result['reason'];
            } else {
                $sem['lists'][$field] = $result['ids'];
            }
        }

        $substances = self::substancesCheck($parsed['substances'] ?? null, $pools);
        if ($substances['reason'] !== '') {
            $faults[] = 'substances';
            $reasons[] = 'substances: '.$substances['reason'];
        } else {
            $sem['substances'] = $substances['ids'];
        }

        foreach (['year_from', 'year_to'] as $field) {
            $year = self::yearCheck($parsed[$field] ?? null, $pools);
            if ($year['reason'] !== '') {
                $faults[] = $field;
                $reasons[] = $field.': '.$year['reason'];
            } else {
                $sem[$field] = $year['year'];
            }
        }

        $cross = false;
        if (! in_array('year_from', $faults, true) && ! in_array('year_to', $faults, true) && $sem['year_from'] !== null && $sem['year_to'] !== null && $sem['year_from'] > $sem['year_to']) {
            $faults[] = 'year_from';
            $faults[] = 'year_to';
            $reasons[] = 'year_from is later than year_to';
            $cross = true;
        }

        $display = $parsed['displayOption'] ?? null;
        if ($display === null || $display === '' || $display === '0') {
            $sem['display'] = 0;
        } elseif ($display === '1') {
            $sem['display'] = 1;
        } else {
            $faults[] = 'displayOption';
            $reasons[] = 'displayOption: only 0 or 1';
        }

        foreach (['id_from', 'id_to'] as $field) {
            $value = $parsed[$field] ?? null;
            if ($value === null || $value === '') {
                continue;
            }
            if (is_string($value) && preg_match(self::ID_PATTERN, $value) === 1 && (strlen($value) < 19 || strcmp($value, self::INT64_MAX) <= 0)) {
                $sem[$field] = $value;
            } else {
                $faults[] = $field;
                $reasons[] = $field.': not a whole number in range';
            }
        }

        $type = $parsed['id_type'] ?? null;
        if ($type !== null && (! is_string($type) || mb_strlen($type) > 50)) {
            $faults[] = 'id_type';
            $reasons[] = 'id_type: not a string of at most 50 characters';
        }

        $page = $parsed['page'] ?? null;
        if (is_string($page) && ctype_digit($page)) {
            $sem['page'] = max(1, (int) ltrim($page, '0'));
        }

        return ['faults' => $faults, 'reasons' => $reasons, 'sem' => $sem, 'cross' => $cross];
    }

    /**
     * @return array{ids: list<int>, reason: string}
     */
    private static function listCheck(string $field, mixed $value, Pools $pools): array
    {
        if ($value === null || $value === '') {
            return ['ids' => [], 'reason' => ''];
        }
        if (is_string($value)) {
            if (str_starts_with(ltrim($value), '{')) {
                return ['ids' => [], 'reason' => 'JSON object'];
            }
            $decoded = json_decode($value, true, 512);
            if (json_last_error() !== JSON_ERROR_NONE) {
                return ['ids' => [], 'reason' => 'not a JSON list'];
            }
            if (! is_array($decoded) || ! array_is_list($decoded)) {
                return ['ids' => [], 'reason' => 'JSON scalar or object'];
            }
            $items = $decoded;
        } elseif (array_is_list($value)) {
            $items = $value;
        } else {
            return ['ids' => [], 'reason' => 'keyed array, not a list'];
        }

        $ids = [];
        foreach ($items as $item) {
            $id = self::canonicalId($item);
            if ($id === null) {
                return ['ids' => [], 'reason' => 'item is not a whole number'];
            }
            if (! $pools->offers($field, $id)) {
                return ['ids' => [], 'reason' => "id {$id} is not offered by the form"];
            }
            $ids[] = (int) $id;
        }

        return ['ids' => $ids, 'reason' => ''];
    }

    /**
     * @return array{ids: list<int>, reason: string}
     */
    private static function substancesCheck(mixed $value, Pools $pools): array
    {
        if ($value === null || $value === '') {
            return ['ids' => [], 'reason' => ''];
        }
        if (! is_array($value) || ! array_is_list($value)) {
            return ['ids' => [], 'reason' => 'not a list'];
        }
        $strings = [];
        foreach ($value as $item) {
            $id = is_string($item) ? self::canonicalId($item) : null;
            if ($id === null) {
                return ['ids' => [], 'reason' => 'item is not a whole number'];
            }
            $strings[] = $id;
        }
        if (! $pools->substancesExist($strings)) {
            return ['ids' => [], 'reason' => 'substance id does not exist'];
        }

        return ['ids' => array_map('intval', $strings), 'reason' => ''];
    }

    /**
     * @return array{year: ?int, reason: string}
     */
    private static function yearCheck(mixed $value, Pools $pools): array
    {
        if ($value === null || $value === '') {
            return ['year' => null, 'reason' => ''];
        }
        if (! is_string($value) || preg_match('/^[1-9][0-9]{0,3}\z/', $value) !== 1) {
            return ['year' => null, 'reason' => 'not a whole year'];
        }
        $year = (int) $value;
        if ($year < $pools->minYear || $year > $pools->maxYear) {
            return ['year' => null, 'reason' => "year outside {$pools->minYear}..{$pools->maxYear}"];
        }

        return ['year' => $year, 'reason' => ''];
    }

    private static function canonicalId(mixed $item): ?string
    {
        if (is_int($item)) {
            return $item >= 0 ? (string) $item : null;
        }
        if (is_string($item) && preg_match(self::ID_PATTERN, $item) === 1) {
            return $item;
        }

        return null;
    }
}
