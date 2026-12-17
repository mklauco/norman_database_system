<?php

declare(strict_types=1);

namespace Tests\Fuzz;

use PHPUnit\Framework\TestCase;
use Tests\Fuzz\Support\Config;
use Tests\Fuzz\Support\Finding;
use Tests\Fuzz\Support\Susdat\Corpus;
use Tests\Fuzz\Support\Susdat\Executor;
use Tests\Fuzz\Support\Susdat\Plan;
use Tests\Fuzz\Support\Susdat\Report;
use Tests\Fuzz\Support\Susdat\Settings;
use Tests\Fuzz\Support\Susdat\State;
use Tests\Fuzz\Support\Susdat\Triage;

/**
 * Black-box fuzz test of the SUSDAT substance search. Not part of the normal suite: run it only with its own config
 * against a running local app (never against production):
 *
 *   FUZZ_BASE_URL=http://127.0.0.1:8000 vendor/bin/phpunit -c tests/Fuzz/susdat-phpunit.xml
 *   FUZZ_BASE_URL=http://127.0.0.1:8000 vendor/bin/phpunit -c tests/Fuzz/susdat-phpunit.xml --filter SusdatSearchFuzzTest
 *
 * Plain PHPUnit and PHP curl over real HTTP, the Laravel test client is not used. The reference is a read-only PDO
 * connection to the application database (SET default_transaction_read_only = on). Knobs: FUZZ_SEED, FUZZ_ONLY=n
 * (replay case n of phase 1 only), FUZZ_BASE_URL (default http://127.0.0.1:8001), FUZZ_HOST, FUZZ_TIMEOUT,
 * FUZZ_LOG_FILE, FUZZ_DB_*, FUZZ_EXTRA (extra random cases, default 40), FUZZ_PRUNE_FIXED (1 removes regressions
 * that no longer reproduce).
 *
 * The 24 approved cases (see Support\Susdat\Plan) are sent once to every field they apply to. A good request must
 * give the results page with the count and the ids and codes of the SQL reference; a bad request must be sent
 * back to the filter page with a visible red box that names the bad field; a bad page value must give the existing
 * redirect of the page limit middleware. The search has no validation today: those cases are expected to be
 * reported as findings, the oracle is not softened. Rows with equal sort keys have no tiebreak in the application:
 * the page is compared with the reference ordered by the key and then by id, and a difference that is only a tie
 * reordering is its own finding group "unstable_order_on_ties" under the check db_order.
 *
 * Every response also needs: no HTTP 5xx, no new ERROR line in laravel.log during the request, an answer within 30
 * seconds, and a marker sent in a text parameter never shown unescaped. A server that stops answering stops the run
 * and the request that was running is printed. Phases: 1 requests (regressions of the corpus first, then the plan),
 * 2 consistency checks without SQL, 3 summary with the integrity check of the tables.
 */
final class SusdatSearchFuzzTest extends TestCase
{
    private static ?State $state = null;

    private static ?Executor $executor = null;

    private static ?Triage $triage = null;

    /**
     * @var list<array<string, mixed>>
     */
    private static array $plan = [];

    /**
     * @var list<array<string, mixed>>
     */
    private static array $consistency = [];

    public static function setUpBeforeClass(): void
    {
        self::$state = State::get();
        $plan = new Plan(self::$state);
        self::$plan = $plan->build();
        self::$consistency = $plan->consistency();
        self::$executor = new Executor(self::$state);
        self::$triage = new Triage(self::$state, self::$executor);

        fwrite(STDOUT, sprintf(
            "\nSUSDAT search fuzz: seed=%d base=%s host=%s\nReference DB: %s\nPlan: %d cases + %d consistency checks\n",
            Config::seed(),
            Config::baseUrl(),
            Config::host(),
            self::$state->ref->description,
            count(self::$plan),
            count(self::$consistency)
        ));
        foreach (self::$state->notes as $note) {
            fwrite(STDOUT, $note."\n");
        }
    }

    public function test_phase1_requests(): void
    {
        $state = self::$state;
        $only = Config::only();
        if ($only === null) {
            $this->replayRegressions();
        }
        $total = count(self::$plan);
        fwrite(STDOUT, sprintf("Phase 1: %d cases\n", $only === null ? $total : 1));

        foreach (self::$plan as $descriptor) {
            if ($only !== null && $descriptor['n'] !== $only) {
                continue;
            }
            if ($state->aborted !== null) {
                break;
            }
            if (! $state->alive()) {
                $state->abort($descriptor, 'The server does not answer (no TCP connection) before case '.$descriptor['n'].'.');
                break;
            }
            if ($descriptor['n'] % 50 === 0) {
                fwrite(STDOUT, sprintf("  ... case %d of %d (%d requests, %d findings, %.0f s)\n", $descriptor['n'], $total, $state->requests, count($state->findings), microtime(true) - $state->startedAt));
            }
            $problems = self::$executor->execute($descriptor);
            self::$triage->report($descriptor['kind'] === 'lw' ? 'livewire' : 'search', 'case '.$descriptor['n'].' (case #'.$descriptor['case'].', '.$descriptor['field'].': '.$descriptor['label'].')', $descriptor, $problems);
        }
        $this->addToAssertionCount(1);
    }

    public function test_phase2_consistency(): void
    {
        $state = self::$state;
        if (Config::only() !== null) {
            return;
        }
        fwrite(STDOUT, sprintf("Phase 2: %d consistency checks\n", count(self::$consistency)));
        foreach (self::$consistency as $i => $descriptor) {
            if ($state->aborted !== null) {
                break;
            }
            $problems = self::$executor->execute($descriptor);
            self::$triage->report('consistency', 'consistency '.($i + 1).' ('.$descriptor['op'].': '.$descriptor['label'].')', $descriptor, $problems);
        }
        $this->addToAssertionCount(1);
    }

    /**
     * Prints the report and fails when anything was found.
     */
    public function test_summary(): void
    {
        $state = self::$state;
        if (Config::only() === null) {
            $after = $state->oracle->integrity();
            $changed = [];
            foreach ($after as $name => $value) {
                if (($state->integrityBefore[$name] ?? null) !== $value) {
                    $changed[] = $name.': '.($state->integrityBefore[$name] ?? '?').' -> '.$value;
                }
            }
            $state->count('integrity_tables_unchanged', $changed === []);
            if ($changed !== []) {
                $state->findings[] = new Finding('integrity', 'integrity_tables_unchanged', 'tables_changed_during_run', implode('; ', $changed), [], 'end of run', ['(compare the row counts of the susdat tables before and after the run)']);
            }
        }
        $report = Report::render($state);
        fwrite(STDOUT, $report['text']);

        if ($state->aborted !== null) {
            $this->fail('the run was stopped: '.strtok($state->aborted, "\n"));
        }
        if ($state->findings !== []) {
            $this->fail(count($state->findings).' finding(s) in '.$report['groups'].' cause group(s), see the summary above');
        }
        $this->addToAssertionCount(1);
    }

    /**
     * Replays stored regressions first; the ones that no longer fail are reported as fixed.
     */
    private function replayRegressions(): void
    {
        $state = self::$state;
        foreach (Corpus::load() as $entry) {
            $descriptor = $entry['descriptor'];
            if (! isset($descriptor['kind'])) {
                continue;
            }
            if ($state->aborted !== null) {
                return;
            }
            $state->regressionReport['replayed']++;
            $problems = self::$executor->execute($descriptor);
            $stillFails = false;
            foreach ($problems as $problem) {
                $stillFails = $stillFails || ($problem['check'] === $entry['check'] && $problem['cause'] === $entry['cause']);
            }
            if ($stillFails) {
                self::$triage->report($entry['phase'] === '' ? 'search' : $entry['phase'], 'regression '.basename($entry['file']), $descriptor, $problems);
            } else {
                $state->regressionReport['fixed'][] = basename($entry['file']).' ('.$entry['check'].' | '.$entry['cause'].')';
                if (Settings::pruneFixed()) {
                    Corpus::remove($entry['file']);
                }
            }
        }
    }
}
