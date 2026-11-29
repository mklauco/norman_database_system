<?php

declare(strict_types=1);

namespace Database\Seeders\Ecotox;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * Reverses the newest run of EcotoxCredParameterLegacySyncSeeder from ecotox_legacy_sync_log, for the table
 * ecotox_cred_question_parameters only: every logged row gets its old values back (the logged columns and the old
 * updated_at) and the log rows of that run are removed. The sync only updates, so any other logged action stops the
 * restore.
 *
 * Checks run before anything is changed, and any of them stops the restore with nothing changed: a logged action is
 * not 'update', a logged `before` holds a column the sync never writes, a logged id no longer exists in
 * ecotox_cred_question_parameters. It undoes one run only, so to undo several runs it is run once per run, newest
 * first.
 *
 * php artisan db:seed --class='Database\Seeders\Ecotox\EcotoxCredParameterLegacySyncRestoreSeeder' --force
 */
class EcotoxCredParameterLegacySyncRestoreSeeder extends Seeder
{
    private const TABLE = 'ecotox_cred_question_parameters';

    private const LOG_TABLE = 'ecotox_legacy_sync_log';

    private const RESTORABLE_COLUMNS = ['question_id', 'sort_order', 'parameter_label', 'updated_at'];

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

        $runId = $pg->table(self::LOG_TABLE)->where('table_name', self::TABLE)->orderByDesc('id')->value('run_id');
        if (! is_string($runId) || $runId === '') {
            throw new RuntimeException('No logged run found for '.self::TABLE.'. Nothing was changed.');
        }

        $this->say('Restoring run_id='.$runId);

        $logs = $pg->table(self::LOG_TABLE)
            ->select(['id', 'record_key', 'action', 'before'])
            ->where('run_id', $runId)
            ->where('table_name', self::TABLE)
            ->orderBy('id')
            ->get();
        $this->say(sprintf('%s: %d log rows', self::TABLE, $logs->count()));

        $restores = [];
        foreach ($logs as $log) {
            if ($log->action !== 'update') {
                throw new RuntimeException(sprintf('Run %s has a log row (id %s) with action %s, the sync only updates. Nothing was changed.', $runId, (string) $log->id, (string) $log->action));
            }
            $before = json_decode((string) $log->before, true, 512, JSON_THROW_ON_ERROR);
            if (! is_array($before) || $before === [] || array_diff(array_keys($before), self::RESTORABLE_COLUMNS) !== []) {
                throw new RuntimeException(sprintf('Run %s: log row id %s has an empty or unexpected `before`. Nothing was changed.', $runId, (string) $log->id));
            }
            $restores[(int) $log->record_key] = $before;
        }

        $existing = $pg->table(self::TABLE)->whereIn('id', array_keys($restores))->pluck('id')->map(static fn ($id): int => (int) $id)->all();
        $missing = array_values(array_diff(array_keys($restores), $existing));
        if ($missing !== []) {
            throw new RuntimeException(sprintf('%d logged ids no longer exist in %s (first: %s). Nothing was changed.', count($missing), self::TABLE, implode(', ', array_slice($missing, 0, 20))));
        }

        $pg->transaction(function () use ($pg, $runId, $restores): void {
            foreach ($restores as $id => $before) {
                $pg->table(self::TABLE)->where('id', $id)->update($before);
            }
            $pg->table(self::LOG_TABLE)->where('run_id', $runId)->where('table_name', self::TABLE)->delete();
        });

        $this->say('');
        $this->say('=== Restore summary ===');
        $this->say('run_id:                  '.$runId);
        $this->say('table:                   '.self::TABLE);
        $this->say('rows restored:           '.count($restores));
        $this->say('duration:                '.round(microtime(true) - $startedAt, 1).' s');
    }

    private function say(string $message): void
    {
        $this->command?->info($message);
    }
}
