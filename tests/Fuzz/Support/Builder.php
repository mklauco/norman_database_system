<?php

declare(strict_types=1);

namespace Tests\Fuzz\Support;

use Random\Randomizer;

/**
 * Builds the request pairs of one case from a plan (field => value class), keeping searches anchored on a small
 * file or substance so that they finish in seconds.
 */
final class Builder
{
    /**
     * @var list<string>
     */
    public const DATA_FIELDS = [
        'substances', 'countrySearch', 'matrixSearch', 'sourceSearch', 'categoriesSearch', 'concentrationIndicatorSearch',
        'typeDataSourcesSearch', 'dataSourceOrganisationSearch', 'dataSourceLaboratorySearch', 'analyticalMethodSearch',
        'qualityAnalyticalMethodsSearch', 'fileSearch', 'year_from', 'year_to',
    ];

    public function __construct(private readonly Run $run) {}

    /**
     * @param  array<string, string>  $plan  field => value class
     * @param  array<string, list<array{0: string, 1: string}>>  $force  exact pairs for a field
     * @return array{pairs: list<array{0: string, 1: string}>, tags: array<string, string>}
     */
    public function build(Randomizer $rng, array $plan, array $force = [], bool $withText = true): array
    {
        $values = $this->run->values;
        $sampler = $this->run->sampler;
        $marker = $values->marker($rng);

        $avoid = isset($plan['fileSearch']) || isset($force['fileSearch']) ? 'file' : (isset($plan['substances']) || isset($force['substances']) ? 'substance' : null);
        $anchor = $sampler->anchor($rng, $avoid);
        $typical = $anchor === null ? [] : $sampler->typical($anchor['type'], $anchor['id'], $rng);
        if ($anchor !== null) {
            $typical[$anchor['type'] === 'file' ? 'fileSearch' : 'substances'] = [$anchor['id']];
        }

        $pairs = [];
        $tags = [];
        $fields = array_values(array_unique(array_merge(array_keys($plan), array_keys($force))));
        usort($fields, static fn (string $a, string $b): int => array_search($a, Values::FIELDS, true) <=> array_search($b, Values::FIELDS, true));

        foreach ($fields as $field) {
            if (isset($force[$field])) {
                $pairs = array_merge($pairs, $force[$field]);
                $tags[$field] = 'good_edge';

                continue;
            }
            $class = $plan[$field];
            $fieldTypical = in_array($field, ['year_from', 'year_to'], true) ? ($typical['year'] ?? []) : ($typical[$field] ?? []);
            $pairs = array_merge($pairs, $values->pairs($field, $class, $rng, $fieldTypical, $marker));
            $tags[$field] = $class;
        }

        $pairs = $this->orderYears($pairs, $plan);

        if ($anchor !== null && ! isset($plan[$anchor['type'] === 'file' ? 'fileSearch' : 'substances']) && ! isset($force[$anchor['type'] === 'file' ? 'fileSearch' : 'substances'])) {
            if ($anchor['type'] === 'file') {
                $pairs = array_merge($pairs, $values->pairs('fileSearch', 'good_typical', $rng, [$anchor['id']], $marker));
                $tags['fileSearch'] ??= 'good_typical';
            } else {
                $pairs[] = ['substances[]', (string) $anchor['id']];
                $tags['substances'] ??= 'good_typical';
            }
        }

        if (! isset($plan['displayOption']) && ! isset($force['displayOption'])) {
            $pairs[] = ['displayOption', (string) $rng->getInt(0, 1)];
            $tags['displayOption'] ??= 'good_typical';
        }
        if (! isset($plan['searchFileString']) && $withText && $rng->getInt(0, 99) < 35) {
            $pairs[] = ['searchFileString', 'q'.$marker];
            $tags['searchFileString'] ??= 'good_typical';
        }

        if ($rng->getInt(0, 99) < 25) {
            $pairs = $this->shuffleGroups($pairs, $rng);
        }

        return ['pairs' => $pairs, 'tags' => $tags];
    }

    /**
     * Keeps year_from not later than year_to when both were generated as good values.
     *
     * @param  list<array{0: string, 1: string}>  $pairs
     * @param  array<string, string>  $plan
     * @return list<array{0: string, 1: string}>
     */
    private function orderYears(array $pairs, array $plan): array
    {
        $good = static fn (string $f): bool => isset($plan[$f]) && str_starts_with($plan[$f], 'good');
        if (! $good('year_from') || ! $good('year_to')) {
            return $pairs;
        }
        $from = null;
        $to = null;
        foreach ($pairs as $i => $pair) {
            if ($pair[0] === 'year_from' && ctype_digit($pair[1])) {
                $from = $i;
            }
            if ($pair[0] === 'year_to' && ctype_digit($pair[1])) {
                $to = $i;
            }
        }
        if ($from !== null && $to !== null && (int) $pairs[$from][1] > (int) $pairs[$to][1]) {
            [$pairs[$from][1], $pairs[$to][1]] = [$pairs[$to][1], $pairs[$from][1]];
        }

        return $pairs;
    }

    /**
     * Shuffles the order of parameters but keeps the order of values inside one name.
     *
     * @param  list<array{0: string, 1: string}>  $pairs
     * @return list<array{0: string, 1: string}>
     */
    public function shuffleGroups(array $pairs, Randomizer $rng): array
    {
        $groups = [];
        foreach ($pairs as $pair) {
            $groups[$pair[0]][] = $pair;
        }
        $names = $rng->shuffleArray(array_keys($groups));
        $out = [];
        foreach ($names as $name) {
            foreach ($groups[$name] as $pair) {
                $out[] = $pair;
            }
        }

        return $out;
    }

    /**
     * Appends a small anchor when the request has no narrowing filter, so an accepted request cannot scan the table.
     *
     * @param  list<array{0: string, 1: string}>  $pairs
     * @return list<array{0: string, 1: string}>
     */
    public function anchored(array $pairs, Randomizer $rng): array
    {
        if (Config::broad() && $rng->getInt(0, 99) < 10) {
            return $pairs;
        }
        $parsed = Query::parse(Query::build($pairs));
        $substances = $parsed['substances'] ?? null;
        $files = $parsed['fileSearch'] ?? null;
        $hasSubstances = is_array($substances) ? $substances !== [] : (is_string($substances) && $substances !== '');
        $hasFiles = is_array($files) ? $files !== [] : (is_string($files) && ! in_array($files, ['', '[]'], true));
        if ($hasSubstances || $hasFiles) {
            return $pairs;
        }
        $anchor = $this->run->sampler->anchor($rng);
        if ($anchor === null) {
            return $pairs;
        }
        $pairs[] = $anchor['type'] === 'file'
            ? ['fileSearch', json_encode([(string) $anchor['id']])]
            : ['substances[]', (string) $anchor['id']];

        return $pairs;
    }

    /**
     * Random mutations of a real search.
     *
     * @param  list<array{0: string, 1: string}>  $pairs
     * @return list<array{0: string, 1: string}>
     */
    public function mutate(array $pairs, Randomizer $rng): array
    {
        $values = $this->run->values;
        $marker = $values->marker($rng);
        $count = $rng->getInt(0, 3);
        for ($i = 0; $i < $count && $pairs !== []; $i++) {
            $index = $rng->getInt(0, count($pairs) - 1);
            switch ($rng->getInt(0, 10)) {
                case 0:
                    array_splice($pairs, $index, 1);
                    break;
                case 1:
                    $pairs[] = $pairs[$index];
                    break;
                case 2:
                    $pairs[$index][1] = substr($pairs[$index][1], 0, max(0, strlen($pairs[$index][1]) - 1));
                    break;
                case 3:
                    $pairs[$index][1] = '['.$pairs[$index][1].']';
                    break;
                case 4:
                    $field = Values::FIELDS[$rng->getInt(0, count(Values::FIELDS) - 1)];
                    $class = ['good_edge', 'bad_type', 'bad_value', 'hostile'][$rng->getInt(0, 3)];
                    $pairs = Query::replace($pairs, [$field, $field.'[]'], $values->pairs($field, $class, $rng, [], $marker));
                    break;
                case 5:
                    $pairs[] = ['unknown_'.bin2hex($rng->getBytes(2)), 'v'.$marker];
                    break;
                case 6:
                    $pairs[$index][0] = strtolower($pairs[$index][0]);
                    break;
                case 7:
                    $pairs = $this->shuffleGroups($pairs, $rng);
                    break;
                case 8:
                    $pairs[] = ['page', (string) $rng->getInt(0, 600)];
                    break;
                case 9:
                    $pairs[$index][1] = $pairs[$index][1].$values->hostile($rng, $marker);
                    break;
                default:
                    $pairs[] = [['year_from', 'year_to'][$rng->getInt(0, 1)], (string) $rng->getInt(1990, 2030)];
                    break;
            }
        }

        return $pairs;
    }
}
