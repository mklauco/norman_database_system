<?php

declare(strict_types=1);

namespace Tests\Fuzz\Support;

use Closure;

/**
 * What counts as an existing id: the options the real filter form offers, the files of the module, the
 * substances in the database, and the range of valid sampling years.
 */
final class Pools
{
    /**
     * @param  array<string, array<string, true>>  $offered  field => set of id strings
     * @param  Closure(list<string>): bool  $substancesExist
     */
    public function __construct(
        public readonly array $offered,
        public readonly int $minYear,
        public readonly int $maxYear,
        private readonly Closure $substancesExist,
    ) {}

    public function offers(string $field, string $id): bool
    {
        return isset($this->offered[$field][$id]);
    }

    /**
     * @param  list<string>  $ids
     */
    public function substancesExist(array $ids): bool
    {
        return ($this->substancesExist)($ids);
    }

    /**
     * @return list<int>
     */
    public function ids(string $field): array
    {
        return array_map('intval', array_keys($this->offered[$field] ?? []));
    }
}
