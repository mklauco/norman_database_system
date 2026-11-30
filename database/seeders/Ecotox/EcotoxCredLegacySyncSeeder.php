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
 * Copies the legacy ECOTOX credibility tables from the MariaDB schema `ecotox` into PostgreSQL, one run_id
 * for all, in this order: cred_score_options -> ecotox_cred_score_options (key score), cred_evaluation_main ->
 * ecotox_cred_evaluation_main (key ecotox_id + user_id + cred_main_question_number), cred_evaluation_sub ->
 * ecotox_cred_evaluation_sub (key ecotox_id + user_id + cred_sub_question_number), cred_evaluation_final ->
 * ecotox_cred_evaluation_final (key ecotox_id + user_id) and cred_question_points -> an UPDATE ONLY of
 * `max_score` and `screening_score` of the main questions (parent_id NULL) in ecotox_cred_questions.
 *
 * Everything is checked before the first write, any failure stops the run with nothing written: the five
 * legacy tables are readable, every user_id of the main, sub and final evaluations exists in `users`, every
 * legacy main question number (points and main evaluations) has exactly one NDS main question, no legacy
 * ecotox_id is longer than 50 characters and no sub-question number longer than 5.
 *
 * Keyed tables: rows are matched against ALL PostgreSQL rows, visible and hidden. A missing row is inserted,
 * a row that differs in any column (or is hidden) is updated in the changed columns only and shown again
 * (`deleted_at` back to NULL). PostgreSQL rows legacy lacks are hidden by soft delete, already hidden rows are
 * left untouched, nothing is ever deleted and `created_at` of existing rows is never written. Empty text is
 * stored as NULL, floats are rounded to the PostgreSQL scale (score_point 1, final scores 4), dates are
 * compared to the second.
 *
 * Questions: sub-questions and every other column are never touched, nothing is inserted or hidden. Main
 * questions without a legacy points row are only reported.
 *
 * The legacy connection is locked read-only. Every insert, update and hide is logged in
 * `ecotox_legacy_sync_log` with the PostgreSQL `id` as record_key, in the same transaction as the write.
 * A second run changes and logs nothing.
 *
 * php artisan db:seed --class='Database\Seeders\Ecotox\EcotoxCredLegacySyncSeeder' --force
 */
class EcotoxCredLegacySyncSeeder extends Seeder
{
    private const LOG_TABLE = 'ecotox_legacy_sync_log';

    private const QUESTIONS_TABLE = 'ecotox_cred_questions';

    private const POINTS_LEGACY = 'ecotox.cred_question_points';

    /** @var array<string, array{legacy: string, keys: array<string, string>, values: array<string, string>}> */
    private const TABLES = [
        'ecotox_cred_score_options' => [
            'legacy' => 'ecotox.cred_score_options',
            'keys' => ['score' => 'int'],
            'values' => ['score_name' => 'nulltext', 'score_point' => 'dec1'],
        ],
        'ecotox_cred_evaluation_main' => [
            'legacy' => 'ecotox.cred_evaluation_main',
            'keys' => ['ecotox_id' => 'text', 'user_id' => 'int', 'cred_main_question_number' => 'int'],
            'values' => ['score' => 'int', 'cred_data_comment' => 'nulltext', 'cred_data_date' => 'datetime'],
        ],
        'ecotox_cred_evaluation_sub' => [
            'legacy' => 'ecotox.cred_evaluation_sub',
            'keys' => ['ecotox_id' => 'text', 'user_id' => 'int', 'cred_sub_question_number' => 'text'],
            'values' => ['score' => 'int', 'cred_data_comment' => 'nulltext', 'cred_data_date' => 'datetime'],
        ],
        'ecotox_cred_evaluation_final' => [
            'legacy' => 'ecotox.cred_evaluation_final',
            'keys' => ['ecotox_id' => 'text', 'user_id' => 'int'],
            'values' => [
                'cred_final_score' => 'dec4',
                'cred_final_score_total' => 'dec4',
                'cred_final_close' => 'int',
                'cred_final_evaluation' => 'int',
                'cred_final_comment' => 'nulltext',
                'cred_final_date' => 'datetime',
            ],
        ],
    ];

    private const QUESTION_COLUMNS = ['max_score', 'screening_score'];

    private string $runId = '';

    private string $runAt = '';

    /** @var array<string, array<int, array<string, mixed>>> PostgreSQL table => normalised legacy rows */
    private array $legacyRows = [];

    /** @var array<int, int> legacy cred_main_question_number => score_points */
    private array $points = [];

    /** @var array<string, array<string, mixed>> per table, the figures printed in the summary */
    private array $stats = [];

    /** @var array<string, mixed> */
    private array $questionStats = [];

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
        ini_set('precision', '-1');

        $startedAt = microtime(true);
        $legacy = DB::connection('legacy_empodat');

        $this->say(ReadOnlyGuard::lock($legacy));

        $this->loadLegacy();
        $mainQuestions = $this->preflight();

        $this->runId = (string) Str::uuid();
        $this->runAt = now()->format('Y-m-d H:i:s');
        $this->say('run_id='.$this->runId);
        foreach (self::TABLES as $table => $spec) {
            $this->say(sprintf('legacy %s rows=%d', $spec['legacy'], count($this->legacyRows[$table])));
        }
        $this->say(sprintf('legacy %s rows=%d', self::POINTS_LEGACY, count($this->points)));

        foreach (self::TABLES as $table => $spec) {
            $this->syncKeyed($table, $spec);
        }
        $this->syncQuestions($mainQuestions);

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
                foreach ($legacy->table($spec['legacy'])->select(array_keys($kinds))->get() as $row) {
                    $rows[] = $this->normaliseRow((array) $row, $kinds);
                }
                $this->legacyRows[$table] = $rows;
            }
            $current = self::POINTS_LEGACY;
            foreach ($legacy->table(self::POINTS_LEGACY)->select(['cred_main_question_number', 'score_points'])->get() as $row) {
                $this->points[(int) $row->cred_main_question_number] = (int) $row->score_points;
            }
        } catch (Throwable $e) {
            throw new RuntimeException(
                'Cannot read legacy table '.$current.': the legacy user in .env cannot read database `ecotox`. Nothing was written. ('.$e->getMessage().')',
                0,
                $e,
            );
        }
    }

    /**
     * Runs the checks that must pass before the first write.
     *
     * @return array<int, array<string, mixed>> question_number => the NDS main question row
     */
    private function preflight(): array
    {
        $userIds = [];
        foreach (['ecotox_cred_evaluation_main', 'ecotox_cred_evaluation_sub', 'ecotox_cred_evaluation_final'] as $table) {
            foreach ($this->legacyRows[$table] as $row) {
                $userIds[(int) $row['user_id']] = true;
            }
        }
        $known = array_fill_keys(DB::table('users')->pluck('id')->map(static fn (mixed $id): int => (int) $id)->all(), true);
        $missingUsers = array_keys(array_diff_key($userIds, $known));
        if ($missingUsers !== []) {
            sort($missingUsers);
            throw new RuntimeException(sprintf('%d legacy user_id values do not exist in `users`: %s. Nothing was written.', count($missingUsers), implode(', ', $missingUsers)));
        }

        $questionsByNumber = [];
        foreach (DB::table(self::QUESTIONS_TABLE)->whereNull('parent_id')->select(['id', 'question_number', 'max_score', 'screening_score', 'updated_at'])->orderBy('id')->get() as $question) {
            $questionsByNumber[(int) $question->question_number][] = (array) $question;
        }
        $needed = $this->points;
        foreach ($this->legacyRows['ecotox_cred_evaluation_main'] as $row) {
            $needed[(int) $row['cred_main_question_number']] = 0;
        }
        $problems = [];
        foreach (array_keys($needed) as $number) {
            $count = count($questionsByNumber[$number] ?? []);
            if ($count !== 1) {
                $problems[] = $number.' ('.$count.' found)';
            }
        }
        if ($problems !== []) {
            sort($problems, SORT_NATURAL);
            throw new RuntimeException(sprintf('Legacy main question numbers without exactly one NDS main question: %s. Nothing was written.', implode(', ', $problems)));
        }

        $longIds = [];
        foreach (['ecotox_cred_evaluation_main', 'ecotox_cred_evaluation_sub', 'ecotox_cred_evaluation_final'] as $table) {
            foreach ($this->legacyRows[$table] as $row) {
                if (mb_strlen((string) $row['ecotox_id']) > 50) {
                    $longIds[(string) $row['ecotox_id']] = true;
                }
            }
        }
        if ($longIds !== []) {
            throw new RuntimeException(sprintf('%d legacy ecotox_id values are longer than 50 characters (first: %s). Nothing was written.', count($longIds), (string) array_key_first($longIds)));
        }
        $longSub = [];
        foreach ($this->legacyRows['ecotox_cred_evaluation_sub'] as $row) {
            if (mb_strlen((string) $row['cred_sub_question_number']) > 5) {
                $longSub[(string) $row['cred_sub_question_number']] = true;
            }
        }
        if ($longSub !== []) {
            throw new RuntimeException(sprintf('Legacy sub-question numbers longer than 5 characters: %s. Nothing was written.', implode(', ', array_keys($longSub))));
        }

        $main = [];
        foreach ($questionsByNumber as $number => $rows) {
            $main[$number] = $rows[0];
        }

        return $main;
    }

    /**
     * @param  array{legacy: string, keys: array<string, string>, values: array<string, string>}  $spec
     */
    private function syncKeyed(string $table, array $spec): void
    {
        $pg = DB::connection();
        $this->say('');
        $this->say('--- '.$table.' ---');

        $keyKinds = $spec['keys'];
        $valueKinds = $spec['values'];
        $kinds = $keyKinds + $valueKinds + ['deleted_at' => 'datetime'];
        $keyColumns = array_keys($keyKinds);
        $compared = array_merge(array_keys($valueKinds), ['deleted_at']);
        $writeColumns = array_merge($keyColumns, array_keys($valueKinds), ['deleted_at', 'created_at', 'updated_at']);
        $insertBatch = max(1, intdiv(60000, count($writeColumns)));

        $this->alignIdSequence($table);

        $existing = [];
        $select = array_merge(['id'], $keyColumns, array_keys($valueKinds), ['deleted_at', 'updated_at']);
        foreach ($pg->table($table)->select($select)->orderBy('id')->get() as $pgRow) {
            $current = (array) $pgRow;
            $existing[$this->keyOf($current, $keyKinds)] = $current;
        }

        $stats = [
            'legacy' => count($this->legacyRows[$table]),
            'inserted' => 0,
            'updated' => 0,
            'columnChanges' => [],
            'unchanged' => 0,
            'shownAgain' => 0,
            'hidden' => 0,
            'hiddenSample' => [],
            'alreadyHidden' => 0,
        ];

        $inserts = [];
        $insertKeys = [];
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

        if ($inserts !== [] || $logs !== []) {
            $pg->transaction(function () use ($pg, $table, $inserts, $insertKeys, $updates, $hideIds, $logs, $insertBatch, $keyColumns, $keyKinds): void {
                foreach (array_chunk($inserts, $insertBatch) as $batch) {
                    $pg->table($table)->insert($batch);
                }
                if ($insertKeys !== []) {
                    $wanted = array_flip($insertKeys);
                    $insertLogs = [];
                    foreach ($pg->table($table)->select(array_merge(['id'], $keyColumns))->get() as $row) {
                        $arr = (array) $row;
                        if (isset($wanted[$this->keyOf($arr, $keyKinds)])) {
                            $insertLogs[] = $this->logRow($table, (string) $arr['id'], 'insert', null);
                        }
                    }
                    $logs = array_merge($insertLogs, $logs);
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

        ksort($stats['columnChanges']);
        $this->stats[$table] = $stats;
        $this->say(sprintf('inserted=%d updated=%d unchanged=%d shown again=%d hidden=%d', $stats['inserted'], $stats['updated'], $stats['unchanged'], $stats['shownAgain'], $stats['hidden']));
    }

    /**
     * Updates max_score and screening_score of the existing main questions from the legacy points.
     *
     * @param  array<int, array<string, mixed>>  $mainQuestions  question_number => NDS main question row
     */
    private function syncQuestions(array $mainQuestions): void
    {
        $pg = DB::connection();
        $table = self::QUESTIONS_TABLE;
        $this->say('');
        $this->say('--- '.$table.' (main questions, update only) ---');

        $stats = ['legacy' => count($this->points), 'updated' => 0, 'columnChanges' => [], 'unchanged' => 0, 'withoutLegacy' => []];
        $updates = [];
        $logs = [];

        foreach ($this->points as $number => $points) {
            $current = $mainQuestions[$number];
            $target = round((float) $points, 2);
            $changed = [];
            foreach (self::QUESTION_COLUMNS as $column) {
                if ($this->normalise('dec2', $current[$column] ?? null) !== $target) {
                    $changed[] = $column;
                }
            }
            if ($changed === []) {
                $stats['unchanged']++;

                continue;
            }

            $set = ['updated_at' => $this->runAt];
            foreach ($changed as $column) {
                $set[$column] = $target;
                $stats['columnChanges'][$column] = ($stats['columnChanges'][$column] ?? 0) + 1;
            }
            $updates[] = [(int) $current['id'], $set];
            $logs[] = $this->logRow($table, (string) $current['id'], 'update', $this->rawBefore($current, $changed));
            $stats['updated']++;
        }

        foreach ($mainQuestions as $number => $question) {
            if (! isset($this->points[$number])) {
                $stats['withoutLegacy'][] = $number.' (id '.$question['id'].')';
            }
        }

        if ($updates !== []) {
            $pg->transaction(function () use ($pg, $table, $updates, $logs): void {
                foreach ($updates as [$id, $set]) {
                    $pg->table($table)->where('id', $id)->update($set);
                }
                foreach (array_chunk($logs, 1000) as $batch) {
                    $pg->table(self::LOG_TABLE)->insert($batch);
                }
            });
        }

        ksort($stats['columnChanges']);
        $this->questionStats = $stats;
        $this->say(sprintf('updated=%d unchanged=%d', $stats['updated'], $stats['unchanged']));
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
        }

        $q = $this->questionStats;
        $this->say('');
        $this->say('table:                   '.self::QUESTIONS_TABLE.' (main questions, update only)');
        $this->say('legacy rows:             '.$q['legacy']);
        $this->say('updated:                 '.$q['updated']);
        foreach ($q['columnChanges'] as $column => $count) {
            $this->say(sprintf('  changed %-28s %d', $column, $count));
        }
        $this->say('unchanged:               '.$q['unchanged']);
        $this->say('main questions without a legacy points row: '.count($q['withoutLegacy']));
        if ($q['withoutLegacy'] !== []) {
            $this->say('  '.implode(', ', $q['withoutLegacy']));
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
     * Brings a value to its kind on both sides, so equal values compare equal. NULL stays NULL, `text` is the
     * exact string, `nulltext` the exact string with '' as NULL, `decN` a float rounded to N decimals,
     * an invalid or zero date is NULL.
     */
    private function normalise(string $kind, mixed $value): int|float|string|null
    {
        if ($value === null) {
            return null;
        }

        return match ($kind) {
            'int' => (int) $value,
            'dec1' => round((float) $value, 1),
            'dec2' => round((float) $value, 2),
            'dec4' => round((float) $value, 4),
            'datetime' => $this->normaliseDate((string) $value),
            'nulltext' => (string) $value === '' ? null : (string) $value,
            default => (string) $value,
        };
    }

    private function normaliseDate(string $value): ?string
    {
        if (preg_match('/^(\d{4})-(\d{2})-(\d{2}) \d{2}:\d{2}:\d{2}/', $value, $m) !== 1 || ! checkdate((int) $m[2], (int) $m[3], (int) $m[1])) {
            return null;
        }

        return substr($value, 0, 19);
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
