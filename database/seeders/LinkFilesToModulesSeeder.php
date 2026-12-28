<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Models\Ecotox\EcotoxFile;
use App\Services\Backend\RescanTargets;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Laravel\Telescope\Telescope;
use RuntimeException;

/**
 * Links the records of the module main tables to their uploaded file (`file_id` -> `files.id`):
 * SARS from `sars_cov_file_uploads` (one new `files` row per upload), Ecotox studies and dossiers from
 * `ecotox_files`, all other modules from the id range `files.main_id_from` .. `main_id_to`.
 *
 * All writes go in one transaction, with the query builder only (File is Auditable). Nothing is deleted,
 * a `file_id` that is already set is never overwritten and new `files` rows take the next automatic id.
 * A second run changes nothing.
 *
 * php artisan db:seed --class='Database\Seeders\LinkFilesToModulesSeeder' --force
 */
class LinkFilesToModulesSeeder extends Seeder
{
    private const SARS_CODE = 'sars';

    private const STUDY_CODE = 'ecotox.ecotox';

    private const DOSSIER_CODE = 'ecotox.pnec3';

    /** @var list<string> entity codes whose files are linked by the id range */
    private const RANGE_CODES = [
        'passive',
        'indoor',
        'bioassay',
        'bioactivity',
        'sle',
        'ecotox.ecotox',
        'ecotox.pnec',
        'ecotox.pnec3',
    ];

    private const MIME_TYPES = [
        'xlsx' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        'xls' => 'application/vnd.ms-excel',
        'csv' => 'text/csv',
    ];

    /** @var array<string, int> table => records linked in this run */
    private array $linked = [];

    private int $insertedFiles = 0;

    public function run(): void
    {
        if (class_exists(Telescope::class)) {
            Telescope::stopRecording();
        }
        if (app()->bound('debugbar')) {
            app('debugbar')->disable();
        }
        DB::disableQueryLog();

        foreach ([...self::RANGE_CODES, self::SARS_CODE] as $code) {
            $table = $this->table($code);

            if (! Schema::hasColumn($table, 'file_id')) {
                throw new RuntimeException($table.' has no column file_id, the migration must run first. Nothing was written.');
            }

            $this->linked[$table] = 0;
        }

        DB::transaction(function (): void {
            $this->linkSars();
            $this->linkEcotox(self::STUDY_CODE, 'study_available', EcotoxFile::SOURCE_STUDY);
            $this->linkEcotox(self::DOSSIER_CODE, 'dossier_available', EcotoxFile::SOURCE_DOSSIER);
            $this->linkRanges();
        });

        $this->printSummary();
    }

    private function table(string $code): string
    {
        return RescanTargets::map()[$code]->table;
    }

    private function linkSars(): void
    {
        $table = $this->table(self::SARS_CODE);

        $entityId = DB::table('database_entities')->where('code', self::SARS_CODE)->value('id');
        if ($entityId === null) {
            throw new RuntimeException("`database_entities` has no row with code '".self::SARS_CODE."'. Nothing was written.");
        }

        $uploads = DB::table('sars_cov_file_uploads as u')
            ->join($table.' as m', 'm.sars_cov_file_upload_id', '=', 'u.id')
            ->groupBy('u.id', 'u.filename', 'u.directory', 'u.created_at')
            ->orderBy('u.id')
            ->select(['u.id', 'u.filename', 'u.directory', 'u.created_at'])
            ->selectRaw('count(*) as records, min(m.id) as first_id, max(m.id) as last_id')
            ->get();

        $paths = [];
        foreach ($uploads as $upload) {
            $path = 'sars/'.$upload->directory.'/'.$upload->filename;

            if (mb_strlen($path) > 255) {
                throw new RuntimeException(sprintf('SARS upload %d: the path is longer than 255 characters: %s. Nothing was written.', $upload->id, $path));
            }
            if (isset($paths[$path])) {
                throw new RuntimeException(sprintf('SARS uploads %d and %d give the same path %s. Nothing was written.', $paths[$path], $upload->id, $path));
            }

            $paths[$path] = (int) $upload->id;
        }

        // Ordered by id descending so that the lowest id wins for a repeated path.
        $existing = DB::table('files')
            ->where('database_entity_id', $entityId)
            ->whereNotNull('file_path')
            ->orderByDesc('id')
            ->pluck('id', 'file_path')
            ->all();

        foreach ($uploads as $upload) {
            $path = 'sars/'.$upload->directory.'/'.$upload->filename;
            $fileId = $existing[$path] ?? null;

            if ($fileId === null) {
                $now = now();
                $fileId = DB::table('files')->insertGetId([
                    'name' => $upload->filename,
                    'original_name' => $upload->filename,
                    'file_path' => $path,
                    'mime_type' => self::MIME_TYPES[strtolower(pathinfo((string) $upload->filename, PATHINFO_EXTENSION))] ?? null,
                    'database_entity_id' => $entityId,
                    'uploaded_at' => $upload->created_at,
                    'number_of_records' => $upload->records,
                    'analysis_number' => $upload->records,
                    'main_id_from' => $upload->first_id,
                    'main_id_to' => $upload->last_id,
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);
                $this->insertedFiles++;
            }

            $this->linked[$table] += DB::table($table)
                ->where('sars_cov_file_upload_id', $upload->id)
                ->whereNull('file_id')
                ->update(['file_id' => $fileId]);
        }

        if (DB::table($table)->whereNotNull('sars_cov_file_upload_id')->whereNull('file_id')->exists()) {
            throw new RuntimeException($table.' still has records of an upload without file_id. Nothing was written.');
        }
    }

    /**
     * The record column holds the legacy file id of an `ecotox_files` row of the given source.
     */
    private function linkEcotox(string $code, string $column, int $source): void
    {
        $table = $this->table($code);

        $this->linked[$table] += DB::update(
            "update {$table} as m set file_id = ef.file_id from ecotox_files as ef
             where m.{$column} = ef.legacy_file_id::text and ef.file_source = ? and ef.deleted_at is null and m.file_id is null",
            [$source],
        );
    }

    /**
     * A file is linked only when its id range holds exactly its number of records and none belongs to another file.
     */
    private function linkRanges(): void
    {
        foreach (self::RANGE_CODES as $code) {
            $table = $this->table($code);
            $entityId = DB::table('database_entities')->where('code', $code)->value('id');

            if ($entityId === null) {
                $this->command?->warn("`database_entities` has no row with code '{$code}', no files to link.");

                continue;
            }

            $files = DB::table('files')
                ->where('database_entity_id', $entityId)
                ->where('is_deleted', false)
                ->whereNotNull('main_id_from')
                ->whereNotNull('main_id_to')
                ->orderBy('id')
                ->get(['id', 'name', 'main_id_from', 'main_id_to', 'number_of_records']);

            foreach ($files as $file) {
                $range = [$file->main_id_from, $file->main_id_to];

                $found = DB::table($table)
                    ->whereBetween('id', $range)
                    ->selectRaw('count(*) as total, count(*) filter (where file_id <> ?) as other', [$file->id])
                    ->first();

                $reason = match (true) {
                    (int) $found->total !== (int) $file->number_of_records => sprintf(
                        'the id range %d-%d holds %d records, the file has %d',
                        $file->main_id_from,
                        $file->main_id_to,
                        $found->total,
                        $file->number_of_records,
                    ),
                    (int) $found->other > 0 => sprintf('%d records in the id range already belong to another file', $found->other),
                    default => null,
                };

                if ($reason !== null) {
                    $this->command?->warn(sprintf('Skipped file %d (%s): %s in %s.', $file->id, $file->name, $reason, $table));

                    continue;
                }

                $this->linked[$table] += DB::table($table)
                    ->whereBetween('id', $range)
                    ->whereNull('file_id')
                    ->update(['file_id' => $file->id]);
            }
        }
    }

    private function printSummary(): void
    {
        foreach ($this->linked as $table => $linked) {
            $this->command?->info(sprintf(
                '%s: %d records linked in this run, %d records without a file.',
                $table,
                $linked,
                DB::table($table)->whereNull('file_id')->count(),
            ));
        }

        $this->command?->info(sprintf('files inserted for SARS: %d.', $this->insertedFiles));
    }
}
