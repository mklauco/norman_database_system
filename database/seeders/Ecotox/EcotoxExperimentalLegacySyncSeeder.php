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
 * Copies five legacy ECOTOX tables from the MariaDB schema `ecotox` into PostgreSQL, one run_id for all five:
 * ecotox1 -> ecotox_main_original, ecotox2 -> ecotox_main_harmonised, ecotox3 -> ecotox_main_3 (all keyed by
 * the varchar `ecotox_id`), ecotox3_change -> ecotox_main_3_changes (PostgreSQL `id` = legacy `change_id`,
 * `change_item` -> `column_name`) and ecotox3_change_color -> ecotox_main_3_change_colors (no key in legacy,
 * a cell is the exact pair `ecotox_id` + `change_item`).
 *
 * Everything is checked before the first write: all five legacy tables are readable, every legacy column of
 * the three main tables has a column of the same name in PostgreSQL, the colour table has no duplicate cell,
 * and no colour row lacks its ecotox_id, change_item or color. Any failure stops the run with nothing written.
 *
 * Main tables: a missing row is inserted, a row that differs in any column (or in `substance_id`, taken from
 * the SusDat code of `sus_id`, NULL when missing or ambiguous) is updated in the changed columns only. Empty
 * text stays '' (not NULL), '0000-00-00' dates become NULL. Rows only in NDS 2.0 are reported, never changed,
 * hidden or logged: the main tables have no `deleted_at`.
 *
 * Changes and colours: same insert and update rule, but empty text becomes NULL, `user_id` 0 or an id missing
 * in `users` becomes NULL (counted and sampled), and a hidden row that legacy has is shown again. Rows
 * PostgreSQL has and legacy lacks are hidden by soft delete (`deleted_at`), never deleted, and already hidden
 * rows are left untouched. Rows are matched against ALL PostgreSQL rows, visible and hidden.
 *
 * The legacy connection is locked read-only. Every insert, update and hide is logged in
 * `ecotox_legacy_sync_log` so EcotoxExperimentalLegacySyncRestoreSeeder can reverse the run. Each chunk and
 * its log rows are written in one transaction. `created_at` of existing rows is never written.
 *
 * php artisan db:seed --class='Database\Seeders\Ecotox\EcotoxExperimentalLegacySyncSeeder' --force
 */
class EcotoxExperimentalLegacySyncSeeder extends Seeder
{
    private const LOG_TABLE = 'ecotox_legacy_sync_log';

    private const CHUNK = 2000;

    private const LEGACY_SCHEMA = 'ecotox';

    private const CHANGES_TABLE = 'ecotox_main_3_changes';

    private const CHANGES_LEGACY = 'ecotox3_change';

    private const COLORS_TABLE = 'ecotox_main_3_change_colors';

    private const COLORS_LEGACY = 'ecotox3_change_color';

    /** @var array<string, string> PostgreSQL table => legacy table of the three main tables */
    private const MAIN_TABLES = [
        'ecotox_main_original' => 'ecotox1',
        'ecotox_main_harmonised' => 'ecotox2',
        'ecotox_main_3' => 'ecotox3',
    ];

    /** @var array<string, string> compared column => kind of ecotox_main_3_changes */
    private const CHANGE_KINDS = [
        'column_name' => 'nulltext',
        'user_id' => 'user',
        'change_date' => 'datetime',
        'ecotox_id' => 'nulltext',
        'change_old' => 'nulltext',
        'change_new' => 'nulltext',
        'change_type' => 'int',
        'deleted_at' => 'datetime',
    ];

    /** @var array<string, string> compared column => kind of ecotox_main_3_change_colors */
    private const COLOR_KINDS = [
        'color' => 'int',
        'user_id' => 'user',
        'deleted_at' => 'datetime',
    ];

    private string $runId = '';

    private string $runAt = '';

    /** @var array<int|string, int> SusDat code => susdat_substances.id */
    private array $substanceMap = [];

    /** @var array<int, true> */
    private array $userIds = [];

    /** @var array<string, array{ecotox_id: string, column_name: string, color: int|null, user_id: int|null}> */
    private array $colorCells = [];

    /** @var array<string, array<string, mixed>> per PostgreSQL table, the figures printed in the summary */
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
        $this->raiseMemoryLimit();
        $this->sendExactFloats();

        $startedAt = microtime(true);
        $legacy = DB::connection('legacy_empodat');

        $this->say(ReadOnlyGuard::lock($legacy));

        $legacyCounts = $this->countLegacyTables();
        $plans = $this->planMainTables();
        $this->loadColorCells();
        $this->userIds = array_fill_keys(DB::table('users')->pluck('id')->map(static fn (mixed $id): int => (int) $id)->all(), true);
        $this->loadSubstanceMap();

        $this->runId = (string) Str::uuid();
        $this->runAt = now()->format('Y-m-d H:i:s');
        $this->say('run_id='.$this->runId);
        foreach ($legacyCounts as $legacyTable => $count) {
            $this->say(sprintf('legacy %s rows=%d', $legacyTable, $count));
        }

        foreach ($plans as $table => $plan) {
            $this->syncMainTable($table, $plan);
        }
        $this->syncChanges();
        $this->syncColors();

        $this->printSummary($startedAt);
    }

    /**
     * @return array<string, int> legacy table => row count
     */
    private function countLegacyTables(): array
    {
        $legacy = DB::connection('legacy_empodat');
        $tables = array_merge(array_values(self::MAIN_TABLES), [self::CHANGES_LEGACY, self::COLORS_LEGACY]);
        $counts = [];
        $current = '';
        try {
            foreach ($tables as $legacyTable) {
                $current = self::LEGACY_SCHEMA.'.'.$legacyTable;
                $counts[$current] = (int) $legacy->table($current)->count();
            }
        } catch (Throwable $e) {
            throw new RuntimeException(
                'Cannot read legacy table '.$current.': the legacy user in .env cannot read database `ecotox`. Nothing was written. ('.$e->getMessage().')',
                0,
                $e,
            );
        }

        return $counts;
    }

    /**
     * Compares the legacy columns of each main table with the PostgreSQL columns and derives the kind of every
     * column from the PostgreSQL data type.
     *
     * @return array<string, array{legacy: string, kinds: array<string, string>, hasId: bool}>
     */
    private function planMainTables(): array
    {
        $legacy = DB::connection('legacy_empodat');
        $plans = [];
        foreach (self::MAIN_TABLES as $table => $legacyTable) {
            $legacyColumns = [];
            foreach ($legacy->select('SELECT column_name AS column_name FROM information_schema.columns WHERE table_schema = ? AND table_name = ? ORDER BY ordinal_position', [self::LEGACY_SCHEMA, $legacyTable]) as $row) {
                $legacyColumns[] = (string) $row->column_name;
            }
            $pgColumns = DB::table('information_schema.columns')
                ->whereRaw('table_schema = current_schema()')
                ->where('table_name', $table)
                ->pluck('data_type', 'column_name')
                ->all();

            $kinds = [];
            foreach ($legacyColumns as $column) {
                if (! isset($pgColumns[$column])) {
                    throw new RuntimeException(sprintf('Legacy column %s.%s.%s has no column in %s. Nothing was written.', self::LEGACY_SCHEMA, $legacyTable, $column, $table));
                }
                $kinds[$column] = $this->kindOf((string) $pgColumns[$column]);
            }
            if (! isset($kinds['ecotox_id'])) {
                throw new RuntimeException(sprintf('Legacy table %s.%s has no column ecotox_id. Nothing was written.', self::LEGACY_SCHEMA, $legacyTable));
            }

            $plans[$table] = ['legacy' => self::LEGACY_SCHEMA.'.'.$legacyTable, 'kinds' => $kinds, 'hasId' => isset($pgColumns['id'])];
        }

        return $plans;
    }

    private function kindOf(string $dataType): string
    {
        return match ($dataType) {
            'smallint', 'integer', 'bigint' => 'int',
            'double precision', 'real', 'numeric' => 'float',
            'date' => 'date',
            default => 'text',
        };
    }

    /**
     * Loads every legacy colour row into $colorCells, keyed by the exact (ecotox_id, change_item) pair.
     */
    private function loadColorCells(): void
    {
        $legacy = DB::connection('legacy_empodat');
        $seen = [];
        $duplicates = [];
        foreach ($legacy->table(self::LEGACY_SCHEMA.'.'.self::COLORS_LEGACY)->select(['change_item', 'ecotox_id', 'color', 'user_id'])->get() as $row) {
            if ($row->ecotox_id === null || $row->change_item === null || $row->color === null) {
                throw new RuntimeException('Legacy ecotox3_change_color has a row without ecotox_id, change_item or color. Nothing was written.');
            }
            $key = $this->cellKey((string) $row->ecotox_id, (string) $row->change_item);
            if (isset($seen[$key])) {
                $duplicates[$key] = (string) $row->ecotox_id.' / '.(string) $row->change_item;

                continue;
            }
            $seen[$key] = true;
            $this->colorCells[$key] = [
                'ecotox_id' => (string) $row->ecotox_id,
                'column_name' => (string) $row->change_item,
                'color' => $this->normalise('int', $row->color),
                'user_id' => $this->rawUserId($row->user_id),
            ];
        }
        if ($duplicates !== []) {
            throw new RuntimeException(sprintf('Legacy ecotox3_change_color has %d cells with more than one row (first: %s). Nothing was written.', count($duplicates), reset($duplicates)));
        }
    }

    private function cellKey(string $ecotoxId, string $columnName): string
    {
        return $ecotoxId."\0".$columnName;
    }

    /**
     * @param  array{legacy: string, kinds: array<string, string>, hasId: bool}  $plan
     */
    private function syncMainTable(string $table, array $plan): void
    {
        $legacy = DB::connection('legacy_empodat');
        $pg = DB::connection();
        $this->say('');
        $this->say('--- '.$table.' ---');

        $kinds = $plan['kinds'];
        $legacyColumns = array_keys($kinds);
        $kinds['substance_id'] = 'int';
        $compared = array_values(array_diff(array_keys($kinds), ['ecotox_id']));
        $pgSelect = array_merge($legacyColumns, ['substance_id', 'updated_at']);
        $writeColumns = array_merge($legacyColumns, ['substance_id', 'created_at', 'updated_at']);
        $insertBatch = max(1, intdiv(60000, count($writeColumns)));

        if ($plan['hasId']) {
            $this->alignIdSequence($table);
        }

        $stats = $this->newStats();
        $legacyKeys = [];
        $chunks = 0;
        $last = '';

        while (true) {
            $rows = $legacy->table($plan['legacy'])
                ->select($legacyColumns)
                ->where('ecotox_id', '>', $last)
                ->orderBy('ecotox_id')
                ->limit(self::CHUNK)
                ->get();
            if ($rows->isEmpty()) {
                break;
            }

            $wanted = [];
            foreach ($rows as $row) {
                $raw = (array) $row;
                $values = [];
                foreach ($legacyColumns as $column) {
                    $values[$column] = $this->normalise($kinds[$column], $raw[$column] ?? null);
                }
                $wanted[(string) $values['ecotox_id']] = $values;
            }
            $last = (string) $rows->last()->ecotox_id;
            $stats['legacy'] += count($wanted);

            $existing = [];
            foreach ($pg->table($table)->select($pgSelect)->whereIn('ecotox_id', array_map('strval', array_keys($wanted)))->get() as $pgRow) {
                $existing[(string) $pgRow->ecotox_id] = (array) $pgRow;
            }

            $inserts = [];
            $updates = [];
            $logs = [];
            foreach ($wanted as $rawKey => $values) {
                $key = (string) $rawKey;
                $legacyKeys[$key] = true;
                $code = ($values['sus_id'] ?? null) === null ? null : str_pad((string) $values['sus_id'], 8, '0', STR_PAD_LEFT);
                $values['substance_id'] = $code === null ? null : ($this->substanceMap[$code] ?? null);
                if ($values['substance_id'] === null) {
                    $stats['withoutSubstance']++;
                    if (count($stats['withoutSubstanceSample']) < 20) {
                        $stats['withoutSubstanceSample'][] = $code ?? 'NULL';
                    }
                }

                if (! isset($existing[$key])) {
                    $inserts[] = $this->ordered($values + ['created_at' => $this->runAt, 'updated_at' => $this->runAt], $writeColumns);
                    $logs[] = $this->logRow($table, $key, 'insert', null);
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
                $updates[] = [$key, $set];
                $logs[] = $this->logRow($table, $key, 'update', $this->rawBefore($current, $changed));
                $stats['updated']++;
            }

            if ($logs !== []) {
                $pg->transaction(function () use ($pg, $table, $inserts, $updates, $logs, $insertBatch): void {
                    foreach (array_chunk($inserts, $insertBatch) as $batch) {
                        $pg->table($table)->insert($batch);
                    }
                    foreach ($updates as [$key, $set]) {
                        $pg->table($table)->where('ecotox_id', $key)->update($set);
                    }
                    foreach (array_chunk($logs, 1000) as $batch) {
                        $pg->table(self::LOG_TABLE)->insert($batch);
                    }
                });
            }

            $chunks++;
            if ($chunks % 20 === 0) {
                $this->say(sprintf('%s chunk %d: inserted=%d updated=%d unchanged=%d', $table, $chunks, $stats['inserted'], $stats['updated'], $stats['unchanged']));
            }
            unset($rows, $wanted, $existing, $inserts, $updates, $logs);
        }

        $stats['onlyInNds'] = 0;
        $stats['onlyInNdsSample'] = [];
        $lastKey = '';
        while (true) {
            $keys = $pg->table($table)->where('ecotox_id', '>', $lastKey)->orderBy('ecotox_id')->limit(self::CHUNK)->pluck('ecotox_id')->all();
            if ($keys === []) {
                break;
            }
            $lastKey = (string) end($keys);
            foreach ($keys as $key) {
                if (! isset($legacyKeys[(string) $key])) {
                    $stats['onlyInNds']++;
                    if (count($stats['onlyInNdsSample']) < 20) {
                        $stats['onlyInNdsSample'][] = (string) $key;
                    }
                }
            }
        }

        $this->finishStats($table, $stats);
    }

    private function syncChanges(): void
    {
        $legacy = DB::connection('legacy_empodat');
        $pg = DB::connection();
        $table = self::CHANGES_TABLE;
        $this->say('');
        $this->say('--- '.$table.' ---');

        $kinds = self::CHANGE_KINDS;
        $compared = array_keys($kinds);
        $pgSelect = array_merge(['id'], $compared, ['updated_at']);
        $writeColumns = array_merge(['id'], $compared, ['created_at', 'updated_at']);
        $insertBatch = max(1, intdiv(60000, count($writeColumns)));

        $stats = $this->newStats();
        $stats['user0'] = 0;
        $stats['user0Sample'] = [];
        $stats['userUnknown'] = 0;
        $stats['userUnknownSample'] = [];
        $legacyIds = [];
        $chunks = 0;
        $last = 0;

        while (true) {
            $rows = $legacy->table(self::LEGACY_SCHEMA.'.'.self::CHANGES_LEGACY)
                ->select(['change_id', 'change_item', 'user_id', 'change_date', 'ecotox_id', 'change_old', 'change_new', 'change_type'])
                ->where('change_id', '>', $last)
                ->orderBy('change_id')
                ->limit(self::CHUNK)
                ->get();
            if ($rows->isEmpty()) {
                break;
            }

            $wanted = [];
            foreach ($rows as $row) {
                $raw = (array) $row;
                $raw['column_name'] = $raw['change_item'];
                $id = (int) $raw['change_id'];
                $values = [];
                foreach ($kinds as $column => $kind) {
                    $values[$column] = $column === 'deleted_at' ? null : $this->normalise($kind, $raw[$column] ?? null);
                }
                $this->countUser($raw['user_id'], $id, $stats);
                $wanted[$id] = $values;
            }
            $last = (int) $rows->last()->change_id;
            $stats['legacy'] += count($wanted);

            $existing = [];
            foreach ($pg->table($table)->select($pgSelect)->whereIn('id', array_keys($wanted))->get() as $pgRow) {
                $existing[(int) $pgRow->id] = (array) $pgRow;
            }

            $inserts = [];
            $updates = [];
            $logs = [];
            foreach ($wanted as $id => $values) {
                $legacyIds[$id] = true;

                if (! isset($existing[$id])) {
                    $inserts[] = $this->ordered(['id' => $id] + $values + ['created_at' => $this->runAt, 'updated_at' => $this->runAt], $writeColumns);
                    $logs[] = $this->logRow($table, (string) $id, 'insert', null);
                    $stats['inserted']++;

                    continue;
                }

                $current = $existing[$id];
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
                if ($current['deleted_at'] !== null) {
                    $stats['shownAgain']++;
                }
                $updates[] = [$id, $set];
                $logs[] = $this->logRow($table, (string) $id, 'update', $this->rawBefore($current, $changed));
                $stats['updated']++;
            }

            if ($logs !== []) {
                $pg->transaction(function () use ($pg, $table, $inserts, $updates, $logs, $insertBatch): void {
                    foreach (array_chunk($inserts, $insertBatch) as $batch) {
                        $pg->table($table)->insert($batch);
                    }
                    foreach ($updates as [$id, $set]) {
                        $pg->table($table)->where('id', $id)->update($set);
                    }
                    foreach (array_chunk($logs, 1000) as $batch) {
                        $pg->table(self::LOG_TABLE)->insert($batch);
                    }
                });
            }

            $chunks++;
            if ($chunks % 20 === 0) {
                $this->say(sprintf('%s chunk %d: inserted=%d updated=%d unchanged=%d', $table, $chunks, $stats['inserted'], $stats['updated'], $stats['unchanged']));
            }
            unset($rows, $wanted, $existing, $inserts, $updates, $logs);
        }

        $this->alignIdSequence($table);

        $lastKey = 0;
        while (true) {
            $rows = $pg->table($table)
                ->select(['id', 'deleted_at', 'updated_at'])
                ->where('id', '>', $lastKey)
                ->orderBy('id')
                ->limit(self::CHUNK)
                ->get();
            if ($rows->isEmpty()) {
                break;
            }
            $lastKey = (int) $rows->last()->id;

            $hideKeys = [];
            $logs = [];
            foreach ($rows as $row) {
                $id = (int) $row->id;
                if (isset($legacyIds[$id])) {
                    continue;
                }
                if ($row->deleted_at !== null) {
                    $stats['alreadyHidden']++;

                    continue;
                }
                $hideKeys[] = $id;
                $logs[] = $this->logRow($table, (string) $id, 'hide', ['deleted_at' => null, 'updated_at' => $row->updated_at]);
                if (count($stats['hiddenSample']) < 20) {
                    $stats['hiddenSample'][] = (string) $id;
                }
            }

            if ($hideKeys !== []) {
                $pg->transaction(function () use ($pg, $table, $hideKeys, $logs): void {
                    $pg->table($table)->whereIn('id', $hideKeys)->update(['deleted_at' => $this->runAt, 'updated_at' => $this->runAt]);
                    $pg->table(self::LOG_TABLE)->insert($logs);
                });
                $stats['hidden'] += count($hideKeys);
            }
            unset($rows, $hideKeys, $logs);
        }

        $this->finishStats($table, $stats);
    }

    private function syncColors(): void
    {
        $pg = DB::connection();
        $table = self::COLORS_TABLE;
        $this->say('');
        $this->say('--- '.$table.' ---');

        $kinds = self::COLOR_KINDS;
        $compared = array_keys($kinds);
        $writeColumns = ['ecotox_id', 'column_name', 'color', 'user_id', 'deleted_at', 'created_at', 'updated_at'];
        $insertBatch = max(1, intdiv(60000, count($writeColumns)));

        $stats = $this->newStats();
        $stats['legacy'] = count($this->colorCells);
        $stats['user0'] = 0;
        $stats['user0Sample'] = [];
        $stats['userUnknown'] = 0;
        $stats['userUnknownSample'] = [];

        $existing = [];
        foreach ($pg->table($table)->select(array_merge(['id', 'ecotox_id', 'column_name'], $compared, ['updated_at']))->orderBy('id')->get() as $pgRow) {
            $existing[$this->cellKey((string) $pgRow->ecotox_id, (string) $pgRow->column_name)] = (array) $pgRow;
        }

        $inserts = [];
        $insertKeys = [];
        $updates = [];
        $logs = [];
        foreach ($this->colorCells as $key => $cell) {
            $this->countUser($cell['user_id'], $cell['ecotox_id'].' / '.$cell['column_name'], $stats);
            $values = ['color' => $cell['color'], 'user_id' => $this->normalise('user', $cell['user_id']), 'deleted_at' => null];

            if (! isset($existing[$key])) {
                $inserts[] = $this->ordered(['ecotox_id' => $cell['ecotox_id'], 'column_name' => $cell['column_name']] + $values + ['created_at' => $this->runAt, 'updated_at' => $this->runAt], $writeColumns);
                $insertKeys[] = $key;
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
            if ($current['deleted_at'] !== null) {
                $stats['shownAgain']++;
            }
            $updates[] = [(int) $current['id'], $set];
            $logs[] = $this->logRow($table, (string) $current['id'], 'update', $this->rawBefore($current, $changed));
            $stats['updated']++;
        }

        $hideIds = [];
        foreach ($existing as $key => $current) {
            if (isset($this->colorCells[$key])) {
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

        if ($logs !== [] || $inserts !== []) {
            $pg->transaction(function () use ($pg, $table, $inserts, $insertKeys, $updates, $hideIds, $logs, $insertBatch): void {
                foreach (array_chunk($inserts, $insertBatch) as $batch) {
                    $pg->table($table)->insert($batch);
                }
                if ($insertKeys !== []) {
                    $ecotoxIds = array_values(array_unique(array_map(fn (string $key): string => explode("\0", $key, 2)[0], $insertKeys)));
                    $newIds = [];
                    foreach (array_chunk($ecotoxIds, 1000) as $idChunk) {
                        foreach ($pg->table($table)->whereIn('ecotox_id', $idChunk)->select(['id', 'ecotox_id', 'column_name'])->get() as $row) {
                            $newIds[$this->cellKey((string) $row->ecotox_id, (string) $row->column_name)] = (int) $row->id;
                        }
                    }
                    foreach ($insertKeys as $key) {
                        $logs[] = $this->logRow($table, (string) $newIds[$key], 'insert', null);
                    }
                }
                foreach ($updates as [$id, $set]) {
                    $pg->table($table)->where('id', $id)->update($set);
                }
                if ($hideIds !== []) {
                    $pg->table($table)->whereIn('id', $hideIds)->update(['deleted_at' => $this->runAt, 'updated_at' => $this->runAt]);
                }
                foreach (array_chunk($logs, 1000) as $batch) {
                    $pg->table(self::LOG_TABLE)->insert($batch);
                }
            });
        }

        $this->finishStats($table, $stats);
    }

    /**
     * @return array<string, mixed>
     */
    private function newStats(): array
    {
        return [
            'legacy' => 0,
            'inserted' => 0,
            'updated' => 0,
            'columnChanges' => [],
            'unchanged' => 0,
            'shownAgain' => 0,
            'hidden' => 0,
            'hiddenSample' => [],
            'alreadyHidden' => 0,
            'onlyInNds' => null,
            'onlyInNdsSample' => [],
            'withoutSubstance' => null,
            'withoutSubstanceSample' => [],
            'user0' => null,
            'user0Sample' => [],
            'userUnknown' => null,
            'userUnknownSample' => [],
        ];
    }

    /**
     * @param  array<string, mixed>  $stats
     */
    private function finishStats(string $table, array $stats): void
    {
        arsort($stats['columnChanges']);
        $this->stats[$table] = $stats;
        $this->say(sprintf('inserted=%d updated=%d unchanged=%d shown again=%d hidden=%d', $stats['inserted'], $stats['updated'], $stats['unchanged'], $stats['shownAgain'], $stats['hidden']));
    }

    /**
     * The user_id as legacy holds it, before 0 and unknown users are turned into NULL.
     */
    private function rawUserId(mixed $value): ?int
    {
        return $value === null ? null : (int) $value;
    }

    /**
     * Counts a legacy user_id that normalises to NULL: 0 and ids missing in `users`.
     *
     * @param  array<string, mixed>  $stats
     */
    private function countUser(mixed $rawUserId, int|string $label, array &$stats): void
    {
        if ($rawUserId === null) {
            return;
        }
        $userId = (int) $rawUserId;
        if ($userId === 0) {
            $stats['user0']++;
            if (count($stats['user0Sample']) < 20) {
                $stats['user0Sample'][] = (string) $label;
            }
        } elseif (! isset($this->userIds[$userId])) {
            $stats['userUnknown']++;
            if (count($stats['userUnknownSample']) < 20) {
                $stats['userUnknownSample'][] = $label.' (user '.$userId.')';
            }
        }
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
                $this->say('  first 20 keys: '.implode(', ', $s['hiddenSample']));
            }
            $this->say('already hidden:          '.$s['alreadyHidden'].' (left untouched)');
            if ($s['onlyInNds'] !== null) {
                $this->say('only in NDS 2.0:         '.$s['onlyInNds'].' (not changed)');
                if ($s['onlyInNdsSample'] !== []) {
                    $this->say('  first 20: '.implode(', ', $s['onlyInNdsSample']));
                }
            }
            if ($s['withoutSubstance'] !== null) {
                $this->say('rows without substance:  '.$s['withoutSubstance']);
                if ($s['withoutSubstanceSample'] !== []) {
                    $this->say('  first 20: '.implode(', ', $s['withoutSubstanceSample']));
                }
            }
            if ($s['user0'] !== null) {
                $this->say('user 0 -> NULL:          '.$s['user0']);
                if ($s['user0Sample'] !== []) {
                    $this->say('  first 20: '.implode(', ', $s['user0Sample']));
                }
                $this->say('user not in users -> NULL: '.$s['userUnknown']);
                if ($s['userUnknownSample'] !== []) {
                    $this->say('  first 20: '.implode(', ', $s['userUnknownSample']));
                }
            }
        }
        $this->say('');
        $this->say('duration:                '.round(microtime(true) - $startedAt, 1).' s');
    }

    /**
     * Brings a value to its kind on both sides, so equal values compare equal. NULL stays NULL.
     * `text` is the exact string, `nulltext` the exact string with '' as NULL, `user` an id that exists in
     * `users` (0 and unknown ids are NULL), an invalid or zero date is NULL.
     */
    private function normalise(string $kind, mixed $value): int|float|string|null
    {
        if ($value === null) {
            return null;
        }

        return match ($kind) {
            'int' => (int) $value,
            'float' => (float) $value,
            'date' => $this->normaliseDate((string) $value, 10, '/^(\d{4})-(\d{2})-(\d{2})/'),
            'datetime' => $this->normaliseDate((string) $value, 19, '/^(\d{4})-(\d{2})-(\d{2}) \d{2}:\d{2}:\d{2}/'),
            'nulltext' => (string) $value === '' ? null : (string) $value,
            'user' => (int) $value === 0 || ! isset($this->userIds[(int) $value]) ? null : (int) $value,
            default => (string) $value,
        };
    }

    private function normaliseDate(string $value, int $length, string $pattern): ?string
    {
        if (preg_match($pattern, $value, $m) !== 1 || ! checkdate((int) $m[2], (int) $m[3], (int) $m[1])) {
            return null;
        }

        return substr($value, 0, $length);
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
     * which lets the restore seeder put the row back exactly.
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
     * Moves the id sequence past MAX(id), so inserted rows never collide with ids written explicitly.
     * An empty table starts at id 1.
     */
    private function alignIdSequence(string $table): void
    {
        DB::statement("SELECT setval(pg_get_serial_sequence('".$table."', 'id'), (SELECT COALESCE(MAX(id), 0) + 1 FROM ".$table.'), false)');
    }

    /**
     * PDO sends PHP floats to PostgreSQL as text with the `precision` ini setting (14 significant
     * digits by default), which cuts legacy doubles. -1 sends the shortest exact form.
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
        if ($bytes < 2 * 1024 ** 3) {
            ini_set('memory_limit', '2048M');
        }
    }

    private function say(string $message): void
    {
        $this->command?->info($message);
    }
}
