<?php

declare(strict_types=1);

namespace Tests\Fuzz\Support\Susdat;

/**
 * Runs a case descriptor (search request, Livewire request or consistency case) and returns its problems.
 */
final class Executor
{
    private readonly GetCheck $get;

    private readonly LivewireCheck $livewire;

    private readonly ConsistencyCheck $consistency;

    public function __construct(private readonly State $state)
    {
        $this->get = new GetCheck($state);
        $this->livewire = new LivewireCheck($state);
        $this->consistency = new ConsistencyCheck($state);
    }

    /**
     * @param  array<string, mixed>  $descriptor
     * @return list<array{check: string, cause: string, detail: string}>
     */
    public function execute(array $descriptor): array
    {
        if ($this->state->aborted !== null) {
            return [];
        }
        $this->state->cover($descriptor);

        return match ($descriptor['kind']) {
            'lw' => $this->livewire->run($descriptor),
            'meta' => $this->consistency->run($descriptor),
            default => $this->get->run($descriptor),
        };
    }
}
