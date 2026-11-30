<?php

declare(strict_types=1);

namespace Database\Seeders\Ecotox;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * Reverses a run of EcotoxFileLegacySyncSeeder from ecotox_legacy_sync_log, for both tables (`ecotox_files`,
 * then `files`, in this order because ecotox_files.file_id is RESTRICT): updated rows get their old values
 * back, rows hidden by the run are shown again, rows the run inserted are removed (nothing that existed before
 * the run is ever deleted), and the log rows of the run are removed. A log row of `files` whose record_key is
 * outside the Ecotox block 8000-8999 stops the restore before anything is changed. The run is
 * ECOTOX_SYNC_RUN_ID if set, else the latest run logged for one of the two tables. It undoes one run only, so
 * to undo several runs it is run once per run, newest first.
 *
 * php artisan db:seed --class='Database\Seeders\Ecotox\EcotoxFileLegacySyncRestoreSeeder' --force
 */
class EcotoxFileLegacySyncRestoreSeeder extends Seeder
{
    /** @var array<string, string> table => key column of its log record_key, in restore order */
    private const TABLES = [
        'ecotox_files' => 'legacy_file_id',
        'files' => 'id',
    ];

    private const LOG_TABLE = 'ecotox_legacy_sync_log';

    private const BLOCK_START = 8000;

    private const BLOCK_END = 8999;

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

        $startedAt = microtime(true);
        $pg = DB::connection();
        $tables = array_keys(self::TABLES);

        $envRunId = getenv('ECOTOX_SYNC_RUN_ID');
        $runId = is_string($envRunId) && $envRunId !== ''
            ? $envRunId
            : $pg->table(self::LOG_TABLE)->whereIn('table_name', $tables)->orderByDesc('id')->value('run_id');
        if (! is_string($runId) || $runId === '') {
            throw new RuntimeException('No logged run found for files / ecotox_files (Ecotox uploads). Nothing was changed.');
        }

        foreach ($pg->table(self::LOG_TABLE)->where('run_id', $runId)->where('table_name', 'files')->pluck('record_key') as $key) {
            $key = (string) $key;
            if (! ctype_digit($key) || (int) $key < self::BLOCK_START || (int) $key > self::BLOCK_END) {
                throw new RuntimeException(sprintf(
                    'Log row of table files has record_key %s, outside the Ecotox block %d-%d. Nothing was changed.',
                    $key,
                    self::BLOCK_START,
                    self::BLOCK_END,
                ));
            }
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
                    $key = $this->castKey((string) $log->record_key);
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
                    $query = $pg->table($table)->whereIn($keyColumn, $insertedKeys);
                    if ($table === 'files') {
                        $query->whereBetween('id', [self::BLOCK_START, self::BLOCK_END]);
                    }
                    $removed += $query->delete();
                }
                $pg->table(self::LOG_TABLE)->whereIn('id', $logs->pluck('id')->all())->delete();
            });
        }

        return ['restored' => $restored, 'shownAgain' => $shownAgain, 'missing' => $missing, 'removed' => $removed];
    }

    private function castKey(string $recordKey): int
    {
        return (int) $recordKey;
    }

    private function say(string $message): void
    {
        $this->command?->info($message);
    }
}
