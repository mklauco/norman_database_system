<?php

declare(strict_types=1);

namespace Tests\Fuzz\Support;

/**
 * One HTTP response, never followed to another location.
 */
final class Resp
{
    /**
     * @param  array<string, list<string>>  $headers  lower-case names
     */
    public function __construct(
        public readonly int $status,
        public readonly string $body,
        public readonly array $headers,
        public readonly float $elapsed,
        public readonly string $error = '',
    ) {}

    public function header(string $name): ?string
    {
        return $this->headers[strtolower($name)][0] ?? null;
    }

    public function location(): string
    {
        return $this->header('location') ?? '';
    }

    public function locationPath(): string
    {
        return (string) (parse_url($this->location(), PHP_URL_PATH) ?? '');
    }

    public function locationQuery(): string
    {
        return (string) (parse_url($this->location(), PHP_URL_QUERY) ?? '');
    }

    public function isTransportFailure(): bool
    {
        return $this->status === 0;
    }
}
