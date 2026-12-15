<?php

declare(strict_types=1);

namespace Tests\Fuzz\Support;

/**
 * Runs a case descriptor (search request, consistency case or Livewire case) and returns its problems.
 */
final class Executor
{
    public function __construct(
        private readonly Run $run,
        private readonly Search $search,
        private readonly Meta $meta,
        private readonly LivewireProbe $livewire,
    ) {}

    /**
     * @param  array<string, mixed>  $descriptor
     * @return list<array{check: string, cause: string, detail: string}>
     */
    public function execute(array $descriptor): array
    {
        switch ($descriptor['kind']) {
            case 'meta':
                return $this->meta->execute($descriptor);
            case 'lw':
                return $this->livewire->execute($descriptor);
            default:
                $key = (string) ($descriptor['actor'] ?? 'anon');
                if ($key === 'anon' || ! isset($this->run->auth[$key])) {
                    return $this->search->evaluate($descriptor['pairs'], Actor::anonymous());
                }
                $auth = $this->run->auth[$key];
                $problems = $this->search->evaluate($descriptor['pairs'], $auth['actor'], $auth['session']);
                $auth['session']->get(Search::FILTER_PATH);

                return $problems;
        }
    }
}
