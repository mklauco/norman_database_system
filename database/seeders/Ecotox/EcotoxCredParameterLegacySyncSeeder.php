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
 * Puts every row of ecotox_cred_question_parameters under the right CRED sub-question, in the right order and with the
 * right label, as the legacy MariaDB schema `ecotox` has it. The old seeder attached every parameter of a main question
 * to its first sub-question and wrote the column name as label.
 *
 * Legacy rule (generateCred.php). For each main question i = 1..20 take the table_cred rows with cca_number = i in
 * cred_id order. The sub-question letters are the cred_sub_question_number of the rows with weighting_factor > 0, in
 * that order. The rows whose tab_id exists in table_header are the parameter rows (the others are not parameters).
 * Walk them in cred_id order, start g = -1, g++ on every row with question_running_number > 0, the row joins group g;
 * the groups are re-indexed 0,1,2,... in order and group k belongs to the k-th letter (rule A). Control rule B: the
 * sub-question of a parameter row is the cred_sub_question_number of the nearest row at or above it (same cca_number,
 * all rows) whose cred_sub_question_number is not ''.
 *
 * A PostgreSQL row is matched on (main question number, ecotox_comparative_table_configs.column_id) to the legacy
 * row (cca_number, tab_id). Target values: question_id = the NDS 2.0 sub-question with that letter, sort_order =
 * legacy cred_id, parameter_label = legacy tab_h1 exactly as stored (never trimmed). Only changed columns of changed
 * rows are written, together with updated_at = run time. Never inserted or deleted, never written: id,
 * ecotox_config_id, is_required, created_at.
 *
 * Everything is checked before the first write, any failure stops the run with nothing written: the legacy tables
 * are readable, table_header has no tab_id twice, rules A and B agree on every parameter row, every main question
 * 1..20 has letters and every group has a letter, (cca_number, tab_id) is unique in the parameter rows, every
 * PostgreSQL row has exactly one legacy partner and every legacy parameter row exactly one PostgreSQL partner, every
 * legacy letter has exactly one NDS 2.0 sub-question, no tab_h1 is empty or longer than 255 characters.
 *
 * The legacy connection is locked read-only. All writes run in ONE PostgreSQL transaction together with their rows in
 * `ecotox_legacy_sync_log` (record_key is the PostgreSQL `id`, action 'update', the old raw values of the changed
 * columns and the old updated_at). A second run changes and logs nothing.
 *
 * php artisan db:seed --class='Database\Seeders\Ecotox\EcotoxCredParameterLegacySyncSeeder' --force
 */
class EcotoxCredParameterLegacySyncSeeder extends Seeder
{
    private const LOG_TABLE = 'ecotox_legacy_sync_log';

    private const TABLE = 'ecotox_cred_question_parameters';

    private const MAX_LABEL_LENGTH = 255;

    private const CHANGE_COLUMNS = ['question_id', 'sort_order', 'parameter_label'];

    private string $runId = '';

    private string $runAt = '';

    /** @var array<int, array<string, mixed>> legacy table_cred rows in cred_id order */
    private array $credRows = [];

    /** @var array<int, string> tab_id => tab_h1 of legacy table_header */
    private array $headerLabels = [];

    /** @var array<string, array{cred_id: int, cca: int, tab_id: int, letter: string, label: string}> "cca|tab_id" => legacy parameter row */
    private array $legacyParams = [];

    /** @var array<int, array<string, mixed>> raw PostgreSQL parameter rows with their main question number and column_id */
    private array $pgRows = [];

    /** @var array<string, int> sub-question letter => NDS 2.0 question id */
    private array $subQuestions = [];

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
        $this->computeLegacyParams();
        $this->loadPostgres();
        $matches = $this->match();

        $this->runId = (string) Str::uuid();
        $this->runAt = now()->format('Y-m-d H:i:s');
        $this->say('run_id='.$this->runId);
        $this->say(sprintf('legacy parameter rows=%d, NDS 2.0 rows=%d', count($this->legacyParams), count($this->pgRows)));

        $plan = $this->plan($matches);
        $this->write($plan);
        $this->printSummary($plan, count($matches), $startedAt);
    }

    private function loadLegacy(): void
    {
        $legacy = DB::connection('legacy_empodat');
        $current = 'ecotox.table_cred';
        try {
            foreach ($legacy->table('ecotox.table_cred')->select([
                'cred_id',
                'cca_number',
                'tab_id',
                'cred_main_question_number',
                'cred_main_question',
                'cred_sub_question_number',
                'cred_sub_question',
                'cred_question_running_number',
                'question_running_number',
                'weighting_factor',
            ])->orderBy('cred_id')->get() as $row) {
                $this->credRows[] = (array) $row;
            }

            $current = 'ecotox.table_header';
            foreach ($legacy->table('ecotox.table_header')->select(['tab_id', 'tab_name', 'tab_h1'])->get() as $row) {
                $tabId = (int) $row->tab_id;
                if (array_key_exists($tabId, $this->headerLabels)) {
                    throw new RuntimeException(sprintf('ecotox.table_header has tab_id %d twice. Nothing was written.', $tabId));
                }
                $this->headerLabels[$tabId] = (string) ($row->tab_h1 ?? '');
            }
        } catch (RuntimeException $e) {
            throw $e;
        } catch (Throwable $e) {
            throw new RuntimeException(
                'Cannot read legacy table '.$current.': the legacy user in .env cannot read database `ecotox`. Nothing was written. ('.$e->getMessage().')',
                0,
                $e,
            );
        }
    }

    /**
     * Applies legacy rule A and rule B to every parameter row and stops when they differ.
     */
    private function computeLegacyParams(): void
    {
        $byMain = [];
        foreach ($this->credRows as $row) {
            $byMain[(int) $row['cca_number']][] = $row;
        }
        $outside = array_values(array_filter(array_keys($byMain), static fn (int $n): bool => $n < 1 || $n > 20));
        if ($outside !== []) {
            throw new RuntimeException('ecotox.table_cred has rows with cca_number outside 1..20 ('.implode(', ', $outside).'). Nothing was written.');
        }

        for ($i = 1; $i <= 20; $i++) {
            $rows = $byMain[$i] ?? [];

            $letters = [];
            foreach ($rows as $row) {
                if ((float) $row['weighting_factor'] > 0) {
                    $letters[] = (string) ($row['cred_sub_question_number'] ?? '');
                }
            }
            if ($letters === [] || in_array('', $letters, true)) {
                throw new RuntimeException(sprintf('Main question %d has no sub-question letters or an empty one in ecotox.table_cred. Nothing was written.', $i));
            }

            $group = -1;
            $groupIndex = [];
            $letterByA = [];
            foreach ($rows as $row) {
                if (! $this->isParameter($row)) {
                    continue;
                }
                if ((int) $row['question_running_number'] > 0) {
                    $group++;
                }
                if (! array_key_exists($group, $groupIndex)) {
                    $groupIndex[$group] = count($groupIndex);
                }
                if (! array_key_exists($groupIndex[$group], $letters)) {
                    throw new RuntimeException(sprintf('Main question %d: group %d has no sub-question letter (%d letters). Nothing was written.', $i, $groupIndex[$group], count($letters)));
                }
                $letterByA[(int) $row['cred_id']] = $letters[$groupIndex[$group]];
            }

            $nearest = null;
            foreach ($rows as $row) {
                $number = (string) ($row['cred_sub_question_number'] ?? '');
                if ($number !== '') {
                    $nearest = $number;
                }
                if (! $this->isParameter($row)) {
                    continue;
                }
                $credId = (int) $row['cred_id'];
                if ($nearest === null || $nearest !== $letterByA[$credId]) {
                    throw new RuntimeException(sprintf(
                        'cred_id %d (main question %d): rule A gives %s, rule B gives %s. Nothing was written.',
                        $credId,
                        $i,
                        $letterByA[$credId],
                        $nearest ?? 'nothing',
                    ));
                }

                $label = $this->headerLabels[(int) $row['tab_id']];
                if ($label === '' || mb_strlen($label) > self::MAX_LABEL_LENGTH) {
                    throw new RuntimeException(sprintf('cred_id %d: tab_h1 of tab_id %d is empty or longer than %d characters. Nothing was written.', $credId, (int) $row['tab_id'], self::MAX_LABEL_LENGTH));
                }

                $key = $i.'|'.(int) $row['tab_id'];
                if (isset($this->legacyParams[$key])) {
                    throw new RuntimeException(sprintf('(cca_number, tab_id) = (%d, %d) is not unique in ecotox.table_cred (cred_id %d and %d). Nothing was written.', $i, (int) $row['tab_id'], $this->legacyParams[$key]['cred_id'], $credId));
                }
                $this->legacyParams[$key] = [
                    'cred_id' => $credId,
                    'cca' => $i,
                    'tab_id' => (int) $row['tab_id'],
                    'letter' => $letterByA[$credId],
                    'label' => $label,
                ];
            }
        }
    }

    /**
     * @param  array<string, mixed>  $row
     */
    private function isParameter(array $row): bool
    {
        return $row['tab_id'] !== null && array_key_exists((int) $row['tab_id'], $this->headerLabels);
    }

    private function loadPostgres(): void
    {
        $pg = DB::connection();

        foreach ($pg->table(self::TABLE.' as p')
            ->join('ecotox_cred_questions as q', 'q.id', '=', 'p.question_id')
            ->leftJoin('ecotox_cred_questions as pq', 'pq.id', '=', 'q.parent_id')
            ->leftJoin('ecotox_comparative_table_configs as c', 'c.id', '=', 'p.ecotox_config_id')
            ->select([
                'p.id',
                'p.question_id',
                'p.sort_order',
                'p.parameter_label',
                'p.updated_at',
                'q.parent_id',
                'q.question_number',
                'pq.question_number as parent_number',
                'c.column_id',
            ])
            ->orderBy('p.id')
            ->get() as $row) {
            $this->pgRows[] = (array) $row;
        }

        $letters = [];
        foreach ($pg->table('ecotox_cred_questions')->select(['id', 'question_letter'])->whereNotNull('parent_id')->get() as $row) {
            $letters[(string) $row->question_letter][] = (int) $row->id;
        }
        foreach ($letters as $letter => $ids) {
            if (count($ids) > 1) {
                throw new RuntimeException(sprintf('Sub-question letter %s exists %d times in ecotox_cred_questions (ids %s). Nothing was written.', $letter, count($ids), implode(', ', $ids)));
            }
            $this->subQuestions[(string) $letter] = $ids[0];
        }
    }

    /**
     * @return array<int, array{pg: array<string, mixed>, legacy: array{cred_id: int, cca: int, tab_id: int, letter: string, label: string}}>
     */
    private function match(): array
    {
        $matches = [];
        $used = [];
        foreach ($this->pgRows as $row) {
            $main = $row['parent_id'] === null ? $row['question_number'] : $row['parent_number'];
            if ($main === null || $row['column_id'] === null) {
                throw new RuntimeException(sprintf('%s id %s has no main question number or no configuration column_id. Nothing was written.', self::TABLE, (string) $row['id']));
            }
            $key = (int) $main.'|'.(int) $row['column_id'];
            if (! isset($this->legacyParams[$key])) {
                throw new RuntimeException(sprintf('%s id %s (main question %d, column_id %d) has no legacy partner. Nothing was written.', self::TABLE, (string) $row['id'], (int) $main, (int) $row['column_id']));
            }
            if (isset($used[$key])) {
                throw new RuntimeException(sprintf('%s ids %s and %s share the legacy row (cca_number, tab_id) = (%d, %d). Nothing was written.', self::TABLE, (string) $used[$key], (string) $row['id'], (int) $main, (int) $row['column_id']));
            }
            $used[$key] = $row['id'];
            $matches[] = ['pg' => $row, 'legacy' => $this->legacyParams[$key]];
        }

        $missing = array_keys(array_diff_key($this->legacyParams, $used));
        if ($missing !== []) {
            throw new RuntimeException(sprintf('%d legacy parameter rows have no %s partner (cca_number|tab_id: %s). Nothing was written.', count($missing), self::TABLE, implode(', ', array_slice($missing, 0, 20))));
        }

        foreach ($matches as $match) {
            if (! isset($this->subQuestions[$match['legacy']['letter']])) {
                throw new RuntimeException(sprintf('Legacy sub-question %s has no NDS 2.0 sub-question. Nothing was written.', $match['legacy']['letter']));
            }
        }

        return $matches;
    }

    /**
     * @param  array<int, array{pg: array<string, mixed>, legacy: array{cred_id: int, cca: int, tab_id: int, letter: string, label: string}}>  $matches
     * @return array{updates: array<int, array{0: int, 1: array<string, mixed>}>, logs: array<int, array<string, mixed>>, columnChanges: array<string, int>, unchanged: int}
     */
    private function plan(array $matches): array
    {
        $updates = [];
        $logs = [];
        $columnChanges = array_fill_keys(self::CHANGE_COLUMNS, 0);
        $unchanged = 0;

        foreach ($matches as $match) {
            $current = $match['pg'];
            $legacy = $match['legacy'];
            $target = [
                'question_id' => $this->subQuestions[$legacy['letter']],
                'sort_order' => $legacy['cred_id'],
                'parameter_label' => $legacy['label'],
            ];

            $changed = [];
            foreach ($target as $column => $value) {
                $old = $current[$column] ?? null;
                $same = $column === 'parameter_label'
                    ? $old !== null && (string) $old === $value
                    : $old !== null && (int) $old === $value;
                if (! $same) {
                    $changed[] = $column;
                }
            }
            if ($changed === []) {
                $unchanged++;

                continue;
            }

            $set = ['updated_at' => $this->runAt];
            foreach ($changed as $column) {
                $set[$column] = $target[$column];
                $columnChanges[$column]++;
            }
            $updates[] = [(int) $current['id'], $set];
            $logs[] = $this->logRow((string) $current['id'], $this->rawBefore($current, $changed));
        }

        return ['updates' => $updates, 'logs' => $logs, 'columnChanges' => $columnChanges, 'unchanged' => $unchanged];
    }

    /**
     * @param  array{updates: array<int, array{0: int, 1: array<string, mixed>}>, logs: array<int, array<string, mixed>>, columnChanges: array<string, int>, unchanged: int}  $plan
     */
    private function write(array $plan): void
    {
        if ($plan['updates'] === []) {
            return;
        }

        $pg = DB::connection();
        $pg->transaction(function () use ($pg, $plan): void {
            foreach ($plan['updates'] as [$id, $set]) {
                $pg->table(self::TABLE)->where('id', $id)->update($set);
            }
            $pg->table(self::LOG_TABLE)->insert($plan['logs']);
        });
    }

    /**
     * @param  array{updates: array<int, array{0: int, 1: array<string, mixed>}>, logs: array<int, array<string, mixed>>, columnChanges: array<string, int>, unchanged: int}  $plan
     */
    private function printSummary(array $plan, int $matched, float $startedAt): void
    {
        $this->say('');
        $this->say('=== Summary ===');
        $this->say('run_id:                  '.$this->runId);
        $this->say('table:                   '.self::TABLE);
        $this->say('rows matched:            '.$matched);
        $this->say('rows updated:            '.count($plan['updates']));
        foreach ($plan['columnChanges'] as $column => $count) {
            $this->say(sprintf('  changed %-20s %d', $column, $count));
        }
        $this->say('unchanged:               '.$plan['unchanged']);
        $this->say('duration:                '.round(microtime(true) - $startedAt, 1).' s');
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
     * @param  array<string, mixed>  $before
     * @return array<string, mixed>
     */
    private function logRow(string $key, array $before): array
    {
        return [
            'run_id' => $this->runId,
            'table_name' => self::TABLE,
            'record_key' => $key,
            'action' => 'update',
            'before' => json_encode($before, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR),
            'created_at' => $this->runAt,
        ];
    }

    private function say(string $message): void
    {
        $this->command?->info($message);
    }
}
