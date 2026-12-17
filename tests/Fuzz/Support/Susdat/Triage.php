<?php

declare(strict_types=1);

namespace Tests\Fuzz\Support\Susdat;

use Tests\Fuzz\Support\Finding;

/**
 * Turns problems into findings: re-sends the case twice, shrinks it, builds the replay commands.
 *
 * Shrinking drops only the parameters the plan marked as "extras" (padding such as ordering or paging that is not
 * the subject of the case) and only for cases whose verdict is not "good", because the verdict of a good case
 * depends on every parameter.
 */
final class Triage
{
    private const MAX_EXAMPLES_PER_CAUSE = 3;

    public function __construct(private readonly State $state, private readonly Executor $executor) {}

    /**
     * @param  array<string, mixed>  $descriptor
     * @param  list<array{check: string, cause: string, detail: string}>  $problems
     */
    public function report(string $phase, string $origin, array $descriptor, array $problems): void
    {
        $seen = [];
        foreach ($problems as $problem) {
            if ($this->state->aborted !== null) {
                return;
            }
            $key = $problem['check'].' | '.$problem['cause'];
            if (isset($seen[$key])) {
                continue;
            }
            $seen[$key] = true;

            $this->state->causeHits[$key] = ($this->state->causeHits[$key] ?? 0) + 1;
            if ($this->state->causeHits[$key] > self::MAX_EXAMPLES_PER_CAUSE) {
                continue;
            }
            if (! $this->reproduces($descriptor, $problem)) {
                $this->state->flaky[] = sprintf('%s: %s (%s) did not reproduce on two re-sends', $origin, $key, $problem['detail']);

                continue;
            }
            $shrunk = $this->shrink($descriptor, $problem);
            $this->state->addFinding(new Finding($phase, $problem['check'], $problem['cause'], $problem['detail'], $shrunk, $origin, Replay::lines($shrunk)));
        }
    }

    /**
     * @param  array<string, mixed>  $descriptor
     * @param  array{check: string, cause: string, detail: string}  $problem
     */
    private function reproduces(array $descriptor, array $problem): bool
    {
        $this->state->counting = false;
        try {
            for ($i = 0; $i < 2; $i++) {
                if (! $this->hasProblem($this->executor->execute($descriptor), $problem)) {
                    return false;
                }
            }
        } finally {
            $this->state->counting = true;
        }

        return true;
    }

    /**
     * @param  list<array{check: string, cause: string, detail: string}>  $problems
     * @param  array{check: string, cause: string, detail: string}  $wanted
     */
    private function hasProblem(array $problems, array $wanted): bool
    {
        foreach ($problems as $problem) {
            if ($problem['check'] === $wanted['check'] && $problem['cause'] === $wanted['cause']) {
                return true;
            }
        }

        return false;
    }

    /**
     * @param  array<string, mixed>  $descriptor
     * @param  array{check: string, cause: string, detail: string}  $problem
     * @return array<string, mixed>
     */
    private function shrink(array $descriptor, array $problem): array
    {
        $extras = $descriptor['extras'] ?? [];
        if (($descriptor['kind'] ?? 'get') !== 'get' || $descriptor['raw'] !== null || ($descriptor['verdict']['kind'] ?? 'good') === 'good' || $extras === []) {
            return $descriptor;
        }
        $pairs = $descriptor['pairs'];
        $this->state->counting = false;
        try {
            for ($i = count($pairs) - 1; $i >= 0; $i--) {
                if (! in_array($pairs[$i][0], $extras, true)) {
                    continue;
                }
                $candidate = $pairs;
                array_splice($candidate, $i, 1);
                $next = $descriptor;
                $next['pairs'] = array_values($candidate);
                if ($this->hasProblem($this->executor->execute($next), $problem)) {
                    $pairs = array_values($candidate);
                }
            }
        } finally {
            $this->state->counting = true;
        }
        $descriptor['pairs'] = $pairs;

        return $descriptor;
    }
}
