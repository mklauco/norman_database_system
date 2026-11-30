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
 * Copies five legacy ECOTOX tables from the MariaDB schema `ecotox` into PostgreSQL:
 * `ecotox_lowestpnec_add` (keyed by `lowesta_id`) and the four vote tables
 * `ecotox_vote`, `ecotox_vote_add`, `ecotox_vote_lowest`, `ecotox_vote_lowest_add` (legacy tables of the
 * same names, which have NO primary key). Empty text is stored as NULL on both sides of the comparison.
 *
 * ecotox_lowestpnec_add: rows are matched on `lowesta_id` against ALL PostgreSQL rows, visible and hidden.
 * A missing row is inserted, a row that differs in any column (or in `substance_id`, or is hidden) is
 * updated and shown again, `created_at` of existing rows is never written. `substance_id` comes from the
 * SusDat code of `sus_id` (NULL when missing or ambiguous). PostgreSQL rows legacy lacks are hidden by soft
 * delete (`deleted_at`), never deleted, and their values are not touched.
 *
 * Vote tables: a row is identified by the normalised values of all its legacy columns (its signature), and
 * the tables are compared as multisets. For each signature with legacy count k, visible PostgreSQL rows V
 * and hidden rows H: if k is greater than |V|, the hidden rows with the lowest ids are shown again first
 * and the rest is inserted as new rows; if k is less than |V|, the visible rows with the highest ids are
 * hidden by soft delete; a signature legacy no longer has hides all its visible rows. Rows are never deleted.
 *
 * The legacy connection is locked read-only. Every insert, update and hide is logged in
 * `ecotox_legacy_sync_log` (one run_id for all five tables) so EcotoxVoteLegacySyncRestoreSeeder can reverse
 * the run. Needs more than the default memory: the signatures of the largest vote table (about 565 000
 * rows) are held in memory as 16-byte hashes, so the limit is raised to 2048M.
 *
 * php artisan db:seed --class='Database\Seeders\Ecotox\EcotoxVoteLegacySyncSeeder' --force
 */
class EcotoxVoteLegacySyncSeeder extends Seeder
{
    private const LOG_TABLE = 'ecotox_legacy_sync_log';

    private const CHUNK = 2000;

    private const KEYED_TABLE = 'ecotox_lowestpnec_add';

    private const KEYED_LEGACY = 'ecotox.ecotox_lowestpnec_add';

    /** @var array<string, string> column => kind (int, float, text, date) of the keyed table */
    private const KEYED_COLUMNS = [
        'lowesta_id' => 'int',
        'lowesta_matrix' => 'text',
        'sus_id' => 'int',
        'lowest_id' => 'int',
        'lowesta_pnec_type' => 'text',
        'lowesta_institution' => 'text',
        'lowesta_test_endpoint' => 'text',
        'lowesta_justification' => 'text',
        'lowesta_AF' => 'text',
        'lowesta_pnec_value' => 'float',
        'lowesta_derivation_method' => 'text',
        'lowesta_editor' => 'int',
        'lowesta_active' => 'int',
        'lowesta_year' => 'date',
        'base_name' => 'text',
        'base_id' => 'text',
    ];

    /** @var array<string, array{legacy: string, columns: array<string, string>}> */
    private const VOTE_TABLES = [
        'ecotox_vote' => [
            'legacy' => 'ecotox.ecotox_vote',
            'columns' => ['ecotox_id' => 'text', 'type_matrix' => 'int', 'user_id' => 'int', 'key_value' => 'text'],
        ],
        'ecotox_vote_add' => [
            'legacy' => 'ecotox.ecotox_vote_add',
            'columns' => ['der_id' => 'int', 'ecotox_id' => 'text', 'key_value' => 'text'],
        ],
        'ecotox_vote_lowest' => [
            'legacy' => 'ecotox.ecotox_vote_lowest',
            'columns' => ['der_id' => 'text', 'norman_pnec_id' => 'text', 'lowesta_id' => 'text', 'type_matrix' => 'int', 'user_id' => 'int', 'key_value' => 'int'],
        ],
        'ecotox_vote_lowest_add' => [
            'legacy' => 'ecotox.ecotox_vote_lowest_add',
            'columns' => ['lowest_id' => 'int', 'der_id' => 'text', 'norman_pnec_id' => 'text', 'lowesta_id' => 'text', 'key_value' => 'int'],
        ],
    ];

    private const INSERT_BATCH = 5000;

    private string $runId = '';

    private string $runAt = '';

    /** @var array<int|string, int> SusDat code => susdat_substances.id */
    private array $substanceMap = [];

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

        $legacyTables = [self::KEYED_LEGACY];
        foreach (self::VOTE_TABLES as $spec) {
            $legacyTables[] = $spec['legacy'];
        }
        $legacyCounts = [];
        $current = '';
        try {
            foreach ($legacyTables as $legacyTable) {
                $current = $legacyTable;
                $legacyCounts[$legacyTable] = (int) $legacy->table($legacyTable)->count();
            }
        } catch (Throwable $e) {
            throw new RuntimeException(
                'Cannot read legacy table '.$current.': the legacy user in .env cannot read database `ecotox`. Nothing was written. ('.$e->getMessage().')',
                0,
                $e,
            );
        }

        $this->runId = (string) Str::uuid();
        $this->runAt = now()->format('Y-m-d H:i:s');
        $this->say('run_id='.$this->runId);
        foreach ($legacyCounts as $legacyTable => $count) {
            $this->say(sprintf('legacy %s rows=%d', $legacyTable, $count));
        }

        $this->syncKeyedTable();
        foreach (self::VOTE_TABLES as $table => $spec) {
            $this->syncVoteTable($table, $spec['legacy'], $spec['columns']);
        }

        $this->printSummary($startedAt);
    }

    /**
     * Syncs ecotox_lowestpnec_add keyed on lowesta_id: insert, update and show again, then hide.
     */
    private function syncKeyedTable(): void
    {
        $legacy = DB::connection('legacy_empodat');
        $pg = DB::connection();
        $table = self::KEYED_TABLE;
        $this->say('');
        $this->say('--- '.$table.' ---');

        $this->loadSubstanceMap();
        $this->alignIdSequence($table);

        $kinds = self::KEYED_COLUMNS + ['substance_id' => 'int', 'deleted_at' => 'date'];
        $legacyColumns = array_keys(self::KEYED_COLUMNS);
        $compared = array_values(array_diff(array_keys($kinds), ['lowesta_id']));
        $pgSelect = array_merge(array_keys($kinds), ['created_at', 'updated_at']);
        $writeColumns = array_merge(array_keys($kinds), ['created_at', 'updated_at']);
        $updateColumns = array_values(array_diff($writeColumns, ['lowesta_id', 'created_at']));
        $upsertBatch = max(1, intdiv(60000, count($writeColumns)));

        $legacyRows = 0;
        $inserted = 0;
        $updated = 0;
        $unchanged = 0;
        $shownAgain = 0;
        $withoutSubstance = 0;
        $withoutSubstanceSample = [];
        $columnChanges = [];
        $legacyKeys = [];
        $last = 0;

        while (true) {
            $rows = $legacy->table(self::KEYED_LEGACY)
                ->select($legacyColumns)
                ->where('lowesta_id', '>', $last)
                ->orderBy('lowesta_id')
                ->limit(self::CHUNK)
                ->get();
            if ($rows->isEmpty()) {
                break;
            }

            $wanted = [];
            foreach ($rows as $row) {
                $values = $this->normaliseRow((array) $row, self::KEYED_COLUMNS);
                $wanted[(int) $values['lowesta_id']] = $values;
            }
            $last = (int) array_key_last($wanted);
            $legacyRows += count($wanted);

            $existing = [];
            foreach ($pg->table($table)->select($pgSelect)->whereIn('lowesta_id', array_keys($wanted))->get() as $pgRow) {
                $existing[(int) $pgRow->lowesta_id] = (array) $pgRow;
            }

            $upserts = [];
            $logs = [];
            foreach ($wanted as $key => $values) {
                $legacyKeys[$key] = true;
                $code = $values['sus_id'] === null ? null : str_pad((string) $values['sus_id'], 8, '0', STR_PAD_LEFT);
                $values['substance_id'] = $code === null ? null : ($this->substanceMap[$code] ?? null);
                if ($values['substance_id'] === null) {
                    $withoutSubstance++;
                    if (count($withoutSubstanceSample) < 20) {
                        $withoutSubstanceSample[] = $code ?? 'NULL';
                    }
                }
                $values['deleted_at'] = null;

                if (! isset($existing[$key])) {
                    $upserts[] = $this->ordered($values + ['created_at' => $this->runAt, 'updated_at' => $this->runAt], $writeColumns);
                    $logs[] = $this->logRow($table, (string) $key, 'insert', null);
                    $inserted++;

                    continue;
                }

                $currentRow = $existing[$key];
                $changed = [];
                foreach ($compared as $column) {
                    if ($this->normalise($kinds[$column], $currentRow[$column] ?? null) !== $values[$column]) {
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
                if ($currentRow['deleted_at'] !== null) {
                    $shownAgain++;
                }
                $upserts[] = $this->ordered($values + ['created_at' => $currentRow['created_at'], 'updated_at' => $this->runAt], $writeColumns);
                $logs[] = $this->logRow($table, (string) $key, 'update', $this->rawBefore($currentRow, $changed));
                $updated++;
            }

            if ($upserts !== []) {
                $pg->transaction(function () use ($pg, $table, $upserts, $logs, $upsertBatch, $updateColumns): void {
                    foreach (array_chunk($upserts, $upsertBatch) as $batch) {
                        $pg->table($table)->upsert($batch, ['lowesta_id'], $updateColumns);
                    }
                    foreach (array_chunk($logs, 1000) as $batch) {
                        $pg->table(self::LOG_TABLE)->insert($batch);
                    }
                });
            }
            unset($rows, $wanted, $existing, $upserts, $logs);
        }

        $hidden = 0;
        $hiddenSample = [];
        $alreadyHidden = 0;
        $lastKey = 0;
        while (true) {
            $rows = $pg->table($table)
                ->select(['lowesta_id', 'deleted_at', 'updated_at'])
                ->where('lowesta_id', '>', $lastKey)
                ->orderBy('lowesta_id')
                ->limit(self::CHUNK)
                ->get();
            if ($rows->isEmpty()) {
                break;
            }
            $lastKey = (int) $rows->last()->lowesta_id;

            $hideKeys = [];
            $logs = [];
            foreach ($rows as $row) {
                $key = (int) $row->lowesta_id;
                if (isset($legacyKeys[$key])) {
                    continue;
                }
                if ($row->deleted_at !== null) {
                    $alreadyHidden++;

                    continue;
                }
                $hideKeys[] = $key;
                $logs[] = $this->logRow($table, (string) $key, 'hide', ['deleted_at' => null, 'updated_at' => $row->updated_at]);
                if (count($hiddenSample) < 20) {
                    $hiddenSample[] = $key;
                }
            }

            if ($hideKeys !== []) {
                $pg->transaction(function () use ($pg, $table, $hideKeys, $logs): void {
                    $pg->table($table)->whereIn('lowesta_id', $hideKeys)->update(['deleted_at' => $this->runAt, 'updated_at' => $this->runAt]);
                    $pg->table(self::LOG_TABLE)->insert($logs);
                });
                $hidden += count($hideKeys);
            }
            unset($rows, $hideKeys, $logs);
        }

        arsort($columnChanges);
        $this->stats[$table] = [
            'legacy' => $legacyRows,
            'inserted' => $inserted,
            'updated' => $updated,
            'columnChanges' => $columnChanges,
            'unchanged' => $unchanged,
            'shownAgain' => $shownAgain,
            'hidden' => $hidden,
            'hiddenSample' => $hiddenSample,
            'alreadyHidden' => $alreadyHidden,
            'withoutSubstance' => $withoutSubstance,
            'withoutSubstanceSample' => $withoutSubstanceSample,
        ];
        $this->say(sprintf('inserted=%d updated=%d unchanged=%d shown again=%d hidden=%d', $inserted, $updated, $unchanged, $shownAgain, $hidden));
    }

    /**
     * Syncs one vote table as a multiset of whole rows (see the class PHPDoc). Three passes keep memory low:
     * the legacy rows are counted by signature, the PostgreSQL rows are grouped by signature, and only when
     * rows must be inserted the legacy table is read once more to pick the rows that are still missing.
     *
     * @param  array<string, string>  $kinds  column => kind, in legacy column order
     */
    private function syncVoteTable(string $table, string $legacyTable, array $kinds): void
    {
        $legacy = DB::connection('legacy_empodat');
        $pg = DB::connection();
        $columns = array_keys($kinds);
        $this->say('');
        $this->say('--- '.$table.' ---');

        $this->alignIdSequence($table);

        $legacyRows = 0;
        $legacyCounts = [];
        foreach ($legacy->table($legacyTable)->select($columns)->cursor() as $row) {
            $signature = $this->signature($this->normaliseRow((array) $row, $kinds));
            $legacyCounts[$signature] = ($legacyCounts[$signature] ?? 0) + 1;
            $legacyRows++;
        }
        $this->say(sprintf('legacy rows counted: %d (%d distinct)', $legacyRows, count($legacyCounts)));

        $visible = [];
        $hidden = [];
        $hiddenTotal = 0;
        foreach ($pg->table($table)->select(array_merge(['id'], $columns, ['deleted_at', 'updated_at']))->lazyById(5000) as $row) {
            $signature = $this->signature($this->normaliseRow((array) $row, $kinds));
            if ($row->deleted_at === null) {
                $visible[$signature][] = (int) $row->id;
            } else {
                $hidden[$signature][] = [(int) $row->id, $row->deleted_at, $row->updated_at];
                $hiddenTotal++;
            }
        }
        $this->say(sprintf('postgres rows read: visible signatures=%d, hidden rows=%d', count($visible), $hiddenTotal));

        $needs = [];
        $showAgain = [];
        $hideIds = [];
        $unchanged = 0;
        foreach ($legacyCounts as $signature => $count) {
            $visibleIds = $visible[$signature] ?? [];
            $visibleCount = count($visibleIds);
            if ($count > $visibleCount) {
                $need = $count - $visibleCount;
                $hiddenRows = $hidden[$signature] ?? [];
                $take = min($need, count($hiddenRows));
                for ($i = 0; $i < $take; $i++) {
                    $showAgain[] = $hiddenRows[$i];
                }
                if ($need > $take) {
                    $needs[$signature] = $need - $take;
                }
                $unchanged += $visibleCount;

                continue;
            }
            $unchanged += $count;
            if ($count < $visibleCount) {
                foreach (array_slice($visibleIds, $count) as $id) {
                    $hideIds[] = $id;
                }
            }
        }
        foreach ($visible as $signature => $visibleIds) {
            if (! isset($legacyCounts[$signature])) {
                foreach ($visibleIds as $id) {
                    $hideIds[] = $id;
                }
            }
        }
        unset($legacyCounts, $visible, $hidden);

        $shownAgain = $this->showAgain($table, $showAgain);
        $hiddenNow = $this->hideRows($table, $hideIds);
        $hiddenSample = array_slice($hideIds, 0, 20);
        unset($showAgain, $hideIds);

        $inserted = $needs === [] ? 0 : $this->insertMissing($table, $legacyTable, $kinds, $needs);
        unset($needs);

        $this->stats[$table] = [
            'legacy' => $legacyRows,
            'inserted' => $inserted,
            'updated' => 0,
            'columnChanges' => [],
            'unchanged' => $unchanged,
            'shownAgain' => $shownAgain,
            'hidden' => $hiddenNow,
            'hiddenSample' => $hiddenSample,
            'alreadyHidden' => $hiddenTotal - $shownAgain,
            'withoutSubstance' => null,
            'withoutSubstanceSample' => [],
        ];
        $this->say(sprintf('inserted=%d unchanged=%d shown again=%d hidden=%d', $inserted, $unchanged, $shownAgain, $hiddenNow));
    }

    /**
     * Shows hidden rows again and logs each as 'update' with its old deleted_at and updated_at.
     *
     * @param  array<int, array{0: int, 1: mixed, 2: mixed}>  $rows  id, old deleted_at, old updated_at
     */
    private function showAgain(string $table, array $rows): int
    {
        $pg = DB::connection();
        foreach (array_chunk($rows, 1000) as $chunk) {
            $logs = [];
            $ids = [];
            foreach ($chunk as [$id, $oldDeletedAt, $oldUpdatedAt]) {
                $ids[] = $id;
                $logs[] = $this->logRow($table, (string) $id, 'update', ['deleted_at' => $oldDeletedAt, 'updated_at' => $oldUpdatedAt]);
            }
            $pg->transaction(function () use ($pg, $table, $ids, $logs): void {
                $pg->table($table)->whereIn('id', $ids)->update(['deleted_at' => null, 'updated_at' => $this->runAt]);
                $pg->table(self::LOG_TABLE)->insert($logs);
            });
        }

        return count($rows);
    }

    /**
     * Hides visible rows by soft delete and logs each as 'hide' with its old updated_at.
     *
     * @param  array<int, int>  $ids
     */
    private function hideRows(string $table, array $ids): int
    {
        $pg = DB::connection();
        foreach (array_chunk($ids, 1000) as $chunk) {
            $oldUpdatedAt = $pg->table($table)->whereIn('id', $chunk)->pluck('updated_at', 'id');
            $logs = [];
            foreach ($chunk as $id) {
                $logs[] = $this->logRow($table, (string) $id, 'hide', ['deleted_at' => null, 'updated_at' => $oldUpdatedAt[$id] ?? null]);
            }
            $pg->transaction(function () use ($pg, $table, $chunk, $logs): void {
                $pg->table($table)->whereIn('id', $chunk)->update(['deleted_at' => $this->runAt, 'updated_at' => $this->runAt]);
                $pg->table(self::LOG_TABLE)->insert($logs);
            });
        }

        return count($ids);
    }

    /**
     * Reads the legacy table again and inserts, for every signature in $needs, as many rows as are missing.
     * Ids are reserved from the table sequence in one query per batch so each insert can be logged by id.
     *
     * @param  array<string, string>  $kinds
     * @param  array<string, int>  $needs  signature => number of rows to insert
     */
    private function insertMissing(string $table, string $legacyTable, array $kinds, array $needs): int
    {
        $legacy = DB::connection('legacy_empodat');
        $columns = array_keys($kinds);
        $batchSize = max(1, min(self::INSERT_BATCH, intdiv(60000, count($columns) + 4)));
        $remaining = array_sum($needs);
        $inserted = 0;
        $buffer = [];

        foreach ($legacy->table($legacyTable)->select($columns)->cursor() as $row) {
            $values = $this->normaliseRow((array) $row, $kinds);
            $signature = $this->signature($values);
            if (($needs[$signature] ?? 0) <= 0) {
                continue;
            }
            $needs[$signature]--;
            $remaining--;
            $buffer[] = $values;
            if (count($buffer) >= $batchSize) {
                $inserted += $this->flushInserts($table, $buffer);
                $buffer = [];
                if ($inserted % 50000 < $batchSize) {
                    $this->say(sprintf('%s: inserted %d', $table, $inserted));
                }
            }
            if ($remaining <= 0) {
                break;
            }
        }
        if ($buffer !== []) {
            $inserted += $this->flushInserts($table, $buffer);
        }

        return $inserted;
    }

    /**
     * @param  array<int, array<string, mixed>>  $rows
     */
    private function flushInserts(string $table, array $rows): int
    {
        $pg = DB::connection();
        $pg->transaction(function () use ($pg, $table, $rows): void {
            $reserved = $pg->select(
                "SELECT nextval(pg_get_serial_sequence('".$table."', 'id')) AS id FROM generate_series(1, ".count($rows).')'
            );
            $ids = array_map(static fn (object $r): int => (int) $r->id, $reserved);
            sort($ids);

            $data = [];
            $logs = [];
            foreach ($rows as $index => $values) {
                $data[] = ['id' => $ids[$index]] + $values + ['created_at' => $this->runAt, 'updated_at' => $this->runAt, 'deleted_at' => null];
                $logs[] = $this->logRow($table, (string) $ids[$index], 'insert', null);
            }
            $pg->table($table)->insert($data);
            foreach (array_chunk($logs, 1000) as $batch) {
                $pg->table(self::LOG_TABLE)->insert($batch);
            }
        });

        return count($rows);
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
            if ($table === self::KEYED_TABLE) {
                $this->say('updated:                 '.$s['updated']);
                foreach ($s['columnChanges'] as $column => $count) {
                    $this->say(sprintf('  changed %-28s %d', $column, $count));
                }
            }
            $this->say('unchanged:               '.$s['unchanged']);
            $this->say('shown again:             '.$s['shownAgain']);
            $this->say('hidden now:              '.$s['hidden']);
            if ($s['hiddenSample'] !== []) {
                $this->say('  first 20 keys: '.implode(', ', $s['hiddenSample']));
            }
            $this->say('already hidden:          '.$s['alreadyHidden'].' (left untouched)');
            if ($s['withoutSubstance'] !== null) {
                $this->say('rows without substance:  '.$s['withoutSubstance']);
                if ($s['withoutSubstanceSample'] !== []) {
                    $this->say('  first 20: '.implode(', ', $s['withoutSubstanceSample']));
                }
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
     * 16-byte hash of the typed, normalised values in column order. json_encode keeps NULL, 1 and "1" apart.
     *
     * @param  array<string, mixed>  $values
     */
    private function signature(array $values): string
    {
        return hash('xxh128', json_encode(array_values($values), JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR), true);
    }

    /**
     * Brings a value to its column kind on both sides, so equal values compare equal: NULL stays NULL,
     * empty text and an empty integer become NULL, texts are otherwise exact, an invalid or zero date is NULL.
     */
    private function normalise(string $kind, mixed $value): int|float|string|null
    {
        if ($value === null) {
            return null;
        }
        $text = (string) $value;
        if ($text === '') {
            return null;
        }

        return match ($kind) {
            'int' => (int) $text,
            'float' => (float) $text,
            'date' => $this->normaliseDate($text),
            default => $text,
        };
    }

    private function normaliseDate(string $value): ?string
    {
        if (preg_match('/^(\d{4})-(\d{2})-(\d{2}) \d{2}:\d{2}:\d{2}/', $value, $m) !== 1) {
            return null;
        }
        if (! checkdate((int) $m[2], (int) $m[3], (int) $m[1])) {
            return null;
        }

        return substr($value, 0, 19);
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
     * Old raw values of every column the upsert really changes (and `updated_at`),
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
     * Moves the id sequence past MAX(id), so inserted rows never collide with ids an older import wrote explicitly.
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
