<?php

declare(strict_types=1);

namespace Database\Seeders\Ecotox;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * Reverses a run of EcotoxComparativeTableLegacySyncSeeder from ecotox_legacy_sync_log, for both comparative
 * tables (ecotox_comparative_table_configs, ecotox_comparative_table_input_values): updated rows get their old
 * values back, rows the run inserted are removed (they did not exist before it, nothing that existed before the
 * run is ever deleted), and the log rows of the run are removed. The sync never hides or deletes, so the only
 * logged actions are insert and update.
 *
 * Two checks run before anything is changed, and either one stops the restore with nothing changed: the run has
 * a log row of these two tables whose action is neither insert nor update, or a row of
 * ecotox_cred_question_parameters points (ecotox_config_id, ON DELETE CASCADE) at an ecotox_comparative_table_configs
 * row the run inserted, whose removal would silently delete that CRED parameter.
 *
 * The run is ECOTOX_SYNC_RUN_ID if set, else the latest run logged for one of the two tables. It undoes one run
 * only, so to undo several runs it is run once per run, newest first.
 *
 * php artisan db:seed --class='Database\Seeders\Ecotox\EcotoxComparativeTableLegacySyncRestoreSeeder' --force
 */
class EcotoxComparativeTableLegacySyncRestoreSeeder extends Seeder
{
    /** @var array<string, string> table => key column of its log record_key */
    private const TABLES = [
        'ecotox_comparative_table_configs' => 'id',
        'ecotox_comparative_table_input_values' => 'id',
    ];

    private const LOG_TABLE = 'ecotox_legacy_sync_log';

    private const CHUNK = 1000;

    public function run(): void
    {
        if (class_exists(\Laravel\Telescope\Telescope::class)) {
            \Laravel\Telescope\Telescope::stopRecording();
        }
        if (app()->bound('debugbar')) {
            app('debugbar')->disable();
        }
        DB::disableQueryLog();
        $this->raiseMemoryLimit();

        $startedAt = microtime(true);
        $pg = DB::connection();
        $tables = array_keys(self::TABLES);

        $envRunId = getenv('ECOTOX_SYNC_RUN_ID');
        $runId = is_string($envRunId) && $envRunId !== ''
            ? $envRunId
            : $pg->table(self::LOG_TABLE)->whereIn('table_name', $tables)->orderByDesc('id')->value('run_id');
        if (! is_string($runId) || $runId === '') {
            throw new RuntimeException('No logged run found for the comparative lookup tables (ecotox_comparative_table_configs, ecotox_comparative_table_input_values). Nothing was changed.');
        }

        $this->say('Restoring run_id='.$runId);

        $this->checkRun($runId);

        $results = [];
        foreach (self::TABLES as $table => $keyColumn) {
            $results[$table] = $this->restoreTable($runId, $table, $keyColumn);
        }

        $this->say('');
        $this->say('=== Restore summary ===');
        $this->say('run_id:                  '.$runId);
        foreach ($results as $table => $r) {
            $this->say('');
            $this->say('table:                   '.$table);
            $this->say('updates restored:        '.$r['restored']);
            $this->say('updates with missing row: '.$r['missing']);
            $this->say('inserted rows removed:   '.$r['removed']);
        }
        $this->say('');
        $this->say('duration:                '.round(microtime(true) - $startedAt, 1).' s');
    }

    /**
     * Stops, before anything is changed, when the run holds an action the sync never writes or when removing
     * the config rows it inserted would cascade into ecotox_cred_question_parameters.
     */
    private function checkRun(string $runId): void
    {
        $pg = DB::connection();
        $tables = array_keys(self::TABLES);

        $unexpected = (int) $pg->table(self::LOG_TABLE)
            ->where('run_id', $runId)
            ->whereIn('table_name', $tables)
            ->whereNotIn('action', ['insert', 'update'])
            ->count();
        if ($unexpected > 0) {
            throw new RuntimeException(sprintf('Run %s has %d log rows of the comparative lookup tables whose action is neither insert nor update, the sync never hides or deletes. Nothing was changed.', $runId, $unexpected));
        }

        $insertedIds = [];
        $pg->table(self::LOG_TABLE)
            ->where('run_id', $runId)
            ->where('table_name', 'ecotox_comparative_table_configs')
            ->where('action', 'insert')
            ->orderBy('id')
            ->chunk(self::CHUNK, function ($logs) use (&$insertedIds): void {
                foreach ($logs as $log) {
                    $insertedIds[] = (int) $log->record_key;
                }
            });
        if ($insertedIds === []) {
            return;
        }

        $referenced = [];
        foreach (array_chunk($insertedIds, self::CHUNK) as $ids) {
            $found = $pg->table('ecotox_cred_question_parameters')
                ->whereIn('ecotox_config_id', $ids)
                ->distinct()
                ->pluck('ecotox_config_id')
                ->all();
            foreach ($found as $id) {
                $referenced[] = (int) $id;
            }
        }
        if ($referenced === []) {
            return;
        }

        $count = (int) $pg->table('ecotox_cred_question_parameters')
            ->whereIn('ecotox_config_id', $referenced)
            ->count();
        sort($referenced);
        throw new RuntimeException(sprintf(
            '%d ecotox_cred_question_parameters rows point at ecotox_comparative_table_configs rows inserted by run %s (first ids: %s), removing them would cascade-delete those CRED parameters. Nothing was changed.',
            $count,
            $runId,
            implode(', ', array_slice($referenced, 0, 10))
        ));
    }

    /**
     * @return array{restored: int, missing: int, removed: int}
     */
    private function restoreTable(string $runId, string $table, string $keyColumn): array
    {
        $pg = DB::connection();
        $total = (int) $pg->table(self::LOG_TABLE)->where('run_id', $runId)->where('table_name', $table)->count();
        $this->say(sprintf('%s: %d log rows', $table, $total));

        $restored = 0;
        $missing = 0;
        $removed = 0;
        $chunks = 0;
        $lastId = 0;

        while (true) {
            $logs = $pg->table(self::LOG_TABLE)
                ->where('run_id', $runId)
                ->where('table_name', $table)
                ->where('id', '>', $lastId)
                ->orderBy('id')
                ->limit(self::CHUNK)
                ->get();
            if ($logs->isEmpty()) {
                break;
            }
            $lastId = (int) $logs->last()->id;

            $pg->transaction(function () use ($pg, $table, $keyColumn, $logs, &$restored, &$missing, &$removed): void {
                $insertedKeys = [];
                foreach ($logs as $log) {
                    $key = (int) $log->record_key;
                    if ($log->action === 'insert') {
                        $insertedKeys[] = $key;

                        continue;
                    }
                    $before = json_decode((string) $log->before, true, 512, JSON_THROW_ON_ERROR);
                    if (! is_array($before) || $before === []) {
                        continue;
                    }
                    $affected = $pg->table($table)->where($keyColumn, $key)->update($before);
                    if ($affected === 0) {
                        $missing++;
                    } else {
                        $restored++;
                    }
                }
                if ($insertedKeys !== []) {
                    $removed += $pg->table($table)->whereIn($keyColumn, $insertedKeys)->delete();
                }
                $pg->table(self::LOG_TABLE)->whereIn('id', $logs->pluck('id')->all())->delete();
            });

            $chunks++;
            if ($chunks % 50 === 0) {
                $this->say(sprintf('%s chunk %d: restored=%d removed=%d', $table, $chunks, $restored, $removed));
            }
        }

        return ['restored' => $restored, 'missing' => $missing, 'removed' => $removed];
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
