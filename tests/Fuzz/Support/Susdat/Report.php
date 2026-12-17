<?php

declare(strict_types=1);

namespace Tests\Fuzz\Support\Susdat;

use Tests\Fuzz\Support\Config;

/**
 * The text report printed at the end of a run: pass counts, findings grouped by cause, breadth table.
 */
final class Report
{
    /**
     * @return array{text: string, groups: int}
     */
    public static function render(State $run): array
    {
        $lines = ['', str_repeat('=', 100), 'SUSDAT SEARCH FUZZ SUMMARY', str_repeat('=', 100)];
        $lines[] = sprintf('requests sent: %d, time: %.0f s, seed: %d, reference queries not verified (timeout or skipped): %d', $run->requests, microtime(true) - $run->startedAt, Config::seed(), $run->ref->timeouts + $run->referenceSkipped);
        if ($run->aborted !== null) {
            $lines[] = '';
            $lines[] = '*** RUN STOPPED: '.$run->aborted;
        }

        $lines[] = '';
        $lines[] = 'PASS COUNT PER CHECK';
        $lines[] = str_pad('check', 34).str_pad('pass', 10).str_pad('fail', 10);
        ksort($run->checks);
        foreach ($run->checks as $check => $count) {
            $lines[] = str_pad($check, 34).str_pad((string) $count['pass'], 10).str_pad((string) $count['fail'], 10);
        }

        $lines[] = '';
        $lines[] = 'FINDINGS (each reproduced by two re-sends; grouped by cause): '.count($run->findings);
        $groups = [];
        foreach ($run->findings as $finding) {
            $groups[$finding->key()][] = $finding;
        }
        uasort($groups, static fn (array $a, array $b): int => count($b) <=> count($a));
        $number = 0;
        foreach ($groups as $key => $items) {
            $number++;
            $hits = $run->causeHits[$key] ?? count($items);
            $lines[] = '';
            $lines[] = sprintf('#%d  %s   (seen %d times, %d shown)', $number, $key, $hits, count($items));
            $lines[] = '    phase: '.$items[0]->phase.'; detail: '.mb_substr($items[0]->detail, 0, 300);
            foreach ($items as $item) {
                $lines[] = '    from '.$item->origin.':';
                foreach ($item->curl as $curl) {
                    $lines[] = '      '.$curl;
                }
            }
        }
        if ($run->flaky !== []) {
            $lines[] = '';
            $lines[] = 'NOT REPRODUCED (candidates that failed once, not findings): '.count($run->flaky);
            foreach (array_slice($run->flaky, 0, 20) as $flaky) {
                $lines[] = '  '.mb_substr($flaky, 0, 400);
            }
        }
        if ($run->regressionReport['replayed'] > 0) {
            $lines[] = '';
            $lines[] = sprintf('REGRESSIONS replayed: %d, no longer reproducing: %d', $run->regressionReport['replayed'], count($run->regressionReport['fixed']));
            foreach ($run->regressionReport['fixed'] as $fixed) {
                $lines[] = '  fixed: '.$fixed;
            }
        }
        foreach (self::breadth($run) as $line) {
            $lines[] = $line;
        }
        if ($run->notes !== []) {
            $lines[] = '';
            $lines[] = 'NOTES';
            foreach (array_unique($run->notes) as $note) {
                $lines[] = '  '.$note;
            }
        }
        if ($run->notCovered !== []) {
            $lines[] = '';
            $lines[] = 'NOT COVERED (never silently passed)';
            foreach (array_unique($run->notCovered) as $item) {
                $lines[] = '  '.$item;
            }
        }
        $lines[] = '';
        $lines[] = 'Corpus: '.Settings::corpusDir();

        return ['text' => implode("\n", $lines)."\n", 'groups' => count($groups)];
    }

    /**
     * Field x case number: requests sent; "-" = the case does not apply to the field, EMPTY = it applies but
     * nothing was sent (the run is incomplete there).
     *
     * @return list<string>
     */
    private static function breadth(State $run): array
    {
        $lines = ['', 'BREADTH: field x case number (requests sent; - = not applicable; EMPTY = the run is incomplete here)'];
        $header = str_pad('field', 24);
        for ($case = 1; $case <= 24; $case++) {
            $header .= str_pad((string) $case, 6);
        }
        $lines[] = $header;
        $empty = 0;
        foreach (Plan::applies() as $field => $cases) {
            $row = str_pad($field, 24);
            for ($case = 1; $case <= 24; $case++) {
                if (! in_array($case, $cases, true)) {
                    $row .= str_pad('-', 6);

                    continue;
                }
                $n = $run->coverage[$field][$case] ?? 0;
                $empty += $n === 0 ? 1 : 0;
                $row .= str_pad($n === 0 ? 'EMPTY' : (string) $n, 6);
            }
            $lines[] = $row;
        }
        $lines[] = "empty cells: {$empty}";

        return $lines;
    }
}
