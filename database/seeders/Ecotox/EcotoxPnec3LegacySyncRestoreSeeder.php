<?php

declare(strict_types=1);

namespace Database\Seeders\Ecotox;

use App\Models\Ecotox\EcotoxSubstanceDistinctPnec3;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * Reverses a run of EcotoxPnec3LegacySyncSeeder from ecotox_legacy_sync_log:
 * updates get their old values back, inserted rows are deleted, and the log
 * rows of the run are removed. The run is ECOTOX_SYNC_RUN_ID if set, else the
 * latest run logged for ecotox_pnec3. EcotoxPnec2LegacySyncRestoreSeeder does the
 * same for `ecotox_pnec2`.
 *
 * php artisan db:seed --class='Database\Seeders\Ecotox\EcotoxPnec3LegacySyncRestoreSeeder' --force
 */
class EcotoxPnec3LegacySyncRestoreSeeder extends Seeder
{
    protected const TABLE = 'ecotox_pnec3';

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

        $envRunId = getenv('ECOTOX_SYNC_RUN_ID');
        $runId = is_string($envRunId) && $envRunId !== ''
            ? $envRunId
            : $pg->table(self::LOG_TABLE)->where('table_name', static::TABLE)->orderByDesc('id')->value('run_id');
        if (! is_string($runId) || $runId === '') {
            throw new RuntimeException('No logged run found for table '.static::TABLE.'. Nothing was changed.');
        }

        $total = (int) $pg->table(self::LOG_TABLE)->where('run_id', $runId)->where('table_name', static::TABLE)->count();
        if ($total === 0) {
            throw new RuntimeException('Run '.$runId.' has no log rows for '.static::TABLE.'. Nothing was changed.');
        }
        $this->say(sprintf('Restoring run_id=%s table=%s (%d log rows)', $runId, static::TABLE, $total));

        $restored = 0;
        $deleted = 0;
        $missing = 0;
        $chunks = 0;
        $lastId = 0;

        while (true) {
            $logs = $pg->table(self::LOG_TABLE)
                ->where('run_id', $runId)
                ->where('table_name', static::TABLE)
                ->where('id', '>', $lastId)
                ->orderBy('id')
                ->limit(self::CHUNK)
                ->get();
            if ($logs->isEmpty()) {
                break;
            }
            $lastId = (int) $logs->last()->id;

            $pg->transaction(function () use ($pg, $logs, &$restored, &$deleted, &$missing): void {
                $insertedKeys = [];
                foreach ($logs as $log) {
                    if ($log->action === 'insert') {
                        $insertedKeys[] = (string) $log->record_key;

                        continue;
                    }
                    $before = json_decode((string) $log->before, true, 512, JSON_THROW_ON_ERROR);
                    if (! is_array($before) || $before === []) {
                        continue;
                    }
                    $affected = $pg->table(static::TABLE)->where('norman_pnec_id', $log->record_key)->update($before);
                    $affected === 0 ? $missing++ : $restored++;
                }
                if ($insertedKeys !== []) {
                    $deleted += $pg->table(static::TABLE)->whereIn('norman_pnec_id', $insertedKeys)->delete();
                }
                $pg->table(self::LOG_TABLE)->whereIn('id', $logs->pluck('id')->all())->delete();
            });

            $chunks++;
            if ($chunks % 50 === 0) {
                $this->say(sprintf('chunk %d: restored=%d deleted=%d', $chunks, $restored, $deleted));
            }
        }

        $distinctSummary = $this->refreshSubstanceDistinct();

        $this->say('');
        $this->say('=== Restore summary ===');
        $this->say('run_id:                  '.$runId);
        $this->say('table:                   '.static::TABLE);
        $this->say('updates restored:        '.$restored);
        $this->say('updates with missing row: '.$missing);
        $this->say('inserted rows deleted:   '.$deleted);
        if ($distinctSummary !== null) {
            $this->say($distinctSummary);
        }
        $this->say('duration:                '.round(microtime(true) - $startedAt, 1).' s');
    }

    /**
     * Brings `ecotox_pnec3_substance_distinct` in line with the restored rows.
     *
     * @return string|null the summary line, or null for a table without a distinct table
     */
    protected function refreshSubstanceDistinct(): ?string
    {
        $pg = DB::connection();
        $before = (int) $pg->table('ecotox_pnec3_substance_distinct')->count();
        $this->say('Refreshing ecotox_pnec3_substance_distinct ...');
        $added = EcotoxSubstanceDistinctPnec3::syncNewSubstances();
        $refreshed = EcotoxSubstanceDistinctPnec3::refreshRecordCounts();
        $removed = EcotoxSubstanceDistinctPnec3::removeSubstancesWithoutRecords();
        $after = (int) $pg->table('ecotox_pnec3_substance_distinct')->count();

        return sprintf('distinct table:          %d -> %d (added %d, counts refreshed %d, removed %d)', $before, $after, $added, $refreshed, $removed);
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
