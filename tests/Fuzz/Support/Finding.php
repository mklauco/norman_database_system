<?php

declare(strict_types=1);

namespace Tests\Fuzz\Support;

/**
 * One reproduced failure: what was checked, why it failed, and how to send it again.
 */
final class Finding
{
    /**
     * @param  array<string, mixed>  $descriptor  everything needed to replay the case
     * @param  list<string>  $curl
     */
    public function __construct(
        public readonly string $phase,
        public readonly string $check,
        public readonly string $cause,
        public readonly string $detail,
        public array $descriptor,
        public readonly string $origin,
        public array $curl = [],
    ) {}

    public function key(): string
    {
        return $this->check.' | '.$this->cause;
    }
}
