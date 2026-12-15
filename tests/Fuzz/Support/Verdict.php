<?php

declare(strict_types=1);

namespace Tests\Fuzz\Support;

/**
 * What the spec says must happen to a request, decided before it is sent.
 *
 * kind: good (results page), bad (back to the filter page with a red box), either (only surrounding whitespace
 * is wrong, which the framework may trim: both outcomes are accepted), page (the page limit redirect).
 */
final class Verdict
{
    /**
     * @param  list<string>  $faults  fields the red box must name
     * @param  list<string>  $optionalFaults  fields the red box may name
     * @param  array<string, mixed>  $semantic
     */
    public function __construct(
        public readonly string $kind,
        public readonly array $faults = [],
        public readonly array $optionalFaults = [],
        public readonly array $semantic = [],
        public readonly string $reason = '',
        public readonly bool $anyOfFaults = false,
        public readonly int $pageTarget = 1,
        public readonly bool $pageMessage = false,
    ) {}

    public function isGood(): bool
    {
        return $this->kind === 'good';
    }

    public function isBad(): bool
    {
        return $this->kind === 'bad';
    }
}
