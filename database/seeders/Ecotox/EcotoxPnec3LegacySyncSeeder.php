<?php

declare(strict_types=1);

namespace Database\Seeders\Ecotox;

use App\Models\Ecotox\EcotoxSubstanceDistinctPnec3;
use Database\Seeders\EmpodatLegacy\Backfill\ReadOnlyGuard;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use RuntimeException;
use Throwable;

/**
 * Copies legacy MariaDB `ecotox.ecotox_pnec3` into PostgreSQL `ecotox_pnec3`:
 * inserts the rows PostgreSQL lacks and updates every column that differs.
 * The legacy connection is locked read-only; PostgreSQL rows that legacy does
 * not have are only counted. Every insert and update is logged in
 * `ecotox_legacy_sync_log` so EcotoxPnec3LegacySyncRestoreSeeder can reverse the run.
 * EcotoxPnec2LegacySyncSeeder runs the same sync for `ecotox_pnec2`, which has the same columns.
 *
 * php artisan db:seed --class='Database\Seeders\Ecotox\EcotoxPnec3LegacySyncSeeder' --force
 */
class EcotoxPnec3LegacySyncSeeder extends Seeder
{
    protected const TABLE = 'ecotox_pnec3';

    protected const LEGACY_TABLE = 'ecotox.ecotox_pnec3';

    private const LOG_TABLE = 'ecotox_legacy_sync_log';

    private const CHUNK = 2000;

    /** Legacy columns copied one to one, in legacy order. */
    private const DATA_COLUMNS = [
        'norman_pnec_id', 'norman_dataset_id', 'data_source_name', 'data_source_link', 'data_source_id',
        'study_title', 'authors', 'year', 'bibliographic_source', 'dossier_available', 'sus_id', 'cas',
        'substance_name', 'country_or_region', 'institution', 'matrix_habitat', 'legal_status',
        'protected_asset', 'pnec_type', 'pnec_type_country', 'monitoring_frequency',
        'concentration_specification', 'taxonomic_group', 'scientific_name', 'endpoint',
        'effect_measurement', 'duration', 'exposure_regime', 'measured_or_nominal', 'test_item', 'purity',
        'AF', 'justification', 'derivation_method', 'value', 'ecotox_id', 'remarks', 'reliability_study',
        'reliability_score', 'institution_study', 'vote', 'regulatory_context', 'concentration_qualifier',
        'concentration_value', 'link_directive', 'date', 'use_study', 'editor', 'color_tx',
        'publication_year', 'pnec_quality_class', 'cca_remark', 'application_domain', 'ad_evaluation_system',
    ];

    private const INT_COLUMNS = ['sus_id', 'reliability_study', 'editor', 'color_tx', 'publication_year'];

    private const DATE_COLUMN = 'date';

    /** @var array<string, string> lower-case legacy column name => canonical name */
    private array $canonical = [];

    /** @var array<int|string, int> SusDat code => susdat_substances.id */
    private array $substanceMap = [];

    public function run(): void
    {
        if (class_exists(\Laravel\Telescope\Telescope::class)) {
            \Laravel\Telescope\Telescope::stopRecording();
        }
        if (app()->bound('debugbar')) {
            app('debugbar')->disable();
        }
        DB::disableQueryLog();
        DB::connection('legacy_empodat')->disableQueryLog();
        $this->raiseMemoryLimit();

        $startedAt = microtime(true);
        $legacy = DB::connection('legacy_empodat');
        $pg = DB::connection();

        $this->say(ReadOnlyGuard::lock($legacy));

        try {
            $legacyCount = (int) $legacy->table(static::LEGACY_TABLE)->count();
        } catch (Throwable $e) {
            throw new RuntimeException(
                'Cannot read legacy table '.static::LEGACY_TABLE.': the legacy user in .env cannot read database `ecotox`. Nothing was written. ('.$e->getMessage().')',
                0,
                $e,
            );
        }

        $runId = (string) Str::uuid();
        $runAt = now()->format('Y-m-d H:i:s');
        $pgBefore = (int) $pg->table(static::TABLE)->count();
        $this->say(sprintf('run_id=%s table=%s legacy rows=%d postgres rows=%d', $runId, static::TABLE, $legacyCount, $pgBefore));

        foreach (self::DATA_COLUMNS as $column) {
            $this->canonical[strtolower($column)] = $column;
        }
        $this->loadSubstanceMap();
        $this->alignIdSequence();

        $compared = array_merge(self::DATA_COLUMNS, ['substance_id']);
        $pgSelect = array_merge($compared, ['created_at', 'updated_at']);
        $writeColumns = array_merge($compared, ['created_at', 'updated_at']);
        $updateColumns = array_values(array_diff($writeColumns, ['norman_pnec_id']));
        $upsertBatch = max(1, intdiv(60000, count($writeColumns)));

        $inserted = 0;
        $updated = 0;
        $unchanged = 0;
        $foundInPostgres = 0;
        $withoutSubstance = 0;
        $withoutSubstanceSample = [];
        $columnChanges = [];
        $chunks = 0;
        $last = '';
        $legacyColumns = array_values(array_unique(array_map('strtolower', self::DATA_COLUMNS)));

        while (true) {
            $rows = $legacy->table(static::LEGACY_TABLE)
                ->select($legacyColumns)
                ->where('norman_pnec_id', '>', $last)
                ->orderBy('norman_pnec_id')
                ->limit(self::CHUNK)
                ->get();
            if ($rows->isEmpty()) {
                break;
            }

            $legacyRows = [];
            foreach ($rows as $row) {
                $legacyRows[(string) $row->norman_pnec_id] = $this->normaliseLegacyRow((array) $row);
            }
            $last = (string) array_key_last($legacyRows);

            $existing = [];
            foreach ($pg->table(static::TABLE)->select($pgSelect)->whereIn('norman_pnec_id', array_keys($legacyRows))->get() as $pgRow) {
                $existing[(string) $pgRow->norman_pnec_id] = (array) $pgRow;
            }
            $foundInPostgres += count($existing);

            $upserts = [];
            $logs = [];
            foreach ($legacyRows as $key => $values) {
                $code = $values['sus_id'] === null ? null : str_pad((string) $values['sus_id'], 8, '0', STR_PAD_LEFT);
                $values['substance_id'] = $code === null ? null : ($this->substanceMap[$code] ?? null);
                if ($values['substance_id'] === null) {
                    $withoutSubstance++;
                    if (count($withoutSubstanceSample) < 20) {
                        $withoutSubstanceSample[] = ($code ?? 'NULL').' ('.$key.')';
                    }
                }
                $legacyCreated = $this->createdAtFromDate($values[self::DATE_COLUMN]);

                if (! isset($existing[$key])) {
                    $upserts[] = $values + ['created_at' => $legacyCreated ?? $runAt, 'updated_at' => $runAt];
                    $logs[] = $this->logRow($runId, $runAt, $key, 'insert', null);
                    $inserted++;

                    continue;
                }

                $current = $existing[$key];
                $before = [];
                foreach ($compared as $column) {
                    if ($this->normalisePostgres($column, $current[$column] ?? null) !== $values[$column]) {
                        $before[$column] = $current[$column] ?? null;
                    }
                }
                $currentCreated = $current['created_at'] === null ? null : (string) $current['created_at'];
                $newCreated = $currentCreated;
                if ($legacyCreated !== null && ($currentCreated === null || substr($currentCreated, 0, 19) !== $legacyCreated)) {
                    $before['created_at'] = $currentCreated;
                    $newCreated = $legacyCreated;
                }

                if ($before === []) {
                    $unchanged++;

                    continue;
                }

                foreach (array_keys($before) as $column) {
                    $columnChanges[$column] = ($columnChanges[$column] ?? 0) + 1;
                }
                $written = $values + ['created_at' => $newCreated, 'updated_at' => $runAt];
                $upserts[] = $written;
                $logs[] = $this->logRow($runId, $runAt, $key, 'update', $this->rawBefore($current, $written));
                $updated++;
            }

            if ($upserts !== []) {
                $pg->transaction(function () use ($pg, $upserts, $logs, $upsertBatch, $updateColumns): void {
                    foreach (array_chunk($upserts, $upsertBatch) as $batch) {
                        $pg->table(static::TABLE)->upsert($batch, ['norman_pnec_id'], $updateColumns);
                    }
                    foreach (array_chunk($logs, 1000) as $batch) {
                        $pg->table(self::LOG_TABLE)->insert($batch);
                    }
                });
            }

            $chunks++;
            if ($chunks % 50 === 0) {
                $this->say(sprintf('chunk %d: inserted=%d updated=%d unchanged=%d last=%s', $chunks, $inserted, $updated, $unchanged, $last));
            }
            unset($rows, $legacyRows, $existing, $upserts, $logs);
            usleep(50000);
        }

        $postgresOnly = $pgBefore - $foundInPostgres;

        $distinctSummary = $this->refreshSubstanceDistinct();

        arsort($columnChanges);
        $this->say('');
        $this->say('=== Summary ===');
        $this->say('run_id:                  '.$runId);
        $this->say('table:                   '.static::TABLE);
        $this->say('legacy rows:             '.$legacyCount);
        $this->say('inserted:                '.$inserted);
        $this->say('updated:                 '.$updated);
        foreach ($columnChanges as $column => $count) {
            $this->say(sprintf('  changed %-28s %d', $column, $count));
        }
        $this->say('unchanged:               '.$unchanged);
        $this->say('rows without substance:  '.$withoutSubstance);
        if ($withoutSubstanceSample !== []) {
            $this->say('  first 20: '.implode(', ', $withoutSubstanceSample));
        }
        $this->say('postgres-only rows:      '.$postgresOnly.' (left untouched)');
        if ($distinctSummary !== null) {
            $this->say($distinctSummary);
        }
        $this->say('duration:                '.round(microtime(true) - $startedAt, 1).' s');
    }

    /**
     * Brings `ecotox_pnec3_substance_distinct` in line with the synced rows.
     *
     * @return string|null the summary line, or null for a table without a distinct table
     */
    protected function refreshSubstanceDistinct(): ?string
    {
        $pg = DB::connection();
        $before = (int) $pg->table('ecotox_pnec3_substance_distinct')->count();
        $this->say('Refreshing ecotox_pnec3_substance_distinct ...');
        $added = EcotoxSubstanceDistinctPnec3::syncNewSubstances();
        $refreshed = EcotoxSubstanceDistinctPnec3::refreshRecordCounts();
        $removed = EcotoxSubstanceDistinctPnec3::removeSubstancesWithoutRecords();
        $after = (int) $pg->table('ecotox_pnec3_substance_distinct')->count();

        return sprintf('distinct table:          %d -> %d (added %d, counts refreshed %d, removed %d)', $before, $after, $added, $refreshed, $removed);
    }

    /**
     * @param  array<string, mixed>  $row
     * @return array<string, int|string|null>
     */
    private function normaliseLegacyRow(array $row): array
    {
        $values = [];
        foreach ($row as $name => $value) {
            $column = $this->canonical[strtolower((string) $name)];
            $values[$column] = $this->normalise($column, $value);
        }

        return $values;
    }

    private function normalisePostgres(string $column, mixed $value): int|string|null
    {
        return $this->normalise($column, $value);
    }

    /**
     * Brings a value to the PostgreSQL column type on both sides, so they compare equal
     * when they mean the same: empty text is NULL, an invalid or zero date is NULL.
     */
    private function normalise(string $column, mixed $value): int|string|null
    {
        if ($value === null) {
            return null;
        }
        if ($column === 'substance_id') {
            return (int) $value;
        }
        if (in_array($column, self::INT_COLUMNS, true)) {
            return is_numeric($value) ? (int) $value : null;
        }
        if ($column === self::DATE_COLUMN) {
            if (preg_match('/^(\d{4})-(\d{2})-(\d{2})/', (string) $value, $m) === 1 && checkdate((int) $m[2], (int) $m[3], (int) $m[1])) {
                return $m[1].'-'.$m[2].'-'.$m[3];
            }

            return null;
        }
        $text = (string) $value;

        return $text === '' ? null : $text;
    }

    /**
     * Old values of every column the upsert really changes, compared raw (so '' to NULL counts),
     * which lets the restore seeder put the row back exactly.
     *
     * @param  array<string, mixed>  $current
     * @param  array<string, mixed>  $written
     * @return array<string, mixed>
     */
    private function rawBefore(array $current, array $written): array
    {
        $before = [];
        foreach ($written as $column => $value) {
            if ($column === 'norman_pnec_id') {
                continue;
            }
            $old = $current[$column] ?? null;
            $oldText = $old === null ? null : (string) $old;
            $newText = $value === null ? null : (string) $value;
            if ($column === 'created_at' || $column === 'updated_at') {
                $oldText = $oldText === null ? null : substr($oldText, 0, 19);
                $newText = $newText === null ? null : substr($newText, 0, 19);
            }
            if ($oldText !== $newText) {
                $before[$column] = $old;
            }
        }

        return $before;
    }

    private function createdAtFromDate(int|string|null $date): ?string
    {
        return $date === null ? null : $date.' 00:00:00';
    }

    /**
     * @param  array<string, mixed>|null  $before
     * @return array<string, mixed>
     */
    private function logRow(string $runId, string $runAt, string $key, string $action, ?array $before): array
    {
        return [
            'run_id' => $runId,
            'table_name' => static::TABLE,
            'record_key' => $key,
            'action' => $action,
            'before' => $before === null ? null : json_encode($before, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR),
            'created_at' => $runAt,
        ];
    }

    /**
     * Maps each SusDat code to its substance id. A code held by more than one substance
     * is ambiguous: it is left out, so its rows stay without substance and are reported.
     */
    private function loadSubstanceMap(): void
    {
        $ambiguous = [];
        foreach (DB::table('susdat_substances')->select(['id', 'code'])->orderBy('id')->cursor() as $substance) {
            if ($substance->code === null) {
                continue;
            }
            $code = (string) $substance->code;
            if (isset($this->substanceMap[$code])) {
                $ambiguous[$code] = true;
            }
            $this->substanceMap[$code] = (int) $substance->id;
        }
        foreach (array_keys($ambiguous) as $code) {
            unset($this->substanceMap[$code]);
        }
        $this->say(sprintf('susdat codes loaded: %d (ambiguous codes left out: %s)', count($this->substanceMap), $ambiguous === [] ? 'none' : implode(', ', array_keys($ambiguous))));
    }

    /**
     * Moves the id sequence past MAX(id), so inserted rows never collide with ids an older import wrote explicitly.
     * An empty table starts at id 1.
     */
    private function alignIdSequence(): void
    {
        DB::statement("SELECT setval(pg_get_serial_sequence('".static::TABLE."', 'id'), (SELECT COALESCE(MAX(id), 0) + 1 FROM ".static::TABLE.'), false)');
    }

    private function raiseMemoryLimit(): void
    {
        $limit = trim((string) ini_get('memory_limit'));
        if ($limit === '-1') {
            return;
        }
        $bytes = (int) $limit;
        $bytes *= match (strtolower(substr($limit, -1))) {
            'g' => 1024 ** 3,
            'm' => 1024 ** 2,
            'k' => 1024,
            default => 1,
        };
        if ($bytes < 1024 ** 3) {
            ini_set('memory_limit', '1024M');
        }
    }

    private function say(string $message): void
    {
        $this->command?->info($message);
    }
}
