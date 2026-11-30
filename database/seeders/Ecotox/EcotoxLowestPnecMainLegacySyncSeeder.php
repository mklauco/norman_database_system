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
 * Copies the legacy MariaDB Lowest PNEC provenance into PostgreSQL `ecotox_lowestpnec_main`,
 * one row per `lowest_id`. The history table `ecotox.ecotox_lowestpnec` holds every row;
 * `ecotox.lowestpnec` holds the current picks the legacy pages read and is joined on `lowest_id`.
 *
 * Column rule: a row that is in `lowestpnec` takes every column from `lowestpnec`, including
 * `lowest_sum_vote` and `sus_id_origin`, EXCEPT `lowest_AF`, which always comes from
 * `ecotox_lowestpnec`: the legacy code writes the same AF text into both tables, and only
 * the integer column of `lowestpnec` turns "n.r." into 0 and "2.5" into 3. A row that is only
 * in `ecotox_lowestpnec` takes every column from it, and `lowest_sum_vote` and `sus_id_origin`
 * are NULL. `substance_id` comes from the SusDat code of `sus_id` (NULL when missing or ambiguous).
 *
 * Rows PostgreSQL lacks are inserted, rows that differ are updated, and rows hidden earlier by
 * soft delete that legacy has are shown again. PostgreSQL rows whose `lowest_id` legacy
 * `ecotox_lowestpnec` does not have are hidden by soft delete (`deleted_at`), never deleted, and
 * their values are not touched. The legacy connection is locked read-only. Every insert, update
 * and hide is logged in `ecotox_legacy_sync_log` so EcotoxLowestPnecMainLegacySyncRestoreSeeder
 * can reverse the run. `created_at` of existing rows is never written.
 *
 * php artisan db:seed --class='Database\Seeders\Ecotox\EcotoxLowestPnecMainLegacySyncSeeder' --force
 */
class EcotoxLowestPnecMainLegacySyncSeeder extends Seeder
{
    private const TABLE = 'ecotox_lowestpnec_main';

    private const LEGACY_HISTORY = 'ecotox.ecotox_lowestpnec';

    private const LEGACY_CURRENT = 'ecotox.lowestpnec';

    private const LOG_TABLE = 'ecotox_legacy_sync_log';

    private const CHUNK = 2000;

    /** @var array<int, string> columns present in both legacy tables */
    private const SHARED_COLUMNS = [
        'lowest_matrix', 'sus_id', 'der_id', 'norman_pnec_id', 'lowesta_id', 'lowest_pnec_type',
        'lowest_institution', 'lowest_test_endpoint', 'lowest_AF', 'lowest_pnec_value',
        'lowest_derivation_method', 'lowest_editor', 'lowest_active', 'lowest_color', 'lowest_year',
        'lowest_pnec', 'lowest_base_name', 'lowest_base_id',
    ];

    /** @var array<int, string> columns only `lowestpnec` has */
    private const CURRENT_ONLY_COLUMNS = ['lowest_sum_vote', 'sus_id_origin'];

    /** @var array<int, string> */
    private const INT_COLUMNS = [
        'sus_id', 'sus_id_origin', 'lowest_editor', 'lowest_active', 'lowest_color', 'lowest_pnec',
        'lowest_sum_vote', 'substance_id',
    ];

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
        $this->sendExactFloats();

        $startedAt = microtime(true);
        $legacy = DB::connection('legacy_empodat');
        $pg = DB::connection();

        $this->say(ReadOnlyGuard::lock($legacy));

        try {
            $historyCount = (int) $legacy->table(self::LEGACY_HISTORY)->count();
            $currentCount = (int) $legacy->table(self::LEGACY_CURRENT)->count();
        } catch (Throwable $e) {
            throw new RuntimeException(
                'Cannot read legacy table '.self::LEGACY_HISTORY.' or '.self::LEGACY_CURRENT.': the legacy user in .env cannot read database `ecotox`. Nothing was written. ('.$e->getMessage().')',
                0,
                $e,
            );
        }

        $runId = (string) Str::uuid();
        $runAt = now()->format('Y-m-d H:i:s');
        $pgBefore = (int) $pg->table(self::TABLE)->count();
        $this->say(sprintf('run_id=%s table=%s legacy history rows=%d legacy current rows=%d postgres rows=%d', $runId, self::TABLE, $historyCount, $currentCount, $pgBefore));

        $this->loadSubstanceMap();
        $this->alignIdSequence();

        $compared = array_merge(self::SHARED_COLUMNS, self::CURRENT_ONLY_COLUMNS, ['substance_id', 'deleted_at']);
        $pgSelect = array_merge(['lowest_id'], $compared, ['created_at', 'updated_at']);
        $writeColumns = array_merge(['lowest_id'], $compared, ['created_at', 'updated_at']);
        $updateColumns = array_values(array_diff($writeColumns, ['lowest_id', 'created_at']));
        $upsertBatch = max(1, intdiv(60000, count($writeColumns)));

        $legacySelect = ['e.lowest_id', 'l.lowest_id as l_lowest_id'];
        foreach (self::SHARED_COLUMNS as $column) {
            $legacySelect[] = 'e.'.$column.' as e_'.$column;
            $legacySelect[] = 'l.'.$column.' as l_'.$column;
        }
        foreach (self::CURRENT_ONLY_COLUMNS as $column) {
            $legacySelect[] = 'l.'.$column.' as l_'.$column;
        }

        $inserted = 0;
        $updated = 0;
        $unchanged = 0;
        $shownAgain = 0;
        $onlyInHistory = 0;
        $withoutSubstance = 0;
        $withoutSubstanceSample = [];
        $columnChanges = [];
        $legacyKeys = [];
        $chunks = 0;
        $last = 0;

        while (true) {
            $rows = $legacy->table(self::LEGACY_HISTORY.' as e')
                ->leftJoin(self::LEGACY_CURRENT.' as l', 'l.lowest_id', '=', 'e.lowest_id')
                ->select($legacySelect)
                ->where('e.lowest_id', '>', $last)
                ->orderBy('e.lowest_id')
                ->limit(self::CHUNK)
                ->get();
            if ($rows->isEmpty()) {
                break;
            }

            $legacyRows = [];
            foreach ($rows as $row) {
                $raw = (array) $row;
                if ($raw['l_lowest_id'] === null) {
                    $onlyInHistory++;
                }
                $legacyRows[(int) $raw['lowest_id']] = $this->normaliseLegacyRow($raw);
            }
            $last = (int) array_key_last($legacyRows);

            $existing = [];
            foreach ($pg->table(self::TABLE)->select($pgSelect)->whereIn('lowest_id', array_keys($legacyRows))->get() as $pgRow) {
                $existing[(int) $pgRow->lowest_id] = (array) $pgRow;
            }

            $upserts = [];
            $logs = [];
            foreach ($legacyRows as $key => $values) {
                $legacyKeys[$key] = true;
                $code = $values['sus_id'] === null ? null : str_pad((string) $values['sus_id'], 8, '0', STR_PAD_LEFT);
                $values['substance_id'] = $code === null ? null : ($this->substanceMap[$code] ?? null);
                if ($values['substance_id'] === null) {
                    $withoutSubstance++;
                    if (count($withoutSubstanceSample) < 20) {
                        $withoutSubstanceSample[] = $code ?? 'NULL';
                    }
                }
                $values['lowest_id'] = $key;
                $values['deleted_at'] = null;

                if (! isset($existing[$key])) {
                    $upserts[] = $this->ordered($values + ['created_at' => $runAt, 'updated_at' => $runAt], $writeColumns);
                    $logs[] = $this->logRow($runId, $runAt, (string) $key, 'insert', null);
                    $inserted++;

                    continue;
                }

                $current = $existing[$key];
                $changed = [];
                foreach ($compared as $column) {
                    if ($this->normalise($column, $current[$column] ?? null) !== $values[$column]) {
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
                $written = $values + ['created_at' => $current['created_at'], 'updated_at' => $runAt];
                $upserts[] = $this->ordered($written, $writeColumns);
                $logs[] = $this->logRow($runId, $runAt, (string) $key, 'update', $this->rawBefore($current, $changed, $runAt));
                $updated++;
            }

            if ($upserts !== []) {
                $pg->transaction(function () use ($pg, $upserts, $logs, $upsertBatch, $updateColumns): void {
                    foreach (array_chunk($upserts, $upsertBatch) as $batch) {
                        $pg->table(self::TABLE)->upsert($batch, ['lowest_id'], $updateColumns);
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
                ->select(['lowest_id', 'deleted_at', 'updated_at'])
                ->where('lowest_id', '>', $lastKey)
                ->orderBy('lowest_id')
                ->limit(self::CHUNK)
                ->get();
            if ($rows->isEmpty()) {
                break;
            }
            $lastKey = (int) $rows->last()->lowest_id;

            $hideKeys = [];
            $logs = [];
            foreach ($rows as $row) {
                $key = (int) $row->lowest_id;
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
                    $pg->table(self::TABLE)->whereIn('lowest_id', $hideKeys)->update(['deleted_at' => $runAt, 'updated_at' => $runAt]);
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
        $this->say('legacy history rows (ecotox_lowestpnec): '.$historyCount);
        $this->say('legacy current rows (lowestpnec):        '.$currentCount);
        $this->say('rows only in history:    '.$onlyInHistory);
        $this->say('inserted:                '.$inserted);
        $this->say('updated:                 '.$updated);
        foreach ($columnChanges as $column => $count) {
            $this->say(sprintf('  changed %-28s %d', $column, $count));
        }
        $this->say('unchanged:               '.$unchanged);
        $this->say('shown again:             '.$shownAgain);
        $this->say('hidden now:              '.$hidden);
        if ($hiddenSample !== []) {
            $this->say('  first 20 lowest_id: '.implode(', ', $hiddenSample));
        }
        $this->say('already hidden:          '.$alreadyHidden.' (left untouched)');
        $this->say('rows without substance:  '.$withoutSubstance);
        if ($withoutSubstanceSample !== []) {
            $this->say('  first 20: '.implode(', ', $withoutSubstanceSample));
        }
        $this->say('duration:                '.round(microtime(true) - $startedAt, 1).' s');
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
     * Picks the value of every column by the column rule (see the class PHPDoc) and normalises it.
     *
     * @param  array<string, mixed>  $row
     * @return array<string, mixed>
     */
    private function normaliseLegacyRow(array $row): array
    {
        $inCurrent = $row['l_lowest_id'] !== null;
        $values = [];
        foreach (self::SHARED_COLUMNS as $column) {
            $source = $inCurrent && $column !== 'lowest_AF' ? 'l_' : 'e_';
            $values[$column] = $this->normalise($column, $row[$source.$column] ?? null);
        }
        foreach (self::CURRENT_ONLY_COLUMNS as $column) {
            $values[$column] = $inCurrent ? $this->normalise($column, $row['l_'.$column] ?? null) : null;
        }

        return $values;
    }

    /**
     * Brings a value to the PostgreSQL column type on both sides, so they compare equal
     * when they mean the same: texts stay exact strings, ids and flags are integers, the PNEC
     * value is a float, the matrix is the text of its integer, an empty, invalid or zero date is NULL.
     */
    private function normalise(string $column, mixed $value): int|float|string|null
    {
        if ($value === null) {
            return null;
        }
        if (in_array($column, self::INT_COLUMNS, true)) {
            return (int) $value;
        }
        if ($column === 'lowest_pnec_value') {
            return (float) $value;
        }
        if ($column === 'lowest_matrix') {
            return is_numeric($value) ? (string) (int) $value : (string) $value;
        }
        if ($column === 'lowest_year' || $column === 'deleted_at') {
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

    /**
     * PDO sends PHP floats to PostgreSQL as text with the `precision` ini setting (14 significant
     * digits by default), which cuts legacy doubles such as 0.00145995084321509 to 0.0014599508432151.
     * -1 sends the shortest exact form, so every double is copied exactly.
     */
    private function sendExactFloats(): void
    {
        ini_set('precision', '-1');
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
