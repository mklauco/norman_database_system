<?php

declare(strict_types=1);

namespace Database\Seeders\Ecotox;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * Reverses a run of EcotoxLowestPnecMainLegacySyncSeeder from ecotox_legacy_sync_log:
 * updated rows get their old values back, rows hidden by the run (action 'hide') are shown again,
 * rows the run inserted are removed (they did not exist before it), and the log
 * rows of the run are removed. The run is ECOTOX_SYNC_RUN_ID if set, else the
 * latest run logged for ecotox_lowestpnec_main. It undoes one run only, so to undo
 * several runs it is run once per run, newest first.
 *
 * php artisan db:seed --class='Database\Seeders\Ecotox\EcotoxLowestPnecMainLegacySyncRestoreSeeder' --force
 */
class EcotoxLowestPnecMainLegacySyncRestoreSeeder extends Seeder
{
    private const TABLE = 'ecotox_lowestpnec_main';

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

        $envRunId = getenv('ECOTOX_SYNC_RUN_ID');
        $runId = is_string($envRunId) && $envRunId !== ''
            ? $envRunId
            : $pg->table(self::LOG_TABLE)->where('table_name', self::TABLE)->orderByDesc('id')->value('run_id');
        if (! is_string($runId) || $runId === '') {
            throw new RuntimeException('No logged run found for table '.self::TABLE.'. Nothing was changed.');
        }

        $total = (int) $pg->table(self::LOG_TABLE)->where('run_id', $runId)->where('table_name', self::TABLE)->count();
        if ($total === 0) {
            throw new RuntimeException('Run '.$runId.' has no log rows for '.self::TABLE.'. Nothing was changed.');
        }
        $this->say(sprintf('Restoring run_id=%s table=%s (%d log rows)', $runId, self::TABLE, $total));

        $restored = 0;
        $shownAgain = 0;
        $missing = 0;
        $removed = 0;
        $chunks = 0;
        $lastId = 0;

        while (true) {
            $logs = $pg->table(self::LOG_TABLE)
                ->where('run_id', $runId)
                ->where('table_name', self::TABLE)
                ->where('id', '>', $lastId)
                ->orderBy('id')
                ->limit(self::CHUNK)
                ->get();
            if ($logs->isEmpty()) {
                break;
            }
            $lastId = (int) $logs->last()->id;

            $pg->transaction(function () use ($pg, $logs, &$restored, &$shownAgain, &$missing, &$removed): void {
                $insertedKeys = [];
                foreach ($logs as $log) {
                    if ($log->action === 'insert') {
                        $insertedKeys[] = (int) $log->record_key;

                        continue;
                    }
                    $before = json_decode((string) $log->before, true, 512, JSON_THROW_ON_ERROR);
                    if (! is_array($before) || $before === []) {
                        continue;
                    }
                    $affected = $pg->table(self::TABLE)->where('lowest_id', (int) $log->record_key)->update($before);
                    if ($affected === 0) {
                        $missing++;
                    } elseif ($log->action === 'hide') {
                        $shownAgain++;
                    } else {
                        $restored++;
                    }
                }
                if ($insertedKeys !== []) {
                    $removed += $pg->table(self::TABLE)->whereIn('lowest_id', $insertedKeys)->delete();
                }
                $pg->table(self::LOG_TABLE)->whereIn('id', $logs->pluck('id')->all())->delete();
            });

            $chunks++;
            if ($chunks % 50 === 0) {
                $this->say(sprintf('chunk %d: restored=%d shown again=%d removed=%d', $chunks, $restored, $shownAgain, $removed));
            }
        }

        $this->say('');
        $this->say('=== Restore summary ===');
        $this->say('run_id:                  '.$runId);
        $this->say('table:                   '.self::TABLE);
        $this->say('updates restored:        '.$restored);
        $this->say('hidden rows shown again: '.$shownAgain);
        $this->say('updates with missing row: '.$missing);
        $this->say('inserted rows removed:   '.$removed);
        $this->say('duration:                '.round(microtime(true) - $startedAt, 1).' s');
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
