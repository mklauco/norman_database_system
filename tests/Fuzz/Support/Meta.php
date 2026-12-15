<?php

declare(strict_types=1);

namespace Tests\Fuzz\Support;

use Random\Randomizer;

/**
 * Consistency checks that need no SQL (plan 4.3): adding a filter never raises the count, counts add up over
 * disjoint sets, a repeated request gives the same answer, list style and parameter order do not matter.
 */
final class Meta
{
    private const ADDITIVE = ['countrySearch' => 'meta_additivity_countries', 'matrixSearch' => 'meta_additivity_matrices', 'substances' => 'meta_additivity_substances'];

    public function __construct(private readonly Run $run, private readonly Builder $builder) {}

    /**
     * One random consistency case as a replayable descriptor, or null when no suitable data was found.
     *
     * @return ?array<string, mixed>
     */
    public function plan(Randomizer $rng): ?array
    {
        for ($attempt = 0; $attempt < 6; $attempt++) {
            $descriptor = match ($rng->getInt(0, 6)) {
                0 => $this->adding($rng),
                1 => $this->additive($rng, 'countrySearch'),
                2 => $this->additive($rng, 'matrixSearch'),
                3 => $this->additive($rng, 'substances'),
                4 => $this->yearSplit($rng),
                5 => $this->repeatOrOrder($rng),
                default => $this->listStyle($rng),
            };
            if ($descriptor !== null) {
                return $descriptor;
            }
        }

        return null;
    }

    /**
     * @param  array<string, mixed>  $descriptor
     * @return list<array{check: string, cause: string, detail: string}>
     */
    public function execute(array $descriptor): array
    {
        $label = (string) $descriptor['label'];
        $rel = (string) $descriptor['rel'];
        $counts = [];
        $idLists = [];
        $problems = [];
        foreach ($descriptor['requests'] as $pairs) {
            if (! Spec::classify($pairs, $this->run->pools)->isGood()) {
                return [];
            }
            $resp = Session::make()->get(Search::PATH, Query::build($pairs));
            $this->run->requests++;
            if ($resp->status !== 200 || ! Page::isResults($resp->body)) {
                $problems[] = ['check' => $label, 'cause' => 'consistency_request_failed: HTTP '.$resp->status, 'detail' => 'a request of the consistency case did not return a results page'];
                $this->run->count($label, false);

                return $problems;
            }
            $counts[] = Page::count($resp->body);
            $idLists[] = Page::ids($resp->body);
        }
        if (in_array(null, $counts, true)) {
            return [];
        }

        $ok = match ($rel) {
            'sum' => $counts[2] === $counts[0] + $counts[1],
            'le' => $counts[0] <= $counts[1],
            default => count(array_unique($counts)) === 1 && count(array_unique(array_map('json_encode', $idLists))) === 1,
        };
        $this->run->count($label, $ok);
        if (! $ok) {
            $problems[] = ['check' => $label, 'cause' => $label.'_violated', 'detail' => 'counts '.implode(', ', $counts).' for the '.count($counts).' requests ('.$rel.')'];
        }

        return $problems;
    }

    /**
     * @return ?array{pairs: list<array{0: string, 1: string}>, type: string, id: int}
     */
    private function base(Randomizer $rng, ?string $avoid = null): ?array
    {
        $anchor = $this->run->sampler->anchor($rng, $avoid);
        if ($anchor === null) {
            return null;
        }

        return ['pairs' => [$this->anchorPair($anchor['type'], $anchor['id']), ['displayOption', '0']], 'type' => $anchor['type'], 'id' => $anchor['id']];
    }

    /**
     * @return array{0: string, 1: string}
     */
    private function anchorPair(string $type, int $id): array
    {
        return $type === 'file' ? ['fileSearch', (string) json_encode([(string) $id])] : ['substances[]', (string) $id];
    }

    /**
     * @param  list<int>  $ids
     * @return list<array{0: string, 1: string}>
     */
    private function setPairs(string $field, array $ids): array
    {
        if ($field === 'substances') {
            return array_map(static fn (int $id): array => ['substances[]', (string) $id], $ids);
        }

        return [[$field, (string) json_encode(array_map('strval', $ids))]];
    }

    /**
     * @return ?array<string, mixed>
     */
    private function additive(Randomizer $rng, string $field): ?array
    {
        $base = $this->base($rng, $field === 'substances' ? 'substance' : null);
        if ($base === null) {
            return null;
        }
        $values = $this->run->sampler->distinct($base['type'], $base['id'], $field);
        if ($field !== 'substances') {
            $values = array_values(array_filter($values, fn (int $id): bool => $this->run->pools->offers($field, (string) $id)));
        }
        if (count($values) < 2) {
            return null;
        }
        $half = intdiv(count($values), 2);
        $a = array_slice($values, 0, $half);
        $b = array_slice($values, $half);

        return [
            'kind' => 'meta', 'label' => self::ADDITIVE[$field], 'rel' => 'sum',
            'requests' => [
                array_merge($base['pairs'], $this->setPairs($field, $a)),
                array_merge($base['pairs'], $this->setPairs($field, $b)),
                array_merge($base['pairs'], $this->setPairs($field, $values)),
            ],
        ];
    }

    /**
     * @return ?array<string, mixed>
     */
    private function yearSplit(Randomizer $rng): ?array
    {
        $base = $this->base($rng);
        if ($base === null) {
            return null;
        }
        $years = array_values(array_filter(
            $this->run->sampler->distinct($base['type'], $base['id'], 'year'),
            fn (int $year): bool => $year >= $this->run->pools->minYear && $year <= $this->run->pools->maxYear
        ));
        if (count($years) < 2) {
            return null;
        }
        $lo = $years[0];
        $hi = $years[count($years) - 1];
        $middle = $years[$rng->getInt(0, count($years) - 2)];
        $range = static fn (int $from, int $to): array => [['year_from', (string) $from], ['year_to', (string) $to]];

        return [
            'kind' => 'meta', 'label' => 'meta_year_split', 'rel' => 'sum',
            'requests' => [
                array_merge($base['pairs'], $range($lo, $middle)),
                array_merge($base['pairs'], $range($middle + 1, $hi)),
                array_merge($base['pairs'], $range($lo, $hi)),
            ],
        ];
    }

    /**
     * @return ?array<string, mixed>
     */
    private function adding(Randomizer $rng): ?array
    {
        $base = $this->base($rng);
        if ($base === null) {
            return null;
        }
        $typical = $this->run->sampler->typical($base['type'], $base['id'], $rng);
        unset($typical['substances'], $typical['fileSearch']);
        if ($typical === []) {
            return null;
        }
        $field = array_keys($typical)[$rng->getInt(0, count($typical) - 1)];
        $extra = $field === 'year'
            ? [['year_from', (string) $typical['year'][0]]]
            : [[$field, (string) json_encode([(string) $typical[$field][0]])]];
        if (! $this->offered($field, $typical[$field][0])) {
            return null;
        }

        return [
            'kind' => 'meta', 'label' => 'meta_adding_filter', 'rel' => 'le',
            'requests' => [array_merge($base['pairs'], $extra), $base['pairs']],
        ];
    }

    private function offered(string $field, int $id): bool
    {
        return $field === 'year' || $this->run->pools->offers($field, (string) $id);
    }

    /**
     * @return ?array<string, mixed>
     */
    private function repeatOrOrder(Randomizer $rng): ?array
    {
        $plan = [];
        foreach (array_slice($rng->shuffleArray(Builder::DATA_FIELDS), 0, $rng->getInt(1, 3)) as $field) {
            $plan[$field] = 'good_typical';
        }
        $built = $this->builder->build($rng, $plan, [], false);
        $pairs = Query::replace($built['pairs'], ['displayOption'], [['displayOption', '0']]);
        if (! Spec::classify($pairs, $this->run->pools)->isGood()) {
            return null;
        }
        if ($rng->getInt(0, 1) === 0) {
            return ['kind' => 'meta', 'label' => 'meta_repeat', 'rel' => 'eq', 'requests' => [$pairs, $pairs]];
        }

        return ['kind' => 'meta', 'label' => 'meta_param_order', 'rel' => 'eq', 'requests' => [$pairs, $this->builder->shuffleGroups($pairs, $rng)]];
    }

    /**
     * @return ?array<string, mixed>
     */
    private function listStyle(Randomizer $rng): ?array
    {
        $base = $this->base($rng);
        if ($base === null) {
            return null;
        }
        $typical = $this->run->sampler->typical($base['type'], $base['id'], $rng);
        unset($typical['substances'], $typical['fileSearch'], $typical['year']);
        if ($typical === []) {
            return null;
        }
        $field = array_keys($typical)[$rng->getInt(0, count($typical) - 1)];
        $pool = $this->run->pools->ids($field);
        $ids = array_values(array_unique(array_merge($typical[$field], array_slice($rng->shuffleArray($pool), 0, 2))));
        $strings = array_map('strval', $ids);

        return [
            'kind' => 'meta', 'label' => 'meta_json_vs_array', 'rel' => 'eq',
            'requests' => [
                array_merge($base['pairs'], [[$field, (string) json_encode($strings)]]),
                array_merge($base['pairs'], array_map(static fn (string $id): array => [$field.'[]', $id], $strings)),
                array_merge($base['pairs'], [[$field, (string) json_encode($ids)]]),
            ],
        ];
    }
}
