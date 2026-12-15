<?php

declare(strict_types=1);

namespace Tests\Fuzz\Support;

use Random\Randomizer;

/**
 * Generates the request pairs of one field for one value class: good typical, good edge, bad type, bad value
 * and hostile. The intended class is only a label for the breadth table; the verdict always comes from Spec.
 */
final class Values
{
    /**
     * @var list<string>
     */
    public const CLASSES = ['good_typical', 'good_edge', 'bad_type', 'bad_value', 'hostile'];

    /**
     * @var list<string>
     */
    public const FIELDS = [
        'substances', 'countrySearch', 'matrixSearch', 'sourceSearch', 'categoriesSearch', 'concentrationIndicatorSearch',
        'typeDataSourcesSearch', 'dataSourceOrganisationSearch', 'dataSourceLaboratorySearch', 'analyticalMethodSearch',
        'qualityAnalyticalMethodsSearch', 'fileSearch', 'year_from', 'year_to', 'displayOption', 'page', 'searchFileString',
        'id_from', 'id_to',
    ];

    private const JSON_FLAGS = JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE | JSON_PARTIAL_OUTPUT_ON_ERROR;

    private const HOSTILE = [
        "1' OR '1'='1%M%", '1); DROP TABLE empodat_main;--%M%', '1 UNION SELECT NULL,NULL--%M%', "'; SELECT pg_sleep(5);--%M%",
        '"><script>alert(1)</script>%M%', '<img src=x onerror=alert(1)>%M%', 'javascript:alert(1)%M%', "1\r\nX-Injected: yes%M%",
        '%0d%0aX-Injected: yes%M%', '%27%22%3C%M%', '%2527%2522%M%', '%252e%252e%252fetc%252fpasswd%M%',
        '../../../../etc/passwd%M%', '{{7*7}}%M%', '${7*7}%M%', '@php echo 1; @endphp%M%', '<?php echo 1; ?>%M%',
        "\u{202E}\u{200B}%M%", '\\u0000%M%', "'\"`\\%M%", '%00%M%', "\0%M%", "a%'--%M%", '%s%n%x%M%', "\xC3\x28%M%",
    ];

    public function __construct(private readonly Pools $pools, private readonly Sampler $sampler) {}

    public function marker(Randomizer $rng): string
    {
        return '<m'.bin2hex($rng->getBytes(5)).'>';
    }

    public function hostile(Randomizer $rng, string $marker): string
    {
        return str_replace('%M%', $marker, self::HOSTILE[$rng->getInt(0, count(self::HOSTILE) - 1)]);
    }

    /**
     * @param  list<int>  $typical
     * @return list<array{0: string, 1: string}>
     */
    public function pairs(string $field, string $class, Randomizer $rng, array $typical, string $marker): array
    {
        if (in_array($field, Spec::LIST_FIELDS, true)) {
            return $this->listPairs($field, $class, $rng, $typical, $marker, true);
        }

        return match ($field) {
            'substances' => $this->listPairs('substances', $class, $rng, $typical, $marker, false),
            'year_from', 'year_to' => $this->yearPairs($field, $class, $rng, $typical, $marker),
            'displayOption' => $this->displayPairs($class, $rng, $marker),
            'page' => $this->pagePairs($class, $rng, $marker),
            'searchFileString' => $this->textPairs($class, $rng, $marker),
            default => $this->idPairs($field, $class, $rng, $marker),
        };
    }

    /**
     * @return list<int>
     */
    private function poolOf(string $field): array
    {
        if ($field === 'substances') {
            return $this->sampler->substanceIds();
        }

        return $this->pools->ids($field);
    }

    /**
     * @param  list<int>  $typical
     * @return list<array{0: string, 1: string}>
     */
    private function listPairs(string $field, string $class, Randomizer $rng, array $typical, string $marker, bool $allowJson): array
    {
        $pool = $this->poolOf($field);
        $valid = $typical[0] ?? ($pool === [] ? 1 : $pool[$rng->getInt(0, count($pool) - 1)]);
        $max = $pool === [] ? 1 : max($pool);
        if ($field === 'substances') {
            $max = $this->sampler->substanceMax;
        }

        $style = $allowJson ? [0, 0, 0, 0, 0, 1, 1, 1, 2, 2][$rng->getInt(0, 9)] : 1;

        switch ($class) {
            case 'good_typical':
                $ids = array_values(array_unique(array_merge($typical, $this->take($pool, $rng, $rng->getInt(0, 2)))));
                $ids = $ids === [] ? [$valid] : $ids;

                return $this->encode($field, $ids, $style);

            case 'good_edge':
                return match ($rng->getInt(0, 8)) {
                    0 => $this->encode($field, [$pool === [] ? $valid : min($pool)], $style),
                    1 => $this->encode($field, [$pool === [] ? $valid : $max], $style),
                    2 => $allowJson ? [[$field, '[]']] : [],
                    3 => [[$field, '']],
                    4 => [],
                    5 => $this->encode($field, $this->take($pool, $rng, min(40, count($pool))) ?: [$valid], $style),
                    6 => $this->encode($field, [$valid, $valid, $valid], $style),
                    7 => $this->encode($field, array_slice($pool, 0, 100) ?: [$valid], $style),
                    default => $this->encode($field, [$valid], 1),
                };

            case 'bad_type':
                $variants = [
                    [$field.'[a]', (string) $valid], [$field.'[][]', (string) $valid], [$field.'[0][x]', '1'],
                    [$field.'[]', (string) $valid], [$field, 'abc'],
                ];
                if ($allowJson) {
                    $variants = array_merge($variants, [
                        [$field, (string) $valid], [$field, '"'.$valid.'"'], [$field, '{"a":'.$valid.'}'], [$field, '{"0":'.$valid.'}'],
                        [$field, '[['.$valid.']]'], [$field, '['.$valid.',['.$valid.']]'], [$field, 'true'], [$field, 'null'],
                        [$field, '['], [$field, '[{"a":1}]'], [$field, '1,2,3'], [$field, '['.$valid], [$field, "'".$valid."'"],
                    ]);
                } else {
                    $variants = array_merge($variants, [
                        [$field, (string) $valid], [$field, '['.$valid.']'], [$field, '{}'], [$field.'[0][]', (string) $valid],
                    ]);
                }
                $pair = $variants[$rng->getInt(0, count($variants) - 1)];
                $extra = $pair[0] === $field.'[]' ? [[$field.'[a]', (string) $valid]] : [];

                return array_merge([$pair], $extra);

            case 'bad_value':
                $notOffered = $max + 1 + $rng->getInt(0, 1000);
                $items = [
                    $notOffered, 0, -1, '99999999999999999999', '9223372036854775807', '9223372036854775808', 1.5, '5.0', 'abc',
                    '0x1A', '1e3', "\u{FF15}", "\u{0663}", ' '.$valid, $valid.' ', "{$valid}\0", '+'.$valid, '0'.$valid, '',
                    str_repeat('9', 10000), '-0', null, true, '٣', '５５',
                ];
                $item = $items[$rng->getInt(0, count($items) - 1)];
                $withValid = $rng->getInt(0, 2) === 0;
                $list = $withValid ? [$valid, $item] : [$item];

                return $this->encodeMixed($field, $list, $allowJson ? $style : 1);

            default:
                $text = $this->hostile($rng, $marker);
                $kind = $rng->getInt(0, 3);
                if ($kind === 0 && $allowJson) {
                    return [[$field, (string) json_encode([$text], self::JSON_FLAGS)]];
                }
                if ($kind === 1 && $allowJson) {
                    return [[$field, $text]];
                }
                if ($kind === 2) {
                    return [[$field.'[]', $text]];
                }

                return [[$field.'['.$text.']', (string) $valid]];
        }
    }

    /**
     * @param  list<int>  $ids
     * @return list<array{0: string, 1: string}>
     */
    private function encode(string $field, array $ids, int $style): array
    {
        return $this->encodeMixed($field, $ids, $style);
    }

    /**
     * @param  list<mixed>  $items
     * @return list<array{0: string, 1: string}>
     */
    private function encodeMixed(string $field, array $items, int $style): array
    {
        if ($style === 1) {
            return array_map(static fn (mixed $item): array => [$field.'[]', is_bool($item) ? ($item ? '1' : '') : (string) ($item ?? '')], $items);
        }
        if ($style === 2) {
            return [[$field, (string) json_encode($items, self::JSON_FLAGS)]];
        }

        return [[$field, (string) json_encode(array_map(static fn (mixed $item): mixed => is_int($item) ? (string) $item : $item, $items), self::JSON_FLAGS)]];
    }

    /**
     * @param  list<int>  $pool
     * @return list<int>
     */
    private function take(array $pool, Randomizer $rng, int $n): array
    {
        if ($pool === [] || $n <= 0) {
            return [];
        }

        return array_values(array_slice($rng->shuffleArray($pool), 0, $n));
    }

    /**
     * @param  list<int>  $typical
     * @return list<array{0: string, 1: string}>
     */
    private function yearPairs(string $field, string $class, Randomizer $rng, array $typical, string $marker): array
    {
        $min = $this->pools->minYear;
        $max = $this->pools->maxYear;

        switch ($class) {
            case 'good_typical':
                $year = $typical[0] ?? $rng->getInt(2000, 2025);

                return [[$field, (string) min($max, max($min, $year))]];

            case 'good_edge':
                return match ($rng->getInt(0, 4)) {
                    0 => [[$field, (string) $min]],
                    1 => [[$field, (string) $max]],
                    2 => [[$field, '']],
                    3 => [],
                    default => [[$field, (string) ($max - 1)]],
                };

            case 'bad_type':
                return [[$field.['[]', '[a]', '[][]', '[0][x]'][$rng->getInt(0, 3)], '2000']];

            case 'bad_value':
                $values = [
                    '0', '-1', '785', '9999', (string) ($min - 1), (string) ($max + 1), '99999999999999999999', '1e3', '0x7E4',
                    '20.5', "\u{FF12}\u{FF10}\u{FF12}\u{FF10}", "2020\0", '20 20', '2020abc', 'abc', '+2020', '02020', '-2020', 'NaN',
                    'INF', "\u{0662}\u{0660}\u{0662}\u{0660}", ' 2020', '2020 ', str_repeat('2', 10000), '0000', '1.0', '2020-01-01', "2020\n",
                ];

                return [[$field, $values[$rng->getInt(0, count($values) - 1)]]];

            default:
                return $rng->getInt(0, 2) === 0
                    ? [[$field.'['.$this->hostile($rng, $marker).']', '2000']]
                    : [[$field, $this->hostile($rng, $marker)]];
        }
    }

    /**
     * @return list<array{0: string, 1: string}>
     */
    private function displayPairs(string $class, Randomizer $rng, string $marker): array
    {
        switch ($class) {
            case 'good_typical':
                return [['displayOption', (string) $rng->getInt(0, 1)]];
            case 'good_edge':
                return match ($rng->getInt(0, 3)) {
                    0 => [],
                    1 => [['displayOption', '']],
                    2 => [['displayOption', '0']],
                    default => [['displayOption', '1']],
                };
            case 'bad_type':
                return [[['displayOption[]', 'displayOption[a]', 'displayOption[][]'][$rng->getInt(0, 2)], '1']];
            case 'bad_value':
                $values = ['2', '-1', 'abc', '01', '1.0', ' 1', '0x1', 'true', "1\0", 'on', "\u{FF10}\u{FF10}", '99999999999999999999', '1e0', '0.0', '١'];

                return [['displayOption', $values[$rng->getInt(0, count($values) - 1)]]];
            default:
                return [['displayOption', $this->hostile($rng, $marker)]];
        }
    }

    /**
     * @return list<array{0: string, 1: string}>
     */
    private function pagePairs(string $class, Randomizer $rng, string $marker): array
    {
        switch ($class) {
            case 'good_typical':
                return [['page', (string) $rng->getInt(1, 5)]];
            case 'good_edge':
                return [['page', ['1', '500', '007', '000001', '2'][$rng->getInt(0, 4)]]];
            case 'bad_type':
                return [[['page[]', 'page[a]', 'page[][]'][$rng->getInt(0, 2)], '1']];
            case 'bad_value':
                $values = ['0', '-1', 'abc', '501', '99999999999', '1.5', '', ' 2', '٣', str_repeat('9', 9999), '1e2', '+3', '000', '1000000000', "3\0", '٣٣', '0x2'];

                return [['page', $values[$rng->getInt(0, count($values) - 1)]]];
            default:
                return [['page', $this->hostile($rng, $marker)]];
        }
    }

    /**
     * Free text that is not a filter: searchFileString and an unknown parameter.
     *
     * @return list<array{0: string, 1: string}>
     */
    private function textPairs(string $class, Randomizer $rng, string $marker): array
    {
        switch ($class) {
            case 'good_typical':
                return [['searchFileString', 'benzene '.$marker]];
            case 'good_edge':
                return match ($rng->getInt(0, 3)) {
                    0 => [['searchFileString', '']],
                    1 => [['searchFileString', str_repeat('A', 10000).$marker]],
                    2 => [['searchFileString', "caf\u{00E9} \u{4E2D}\u{6587} \u{1F600} ".$marker]],
                    default => [['unknown_'.bin2hex($rng->getBytes(2)), 'x'.$marker]],
                };
            case 'bad_type':
                return [[$rng->getInt(0, 1) === 0 ? 'searchFileString[]' : 'searchFileString[a][b]', 'x'.$marker]];
            case 'bad_value':
                return [['searchFileString', str_repeat('%', 3000).$marker]];
            default:
                $text = $this->hostile($rng, $marker);

                return $rng->getInt(0, 1) === 0
                    ? [['searchFileString', $text]]
                    : [['x_'.bin2hex($rng->getBytes(2)).'_'.$marker, $text]];
        }
    }

    /**
     * @return list<array{0: string, 1: string}>
     */
    private function idPairs(string $field, string $class, Randomizer $rng, string $marker): array
    {
        switch ($class) {
            case 'good_typical':
                return [[$field, (string) $rng->getInt(1, 100000)]];
            case 'good_edge':
                return [[$field, ['0', '', '9223372036854775807', '1'][$rng->getInt(0, 3)]]];
            case 'bad_type':
                return [[$field.['[]', '[a]'][$rng->getInt(0, 1)], '5']];
            case 'bad_value':
                $values = ['abc', '-1', '1.5', '9223372036854775808', '1e3', '0x1A', "5\0", '99999999999999999999', '+5', '05'];

                return [[$field, $values[$rng->getInt(0, count($values) - 1)]]];
            default:
                return [[$field, $this->hostile($rng, $marker)]];
        }
    }
}
