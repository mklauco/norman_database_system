<?php

declare(strict_types=1);

namespace Database\Seeders\Ecotox;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * Reverses a run of EcotoxCredLegacySyncSeeder from ecotox_legacy_sync_log, for all five tables
 * (ecotox_cred_score_options, ecotox_cred_evaluation_main, ecotox_cred_evaluation_sub,
 * ecotox_cred_evaluation_final, ecotox_cred_questions): updated rows get their old values back, rows hidden
 * by the run are shown again, rows the run inserted are removed (they did not exist before it, nothing that
 * existed before the run is ever deleted), and the log rows of the run are removed. The sync only ever
 * updates ecotox_cred_questions; a log row of that table with any other action stops the restore before
 * anything is changed. The run is ECOTOX_SYNC_RUN_ID if set, else the latest run logged for one of the five
 * tables. It undoes one run only, so to undo several runs it is run once per run, newest first.
 *
 * php artisan db:seed --class='Database\Seeders\Ecotox\EcotoxCredLegacySyncRestoreSeeder' --force
 */
class EcotoxCredLegacySyncRestoreSeeder extends Seeder
{
    /** @var array<string, string> table => key column of its log record_key */
    private const TABLES = [
        'ecotox_cred_score_options' => 'id',
        'ecotox_cred_evaluation_main' => 'id',
        'ecotox_cred_evaluation_sub' => 'id',
        'ecotox_cred_evaluation_final' => 'id',
        'ecotox_cred_questions' => 'id',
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
        $this->sendExactFloats();

        $startedAt = microtime(true);
        $pg = DB::connection();
        $tables = array_keys(self::TABLES);

        $envRunId = getenv('ECOTOX_SYNC_RUN_ID');
        $runId = is_string($envRunId) && $envRunId !== ''
            ? $envRunId
            : $pg->table(self::LOG_TABLE)->whereIn('table_name', $tables)->orderByDesc('id')->value('run_id');
        if (! is_string($runId) || $runId === '') {
            throw new RuntimeException('No logged run found for the CRED tables (ecotox_cred_score_options, ecotox_cred_evaluation_main, ecotox_cred_evaluation_sub, ecotox_cred_evaluation_final, ecotox_cred_questions). Nothing was changed.');
        }

        $notUpdates = $pg->table(self::LOG_TABLE)
            ->where('run_id', $runId)
            ->where('table_name', 'ecotox_cred_questions')
            ->where('action', '!=', 'update')
            ->count();
        if ($notUpdates > 0) {
            throw new RuntimeException(sprintf(
                'Run %s has %d log rows of ecotox_cred_questions whose action is not update; the sync only updates questions and a question row is never removed. Nothing was changed.',
                $runId,
                $notUpdates,
            ));
        }

        $this->say('Restoring run_id='.$runId);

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
            $this->say('hidden rows shown again: '.$r['shownAgain']);
            $this->say('updates with missing row: '.$r['missing']);
            $this->say('inserted rows removed:   '.$r['removed']);
        }
        $this->say('');
        $this->say('duration:                '.round(microtime(true) - $startedAt, 1).' s');
    }

    /**
     * @return array{restored: int, shownAgain: int, missing: int, removed: int}
     */
    private function restoreTable(string $runId, string $table, string $keyColumn): array
    {
        $pg = DB::connection();
        $total = (int) $pg->table(self::LOG_TABLE)->where('run_id', $runId)->where('table_name', $table)->count();
        $this->say(sprintf('%s: %d log rows', $table, $total));

        $restored = 0;
        $shownAgain = 0;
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

            $pg->transaction(function () use ($pg, $table, $keyColumn, $logs, &$restored, &$shownAgain, &$missing, &$removed): void {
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
                    } elseif ($log->action === 'hide') {
                        $shownAgain++;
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
                $this->say(sprintf('%s chunk %d: restored=%d shown again=%d removed=%d', $table, $chunks, $restored, $shownAgain, $removed));
            }
        }

        return ['restored' => $restored, 'shownAgain' => $shownAgain, 'missing' => $missing, 'removed' => $removed];
    }

    /**
     * PDO sends PHP floats to PostgreSQL as text with the `precision` ini setting (14 significant
     * digits by default); -1 sends the shortest exact form, so old values are put back exactly.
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
