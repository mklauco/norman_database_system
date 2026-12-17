<?php

declare(strict_types=1);

namespace Tests\Fuzz\Support\Susdat;

use RuntimeException;
use Tests\Fuzz\Support\Config;
use Tests\Fuzz\Support\Finding;
use Tests\Fuzz\Support\LogTail;
use Tests\Fuzz\Support\Reference;

/**
 * State shared by all phases of one SUSDAT fuzz run: connections, counters, findings and coverage.
 */
final class State
{
    private static ?self $instance = null;

    public Reference $ref;

    public SqlOracle $oracle;

    public LogTail $log;

    /**
     * @var array<string, mixed>
     */
    public array $facts = [];

    /**
     * @var array<string, string>
     */
    public array $integrityBefore = [];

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
     * @var array<string, int>
     */
    public array $causeHits = [];

    /**
     * @var array<string, array<int, int>>
     */
    public array $coverage = [];

    /**
     * @var array<string, mixed>
     */
    public array $regressionReport = ['replayed' => 0, 'fixed' => []];

    public bool $counting = true;

    public int $requests = 0;

    public int $referenceSkipped = 0;

    public float $startedAt;

    public ?string $aborted = null;

    /**
     * @var array<string, true>
     */
    private array $seenKeys = [];

    public static function get(): self
    {
        return self::$instance ??= new self;
    }

    private function __construct()
    {
        $this->startedAt = microtime(true);
        $this->ref = new Reference;
        $this->oracle = new SqlOracle($this->ref);
        $this->log = new LogTail(Config::logFile());

        $filter = Http::make()->get(Settings::PATH_FILTER);
        if ($filter->status !== 200) {
            throw new RuntimeException('The SUSDAT filter page is not reachable at '.Config::baseUrl().Settings::PATH_FILTER.' (HTTP '.$filter->status.' '.$filter->error.'). Start the app first.');
        }
        $this->oracle->assertFlatCategories();
        $this->facts = $this->oracle->facts();
        $this->integrityBefore = $this->oracle->integrity();
        if (! $this->log->available()) {
            $this->notes[] = 'PREFLIGHT: the log file '.Config::logFile().' is not readable, the laravel.log check cannot run (set FUZZ_LOG_FILE).';
            $this->notCovered[] = 'laravel.log check (log file not readable)';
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

    /**
     * @param  array<string, mixed>  $descriptor
     */
    public function cover(array $descriptor): void
    {
        if (! $this->counting) {
            return;
        }
        $case = (int) ($descriptor['case'] ?? 0);
        $field = (string) ($descriptor['field'] ?? '');
        if ($case > 0 && $field !== '') {
            $this->coverage[$field][$case] = ($this->coverage[$field][$case] ?? 0) + 1;
        }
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

    /**
     * A plain TCP connect to the server of FUZZ_BASE_URL.
     */
    public function alive(): bool
    {
        $parts = parse_url(Config::baseUrl());
        $host = (string) ($parts['host'] ?? '127.0.0.1');
        $port = (int) ($parts['port'] ?? (($parts['scheme'] ?? 'http') === 'https' ? 443 : 80));
        $socket = @fsockopen($host, $port, $errno, $error, 3.0);
        if ($socket === false) {
            return false;
        }
        fclose($socket);

        return true;
    }

    /**
     * Stops the run: the server does not answer. Keeps the request that was running.
     *
     * @param  array<string, mixed>  $descriptor
     */
    public function abort(array $descriptor, string $why): void
    {
        if ($this->aborted !== null) {
            return;
        }
        $this->aborted = $why."\nRequest that was running (case ".($descriptor['case'] ?? '?').', '.($descriptor['field'] ?? '?').', '.($descriptor['label'] ?? '?')."):\n  ".implode("\n  ", Replay::lines($descriptor));
    }

    /**
     * @return array{check: string, cause: string, detail: string}
     */
    public static function problem(string $check, string $cause, string $detail): array
    {
        return ['check' => $check, 'cause' => $cause, 'detail' => $detail];
    }
}
