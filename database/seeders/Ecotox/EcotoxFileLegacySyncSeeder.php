<?php

declare(strict_types=1);

namespace Database\Seeders\Ecotox;

use Database\Seeders\EmpodatLegacy\Backfill\ReadOnlyGuard;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use RuntimeException;
use Throwable;

/**
 * Copies the legacy ECOTOX uploads table `ecotox.upload_file` (5 rows, keyed by `file_id`) into PostgreSQL:
 * one row in the general `files` table per upload and one row in `ecotox_files` (legacy_file_id, file_source,
 * sus_id, substance_id). The files themselves lie on the `public` disk at
 * `ecotox_upload/<(int) sus_id>/<file_name_save>`.
 *
 * Block: the Ecotox rows in `files` use the ids 8000-8999 and `files.id` = 8000 + legacy file_id, always
 * written explicitly. The seeder never calls nextval or setval, never moves files_id_seq, never touches a
 * `files` row outside the block, and uses the query builder only (File is Auditable). Compared and written
 * `files` columns are exactly: name, original_name, file_path, file_size, mime_type, database_entity_id,
 * uploaded_by, uploaded_at, is_deleted. On insert every other column takes its default or NULL.
 *
 * Preflight (any failure ends with "Nothing was written."): the legacy table is readable; every legacy file_id
 * is between 1 and 999; `database_entities` has the code 'ecotox' (its id is the database_entity_id); every
 * existing `files` row with an id in the block is referenced by an `ecotox_files` row and has that
 * database_entity_id, and every `ecotox_files` row points at 8000 + its legacy_file_id; the next value of
 * files_id_seq is not inside the block (else normal uploads would take Ecotox ids).
 *
 * Sync: `ecotox_files` rows are matched on legacy_file_id against ALL rows, visible and hidden. A missing
 * row is inserted (files row first), a row that differs is updated in the changed columns only and a hidden
 * row legacy has is shown again. `created_at` of existing rows is never written. file_size and mime_type come
 * from the file on the public disk (both NULL when it is missing, the file is then reported by path).
 * A legacy file_user that is not in `users` becomes NULL in uploaded_by. `substance_id` comes from the SusDat
 * code of sus_id (8 digits, zero padded; NULL when missing or ambiguous). Rows legacy no longer has are hidden
 * (`ecotox_files.deleted_at`) and their `files` row gets is_deleted = true. Nothing is ever deleted.
 *
 * The legacy connection is locked read-only. All writes and their log rows (`ecotox_legacy_sync_log`, one
 * run_id for both tables, record_key = files.id or ecotox_files.legacy_file_id) go in ONE transaction, so
 * EcotoxFileLegacySyncRestoreSeeder can reverse the run. A second run changes and logs nothing.
 *
 * php artisan db:seed --class='Database\Seeders\Ecotox\EcotoxFileLegacySyncSeeder' --force
 */
class EcotoxFileLegacySyncSeeder extends Seeder
{
    private const LOG_TABLE = 'ecotox_legacy_sync_log';

    private const FILES_TABLE = 'files';

    private const ECOTOX_FILES_TABLE = 'ecotox_files';

    private const LEGACY_TABLE = 'ecotox.upload_file';

    private const BLOCK_START = 8000;

    private const BLOCK_END = 8999;

    private const STORAGE_DIR = 'ecotox_upload';

    private const DISK = 'public';

    private const ENTITY_CODE = 'ecotox';

    /** @var array<string, string> compared and written `files` columns => kind */
    private const FILES_COLUMNS = [
        'name' => 'text',
        'original_name' => 'text',
        'file_path' => 'text',
        'file_size' => 'int',
        'mime_type' => 'text',
        'database_entity_id' => 'int',
        'uploaded_by' => 'int',
        'uploaded_at' => 'date',
        'is_deleted' => 'bool',
    ];

    /** @var array<string, string> compared `ecotox_files` columns => kind (legacy_file_id is the key) */
    private const ECOTOX_COLUMNS = [
        'file_id' => 'int',
        'file_source' => 'int',
        'sus_id' => 'int',
        'substance_id' => 'int',
        'deleted_at' => 'date',
    ];

    private string $runId = '';

    private string $runAt = '';

    private int $entityId = 0;

    /** @var array<int|string, int> SusDat code => susdat_substances.id */
    private array $substanceMap = [];

    /** @var array<int, bool> */
    private array $userIds = [];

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
        $pg = DB::connection();

        $this->say(ReadOnlyGuard::lock($legacy));

        try {
            $legacyRows = $legacy->table(self::LEGACY_TABLE)
                ->select(['file_id', 'file_name_orig', 'file_name_save', 'file_user', 'file_date', 'file_source', 'sus_id'])
                ->orderBy('file_id')
                ->get();
        } catch (Throwable $e) {
            throw new RuntimeException(
                'Cannot read legacy table '.self::LEGACY_TABLE.': the legacy user in .env cannot read database `ecotox`. Nothing was written. ('.$e->getMessage().')',
                0,
                $e,
            );
        }

        foreach ($legacyRows as $row) {
            $fileId = (int) $row->file_id;
            if ($fileId < 1 || $fileId > self::BLOCK_END - self::BLOCK_START) {
                throw new RuntimeException(sprintf(
                    'Legacy file_id %d is outside 1-%d, the Ecotox block %d-%d would overflow. Nothing was written.',
                    $fileId,
                    self::BLOCK_END - self::BLOCK_START,
                    self::BLOCK_START,
                    self::BLOCK_END,
                ));
            }
        }

        $entityId = $pg->table('database_entities')->where('code', self::ENTITY_CODE)->value('id');
        if ($entityId === null) {
            throw new RuntimeException("`database_entities` has no row with code '".self::ENTITY_CODE."'. Nothing was written.");
        }
        $this->entityId = (int) $entityId;

        $this->checkBlock();
        $nextFileId = $this->checkSequence();

        $this->userIds = array_fill_keys(array_map('intval', $pg->table('users')->pluck('id')->all()), true);
        $this->loadSubstanceMap();

        $this->runId = (string) Str::uuid();
        $this->runAt = now()->format('Y-m-d H:i:s');
        $this->say('run_id='.$this->runId);
        $this->say(sprintf('legacy %s rows=%d', self::LEGACY_TABLE, $legacyRows->count()));

        $stats = $this->sync($legacyRows->all());
        $stats['next'] = $nextFileId;

        $this->printSummary($stats, $startedAt);
    }

    /**
     * Every `files` row inside the block must belong to Ecotox, and every `ecotox_files` row must point at its block id.
     */
    private function checkBlock(): void
    {
        $pg = DB::connection();
        $referenced = array_fill_keys(array_map('intval', $pg->table(self::ECOTOX_FILES_TABLE)->pluck('file_id')->all()), true);

        foreach ($pg->table(self::ECOTOX_FILES_TABLE)->select(['file_id', 'legacy_file_id'])->get() as $row) {
            if ((int) $row->file_id !== self::BLOCK_START + (int) $row->legacy_file_id) {
                throw new RuntimeException(sprintf(
                    'ecotox_files legacy_file_id %d points at files.id %d, not %d. Nothing was written.',
                    $row->legacy_file_id,
                    $row->file_id,
                    self::BLOCK_START + (int) $row->legacy_file_id,
                ));
            }
        }

        $inBlock = $pg->table(self::FILES_TABLE)
            ->select(['id', 'database_entity_id'])
            ->whereBetween('id', [self::BLOCK_START, self::BLOCK_END])
            ->get();
        foreach ($inBlock as $row) {
            if (! isset($referenced[(int) $row->id]) || (int) $row->database_entity_id !== $this->entityId) {
                throw new RuntimeException(sprintf(
                    'files.id %d lies inside the Ecotox block %d-%d but is not an Ecotox upload (no ecotox_files row or another database_entity_id). Nothing was written.',
                    $row->id,
                    self::BLOCK_START,
                    self::BLOCK_END,
                ));
            }
        }
    }

    /**
     * Reads the sequence without moving it and returns the id the next normal upload would get.
     */
    private function checkSequence(): int
    {
        $sequence = DB::selectOne("SELECT pg_get_serial_sequence('files', 'id') AS name")?->name;
        if (! is_string($sequence) || $sequence === '') {
            throw new RuntimeException('Cannot find the sequence of files.id. Nothing was written.');
        }
        $state = DB::selectOne('SELECT last_value, is_called FROM '.$sequence);
        $isCalled = in_array($state->is_called, [true, 't', 'true', 1, '1'], true);
        $next = $isCalled ? (int) $state->last_value + 1 : (int) $state->last_value;

        if ($next >= self::BLOCK_START && $next <= self::BLOCK_END) {
            throw new RuntimeException(sprintf(
                'files_id_seq would give the next id %d, inside the Ecotox block %d-%d: normal uploads would take ids in the Ecotox block. Nothing was written.',
                $next,
                self::BLOCK_START,
                self::BLOCK_END,
            ));
        }

        return $next;
    }

    /**
     * @param  array<int, object>  $legacyRows
     * @return array<string, mixed>
     */
    private function sync(array $legacyRows): array
    {
        $pg = DB::connection();
        $disk = Storage::disk(self::DISK);

        $stats = [
            'legacy' => count($legacyRows),
            'filesInserted' => 0, 'filesUpdated' => 0, 'filesChanges' => [], 'filesUnchanged' => 0, 'filesDeleted' => 0,
            'ecoInserted' => 0, 'ecoUpdated' => 0, 'ecoChanges' => [], 'ecoUnchanged' => 0,
            'shownAgain' => 0, 'hidden' => 0, 'alreadyHidden' => 0,
            'missingFiles' => [], 'userNull' => 0, 'withoutSubstance' => 0,
        ];

        $existingFiles = [];
        foreach ($pg->table(self::FILES_TABLE)
            ->select(array_merge(['id', 'updated_at'], array_keys(self::FILES_COLUMNS)))
            ->whereBetween('id', [self::BLOCK_START, self::BLOCK_END])
            ->get() as $row) {
            $existingFiles[(int) $row->id] = (array) $row;
        }
        $existingEco = [];
        foreach ($pg->table(self::ECOTOX_FILES_TABLE)
            ->select(array_merge(['legacy_file_id', 'created_at', 'updated_at'], array_keys(self::ECOTOX_COLUMNS)))
            ->get() as $row) {
            $existingEco[(int) $row->legacy_file_id] = (array) $row;
        }

        $fileInserts = [];
        $fileUpdates = [];
        $ecoInserts = [];
        $ecoUpdates = [];
        $logs = [];
        $legacyKeys = [];

        foreach ($legacyRows as $row) {
            $legacyId = (int) $row->file_id;
            $legacyKeys[$legacyId] = true;
            $fileId = self::BLOCK_START + $legacyId;
            $susId = $row->sus_id === null ? null : (int) $row->sus_id;
            $path = self::STORAGE_DIR.'/'.(int) $susId.'/'.$row->file_name_save;

            $size = null;
            $mime = null;
            if ($disk->exists($path)) {
                $size = (int) $disk->size($path);
                $detected = $disk->mimeType($path);
                $mime = is_string($detected) && $detected !== '' ? $detected : null;
            } else {
                $stats['missingFiles'][] = $path;
            }

            $uploadedBy = null;
            if ($row->file_user !== null) {
                if (isset($this->userIds[(int) $row->file_user])) {
                    $uploadedBy = (int) $row->file_user;
                } else {
                    $stats['userNull']++;
                }
            }

            $code = $susId === null ? null : str_pad((string) $susId, 8, '0', STR_PAD_LEFT);
            $substanceId = $code === null ? null : ($this->substanceMap[$code] ?? null);
            if ($substanceId === null) {
                $stats['withoutSubstance']++;
            }

            $wantedFile = [
                'name' => (string) $row->file_name_orig,
                'original_name' => (string) $row->file_name_orig,
                'file_path' => $path,
                'file_size' => $size,
                'mime_type' => $mime,
                'database_entity_id' => $this->entityId,
                'uploaded_by' => $uploadedBy,
                'uploaded_at' => $this->normalise('date', $row->file_date),
                'is_deleted' => false,
            ];
            $wantedEco = [
                'file_id' => $fileId,
                'file_source' => (int) $row->file_source,
                'sus_id' => $susId,
                'substance_id' => $substanceId,
                'deleted_at' => null,
            ];

            if (! isset($existingFiles[$fileId])) {
                $fileInserts[] = ['id' => $fileId] + $wantedFile + ['created_at' => $this->runAt, 'updated_at' => $this->runAt];
                $logs[] = $this->logRow(self::FILES_TABLE, (string) $fileId, 'insert', null);
                $stats['filesInserted']++;
            } else {
                $changed = $this->changedColumns(self::FILES_COLUMNS, $existingFiles[$fileId], $wantedFile);
                if ($changed === []) {
                    $stats['filesUnchanged']++;
                } else {
                    foreach ($changed as $column) {
                        $stats['filesChanges'][$column] = ($stats['filesChanges'][$column] ?? 0) + 1;
                    }
                    $fileUpdates[$fileId] = array_intersect_key($wantedFile, array_flip($changed)) + ['updated_at' => $this->runAt];
                    $logs[] = $this->logRow(self::FILES_TABLE, (string) $fileId, 'update', $this->rawBefore($existingFiles[$fileId], $changed));
                    $stats['filesUpdated']++;
                }
            }

            if (! isset($existingEco[$legacyId])) {
                $ecoInserts[] = ['legacy_file_id' => $legacyId] + $wantedEco + ['created_at' => $this->runAt, 'updated_at' => $this->runAt];
                $logs[] = $this->logRow(self::ECOTOX_FILES_TABLE, (string) $legacyId, 'insert', null);
                $stats['ecoInserted']++;

                continue;
            }
            $changed = $this->changedColumns(self::ECOTOX_COLUMNS, $existingEco[$legacyId], $wantedEco);
            if ($changed === []) {
                $stats['ecoUnchanged']++;

                continue;
            }
            foreach ($changed as $column) {
                $stats['ecoChanges'][$column] = ($stats['ecoChanges'][$column] ?? 0) + 1;
            }
            if ($existingEco[$legacyId]['deleted_at'] !== null) {
                $stats['shownAgain']++;
            }
            $ecoUpdates[$legacyId] = array_intersect_key($wantedEco, array_flip($changed)) + ['updated_at' => $this->runAt];
            $logs[] = $this->logRow(self::ECOTOX_FILES_TABLE, (string) $legacyId, 'update', $this->rawBefore($existingEco[$legacyId], $changed));
            $stats['ecoUpdated']++;
        }

        $ecoHides = [];
        foreach ($existingEco as $legacyId => $eco) {
            if (isset($legacyKeys[$legacyId])) {
                continue;
            }
            if ($eco['deleted_at'] !== null) {
                $stats['alreadyHidden']++;

                continue;
            }
            $ecoHides[] = $legacyId;
            $logs[] = $this->logRow(self::ECOTOX_FILES_TABLE, (string) $legacyId, 'hide', ['deleted_at' => null, 'updated_at' => $eco['updated_at']]);
            $stats['hidden']++;

            $fileId = (int) $eco['file_id'];
            $file = $existingFiles[$fileId] ?? null;
            if ($file !== null && $fileId >= self::BLOCK_START && $fileId <= self::BLOCK_END && ! $this->normalise('bool', $file['is_deleted'])) {
                $fileUpdates[$fileId] = ['is_deleted' => true, 'updated_at' => $this->runAt];
                $logs[] = $this->logRow(self::FILES_TABLE, (string) $fileId, 'update', ['is_deleted' => false, 'updated_at' => $file['updated_at']]);
                $stats['filesDeleted']++;
            }
        }

        $pg->transaction(function () use ($pg, $fileInserts, $ecoInserts, $fileUpdates, $ecoUpdates, $ecoHides, $logs): void {
            if ($fileInserts !== []) {
                $pg->table(self::FILES_TABLE)->insert($fileInserts);
            }
            if ($ecoInserts !== []) {
                $pg->table(self::ECOTOX_FILES_TABLE)->insert($ecoInserts);
            }
            foreach ($fileUpdates as $id => $values) {
                $pg->table(self::FILES_TABLE)->where('id', $id)->whereBetween('id', [self::BLOCK_START, self::BLOCK_END])->update($values);
            }
            foreach ($ecoUpdates as $legacyId => $values) {
                $pg->table(self::ECOTOX_FILES_TABLE)->where('legacy_file_id', $legacyId)->update($values);
            }
            if ($ecoHides !== []) {
                $pg->table(self::ECOTOX_FILES_TABLE)->whereIn('legacy_file_id', $ecoHides)->update(['deleted_at' => $this->runAt, 'updated_at' => $this->runAt]);
            }
            if ($logs !== []) {
                $pg->table(self::LOG_TABLE)->insert($logs);
            }
        });

        return $stats;
    }

    /**
     * @param  array<string, string>  $kinds
     * @param  array<string, mixed>  $current
     * @param  array<string, mixed>  $wanted
     * @return array<int, string>
     */
    private function changedColumns(array $kinds, array $current, array $wanted): array
    {
        $changed = [];
        foreach ($kinds as $column => $kind) {
            if ($this->normalise($kind, $current[$column] ?? null) !== $wanted[$column]) {
                $changed[] = $column;
            }
        }

        return $changed;
    }

    /**
     * @param  array<string, mixed>  $stats
     */
    private function printSummary(array $stats, float $startedAt): void
    {
        $this->say('');
        $this->say('=== Summary ===');
        $this->say('run_id:                  '.$this->runId);
        $this->say('legacy rows:             '.$stats['legacy']);
        $this->say('');
        $this->say('table:                   '.self::FILES_TABLE);
        $this->say('inserted:                '.$stats['filesInserted']);
        $this->say('updated:                 '.$stats['filesUpdated']);
        foreach ($stats['filesChanges'] as $column => $count) {
            $this->say(sprintf('  changed %-28s %d', $column, $count));
        }
        $this->say('unchanged:               '.$stats['filesUnchanged']);
        $this->say('set is_deleted:          '.$stats['filesDeleted']);
        $this->say('');
        $this->say('table:                   '.self::ECOTOX_FILES_TABLE);
        $this->say('inserted:                '.$stats['ecoInserted']);
        $this->say('updated:                 '.$stats['ecoUpdated']);
        foreach ($stats['ecoChanges'] as $column => $count) {
            $this->say(sprintf('  changed %-28s %d', $column, $count));
        }
        $this->say('unchanged:               '.$stats['ecoUnchanged']);
        $this->say('shown again:             '.$stats['shownAgain']);
        $this->say('hidden now:              '.$stats['hidden']);
        $this->say('already hidden:          '.$stats['alreadyHidden'].' (left untouched)');
        $this->say('');
        $this->say('files missing on disk:   '.count($stats['missingFiles']));
        foreach ($stats['missingFiles'] as $path) {
            $this->say('  '.$path);
        }
        $this->say('uploaded_by not in users -> NULL: '.$stats['userNull']);
        $this->say('rows without substance:  '.$stats['withoutSubstance']);
        $this->say('files_id_seq next value: '.$stats['next']);
        $this->say('duration:                '.round(microtime(true) - $startedAt, 1).' s');
    }

    private function normalise(string $kind, mixed $value): int|string|bool|null
    {
        if ($value === null) {
            return null;
        }
        if ($kind === 'bool') {
            return in_array($value, [true, 1, '1', 't', 'true'], true);
        }
        $text = (string) $value;

        return match ($kind) {
            'int' => $text === '' ? null : (int) $text,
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
     * Old raw values of the changed columns (and `updated_at`), which lets the restore seeder put the row back exactly.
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

    private function say(string $message): void
    {
        $this->command?->info($message);
    }
}
