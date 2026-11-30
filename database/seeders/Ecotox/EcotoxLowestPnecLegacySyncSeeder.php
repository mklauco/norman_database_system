<?php

declare(strict_types=1);

namespace Database\Seeders\Ecotox;

use Database\Seeders\EmpodatLegacy\Backfill\ReadOnlyGuard;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use RuntimeException;
use Throwable;

/**
 * Copies the legacy MariaDB lowest PNEC tables into PostgreSQL `ecotox_lowest_pnec`.
 * Values and flags come from `ecotox.lowestpnec_v_round`, only the dates from
 * `ecotox.lowestpnec_v_date`. Rows PostgreSQL lacks are inserted, rows that differ are
 * updated, and rows hidden earlier by soft delete that legacy has are shown again.
 * PostgreSQL rows that legacy does not have are hidden by soft delete (`deleted_at`),
 * never deleted, and their values are not touched.
 * The legacy connection is locked read-only. Every insert, update and hide is logged in
 * `ecotox_legacy_sync_log` so EcotoxLowestPnecLegacySyncRestoreSeeder can reverse the run.
 * The single flag `lowest_exp_pred` and `created_at` of existing rows are never written.
 *
 * php artisan db:seed --class='Database\Seeders\Ecotox\EcotoxLowestPnecLegacySyncSeeder' --force
 */
class EcotoxLowestPnecLegacySyncSeeder extends Seeder
{
    private const TABLE = 'ecotox_lowest_pnec';

    private const LEGACY_ROUND = 'ecotox.lowestpnec_v_round';

    private const LEGACY_DATE = 'ecotox.lowestpnec_v_date';

    private const LOG_TABLE = 'ecotox_legacy_sync_log';

    private const CHUNK = 2000;

    private const COLUMN_COUNT = 13;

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
            $legacyCount = (int) $legacy->table(self::LEGACY_ROUND)->count();
            $legacyDateCount = (int) $legacy->table(self::LEGACY_DATE)->count();
        } catch (Throwable $e) {
            throw new RuntimeException(
                'Cannot read legacy table '.self::LEGACY_ROUND.': the legacy user in .env cannot read database `ecotox`. Nothing was written. ('.$e->getMessage().')',
                0,
                $e,
            );
        }

        $runId = (string) Str::uuid();
        $runAt = now()->format('Y-m-d H:i:s');
        $pgBefore = (int) $pg->table(self::TABLE)->count();
        $this->say(sprintf('run_id=%s table=%s legacy rows=%d legacy date rows=%d postgres rows=%d', $runId, self::TABLE, $legacyCount, $legacyDateCount, $pgBefore));

        $this->loadSubstanceMap();
        $this->alignIdSequence();

        $valueColumns = $this->numbered('lowest_pnec_value_');
        $flagColumns = $this->numbered('lowest_exp_pred_');
        $dateColumns = $this->numbered('lowest_date_');

        $compared = array_merge(['substance_id'], $valueColumns, $flagColumns, $dateColumns, ['deleted_at']);
        $pgSelect = array_merge(['sus_id'], $compared, ['lowest_exp_pred', 'created_at', 'updated_at']);
        $writeColumns = array_merge(['sus_id'], $compared, ['lowest_exp_pred', 'created_at', 'updated_at']);
        $updateColumns = array_values(array_diff($writeColumns, ['sus_id', 'created_at', 'lowest_exp_pred']));
        $upsertBatch = max(1, intdiv(60000, count($writeColumns)));

        $legacySelect = array_merge(['r.sus_id'], array_map(fn (string $c): string => 'r.'.$c, array_merge($valueColumns, $flagColumns)), array_map(fn (string $c): string => 'd.'.$c, $dateColumns), ['d.sus_id as date_sus_id']);

        $inserted = 0;
        $updated = 0;
        $unchanged = 0;
        $shownAgain = 0;
        $withoutDateRow = 0;
        $withoutSubstance = 0;
        $withoutSubstanceSample = [];
        $columnChanges = [];
        $legacyKeys = [];
        $chunks = 0;
        $last = 0;

        while (true) {
            $rows = $legacy->table(self::LEGACY_ROUND.' as r')
                ->leftJoin(self::LEGACY_DATE.' as d', 'd.sus_id', '=', 'r.sus_id')
                ->select($legacySelect)
                ->where('r.sus_id', '>', $last)
                ->orderBy('r.sus_id')
                ->limit(self::CHUNK)
                ->get();
            if ($rows->isEmpty()) {
                break;
            }

            $legacyRows = [];
            foreach ($rows as $row) {
                $raw = (array) $row;
                if ($raw['date_sus_id'] === null) {
                    $withoutDateRow++;
                }
                $legacyRows[(int) $raw['sus_id']] = $this->normaliseLegacyRow($raw, $valueColumns, $flagColumns, $dateColumns);
            }
            $last = (int) array_key_last($legacyRows);

            $existing = [];
            foreach ($pg->table(self::TABLE)->select($pgSelect)->whereIn('sus_id', array_keys($legacyRows))->get() as $pgRow) {
                $existing[(int) $pgRow->sus_id] = (array) $pgRow;
            }

            $upserts = [];
            $logs = [];
            foreach ($legacyRows as $key => $values) {
                $legacyKeys[$key] = true;
                $code = str_pad((string) $key, 8, '0', STR_PAD_LEFT);
                $values['substance_id'] = $this->substanceMap[$code] ?? null;
                if ($values['substance_id'] === null) {
                    $withoutSubstance++;
                    if (count($withoutSubstanceSample) < 20) {
                        $withoutSubstanceSample[] = $code;
                    }
                }
                $values['sus_id'] = $key;
                $values['deleted_at'] = null;

                if (! isset($existing[$key])) {
                    $upserts[] = $this->ordered($values + ['lowest_exp_pred' => 0, 'created_at' => $runAt, 'updated_at' => $runAt], $writeColumns);
                    $logs[] = $this->logRow($runId, $runAt, (string) $key, 'insert', null);
                    $inserted++;

                    continue;
                }

                $current = $existing[$key];
                $changed = [];
                foreach ($compared as $column) {
                    if ($this->normalisePostgres($column, $current[$column] ?? null) !== $values[$column]) {
                        $changed[] = $column;
                    }
                }

                if ($changed === []) {
                    $unchanged++;

                    continue;
                }

                foreach ($changed as $column) {
                    $columnChanges[$column] = ($columnChanges[$column] ?? 0) + 1;
                }
                if ($current['deleted_at'] !== null) {
                    $shownAgain++;
                }
                $written = $values + ['lowest_exp_pred' => $current['lowest_exp_pred'], 'created_at' => $current['created_at'], 'updated_at' => $runAt];
                $upserts[] = $this->ordered($written, $writeColumns);
                $logs[] = $this->logRow($runId, $runAt, (string) $key, 'update', $this->rawBefore($current, $changed, $runAt));
                $updated++;
            }

            if ($upserts !== []) {
                $pg->transaction(function () use ($pg, $upserts, $logs, $upsertBatch, $updateColumns): void {
                    foreach (array_chunk($upserts, $upsertBatch) as $batch) {
                        $pg->table(self::TABLE)->upsert($batch, ['sus_id'], $updateColumns);
                    }
                    foreach (array_chunk($logs, 1000) as $batch) {
                        $pg->table(self::LOG_TABLE)->insert($batch);
                    }
                });
            }

            $chunks++;
            if ($chunks % 50 === 0) {
                $this->say(sprintf('chunk %d: inserted=%d updated=%d unchanged=%d last=%d', $chunks, $inserted, $updated, $unchanged, $last));
            }
            unset($rows, $legacyRows, $existing, $upserts, $logs);
            usleep(50000);
        }

        $hidden = 0;
        $hiddenSample = [];
        $alreadyHidden = 0;
        $lastKey = 0;
        while (true) {
            $rows = $pg->table(self::TABLE)
                ->select(['sus_id', 'deleted_at', 'updated_at'])
                ->where('sus_id', '>', $lastKey)
                ->orderBy('sus_id')
                ->limit(self::CHUNK)
                ->get();
            if ($rows->isEmpty()) {
                break;
            }
            $lastKey = (int) $rows->last()->sus_id;

            $hideKeys = [];
            $logs = [];
            foreach ($rows as $row) {
                $key = (int) $row->sus_id;
                if (isset($legacyKeys[$key])) {
                    continue;
                }
                if ($row->deleted_at !== null) {
                    $alreadyHidden++;

                    continue;
                }
                $hideKeys[] = $key;
                $logs[] = $this->logRow($runId, $runAt, (string) $key, 'hide', ['deleted_at' => null, 'updated_at' => $row->updated_at]);
                if (count($hiddenSample) < 20) {
                    $hiddenSample[] = $key;
                }
            }

            if ($hideKeys !== []) {
                $pg->transaction(function () use ($pg, $hideKeys, $logs, $runAt): void {
                    $pg->table(self::TABLE)->whereIn('sus_id', $hideKeys)->update(['deleted_at' => $runAt, 'updated_at' => $runAt]);
                    $pg->table(self::LOG_TABLE)->insert($logs);
                });
                $hidden += count($hideKeys);
            }
            unset($rows, $hideKeys, $logs);
        }

        arsort($columnChanges);
        $this->say('');
        $this->say('=== Summary ===');
        $this->say('run_id:                  '.$runId);
        $this->say('table:                   '.self::TABLE);
        $this->say('legacy rows (round):     '.$legacyCount);
        $this->say('legacy date rows:        '.$legacyDateCount);
        $this->say('round rows without date row: '.$withoutDateRow);
        $this->say('inserted:                '.$inserted);
        $this->say('updated:                 '.$updated);
        foreach ($columnChanges as $column => $count) {
            $this->say(sprintf('  changed %-28s %d', $column, $count));
        }
        $this->say('unchanged:               '.$unchanged);
        $this->say('shown again:             '.$shownAgain);
        $this->say('hidden now:              '.$hidden);
        if ($hiddenSample !== []) {
            $this->say('  first 20 sus_id: '.implode(', ', $hiddenSample));
        }
        $this->say('already hidden:          '.$alreadyHidden.' (left untouched)');
        $this->say('rows without substance:  '.$withoutSubstance);
        if ($withoutSubstanceSample !== []) {
            $this->say('  first 20: '.implode(', ', $withoutSubstanceSample));
        }
        $this->say('duration:                '.round(microtime(true) - $startedAt, 1).' s');
    }

    /**
     * @return array<int, string> column names prefix1 .. prefix13
     */
    private function numbered(string $prefix): array
    {
        $columns = [];
        for ($number = 1; $number <= self::COLUMN_COUNT; $number++) {
            $columns[] = $prefix.$number;
        }

        return $columns;
    }

    /**
     * @param  array<string, mixed>  $values
     * @param  array<int, string>  $columns
     * @return array<string, mixed>
     */
    private function ordered(array $values, array $columns): array
    {
        $ordered = [];
        foreach ($columns as $column) {
            $ordered[$column] = $values[$column];
        }

        return $ordered;
    }

    /**
     * @param  array<string, mixed>  $row
     * @param  array<int, string>  $valueColumns
     * @param  array<int, string>  $flagColumns
     * @param  array<int, string>  $dateColumns
     * @return array<string, mixed>
     */
    private function normaliseLegacyRow(array $row, array $valueColumns, array $flagColumns, array $dateColumns): array
    {
        $values = [];
        foreach (array_merge($valueColumns, $flagColumns, $dateColumns) as $column) {
            $values[$column] = $this->normalise($column, $row[$column] ?? null);
        }

        return $values;
    }

    private function normalisePostgres(string $column, mixed $value): int|float|string|null
    {
        return $this->normalise($column, $value);
    }

    /**
     * Brings a value to the PostgreSQL column type on both sides, so they compare equal
     * when they mean the same: values are floats, flags and ids are integers, an empty,
     * invalid or zero date is NULL.
     */
    private function normalise(string $column, mixed $value): int|float|string|null
    {
        if ($value === null) {
            return null;
        }
        if ($column === 'substance_id' || str_starts_with($column, 'lowest_exp_pred_')) {
            return (int) $value;
        }
        if (str_starts_with($column, 'lowest_pnec_value_')) {
            return (float) $value;
        }
        if (str_starts_with($column, 'lowest_date_') || $column === 'deleted_at') {
            if (preg_match('/^(\d{4})-(\d{2})-(\d{2})/', (string) $value, $m) !== 1) {
                return null;
            }
            if ($column === 'deleted_at') {
                return substr((string) $value, 0, 19);
            }
            if (! checkdate((int) $m[2], (int) $m[3], (int) $m[1]) || preg_match('/^\d{4}-\d{2}-\d{2} \d{2}:\d{2}:\d{2}/', (string) $value) !== 1) {
                return null;
            }

            return substr((string) $value, 0, 19);
        }

        return (string) $value;
    }

    /**
     * Old raw values of every column the upsert really changes (and `updated_at`),
     * which lets the restore seeder put the row back exactly.
     *
     * @param  array<string, mixed>  $current
     * @param  array<int, string>  $changed
     * @return array<string, mixed>
     */
    private function rawBefore(array $current, array $changed, string $runAt): array
    {
        $before = [];
        foreach ($changed as $column) {
            $before[$column] = $current[$column] ?? null;
        }
        $oldUpdatedAt = $current['updated_at'] ?? null;
        if ($oldUpdatedAt === null || substr((string) $oldUpdatedAt, 0, 19) !== $runAt) {
            $before['updated_at'] = $oldUpdatedAt;
        }

        return $before;
    }

    /**
     * @param  array<string, mixed>|null  $before
     * @return array<string, mixed>
     */
    private function logRow(string $runId, string $runAt, string $key, string $action, ?array $before): array
    {
        return [
            'run_id' => $runId,
            'table_name' => self::TABLE,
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
        DB::statement("SELECT setval(pg_get_serial_sequence('".self::TABLE."', 'id'), (SELECT COALESCE(MAX(id), 0) + 1 FROM ".self::TABLE.'), false)');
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
