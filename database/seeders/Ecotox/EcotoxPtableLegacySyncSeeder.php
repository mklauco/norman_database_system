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
 * Copies the five legacy ECOTOX PNEC derivation lookup tables from the MariaDB schema `ecotox` into PostgreSQL, one run_id
 * for all, in this order: ptable_header -> ecotox_ptable_header (key ptab_id), ptable_value ->
 * ecotox_ptable_value (key pval_id), ptable_value_af -> ecotox_ptable_value_af (no key),
 * ptable_value_pnec_type -> ecotox_ptable_value_pnec_type (key pnec_type) and ptable_value_region ->
 * ecotox_ptable_value_region (key institution). Every legacy table is read whole.
 *
 * Everything is checked before the first write, any failure stops the run with nothing written: the five
 * legacy tables are readable, no legacy text is longer than its PostgreSQL column, no legacy key of a keyed
 * table is empty or appears twice (keys are compared exactly, a trailing space makes a different key).
 *
 * Keyed tables: rows are matched on the key against ALL PostgreSQL rows, visible and hidden. A missing row is
 * inserted, a row that differs in any value column (or is hidden) is updated in the changed columns only and
 * shown again (`deleted_at` back to NULL). PostgreSQL rows legacy lacks are hidden by soft delete, already
 * hidden rows are left untouched, nothing is ever deleted and `created_at` of existing rows is never written.
 * Empty text is stored as NULL.
 *
 * ecotox_ptable_value_af has no legacy key: a row is identified by its signature (all normalised columns) and
 * the table is compared as a multiset, as the vote tables of EcotoxVoteLegacySyncSeeder. For each signature
 * with legacy count k, visible PostgreSQL rows V and hidden rows H: if k is greater than |V|, the hidden rows
 * with the lowest ids are shown again first and the rest is inserted; if k is less than |V|, the visible rows
 * with the highest ids are hidden; a signature legacy no longer has hides all its visible rows. A changed AF
 * is therefore the old row hidden and a new row inserted.
 *
 * The legacy connection is locked read-only. All writes of all five tables run in ONE PostgreSQL transaction,
 * together with their rows in `ecotox_legacy_sync_log` (record_key is the PostgreSQL `id`, one 'insert' row per
 * inserted row, 'update' with the old raw values and old updated_at, 'hide' with the old updated_at).
 * A second run changes and logs nothing.
 *
 * php artisan db:seed --class='Database\Seeders\Ecotox\EcotoxPtableLegacySyncSeeder' --force
 */
class EcotoxPtableLegacySyncSeeder extends Seeder
{
    private const LOG_TABLE = 'ecotox_legacy_sync_log';

    /** @var array<string, array{legacy: string, keys: array<string, string>, values: array<string, string>}> */
    private const TABLES = [
        'ecotox_ptable_header' => [
            'legacy' => 'ecotox.ptable_header',
            'keys' => ['ptab_id' => 'int'],
            'values' => [
                'ptab_group' => 'nulltext',
                'ptab_h' => 'nulltext',
                'ptab_edit' => 'int',
                'ptab_type' => 'nulltext',
                'ptab_name' => 'nulltext',
                'ptab_description' => 'nulltext',
                'ptab_mandatory_upload' => 'nulltext',
                'tab_id' => 'int',
                'ptab_mandatory_pnec_derivation' => 'nulltext',
                'ptab_edit_pnec_derivation' => 'nulltext',
                'ptab_pnec_derivation' => 'nulltext',
                'ptab_order' => 'int',
                'ptab_order_pnec_derivation' => 'int',
                'p_tab_show' => 'int',
            ],
        ],
        'ecotox_ptable_value' => [
            'legacy' => 'ecotox.ptable_value',
            'keys' => ['pval_id' => 'int'],
            'values' => ['ptab_id' => 'int', 'pval_value' => 'nulltext'],
        ],
        'ecotox_ptable_value_af' => [
            'legacy' => 'ecotox.ptable_value_af',
            'keys' => [],
            'values' => ['pnec_type_qualifier' => 'nulltext', 'AF' => 'int'],
        ],
        'ecotox_ptable_value_pnec_type' => [
            'legacy' => 'ecotox.ptable_value_pnec_type',
            'keys' => ['pnec_type' => 'text'],
            'values' => ['pnec_type_qualifier' => 'nulltext', 'matrix_habitat' => 'nulltext', 'institution' => 'nulltext'],
        ],
        'ecotox_ptable_value_region' => [
            'legacy' => 'ecotox.ptable_value_region',
            'keys' => ['institution' => 'text'],
            'values' => ['country_or_region' => 'nulltext'],
        ],
    ];

    /** @var array<string, array<string, int>> table => column => maximum length of the PostgreSQL column */
    private const MAX_LENGTHS = [
        'ecotox_ptable_header' => [
            'ptab_group' => 255,
            'ptab_h' => 255,
            'ptab_type' => 255,
            'ptab_mandatory_upload' => 255,
            'ptab_mandatory_pnec_derivation' => 255,
            'ptab_edit_pnec_derivation' => 255,
        ],
        'ecotox_ptable_value_af' => ['pnec_type_qualifier' => 50],
        'ecotox_ptable_value_pnec_type' => ['pnec_type' => 50, 'pnec_type_qualifier' => 50, 'matrix_habitat' => 50, 'institution' => 50],
        'ecotox_ptable_value_region' => ['institution' => 100],
    ];

    private string $runId = '';

    private string $runAt = '';

    /** @var array<string, array<int, array<string, mixed>>> PostgreSQL table => normalised legacy rows */
    private array $legacyRows = [];

    /** @var array<string, array<string, int>> table => nulltext column => number of legacy rows with '' */
    private array $emptyText = [];

    /** @var array<string, array<string, mixed>> per table, the figures printed in the summary */
    private array $stats = [];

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

        $startedAt = microtime(true);
        $legacy = DB::connection('legacy_empodat');

        $this->say(ReadOnlyGuard::lock($legacy));

        $this->loadLegacy();
        $this->preflight();

        $this->runId = (string) Str::uuid();
        $this->runAt = now()->format('Y-m-d H:i:s');
        $this->say('run_id='.$this->runId);
        foreach (self::TABLES as $table => $spec) {
            $this->say(sprintf('legacy %s rows=%d', $spec['legacy'], count($this->legacyRows[$table])));
        }

        foreach (array_keys(self::TABLES) as $table) {
            $this->alignIdSequence($table);
        }

        $plans = [];
        foreach (self::TABLES as $table => $spec) {
            $plans[$table] = $spec['keys'] === [] ? $this->planKeyless($table, $spec) : $this->planKeyed($table, $spec);
        }

        $this->write($plans);

        foreach ($plans as $table => $plan) {
            $this->stats[$table] = $plan['stats'];
            $this->say(sprintf(
                '%s: inserted=%d updated=%d unchanged=%d shown again=%d hidden=%d',
                $table,
                $plan['stats']['inserted'],
                $plan['stats']['updated'],
                $plan['stats']['unchanged'],
                $plan['stats']['shownAgain'],
                $plan['stats']['hidden'],
            ));
        }

        $this->printSummary($startedAt);
    }

    private function loadLegacy(): void
    {
        $legacy = DB::connection('legacy_empodat');
        $current = '';
        try {
            foreach (self::TABLES as $table => $spec) {
                $current = $spec['legacy'];
                $kinds = $spec['keys'] + $spec['values'];
                $rows = [];
                $empty = [];
                foreach ($legacy->table($spec['legacy'])->select(array_keys($kinds))->get() as $row) {
                    $raw = (array) $row;
                    foreach ($kinds as $column => $kind) {
                        if ($kind === 'nulltext' && ($raw[$column] ?? null) !== null && (string) $raw[$column] === '') {
                            $empty[$column] = ($empty[$column] ?? 0) + 1;
                        }
                    }
                    $rows[] = $this->normaliseRow($raw, $kinds);
                }
                $this->legacyRows[$table] = $rows;
                $this->emptyText[$table] = $empty;
            }
        } catch (Throwable $e) {
            throw new RuntimeException(
                'Cannot read legacy table '.$current.': the legacy user in .env cannot read database `ecotox`. Nothing was written. ('.$e->getMessage().')',
                0,
                $e,
            );
        }
    }

    private function preflight(): void
    {
        foreach (self::MAX_LENGTHS as $table => $columns) {
            foreach ($columns as $column => $max) {
                $count = 0;
                $first = null;
                foreach ($this->legacyRows[$table] as $row) {
                    $value = $row[$column] ?? null;
                    if ($value !== null && mb_strlen((string) $value) > $max) {
                        $count++;
                        $first ??= (string) $value;
                    }
                }
                if ($count > 0) {
                    throw new RuntimeException(sprintf('%s.%s: %d legacy values are longer than %d characters (first: %s). Nothing was written.', $table, $column, $count, $max, $first));
                }
            }
        }

        foreach (self::TABLES as $table => $spec) {
            if ($spec['keys'] === []) {
                continue;
            }
            $seen = [];
            foreach ($this->legacyRows[$table] as $row) {
                foreach (array_keys($spec['keys']) as $column) {
                    if ($row[$column] === null || $row[$column] === '') {
                        throw new RuntimeException(sprintf('%s: a legacy row has an empty key column %s. Nothing was written.', $table, $column));
                    }
                }
                $key = $this->keyOf($row, $spec['keys']);
                if (isset($seen[$key])) {
                    throw new RuntimeException(sprintf('%s: duplicate legacy key %s. Nothing was written.', $table, json_encode(str_replace("\0", ' / ', $key), JSON_UNESCAPED_UNICODE)));
                }
                $seen[$key] = true;
            }
        }
    }

    /**
     * @param  array{legacy: string, keys: array<string, string>, values: array<string, string>}  $spec
     * @return array{inserts: array<int, array<string, mixed>>, updates: array<int, array{0: int, 1: array<string, mixed>}>, hideIds: array<int, int>, logs: array<int, array<string, mixed>>, stats: array<string, mixed>}
     */
    private function planKeyed(string $table, array $spec): array
    {
        $pg = DB::connection();
        $keyKinds = $spec['keys'];
        $valueKinds = $spec['values'];
        $kinds = $valueKinds;
        $keyColumns = array_keys($keyKinds);
        $compared = array_merge(array_keys($valueKinds), ['deleted_at']);
        $writeColumns = array_merge($keyColumns, array_keys($valueKinds), ['deleted_at', 'created_at', 'updated_at']);

        $existing = [];
        $select = array_merge(['id'], $keyColumns, array_keys($valueKinds), ['deleted_at', 'updated_at']);
        foreach ($pg->table($table)->select($select)->orderBy('id')->get() as $pgRow) {
            $current = (array) $pgRow;
            $existing[$this->keyOf($current, $keyKinds)] = $current;
        }

        $stats = $this->newStats(count($this->legacyRows[$table]), $table);
        $inserts = [];
        $updates = [];
        $hideIds = [];
        $logs = [];
        $legacyKeys = [];

        foreach ($this->legacyRows[$table] as $values) {
            $key = $this->keyOf($values, $keyKinds);
            $legacyKeys[$key] = true;
            $values['deleted_at'] = null;

            if (! isset($existing[$key])) {
                $inserts[] = $this->ordered($values + ['created_at' => $this->runAt, 'updated_at' => $this->runAt], $writeColumns);
                $stats['inserted']++;

                continue;
            }

            $current = $existing[$key];
            $changed = [];
            foreach ($compared as $column) {
                if ($column === 'deleted_at') {
                    if ($current['deleted_at'] !== null) {
                        $changed[] = $column;
                    }

                    continue;
                }
                if ($this->normalise($kinds[$column], $current[$column] ?? null) !== $values[$column]) {
                    $changed[] = $column;
                }
            }
            if ($changed === []) {
                $stats['unchanged']++;

                continue;
            }

            $set = ['updated_at' => $this->runAt];
            foreach ($changed as $column) {
                $set[$column] = $values[$column];
                if ($column !== 'deleted_at') {
                    $stats['columnChanges'][$column] = ($stats['columnChanges'][$column] ?? 0) + 1;
                }
            }
            if ($current['deleted_at'] !== null) {
                $stats['shownAgain']++;
            }
            $updates[] = [(int) $current['id'], $set];
            $logs[] = $this->logRow($table, (string) $current['id'], 'update', $this->rawBefore($current, $changed));
            $stats['updated']++;
        }

        foreach ($existing as $key => $current) {
            if (isset($legacyKeys[$key])) {
                continue;
            }
            if ($current['deleted_at'] !== null) {
                $stats['alreadyHidden']++;

                continue;
            }
            $hideIds[] = (int) $current['id'];
            $logs[] = $this->logRow($table, (string) $current['id'], 'hide', ['deleted_at' => null, 'updated_at' => $current['updated_at']]);
            if (count($stats['hiddenSample']) < 20) {
                $stats['hiddenSample'][] = (string) $current['id'];
            }
        }
        $stats['hidden'] = count($hideIds);
        ksort($stats['columnChanges']);

        return ['inserts' => $inserts, 'updates' => $updates, 'hideIds' => $hideIds, 'logs' => $logs, 'stats' => $stats];
    }

    /**
     * Compares the keyless table as a multiset of whole rows (see the class PHPDoc).
     *
     * @param  array{legacy: string, keys: array<string, string>, values: array<string, string>}  $spec
     * @return array{inserts: array<int, array<string, mixed>>, updates: array<int, array{0: int, 1: array<string, mixed>}>, hideIds: array<int, int>, logs: array<int, array<string, mixed>>, stats: array<string, mixed>}
     */
    private function planKeyless(string $table, array $spec): array
    {
        $pg = DB::connection();
        $kinds = $spec['values'];
        $columns = array_keys($kinds);

        $legacyCounts = [];
        $legacyValues = [];
        foreach ($this->legacyRows[$table] as $values) {
            $signature = $this->signature($values);
            $legacyCounts[$signature] = ($legacyCounts[$signature] ?? 0) + 1;
            $legacyValues[$signature] = $values;
        }

        $visible = [];
        $hidden = [];
        $hiddenTotal = 0;
        foreach ($pg->table($table)->select(array_merge(['id'], $columns, ['deleted_at', 'updated_at']))->orderBy('id')->get() as $row) {
            $arr = (array) $row;
            $signature = $this->signature($this->normaliseRow($arr, $kinds));
            if ($arr['deleted_at'] === null) {
                $visible[$signature][] = ['id' => (int) $arr['id'], 'updated_at' => $arr['updated_at']];
            } else {
                $hidden[$signature][] = ['id' => (int) $arr['id'], 'deleted_at' => $arr['deleted_at'], 'updated_at' => $arr['updated_at']];
                $hiddenTotal++;
            }
        }

        $stats = $this->newStats(count($this->legacyRows[$table]), $table);
        $writeColumns = array_merge($columns, ['deleted_at', 'created_at', 'updated_at']);
        $inserts = [];
        $updates = [];
        $hideIds = [];
        $logs = [];

        foreach ($legacyCounts as $signature => $count) {
            $visibleRows = $visible[$signature] ?? [];
            $visibleCount = count($visibleRows);
            if ($count > $visibleCount) {
                $need = $count - $visibleCount;
                $hiddenRows = $hidden[$signature] ?? [];
                $take = min($need, count($hiddenRows));
                for ($i = 0; $i < $take; $i++) {
                    $row = $hiddenRows[$i];
                    $updates[] = [$row['id'], ['deleted_at' => null, 'updated_at' => $this->runAt]];
                    $logs[] = $this->logRow($table, (string) $row['id'], 'update', ['deleted_at' => $row['deleted_at'], 'updated_at' => $row['updated_at']]);
                    $stats['shownAgain']++;
                }
                for ($i = $take; $i < $need; $i++) {
                    $inserts[] = $this->ordered($legacyValues[$signature] + ['deleted_at' => null, 'created_at' => $this->runAt, 'updated_at' => $this->runAt], $writeColumns);
                    $stats['inserted']++;
                }
                $stats['unchanged'] += $visibleCount;

                continue;
            }
            $stats['unchanged'] += $count;
            foreach (array_slice($visibleRows, $count) as $row) {
                $this->hideKeyless($table, $row, $hideIds, $logs, $stats);
            }
        }
        foreach ($visible as $signature => $visibleRows) {
            if (isset($legacyCounts[$signature])) {
                continue;
            }
            foreach ($visibleRows as $row) {
                $this->hideKeyless($table, $row, $hideIds, $logs, $stats);
            }
        }
        $stats['hidden'] = count($hideIds);
        $stats['alreadyHidden'] = $hiddenTotal - $stats['shownAgain'];

        return ['inserts' => $inserts, 'updates' => $updates, 'hideIds' => $hideIds, 'logs' => $logs, 'stats' => $stats];
    }

    /**
     * @param  array{id: int, updated_at: mixed}  $row
     * @param  array<int, int>  $hideIds
     * @param  array<int, array<string, mixed>>  $logs
     * @param  array<string, mixed>  $stats
     */
    private function hideKeyless(string $table, array $row, array &$hideIds, array &$logs, array &$stats): void
    {
        $hideIds[] = $row['id'];
        $logs[] = $this->logRow($table, (string) $row['id'], 'hide', ['deleted_at' => null, 'updated_at' => $row['updated_at']]);
        if (count($stats['hiddenSample']) < 20) {
            $stats['hiddenSample'][] = (string) $row['id'];
        }
    }

    /**
     * Writes all five tables and their log rows in one transaction.
     *
     * @param  array<string, array{inserts: array<int, array<string, mixed>>, updates: array<int, array{0: int, 1: array<string, mixed>}>, hideIds: array<int, int>, logs: array<int, array<string, mixed>>, stats: array<string, mixed>}>  $plans
     */
    private function write(array $plans): void
    {
        $pending = false;
        foreach ($plans as $plan) {
            if ($plan['inserts'] !== [] || $plan['updates'] !== [] || $plan['hideIds'] !== []) {
                $pending = true;
            }
        }
        if (! $pending) {
            return;
        }

        $pg = DB::connection();
        $pg->transaction(function () use ($pg, $plans): void {
            $logs = [];
            foreach ($plans as $table => $plan) {
                foreach ($plan['inserts'] as $row) {
                    $id = $pg->table($table)->insertGetId($row);
                    $logs[] = $this->logRow($table, (string) $id, 'insert', null);
                }
                foreach ($plan['updates'] as [$id, $set]) {
                    $pg->table($table)->where('id', $id)->update($set);
                }
                if ($plan['hideIds'] !== []) {
                    $pg->table($table)->whereIn('id', $plan['hideIds'])->update(['deleted_at' => $this->runAt, 'updated_at' => $this->runAt]);
                }
                foreach ($plan['logs'] as $log) {
                    $logs[] = $log;
                }
            }
            foreach (array_chunk($logs, 1000) as $batch) {
                $pg->table(self::LOG_TABLE)->insert($batch);
            }
        });
    }

    /**
     * @return array<string, mixed>
     */
    private function newStats(int $legacyCount, string $table): array
    {
        return [
            'legacy' => $legacyCount,
            'inserted' => 0,
            'updated' => 0,
            'columnChanges' => [],
            'unchanged' => 0,
            'shownAgain' => 0,
            'hidden' => 0,
            'hiddenSample' => [],
            'alreadyHidden' => 0,
            'emptyText' => $this->emptyText[$table] ?? [],
        ];
    }

    private function printSummary(float $startedAt): void
    {
        $this->say('');
        $this->say('=== Summary ===');
        $this->say('run_id:                  '.$this->runId);
        foreach ($this->stats as $table => $s) {
            $this->say('');
            $this->say('table:                   '.$table);
            $this->say('legacy rows:             '.$s['legacy']);
            $this->say('inserted:                '.$s['inserted']);
            $this->say('updated:                 '.$s['updated']);
            foreach ($s['columnChanges'] as $column => $count) {
                $this->say(sprintf('  changed %-28s %d', $column, $count));
            }
            $this->say('unchanged:               '.$s['unchanged']);
            $this->say('shown again:             '.$s['shownAgain']);
            $this->say('hidden now:              '.$s['hidden']);
            if ($s['hiddenSample'] !== []) {
                $this->say('  first 20 ids: '.implode(', ', $s['hiddenSample']));
            }
            $this->say('already hidden:          '.$s['alreadyHidden'].' (left untouched)');
            $this->say('empty text -> NULL:');
            foreach ($s['emptyText'] as $column => $count) {
                $this->say(sprintf('  %-34s %d', $column, $count));
            }
        }
        $this->say('');
        $this->say('duration:                '.round(microtime(true) - $startedAt, 1).' s');
    }

    /**
     * @param  array<string, mixed>  $row
     * @param  array<string, string>  $kinds
     * @return array<string, mixed>
     */
    private function normaliseRow(array $row, array $kinds): array
    {
        $values = [];
        foreach ($kinds as $column => $kind) {
            $values[$column] = $this->normalise($kind, $row[$column] ?? null);
        }

        return $values;
    }

    /**
     * Brings a value to its kind on both sides, so equal values compare equal. NULL stays NULL, `int` is an
     * integer (an empty string is NULL), `text` the exact string, `nulltext` the exact string with '' as NULL.
     */
    private function normalise(string $kind, mixed $value): int|string|null
    {
        if ($value === null) {
            return null;
        }

        return match ($kind) {
            'int' => (string) $value === '' ? null : (int) $value,
            'nulltext' => (string) $value === '' ? null : (string) $value,
            default => (string) $value,
        };
    }

    /**
     * @param  array<string, mixed>  $row
     * @param  array<string, string>  $keyKinds
     */
    private function keyOf(array $row, array $keyKinds): string
    {
        $parts = [];
        foreach ($keyKinds as $column => $kind) {
            $parts[] = (string) $this->normalise($kind, $row[$column] ?? null);
        }

        return implode("\0", $parts);
    }

    /**
     * Typed, normalised values in column order; json_encode keeps NULL, 1 and "1" apart.
     *
     * @param  array<string, mixed>  $values
     */
    private function signature(array $values): string
    {
        return json_encode(array_values($values), JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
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
     * Old raw values of every column the update really changes (and `updated_at`),
     * which lets a restore put the row back exactly.
     *
     * @param  array<string, mixed>  $current
     * @param  array<int, string>  $changed
     * @return array<string, mixed>
     */
    private function rawBefore(array $current, array $changed): array
    {
        $before = [];
        foreach ($changed as $column) {
            $before[$column] = $current[$column] ?? null;
        }
        $oldUpdatedAt = $current['updated_at'] ?? null;
        if ($oldUpdatedAt === null || substr((string) $oldUpdatedAt, 0, 19) !== $this->runAt) {
            $before['updated_at'] = $oldUpdatedAt;
        }

        return $before;
    }

    /**
     * @param  array<string, mixed>|null  $before
     * @return array<string, mixed>
     */
    private function logRow(string $table, string $key, string $action, ?array $before): array
    {
        return [
            'run_id' => $this->runId,
            'table_name' => $table,
            'record_key' => $key,
            'action' => $action,
            'before' => $before === null ? null : json_encode($before, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR),
            'created_at' => $this->runAt,
        ];
    }

    /**
     * Moves the id sequence past MAX(id), so inserted rows never collide with ids an older import wrote explicitly.
     */
    private function alignIdSequence(string $table): void
    {
        DB::statement("SELECT setval(pg_get_serial_sequence('".$table."', 'id'), (SELECT COALESCE(MAX(id), 0) + 1 FROM ".$table.'), false)');
    }

    private function say(string $message): void
    {
        $this->command?->info($message);
    }
}
