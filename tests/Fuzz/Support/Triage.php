<?php

declare(strict_types=1);

namespace Tests\Fuzz\Support;

/**
 * Turns problems into findings: re-sends the case twice, shrinks it, builds the replay commands.
 */
final class Triage
{
    private const MAX_EXAMPLES_PER_CAUSE = 3;

    private const MAX_SHRINK_ATTEMPTS = 40;

    public function __construct(private readonly Run $run, private readonly Executor $executor) {}

    /**
     * @param  array<string, mixed>  $descriptor
     * @param  list<array{check: string, cause: string, detail: string}>  $problems
     */
    public function report(string $phase, string $origin, array $descriptor, array $problems): void
    {
        $seen = [];
        foreach ($problems as $problem) {
            $key = $problem['check'].' | '.$problem['cause'];
            if (isset($seen[$key])) {
                continue;
            }
            $seen[$key] = true;

            $this->run->causeHits[$key] = ($this->run->causeHits[$key] ?? 0) + 1;
            if ($this->run->causeHits[$key] > self::MAX_EXAMPLES_PER_CAUSE) {
                continue;
            }

            if (! $this->reproduces($descriptor, $problem)) {
                $this->run->flaky[] = sprintf('%s: %s (%s) did not reproduce on two re-sends', $origin, $key, $problem['detail']);

                continue;
            }
            $shrunk = $this->shrink($descriptor, $problem);
            $finding = new Finding($phase, $problem['check'], $problem['cause'], $problem['detail'], $shrunk, $origin, $this->curl($shrunk));
            $this->run->addFinding($finding);
        }
    }

    /**
     * @param  array<string, mixed>  $descriptor
     * @param  array{check: string, cause: string, detail: string}  $problem
     */
    private function reproduces(array $descriptor, array $problem): bool
    {
        $this->run->counting = false;
        try {
            for ($i = 0; $i < 2; $i++) {
                if (! $this->hasProblem($this->executor->execute($descriptor), $problem)) {
                    return false;
                }
            }
        } finally {
            $this->run->counting = true;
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
     * Drops request parameters one at a time while the same problem still appears.
     *
     * @param  array<string, mixed>  $descriptor
     * @param  array{check: string, cause: string, detail: string}  $problem
     * @return array<string, mixed>
     */
    private function shrink(array $descriptor, array $problem): array
    {
        if ($descriptor['kind'] !== 'get' || count($descriptor['pairs']) < 2) {
            return $descriptor;
        }
        $pairs = $descriptor['pairs'];
        $attempts = 0;
        $this->run->counting = false;
        try {
            $changed = true;
            while ($changed && $attempts < self::MAX_SHRINK_ATTEMPTS) {
                $changed = false;
                for ($i = count($pairs) - 1; $i >= 0 && $attempts < self::MAX_SHRINK_ATTEMPTS; $i--) {
                    $candidate = $pairs;
                    array_splice($candidate, $i, 1);
                    $attempts++;
                    $next = $descriptor;
                    $next['pairs'] = array_values($candidate);
                    if ($this->hasProblem($this->executor->execute($next), $problem)) {
                        $pairs = array_values($candidate);
                        $changed = true;
                    }
                }
            }
        } finally {
            $this->run->counting = true;
        }
        $descriptor['pairs'] = $pairs;

        return $descriptor;
    }

    /**
     * @param  array<string, mixed>  $descriptor
     * @return list<string>
     */
    private function curl(array $descriptor): array
    {
        switch ($descriptor['kind']) {
            case 'meta':
                return array_map(static fn (array $pairs): string => Query::curlGet(Search::PATH, Query::build($pairs)), $descriptor['requests']);
            case 'lw':
                $body = json_encode(['_token' => '<csrf-token of the page>', 'components' => [['snapshot' => '<wire:snapshot of '.$descriptor['component'].' from the page, edited: '.json_encode($descriptor['snapshotOp'] ?? 'unchanged').'>', 'updates' => $descriptor['updates'] === [] ? new \stdClass : $descriptor['updates'], 'calls' => $descriptor['calls']]]], JSON_UNESCAPED_SLASHES | JSON_PARTIAL_OUTPUT_ON_ERROR | JSON_INVALID_UTF8_SUBSTITUTE);

                return [sprintf(
                    "curl -sS -b /tmp/fz.jar -H 'Host: %s' -H 'X-Livewire: 1' -H 'X-CSRF-TOKEN: <csrf-token>' -H 'Content-Type: application/json' --data %s %s",
                    Config::host(),
                    escapeshellarg(mb_substr((string) $body, 0, 600)),
                    escapeshellarg(Config::baseUrl().'/livewire/update')
                )];
            default:
                $query = Query::build($descriptor['pairs']);
                $verdict = Spec::classify($descriptor['pairs'], $this->run->pools);
                $lines = [Query::curlGet(Search::PATH, $query, ! $verdict->isGood())];
                if ($verdict->isBad()) {
                    $lines[] = Query::curlErrorBox();
                }
                if (($descriptor['actor'] ?? 'anon') !== 'anon') {
                    $lines[] = '(sent as '.$descriptor['actor'].': add -b with that user\'s session cookie)';
                }

                return $lines;
        }
    }
}
