<?php

declare(strict_types=1);

namespace Tests\Fuzz\Support;

use RuntimeException;

/**
 * State shared by all phases of one fuzz run: connections, pools, counters and findings.
 */
final class Run
{
    private static ?self $instance = null;

    public Reference $ref;

    public Sampler $sampler;

    public Pools $pools;

    public Values $values;

    public LogTail $log;

    public Coverage $coverage;

    /**
     * @var array<string, array{pass: int, fail: int}>
     */
    public array $checks = [];

    /**
     * @var list<Finding>
     */
    public array $findings = [];

    /**
     * @var list<string>
     */
    public array $flaky = [];

    /**
     * @var list<string>
     */
    public array $notes = [];

    /**
     * @var list<string>
     */
    public array $notCovered = [];

    /**
     * @var array<string, true>
     */
    private array $seenKeys = [];

    public bool $counting = true;

    /**
     * @var array<string, array{actor: Actor, session: Session}>
     */
    public array $auth = [];

    /**
     * @var array<string, int>
     */
    public array $causeHits = [];

    public int $referenceSkipped = 0;

    public int $requests = 0;

    public float $startedAt;

    /**
     * @var array<string, mixed>
     */
    public array $regressionReport = ['replayed' => 0, 'fixed' => []];

    public static function get(): self
    {
        return self::$instance ??= new self;
    }

    private function __construct()
    {
        $this->startedAt = microtime(true);
        $this->ref = new Reference;
        $this->sampler = new Sampler($this->ref, Config::seed());
        $this->log = new LogTail(Config::logFile());
        $this->coverage = new Coverage;

        $filter = Session::make()->get('/empodat/search/filter');
        if ($filter->status !== 200) {
            throw new RuntimeException('The filter page is not reachable at '.Config::baseUrl().' (HTTP '.$filter->status.' '.$filter->error.'). Start the app first.');
        }
        $this->pools = $this->sampler->buildPools($filter->body);
        foreach (Spec::LIST_FIELDS as $field) {
            if ($this->pools->ids($field) === []) {
                throw new RuntimeException("The filter form offers no ids for {$field}: the fuzz test is out of date with the form.");
            }
        }
        $this->values = new Values($this->pools, $this->sampler);

        $this->preflight();
    }

    private function preflight(): void
    {
        if (! $this->ref->hasQueryLogColumn('ip_address')) {
            $this->notes[] = 'PREFLIGHT: query_logs has no column ip_address, so the pending query_logs migration has not been run on this database. Every search will log an ERROR, results pages may show an error box, and the displayOption=1 count shows "Query not found". These show up as findings caused by that missing migration, not by the search itself.';
        }
        if (! $this->log->available()) {
            $this->notes[] = 'PREFLIGHT: the log file '.Config::logFile().' is not readable, the laravel.log check cannot run (set FUZZ_LOG_FILE).';
            $this->notCovered[] = 'laravel.log check (log file not readable)';
        }
        if ($this->sampler->smallFiles() === [] && $this->sampler->rareSubstances() === []) {
            throw new RuntimeException('No small anchors (files or substances with few records) found; searches would be too heavy.');
        }
    }

    public function count(string $check, bool $ok): void
    {
        if (! $this->counting) {
            return;
        }
        $this->checks[$check] ??= ['pass' => 0, 'fail' => 0];
        $this->checks[$check][$ok ? 'pass' : 'fail']++;
    }

    public function addFinding(Finding $finding): bool
    {
        $key = $finding->phase.'|'.$finding->key().'|'.md5(json_encode($finding->descriptor, JSON_PARTIAL_OUTPUT_ON_ERROR | JSON_INVALID_UTF8_SUBSTITUTE) ?: '');
        if (isset($this->seenKeys[$key])) {
            return false;
        }
        $this->seenKeys[$key] = true;
        $this->findings[] = $finding;
        Corpus::save($finding);

        return true;
    }
}
