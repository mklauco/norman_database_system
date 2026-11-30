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
 * Copies the two legacy ECOTOX comparative table lookup tables from the MariaDB schema `ecotox` into PostgreSQL,
 * one run_id for both, in this order: table_header -> ecotox_comparative_table_configs (key column_id <- tab_id)
 * and table_value -> ecotox_comparative_table_input_values (key val_id <- val_id). Every legacy table is read whole.
 * The legacy and PostgreSQL column names differ, the mapping is in TABLES (PostgreSQL column => legacy column and
 * kind). `ecotox_comparative_table_input_values.column_name` is derived: the `tab_name` of the legacy table_header
 * row with the same tab_id.
 *
 * Everything is checked before the first write, any failure stops the run with nothing written: both legacy tables
 * are readable, no legacy key is empty or appears twice (keys are compared exactly), every legacy table_value row
 * has a table_header row for its tab_id, no PostgreSQL row has a NULL key or shares its key with another row (the
 * tables have no unique key, so this is checked here), no legacy text is longer than its PostgreSQL column.
 *
 * Both PostgreSQL tables exist already and are read by the live Ecotox record page. They have no `deleted_at`, so
 * nothing is ever hidden or deleted. Rows are matched on the key: a missing row is inserted, a row that differs in
 * any value column is updated in the changed columns only. PostgreSQL rows legacy lacks are only reported (count and
 * first 20 ids), never written. The `id` of an existing row is never changed, because
 * ecotox_cred_question_parameters.ecotox_config_id has a foreign key to ecotox_comparative_table_configs.id.
 * Inserted rows get created_at and updated_at = run time, an update sets updated_at = run time, `created_at` of an
 * existing row is never written. Empty text is stored as NULL, text is compared exactly (never trimmed).
 *
 * The legacy connection is locked read-only. All writes of both tables run in ONE PostgreSQL transaction, together
 * with their rows in `ecotox_legacy_sync_log` (record_key is the PostgreSQL `id`, one 'insert' row per inserted row,
 * 'update' with the old raw values and old updated_at). A second run changes and logs nothing.
 *
 * php artisan db:seed --class='Database\Seeders\Ecotox\EcotoxComparativeTableLegacySyncSeeder' --force
 */
class EcotoxComparativeTableLegacySyncSeeder extends Seeder
{
    private const LOG_TABLE = 'ecotox_legacy_sync_log';

    private const HEADER_TABLE = 'ecotox_comparative_table_configs';

    private const VALUE_TABLE = 'ecotox_comparative_table_input_values';

    /** @var array<string, array{legacy: string, key: string, values: array<string, array{0: string|null, 1: string}>}> values: PostgreSQL column => [legacy column or null when derived, kind]; key: the PostgreSQL key column */
    private const TABLES = [
        self::HEADER_TABLE => [
            'legacy' => 'ecotox.table_header',
            'key' => 'column_id',
            'values' => [
                'column_id' => ['tab_id', 'int'],
                'group' => ['tab_group', 'nulltext'],
                'header' => ['tab_h1', 'nulltext'],
                'header_2' => ['tab_h2', 'nulltext'],
                'column_name' => ['tab_name', 'nulltext'],
                'is_editable' => ['tab_edit', 'bool'],
                'input_type' => ['tab_type', 'nulltext'],
                'description' => ['tab_description', 'nulltext'],
                'order' => ['tab_order', 'int'],
            ],
        ],
        self::VALUE_TABLE => [
            'legacy' => 'ecotox.table_value',
            'key' => 'val_id',
            'values' => [
                'val_id' => ['val_id', 'int'],
                'column_id' => ['tab_id', 'int'],
                'column_name' => [null, 'nulltext'],
                'input_value' => ['val_value', 'nulltext'],
            ],
        ],
    ];

    /** @var array<string, array<string, int>> table => column => maximum length of the PostgreSQL column */
    private const MAX_LENGTHS = [
        self::HEADER_TABLE => [
            'group' => 255,
            'header' => 255,
            'header_2' => 255,
            'column_name' => 255,
            'input_type' => 255,
            'description' => 255,
        ],
        self::VALUE_TABLE => [
            'column_name' => 255,
            'input_value' => 255,
        ],
    ];

    private string $runId = '';

    private string $runAt = '';

    /** @var array<string, array<int, array<string, mixed>>> PostgreSQL table => normalised legacy rows keyed by PostgreSQL column */
    private array $legacyRows = [];

    /** @var array<string, array<int, array<string, mixed>>> PostgreSQL table => raw PostgreSQL rows */
    private array $pgRows = [];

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
        $this->loadPostgres();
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
            $plans[$table] = $this->planKeyed($table, $spec);
        }

        $this->write($plans);

        foreach ($plans as $table => $plan) {
            $this->stats[$table] = $plan['stats'];
            $this->say(sprintf(
                '%s: inserted=%d updated=%d unchanged=%d only in NDS 2.0=%d',
                $table,
                $plan['stats']['inserted'],
                $plan['stats']['updated'],
                $plan['stats']['unchanged'],
                $plan['stats']['onlyInPg'],
            ));
        }

        $this->printSummary($startedAt);
    }

    private function loadLegacy(): void
    {
        $legacy = DB::connection('legacy_empodat');
        $current = '';
        $headerNames = [];
        try {
            foreach (self::TABLES as $table => $spec) {
                $current = $spec['legacy'];
                $selected = [];
                foreach ($spec['values'] as [$legacyColumn]) {
                    if ($legacyColumn !== null) {
                        $selected[] = $legacyColumn;
                    }
                }
                $rows = [];
                $empty = [];
                foreach ($legacy->table($spec['legacy'])->select($selected)->get() as $row) {
                    $raw = (array) $row;
                    $values = [];
                    foreach ($spec['values'] as $column => [$legacyColumn, $kind]) {
                        if ($legacyColumn === null) {
                            $values[$column] = null;

                            continue;
                        }
                        $source = $raw[$legacyColumn] ?? null;
                        if ($kind === 'nulltext' && $source !== null && (string) $source === '') {
                            $empty[$column] = ($empty[$column] ?? 0) + 1;
                        }
                        $values[$column] = $this->normalise($kind, $source);
                    }
                    if ($table === self::HEADER_TABLE && $values['column_id'] !== null) {
                        $headerNames[(int) $values['column_id']] = $values['column_name'];
                    }
                    $rows[] = $values;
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

        $orphans = [];
        foreach ($this->legacyRows[self::VALUE_TABLE] as $index => $row) {
            if ($row['column_id'] === null || ! array_key_exists((int) $row['column_id'], $headerNames)) {
                $orphans[] = (string) $row['val_id'];

                continue;
            }
            $this->legacyRows[self::VALUE_TABLE][$index]['column_name'] = $headerNames[(int) $row['column_id']];
        }
        if ($orphans !== []) {
            throw new RuntimeException(sprintf(
                '%s: %d legacy rows have a tab_id without a row in %s (val_id: %s). Nothing was written.',
                self::TABLES[self::VALUE_TABLE]['legacy'],
                count($orphans),
                self::TABLES[self::HEADER_TABLE]['legacy'],
                implode(', ', array_slice($orphans, 0, 20)),
            ));
        }
    }

    private function loadPostgres(): void
    {
        $pg = DB::connection();
        foreach (self::TABLES as $table => $spec) {
            $select = array_merge(['id'], array_keys($spec['values']), ['updated_at']);
            $select = array_values(array_unique($select));
            $rows = [];
            foreach ($pg->table($table)->select($select)->orderBy('id')->get() as $row) {
                $rows[] = (array) $row;
            }
            $this->pgRows[$table] = $rows;
        }
    }

    private function preflight(): void
    {
        foreach (self::TABLES as $table => $spec) {
            $keyColumn = $spec['key'];
            $keyKind = $spec['values'][$keyColumn][1];

            $seen = [];
            foreach ($this->legacyRows[$table] as $row) {
                if ($row[$keyColumn] === null || $row[$keyColumn] === '') {
                    throw new RuntimeException(sprintf('%s: a legacy row has an empty key column %s. Nothing was written.', $table, $keyColumn));
                }
                $key = $this->keyOf($row, $keyColumn, $keyKind);
                if (isset($seen[$key])) {
                    throw new RuntimeException(sprintf('%s: duplicate legacy key %s. Nothing was written.', $table, json_encode($key, JSON_UNESCAPED_UNICODE)));
                }
                $seen[$key] = true;
            }

            $seen = [];
            foreach ($this->pgRows[$table] as $row) {
                if ($row[$keyColumn] === null) {
                    throw new RuntimeException(sprintf('%s: PostgreSQL row id %s has a NULL %s. Nothing was written.', $table, (string) $row['id'], $keyColumn));
                }
                $key = $this->keyOf($row, $keyColumn, $keyKind);
                if (isset($seen[$key])) {
                    throw new RuntimeException(sprintf('%s: duplicate PostgreSQL key %s (row ids %s and %s). Nothing was written.', $table, json_encode($key, JSON_UNESCAPED_UNICODE), (string) $seen[$key], (string) $row['id']));
                }
                $seen[$key] = $row['id'];
            }
        }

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
    }

    /**
     * @param  array{legacy: string, key: string, values: array<string, array{0: string|null, 1: string}>}  $spec
     * @return array{inserts: array<int, array<string, mixed>>, updates: array<int, array{0: int, 1: array<string, mixed>}>, logs: array<int, array<string, mixed>>, stats: array<string, mixed>}
     */
    private function planKeyed(string $table, array $spec): array
    {
        $keyColumn = $spec['key'];
        $keyKind = $spec['values'][$keyColumn][1];
        $kinds = [];
        foreach ($spec['values'] as $column => [, $kind]) {
            $kinds[$column] = $kind;
        }
        $compared = array_values(array_diff(array_keys($kinds), [$keyColumn]));
        $writeColumns = array_merge(array_keys($kinds), ['created_at', 'updated_at']);

        $existing = [];
        foreach ($this->pgRows[$table] as $current) {
            $existing[$this->keyOf($current, $keyColumn, $keyKind)] = $current;
        }

        $stats = $this->newStats(count($this->legacyRows[$table]), $table);
        $inserts = [];
        $updates = [];
        $logs = [];
        $legacyKeys = [];

        foreach ($this->legacyRows[$table] as $values) {
            $key = $this->keyOf($values, $keyColumn, $keyKind);
            $legacyKeys[$key] = true;

            if (! isset($existing[$key])) {
                $inserts[] = $this->ordered($values + ['created_at' => $this->runAt, 'updated_at' => $this->runAt], $writeColumns);
                $stats['inserted']++;

                continue;
            }

            $current = $existing[$key];
            $changed = [];
            foreach ($compared as $column) {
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
                $stats['columnChanges'][$column] = ($stats['columnChanges'][$column] ?? 0) + 1;
            }
            $updates[] = [(int) $current['id'], $set];
            $logs[] = $this->logRow($table, (string) $current['id'], 'update', $this->rawBefore($current, $changed));
            $stats['updated']++;
        }

        foreach ($existing as $key => $current) {
            if (isset($legacyKeys[$key])) {
                continue;
            }
            $stats['onlyInPg']++;
            if (count($stats['onlyInPgSample']) < 20) {
                $stats['onlyInPgSample'][] = (string) $current['id'];
            }
        }
        ksort($stats['columnChanges']);

        return ['inserts' => $inserts, 'updates' => $updates, 'logs' => $logs, 'stats' => $stats];
    }

    /**
     * Writes both tables and their log rows in one transaction.
     *
     * @param  array<string, array{inserts: array<int, array<string, mixed>>, updates: array<int, array{0: int, 1: array<string, mixed>}>, logs: array<int, array<string, mixed>>, stats: array<string, mixed>}>  $plans
     */
    private function write(array $plans): void
    {
        $pending = false;
        foreach ($plans as $plan) {
            if ($plan['inserts'] !== [] || $plan['updates'] !== []) {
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
            'onlyInPg' => 0,
            'onlyInPgSample' => [],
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
            $this->say('only in NDS 2.0 (left untouched): '.$s['onlyInPg']);
            if ($s['onlyInPgSample'] !== []) {
                $this->say('  first 20 ids: '.implode(', ', $s['onlyInPgSample']));
            }
            $this->say('empty text -> NULL:');
            foreach ($s['emptyText'] as $column => $count) {
                $this->say(sprintf('  %-34s %d', $column, $count));
            }
        }
        $this->say('');
        $this->say('duration:                '.round(microtime(true) - $startedAt, 1).' s');
    }

    /**
     * Brings a value to its kind on both sides, so equal values compare equal. NULL stays NULL, `int` is an
     * integer (an empty string is NULL), `bool` a PHP bool (0/1, 't'/'f' and true/false alike), `text` the exact
     * string, `nulltext` the exact string with '' as NULL.
     */
    private function normalise(string $kind, mixed $value): int|string|bool|null
    {
        if ($value === null) {
            return null;
        }

        return match ($kind) {
            'int' => (string) $value === '' ? null : (int) $value,
            'bool' => in_array(strtolower((string) $value), ['1', 't', 'true', 'y', 'yes', 'on'], true),
            'nulltext' => (string) $value === '' ? null : (string) $value,
            default => (string) $value,
        };
    }

    /**
     * @param  array<string, mixed>  $row
     */
    private function keyOf(array $row, string $keyColumn, string $keyKind): string
    {
        return (string) $this->normalise($keyKind, $row[$keyColumn] ?? null);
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
