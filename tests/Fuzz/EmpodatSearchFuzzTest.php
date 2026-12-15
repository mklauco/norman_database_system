<?php

declare(strict_types=1);

namespace Tests\Fuzz;

use PHPUnit\Framework\TestCase;
use Random\Engine\Mt19937;
use Random\Randomizer;
use Tests\Fuzz\Support\Actor;
use Tests\Fuzz\Support\Builder;
use Tests\Fuzz\Support\Config;
use Tests\Fuzz\Support\Corpus;
use Tests\Fuzz\Support\Executor;
use Tests\Fuzz\Support\LivewireProbe;
use Tests\Fuzz\Support\Login;
use Tests\Fuzz\Support\Meta;
use Tests\Fuzz\Support\Run;
use Tests\Fuzz\Support\Search;
use Tests\Fuzz\Support\Triage;
use Tests\Fuzz\Support\Values;

/**
 * Black-box fuzz test of the EMPODAT search. Not part of the normal suite: run it only with its own config.
 *
 *   FUZZ_ITERATIONS=300 vendor/bin/phpunit -c tests/Fuzz/phpunit.xml
 *
 * Every request is classified as good or bad by Support\Spec before it is sent. A good request must give the
 * results page with the count and the first 200 record ids of a read-only SQL reference, a bad one must be
 * sent back to the filter page with a red box that names the bad field. Anything else is a finding. The
 * knobs are documented in Support\Config (FUZZ_SEED, FUZZ_ITERATIONS, FUZZ_ONLY, FUZZ_BASE_URL, FUZZ_HOST,
 * FUZZ_AUTH_ITERATIONS, FUZZ_USER_EMAIL, FUZZ_USER_PASSWORD, FUZZ_ADMIN_EMAIL, FUZZ_ADMIN_PASSWORD, ...).
 *
 * The run order is fixed: 190 sweep cases (every field with every value class, twice), 120 pairwise cases
 * (every pair of filters with good values), then FUZZ_ITERATIONS random cases. FUZZ_ONLY=n replays case n of
 * phase 1 and skips the other phases.
 */
final class EmpodatSearchFuzzTest extends TestCase
{
    private const SWEEP_REPEAT = 2;

    private static ?Search $search = null;

    private static ?Executor $executor = null;

    private static ?Triage $triage = null;

    private static ?Builder $builder = null;

    private static ?Meta $meta = null;

    private static ?LivewireProbe $livewire = null;

    /**
     * @var list<list<array{0: string, 1: string}>>
     */
    private static array $seeds = [];

    public static function setUpBeforeClass(): void
    {
        $run = Run::get();
        self::$search = new Search($run);
        self::$builder = new Builder($run);
        self::$meta = new Meta($run, self::$builder);
        self::$livewire = new LivewireProbe($run);
        self::$executor = new Executor($run, self::$search, self::$meta, self::$livewire);
        self::$triage = new Triage($run, self::$executor);
        self::$seeds = $run->sampler->seeds();

        fwrite(STDOUT, sprintf(
            "\nEMPODAT search fuzz: seed=%d iterations=%d base=%s host=%s\nReference DB: %s\nSeeds from query_logs: %d real searches\n",
            Config::seed(),
            Config::iterations(),
            Config::baseUrl(),
            Config::host(),
            $run->ref->description,
            count(self::$seeds)
        ));
        foreach ($run->notes as $note) {
            fwrite(STDOUT, $note."\n");
        }
    }

    public function test_phase1_search_form_anonymous(): void
    {
        $run = Run::get();
        $this->replayRegressions('anon');

        $total = $this->sweepCount() + $this->pairCount() + Config::iterations();
        $only = Config::only();
        $range = $only !== null ? [$only] : range(1, $total);
        fwrite(STDOUT, sprintf("Phase 1: %d cases (%d sweep + %d pairwise + %d random)\n", count($range), $this->sweepCount(), $this->pairCount(), Config::iterations()));

        foreach ($range as $n) {
            $rng = new Randomizer(new Mt19937(Config::seed() * 1000003 + $n));
            $case = $this->caseFor($n, $rng);
            if ($n % 25 === 0) {
                fwrite(STDOUT, sprintf("  ... case %d of %d (%d requests, %d findings, %.0f s)\n", $n, $total, $run->requests, count($run->findings), microtime(true) - $run->startedAt));
            }
            $run->coverage->tags($case['tags']);
            $problems = self::$executor->execute($case['descriptor']);
            self::$triage->report('search', 'case '.$n, $case['descriptor'], $problems);
        }
        $this->addToAssertionCount(1);
    }

    public function test_phase2_livewire_components(): void
    {
        $run = Run::get();
        if (Config::only() !== null) {
            return;
        }
        $rng = new Randomizer(new Mt19937(Config::seed() + 2));
        $cases = self::$livewire->plan($rng);
        fwrite(STDOUT, sprintf("Phase 2: %d Livewire cases\n", count($cases)));
        foreach ($cases as $i => $descriptor) {
            $problems = self::$executor->execute($descriptor);
            self::$triage->report('livewire', 'livewire case '.($i + 1).' ('.$descriptor['component'].' '.$descriptor['name'].')', $descriptor, $problems);
        }
        $run->notCovered[] = 'Livewire SubstanceSearch and FileSearch: neither is mounted on an EMPODAT page, so no snapshot exists to send; the embedded shared.substance-picker and empodat.file-search-test were probed instead';
        $this->addToAssertionCount(1);
    }

    public function test_phase3_logged_in_user_and_admin(): void
    {
        $run = Run::get();
        if (Config::only() !== null) {
            return;
        }
        $logins = [
            'user' => [Config::env('FUZZ_USER_EMAIL'), Config::env('FUZZ_USER_PASSWORD')],
            'admin' => [Config::env('FUZZ_ADMIN_EMAIL'), Config::env('FUZZ_ADMIN_PASSWORD')],
        ];
        foreach ($logins as $key => [$email, $password]) {
            if ($email === '' || $password === '') {
                $run->notCovered[] = "phase 3 {$key}: FUZZ_".strtoupper($key).'_EMAIL / FUZZ_'.strtoupper($key).'_PASSWORD not set, the logged-in '.$key.' was NOT tested';

                continue;
            }
            $session = Login::session($email, $password);
            if ($session === null) {
                $run->notCovered[] = "phase 3 {$key}: login as {$email} through /login failed, the logged-in {$key} was NOT tested";

                continue;
            }
            $actor = $run->ref->actorByEmail($email, $key);
            if ($actor === null) {
                $run->notCovered[] = "phase 3 {$key}: {$email} was not found in the users table of the reference database, NOT tested";

                continue;
            }
            $run->auth[$key] = ['actor' => $actor, 'session' => $session];
            $run->notes[] = sprintf('Phase 3 %s: %s with roles [%s]', $key, $email, implode(', ', $actor->roles));
            fwrite(STDOUT, sprintf("Phase 3 %s: logged in as %s, roles [%s]\n", $key, $email, implode(', ', $actor->roles)));

            $this->replayRegressions($key);
            $this->authCases($key);
        }
        $this->addToAssertionCount(1);
    }

    /**
     * Prints the report and fails when anything was found.
     */
    public function test_summary(): void
    {
        $run = Run::get();
        $lines = ['', str_repeat('=', 100), 'EMPODAT SEARCH FUZZ SUMMARY', str_repeat('=', 100)];
        $lines[] = sprintf('requests sent: %d, time: %.0f s, seed: %d, reference queries that hit their timeout (not verified): %d', $run->requests, microtime(true) - $run->startedAt, Config::seed(), $run->ref->timeouts + $run->referenceSkipped);

        $lines[] = '';
        $lines[] = 'PASS COUNT PER CHECK';
        $lines[] = str_pad('check', 34).str_pad('pass', 10).str_pad('fail', 10);
        ksort($run->checks);
        foreach ($run->checks as $check => $count) {
            $lines[] = str_pad($check, 34).str_pad((string) $count['pass'], 10).str_pad((string) $count['fail'], 10);
        }

        $lines[] = '';
        $lines[] = 'FINDINGS (each reproduced by two re-sends and shrunk by dropping parameters): '.count($run->findings);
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
        foreach ($run->coverage->render() as $line) {
            $lines[] = $line;
        }
        $lines[] = '';
        $lines[] = 'Corpus: '.Config::corpusDir();
        fwrite(STDOUT, implode("\n", $lines)."\n");

        if ($run->findings !== []) {
            $this->fail(count($run->findings).' finding(s) in '.count($groups).' cause group(s), see the summary above');
        }
        $this->addToAssertionCount(1);
    }

    private function sweepCount(): int
    {
        return count(Values::FIELDS) * count(Values::CLASSES) * self::SWEEP_REPEAT;
    }

    private function pairCount(): int
    {
        $dims = count($this->dimensions());

        return intdiv($dims * ($dims - 1), 2);
    }

    /**
     * @return list<string>
     */
    private function dimensions(): array
    {
        return array_merge(Builder::DATA_FIELDS, ['displayOption', 'page']);
    }

    /**
     * @return array{descriptor: array<string, mixed>, tags: array<string, string>}
     */
    private function caseFor(int $n, Randomizer $rng, string $actor = 'anon'): array
    {
        $sweep = $this->sweepCount();
        $pairs = $this->pairCount();

        if ($n <= $sweep) {
            $index = $n - 1;
            $perField = count(Values::CLASSES) * self::SWEEP_REPEAT;
            $field = Values::FIELDS[intdiv($index, $perField)];
            $class = Values::CLASSES[intdiv($index % $perField, self::SWEEP_REPEAT)];

            return $this->getCase(self::$builder->build($rng, [$field => $class]), $actor);
        }
        if ($n <= $sweep + $pairs) {
            $index = $n - $sweep - 1;
            $dims = $this->dimensions();
            $combos = [];
            foreach ($dims as $i => $a) {
                foreach (array_slice($dims, $i + 1) as $b) {
                    $combos[] = [$a, $b];
                }
            }
            [$a, $b] = $combos[$index];
            $plan = [];
            $force = [];
            foreach ([$a, $b] as $field) {
                if ($field === 'displayOption') {
                    $force[$field] = [['displayOption', '1']];
                } elseif ($field === 'page') {
                    $force[$field] = [['page', '2']];
                } else {
                    $plan[$field] = 'good_typical';
                }
            }

            return $this->getCase(self::$builder->build($rng, $plan, $force), $actor);
        }

        return $this->randomCase($rng, $actor);
    }

    /**
     * @return array{descriptor: array<string, mixed>, tags: array<string, string>}
     */
    private function randomCase(Randomizer $rng, string $actor): array
    {
        $roll = $rng->getInt(1, 100);
        $fields = Values::FIELDS;
        $good = static fn (Randomizer $r): string => $r->getInt(1, 100) <= 70 ? 'good_typical' : 'good_edge';
        $bad = static fn (Randomizer $r): string => ['bad_type', 'bad_value', 'hostile'][$r->getInt(0, 2)];

        if ($roll <= 35) {
            $plan = [];
            foreach (array_slice($rng->shuffleArray(Builder::DATA_FIELDS), 0, $rng->getInt(1, 4)) as $field) {
                $plan[$field] = $good($rng);
            }
            if ($rng->getInt(1, 100) <= 15) {
                $plan['page'] = $good($rng);
            }

            return $this->getCase(self::$builder->build($rng, $plan), $actor);
        }
        if ($roll <= 60) {
            $plan = [$fields[$rng->getInt(0, count($fields) - 1)] => $bad($rng)];
            foreach (array_slice($rng->shuffleArray(Builder::DATA_FIELDS), 0, $rng->getInt(0, 3)) as $field) {
                $plan[$field] ??= $good($rng);
            }

            return $this->getCase(self::$builder->build($rng, $plan), $actor);
        }
        if ($roll <= 70) {
            $plan = [];
            foreach (array_slice($rng->shuffleArray(array_values(array_diff($fields, ['searchFileString']))), 0, $rng->getInt(2, 3)) as $field) {
                $plan[$field] = $bad($rng);
            }
            foreach (array_slice($rng->shuffleArray(Builder::DATA_FIELDS), 0, $rng->getInt(0, 2)) as $field) {
                $plan[$field] ??= $good($rng);
            }

            return $this->getCase(self::$builder->build($rng, $plan), $actor);
        }
        if ($roll <= 87 && self::$seeds !== []) {
            $seed = self::$seeds[$rng->getInt(0, count(self::$seeds) - 1)];
            $pairs = self::$builder->anchored(self::$builder->mutate($seed, $rng), $rng);

            return $this->getCase(['pairs' => $pairs, 'tags' => []], $actor);
        }
        $descriptor = self::$meta->plan($rng);
        if ($descriptor !== null) {
            return ['descriptor' => $descriptor, 'tags' => []];
        }

        return $this->getCase(self::$builder->build($rng, [Builder::DATA_FIELDS[$rng->getInt(0, 13)] => 'good_typical']), $actor);
    }

    /**
     * @param  array{pairs: list<array{0: string, 1: string}>, tags: array<string, string>}  $built
     * @return array{descriptor: array<string, mixed>, tags: array<string, string>}
     */
    private function getCase(array $built, string $actor): array
    {
        return ['descriptor' => ['kind' => 'get', 'pairs' => $built['pairs'], 'actor' => $actor], 'tags' => $built['tags']];
    }

    /**
     * Replays stored regressions first; the ones that no longer fail are reported as fixed.
     */
    private function replayRegressions(string $actorKey): void
    {
        $run = Run::get();
        foreach (Corpus::load() as $entry) {
            $descriptor = $entry['descriptor'];
            $needs = ($descriptor['kind'] ?? '') === 'get' ? (string) ($descriptor['actor'] ?? 'anon') : 'anon';
            if ($needs !== $actorKey) {
                continue;
            }
            $run->regressionReport['replayed']++;
            $problems = self::$executor->execute($descriptor);
            $stillFails = false;
            foreach ($problems as $problem) {
                $stillFails = $stillFails || ($problem['check'] === $entry['check'] && $problem['cause'] === $entry['cause']);
            }
            if ($stillFails) {
                self::$triage->report($entry['phase'] === '' ? 'search' : $entry['phase'], 'regression '.basename($entry['file']), $descriptor, $problems);
            } else {
                $run->regressionReport['fixed'][] = basename($entry['file']).' ('.$entry['check'].' | '.$entry['cause'].')';
                if (Config::pruneFixed()) {
                    Corpus::remove($entry['file']);
                }
            }
        }
    }

    /**
     * Phase 3: hidden files and id ranges as the logged-in actor, then random cases as that actor.
     */
    private function authCases(string $key): void
    {
        $run = Run::get();
        $rng = new Randomizer(new Mt19937(Config::seed() + 3000 + strlen($key)));

        foreach (array_slice($run->sampler->hiddenFiles(), 0, 8) as $fileId) {
            foreach (['0', '1'] as $display) {
                $pairs = [['fileSearch', (string) json_encode([(string) $fileId])], ['displayOption', $display]];
                $descriptor = ['kind' => 'get', 'pairs' => $pairs, 'actor' => $key];
                self::$triage->report('auth:'.$key, "hidden file {$fileId} display {$display}", $descriptor, self::$executor->execute($descriptor));
            }
        }

        foreach ($run->sampler->smallFiles() as $i => $fileId) {
            if ($i >= 6) {
                break;
            }
            $ids = array_map(static fn (array $row): int => (int) $row['id'], $run->sampler->records('file', $fileId));
            if ($ids === []) {
                continue;
            }
            sort($ids);
            $low = $ids[0];
            $mid = $ids[intdiv(count($ids), 2)];
            $high = $ids[count($ids) - 1];
            $ranges = [
                [['id_from', (string) $low], ['id_to', (string) $mid]], [['id_from', (string) $mid]], [['id_to', (string) $mid]],
                [['id_from', (string) $high], ['id_to', (string) $low]], [['id_from', '0'], ['id_to', '0']], [['id_from', ''], ['id_to', '']],
                [['id_from', '9223372036854775807']], [['id_from', 'abc']], [['id_to', '-1']], [['id_from', '9223372036854775808']],
                [['id_from[]', '1']], [['id_to', '1e3']],
            ];
            foreach ($ranges as $range) {
                $pairs = array_merge([['fileSearch', (string) json_encode([(string) $fileId])], ['displayOption', '0']], $range);
                $descriptor = ['kind' => 'get', 'pairs' => $pairs, 'actor' => $key];
                self::$triage->report('auth:'.$key, "id range file {$fileId}", $descriptor, self::$executor->execute($descriptor));
            }
        }

        $iterations = Config::authIterations();
        fwrite(STDOUT, "  phase 3 {$key}: {$iterations} random cases\n");
        for ($n = 1; $n <= $iterations; $n++) {
            $caseRng = new Randomizer(new Mt19937(Config::seed() * 7919 + $n + strlen($key) * 100000));
            $case = $this->caseFor($this->sweepCount() + $this->pairCount() + $n, $caseRng, $key);
            if ($case['descriptor']['kind'] !== 'get') {
                continue;
            }
            $problems = self::$executor->execute($case['descriptor']);
            self::$triage->report('auth:'.$key, "{$key} random case {$n}", $case['descriptor'], $problems);
        }
        unset($rng);
    }
}
