<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Models\Backend\File;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Laravel\Telescope\Telescope;
use RuntimeException;

/**
 * Links the records of six module tables to their uploaded file (`file_id` -> `files.id`) and writes
 * number_of_records, main_id_from and main_id_to of those `files` rows. The files are already in `files`,
 * only Indoor gets one new row, with the fixed id 4102 because it is a legacy file.
 * On any difference from the expected data it stops and writes nothing. A second run changes nothing.
 *
 * php artisan db:seed --class='Database\Seeders\LinkFilesToModulesSeeder' --force
 */
class LinkFilesToModulesSeeder extends Seeder
{
    private const TABLES = [
        'passive_sampling_main',
        'indoor_main',
        'bioassay_field_studies',
        'bioactivities',
        'ecotox_pnec3',
        'sars_cov_main',
    ];

    /** table => entity code and files.id => [original_name, first record id, last record id] */
    private const RANGES = [
        'passive_sampling_main' => [
            'code' => 'passive',
            'files' => [
                4001 => ['JDS3 DCT_Passive sampling RECETOX_CUP_24June2014_Unprotected.xlsx', 1, 407],
                4002 => ['DCT_Passive_WW_Norway_Screening 2016_NEA_2016.xlsb', 408, 1712],
                4003 => ['UNDP_EMBLAS_II_DCT_Passive sampling RECETOX_CUPs.xlsx', 1713, 2552],
                4004 => ['UNDP_EMBLAS_II_DCT_Passive sampling RECETOX_NBFR.xlsx', 2553, 2750],
                4005 => ['UNDP_EMBLAS_II_DCT_Passive sampling RECETOX_OCP.xlsx', 2751, 2849],
                4006 => ['UNDP_EMBLAS_II_DCT_Passive sampling RECETOX_PBDE.xlsx', 2850, 2939],
                4007 => ['UNDP_EMBLAS_II_DCT_Passive sampling RECETOX_PCB.xlsx', 2940, 3011],
                4008 => ['UNDP_EMBLAS_II_DCT_Passive sampling RECETOX_PFCs.xlsx', 3012, 3473],
                4009 => ['UNDP_EMBLAS_II_DCT_Passive sampling RECETOX_Pharm.xlsx', 3474, 3788],
                4010 => ['DCT_Passive Sampling_JDS4_RECETOX_211123_PCBs_v2.xlsb', 3789, 4213],
                4011 => ['DCT_Passive Sampling_SW_JDS5_UBAU_16122025_v2.xlsb', 4214, 4389],
                4012 => ['DCT_Passive Sampling_SW_JDS5_MUCZ_16122025_v2.xlsb', 4390, 5829],
                4013 => ['DCT_Passive Sampling_SW_JDS5_NKUA_08062026_v2.xlsb', 5830, 31299],
                4014 => ['DCT_Passive Sampling_SW_JDS5_MUCZ_28072026_v1.xlsb', 31300, 33249],
                4015 => ['DCT_Passive Sampling_WWE_JDS5_UFZDE_16122025_v1.xlsb', 33250, 34545],
            ],
        ],
        'bioassay_field_studies' => [
            'code' => 'bioassay',
            'files' => [
                4201 => ['170826_EDA EMERGE_complete bio dataset.xlsx', 1, 403],
            ],
        ],
        'bioactivities' => [
            'code' => 'bioactivity',
            'files' => [
                4301 => ['DCT_BADB_ KWR_VU_The Netherlands_18062024.xlsx', 1, 427],
                4302 => ['DCT_BADB_ KWR_VU_The Netherlands_21102024.xlsx', 428, 1037],
            ],
        ],
    ];

    private const ECOTOX_CODE = 'ecotox';

    /** ecotox_pnec3.norman_dataset_id => [files.id, original_name, number of records] */
    private const ECOTOX_DATASETS = [
        'PNEC-DS-1' => [4402, 'PNEC-DS-1.xlsb', 257084],
        'PNEC-DS-9' => [4405, 'susdat_2021-08-06-104515_RA6.xlsx', 85036],
        'PNEC-DS-2_v2' => [4407, 'PNEC-DS-2_v2.xlsx', 527],
        'PNEC-DS-11' => [4409, 'PNEC-DS-10 Biocides and PPP.xlsx', 372],
        'PNEC-DS-12' => [4410, 'PNEC-DS-11 REACH marine PNEC.xlsx', 2193],
        'PNEC-DS-13' => [4411, 'PNEC-DS-12 Pharmaceuticals PNEC.xlsx', 204],
        'PNEC-DS-6-v2' => [4414, 'PNEC-DS-6-v2.xlsx', 380],
        'PNEC-DS-7-v2' => [4415, 'PNEC-DS-7-v2.xlsx', 168],
        'PNEC-DS-14' => [4418, 'PNEC-DS-14 Ecotox Centre + PS PNEC_v5.xlsx', 637],
        'PNEC-DS-16' => [4420, 'DCT_PNECs_Literature_Legacy_compounds_vdO.xlsx', 448],
        'PNEC-DS-30' => [4439, 'Upload_DCT_P-PNEC_soil_predicted.xlsx', 80330],
        'PNEC-DS-33' => [4440, 'Upload_PNEC_bird_liver_predicted_SUSDAT_batch1.xlsx', 47110],
        'PNEC-DS-34' => [4441, 'Upload_PNEC_bird_liver_predicted_SUSDAT_batch2.xlsx', 28433],
        'PNEC-DS-35' => [4442, 'Upload_PNEC_bird_liver_predicted_SUSDAT_batch3.xlsx', 7139],
        'PNEC-DS-21' => [4443, 'Upload_PNEC_mammal_liver_experimental.xlsx', 4220],
        'PNEC-DS-20' => [4444, 'Upload_PNEC_mammal_liver_predicted.xlsx', 7099],
        'PNEC-DS-31' => [4445, 'Upload_PNEC_mammal_liver_predicted_SUSDAT_batch1.xlsx', 53424],
        'PNEC-DS-26' => [4446, 'Upload_PNEC_mammal_liver_predicted_SUSDAT_batch2.xlsx', 36126],
        'PNEC-DS-23' => [4447, 'Upload_PNEC_mammal_muscle_experimental.xlsx', 4220],
        'PNEC-DS-22' => [4448, 'Upload_PNEC_mammal_muscle_predicted.xlsx', 7099],
        'PNEC-DS-32' => [4449, 'Upload_PNEC_mammal_muscle_predicted_SUSDAT_batch1.xlsx', 53424],
        'PNEC-DS-27' => [4450, 'Upload_PNEC_mammal_muscle_predicted_SUSDAT_batch2.xlsx', 36126],
        'PNEC-DS-25' => [4451, 'Upload_PNEC_mammal_whole_body_experimental.xlsx', 4220],
        'PNEC-DS-24' => [4452, 'Upload_PNEC_mammal_whole_body_predicted.xlsx', 7099],
        'PNEC-DS-28' => [4453, 'Upload_PNEC_mammal_whole_body_predicted_SUSDAT_batch1.xlsx', 53425],
        'PNEC-DS-29' => [4454, 'Upload_PNEC_mammal_whole_body_predicted_SUSDAT_batch2.xlsx', 36125],
    ];

    /** Datasets that have no file: norman_dataset_id => number of records. */
    private const ECOTOX_WITHOUT_FILE = ['PNEC-DS-5-v3' => 363];

    private const SARS_CODE = 'sars';

    private const SARS_PATH_PREFIX = 'uploads/nds1/nds/sars_cov_2/dctData/';

    /** upload directory => directory in files.file_path */
    private const SARS_DIRECTORIES = ['20210619' => 'Saudi Arabia 2'];

    private const SARS_DIRECTORIES_WITHOUT_FILE = ['data_20221124', 'Cyprus 2'];

    private const SARS_EXPECTED = [
        'matched uploads' => 933,
        'records of matched uploads' => 1159,
        'uploads without a file' => 29,
        'records of uploads without a file' => 29,
    ];

    private const INDOOR = [
        'code' => 'indoor',
        /** Fixed, because it is a legacy file: the automatic ids from 100001 are for new files only. */
        'file_id' => 4102,
        'original_name' => 'UoA_EUDust_DCT_target_IndoorAir.xlsb',
        'name' => 'UoA_EUDust_DCT_target_IndoorAir',
        'uploaded_at' => '2023-06-27',
        'records' => 177600,
        'first_id' => 2,
        'last_id' => 177601,
        /** The row where the physical file is already registered. It is read only. */
        'source_file_id' => 402,
        'source_code' => 'empodat',
    ];

    /** @var list<string> reasons why nothing may be written */
    private array $errors = [];

    /** @var array<int, int> sars_cov_file_uploads.id => files.id */
    private array $sarsLinks = [];

    private ?File $indoorFile = null;

    private ?File $indoorSource = null;

    private ?int $indoorEntityId = null;

    private int $updatedFiles = 0;

    private bool $insertedIndoor = false;

    public function run(): void
    {
        if (class_exists(Telescope::class)) {
            Telescope::stopRecording();
        }
        if (app()->bound('debugbar')) {
            app('debugbar')->disable();
        }
        DB::disableQueryLog();

        DB::transaction(function (): void {
            $this->check();
            $this->write();
        });

        $this->printSummary();
    }

    /**
     * Phase A: reads only.
     */
    private function check(): void
    {
        foreach (self::TABLES as $table) {
            if (! Schema::hasColumn($table, 'file_id')) {
                $this->errors[] = "{$table} has no column file_id, the migration must run first.";
            }
        }
        $this->stopOnErrors();

        $this->checkFiles();
        $this->checkRanges();
        $this->checkEcotox();
        $this->checkSars();
        $this->checkIndoor();
        $this->stopOnErrors();
    }

    private function stopOnErrors(): void
    {
        if ($this->errors !== []) {
            throw new RuntimeException(implode("\n", $this->errors)."\nNothing was written.");
        }
    }

    private function checkFiles(): void
    {
        $expected = [];

        foreach (self::RANGES as $module) {
            foreach ($module['files'] as $fileId => [$originalName]) {
                $expected[$fileId] = [$originalName, $module['code']];
            }
        }

        foreach (self::ECOTOX_DATASETS as [$fileId, $originalName]) {
            $expected[$fileId] = [$originalName, self::ECOTOX_CODE];
        }

        $expected[self::INDOOR['source_file_id']] = [self::INDOOR['original_name'], self::INDOOR['source_code']];

        $files = DB::table('files as f')
            ->leftJoin('database_entities as e', 'e.id', '=', 'f.database_entity_id')
            ->whereIn('f.id', array_keys($expected))
            ->get(['f.id', 'f.original_name', 'f.is_deleted', 'e.code'])
            ->keyBy('id');

        foreach ($expected as $fileId => [$originalName, $code]) {
            $file = $files->get($fileId);

            if ($file === null) {
                $this->errors[] = "files.id {$fileId} does not exist.";

                continue;
            }
            if ($file->is_deleted) {
                $this->errors[] = "files.id {$fileId} is deleted.";
            }
            if ($file->original_name !== $originalName) {
                $this->errors[] = "files.id {$fileId}: original_name is '{$file->original_name}', expected '{$originalName}'.";
            }
            if ($file->code !== $code) {
                $this->errors[] = "files.id {$fileId}: database entity code is '{$file->code}', expected '{$code}'.";
            }
        }
    }

    private function checkRanges(): void
    {
        foreach (self::RANGES as $table => $module) {
            foreach ($module['files'] as $fileId => [, $from, $to]) {
                $found = DB::table($table)
                    ->whereBetween('id', [$from, $to])
                    ->selectRaw('count(*) as total, count(*) filter (where file_id <> ?) as other', [$fileId])
                    ->first();

                if ((int) $found->total !== $to - $from + 1) {
                    $this->errors[] = sprintf('%s: ids %d-%d hold %d records, expected %d.', $table, $from, $to, $found->total, $to - $from + 1);
                }
                if ((int) $found->other > 0) {
                    $this->errors[] = sprintf('%s: %d records of ids %d-%d already have a file_id other than %d.', $table, $found->other, $from, $to, $fileId);
                }
            }
        }
    }

    private function checkEcotox(): void
    {
        $counts = [];
        $other = [];

        $rows = DB::table('ecotox_pnec3')
            ->groupBy('norman_dataset_id', 'file_id')
            ->select(['norman_dataset_id', 'file_id'])
            ->selectRaw('count(*) as total')
            ->get();

        foreach ($rows as $row) {
            $dataset = (string) $row->norman_dataset_id;
            $counts[$dataset] = ($counts[$dataset] ?? 0) + (int) $row->total;

            $fileId = self::ECOTOX_DATASETS[$dataset][0] ?? null;

            if ($fileId !== null && $row->file_id !== null && (int) $row->file_id !== $fileId) {
                $other[$dataset] = ($other[$dataset] ?? 0) + (int) $row->total;
            }
        }

        $expected = array_map(fn (array $dataset): int => $dataset[2], self::ECOTOX_DATASETS) + self::ECOTOX_WITHOUT_FILE;

        foreach ($expected as $dataset => $records) {
            if (($counts[$dataset] ?? 0) !== $records) {
                $this->errors[] = sprintf('ecotox_pnec3: %s has %d records, expected %d.', $dataset, $counts[$dataset] ?? 0, $records);
            }
        }

        foreach (array_diff_key($counts, $expected) as $dataset => $records) {
            $this->errors[] = sprintf("ecotox_pnec3: %d records have the unknown norman_dataset_id '%s'.", $records, $dataset);
        }

        foreach ($other as $dataset => $records) {
            $this->errors[] = sprintf('ecotox_pnec3: %d records of %s already have a file_id other than %d.', $records, $dataset, self::ECOTOX_DATASETS[$dataset][0]);
        }
    }

    private function checkSars(): void
    {
        $paths = [];

        $files = DB::table('files as f')
            ->join('database_entities as e', 'e.id', '=', 'f.database_entity_id')
            ->where('e.code', self::SARS_CODE)
            ->where('f.is_deleted', false)
            ->whereNotNull('f.file_path')
            ->get(['f.id', 'f.file_path']);

        foreach ($files as $file) {
            if (str_starts_with($file->file_path, self::SARS_PATH_PREFIX)) {
                $path = $this->singleSpaces(substr($file->file_path, strlen(self::SARS_PATH_PREFIX)));
                $paths[$path][] = (int) $file->id;
            }
        }

        $uploads = DB::table('sars_cov_file_uploads as u')
            ->join('sars_cov_main as m', 'm.sars_cov_file_upload_id', '=', 'u.id')
            ->groupBy('u.id', 'u.directory', 'u.filename')
            ->orderBy('u.id')
            ->select(['u.id', 'u.directory', 'u.filename'])
            ->selectRaw('count(*) as records, count(m.file_id) as linked, min(m.file_id) as first_file_id, max(m.file_id) as last_file_id')
            ->get();

        $found = array_fill_keys(array_keys(self::SARS_EXPECTED), 0);
        $uploadOfFile = [];

        foreach ($uploads as $upload) {
            $directory = self::SARS_DIRECTORIES[$upload->directory] ?? $upload->directory;
            $matches = $paths[$this->singleSpaces($directory.'/'.$upload->filename)] ?? [];

            if ($matches === []) {
                $found['uploads without a file']++;
                $found['records of uploads without a file'] += (int) $upload->records;

                if (! in_array($upload->directory, self::SARS_DIRECTORIES_WITHOUT_FILE, true)) {
                    $this->errors[] = "SARS upload {$upload->id} ({$upload->directory}/{$upload->filename}) has no file.";
                }

                continue;
            }

            if (count($matches) > 1) {
                $this->errors[] = "SARS upload {$upload->id} matches more than one file: files.id ".implode(', ', $matches).'.';

                continue;
            }

            $fileId = $matches[0];

            if (isset($uploadOfFile[$fileId])) {
                $this->errors[] = "files.id {$fileId} matches two SARS uploads: {$uploadOfFile[$fileId]} and {$upload->id}.";

                continue;
            }

            if ((int) $upload->linked > 0 && ((int) $upload->first_file_id !== $fileId || (int) $upload->last_file_id !== $fileId)) {
                $this->errors[] = "sars_cov_main: records of upload {$upload->id} already have a file_id other than {$fileId}.";
            }

            $uploadOfFile[$fileId] = $upload->id;
            $this->sarsLinks[(int) $upload->id] = $fileId;
            $found['matched uploads']++;
            $found['records of matched uploads'] += (int) $upload->records;
        }

        foreach (self::SARS_EXPECTED as $what => $number) {
            if ($found[$what] !== $number) {
                $this->errors[] = sprintf('SARS %s: %d, expected %d.', $what, $found[$what], $number);
            }
        }
    }

    private function singleSpaces(string $value): string
    {
        return (string) preg_replace('/ {2,}/', ' ', $value);
    }

    private function checkIndoor(): void
    {
        $entityId = DB::table('database_entities')->where('code', self::INDOOR['code'])->value('id');

        if ($entityId === null) {
            $this->errors[] = "database_entities has no row with code '".self::INDOOR['code']."'.";

            return;
        }

        $this->indoorEntityId = (int) $entityId;
        $this->indoorSource = File::find(self::INDOOR['source_file_id']);

        $file = File::find(self::INDOOR['file_id']);

        if ($file !== null) {
            if ($file->database_entity_id === $this->indoorEntityId && $file->original_name === self::INDOOR['original_name'] && ! $file->is_deleted) {
                $this->indoorFile = $file;
            } else {
                $this->errors[] = 'files.id '.self::INDOOR['file_id']." is already used by another file: '{$file->original_name}'.";
            }
        }

        $elsewhere = File::query()
            ->where('database_entity_id', $this->indoorEntityId)
            ->where('original_name', self::INDOOR['original_name'])
            ->where('is_deleted', false)
            ->where('id', '<>', self::INDOOR['file_id'])
            ->pluck('id');

        if ($elsewhere->isNotEmpty()) {
            $this->errors[] = 'files already has an Indoor row of '.self::INDOOR['original_name'].' with another id: files.id '.$elsewhere->implode(', ').'.';
        }

        $found = DB::table('indoor_main')
            ->selectRaw('count(*) as total, min(id) as first_id, max(id) as last_id, count(file_id) as linked')
            ->selectRaw('count(*) filter (where file_id <> ?) as other', [$this->indoorFile->id ?? 0])
            ->first();

        if ((int) $found->total !== self::INDOOR['records'] || (int) $found->first_id !== self::INDOOR['first_id'] || (int) $found->last_id !== self::INDOOR['last_id']) {
            $this->errors[] = sprintf(
                'indoor_main has %d records with id %d-%d, expected %d with id %d-%d.',
                $found->total,
                $found->first_id,
                $found->last_id,
                self::INDOOR['records'],
                self::INDOOR['first_id'],
                self::INDOOR['last_id'],
            );
        }

        $other = $this->indoorFile === null ? (int) $found->linked : (int) $found->other;

        if ($other > 0) {
            $this->errors[] = "indoor_main: {$other} records already have a file_id of another file.";
        }
    }

    /**
     * Phase B: writes. Module records are updated with the query builder, so their updated_at stays.
     */
    private function write(): void
    {
        foreach (self::RANGES as $table => $module) {
            foreach ($module['files'] as $fileId => [, $from, $to]) {
                DB::table($table)->whereBetween('id', [$from, $to])->whereNull('file_id')->update(['file_id' => $fileId]);
            }
        }

        foreach (self::ECOTOX_DATASETS as $dataset => [$fileId]) {
            DB::table('ecotox_pnec3')->where('norman_dataset_id', $dataset)->whereNull('file_id')->update(['file_id' => $fileId]);
        }

        $this->writeSars();
        $this->writeIndoor();
        $this->writeFileCounts();
    }

    private function writeSars(): void
    {
        $values = implode(', ', array_fill(0, count($this->sarsLinks), '(?::bigint, ?::bigint)'));
        $bindings = [];

        foreach ($this->sarsLinks as $uploadId => $fileId) {
            array_push($bindings, $uploadId, $fileId);
        }

        // Raw SQL: the query builder cannot join an update to a list of values, and one update per upload would be 933 queries.
        DB::update(
            "update sars_cov_main as m set file_id = v.file_id from (values {$values}) as v(upload_id, file_id)
             where m.sars_cov_file_upload_id = v.upload_id and m.file_id is null",
            $bindings,
        );
    }

    private function writeIndoor(): void
    {
        if ($this->indoorFile === null) {
            $file = (new File)->forceFill([
                'id' => self::INDOOR['file_id'],
                'name' => self::INDOOR['name'],
                'original_name' => self::INDOOR['original_name'],
                'file_path' => $this->indoorSource->file_path,
                'file_size' => $this->indoorSource->file_size,
                'mime_type' => $this->indoorSource->mime_type,
                'database_entity_id' => $this->indoorEntityId,
                'uploaded_at' => self::INDOOR['uploaded_at'],
                'is_deleted' => false,
                'is_protected' => false,
            ]);
            $file->save();
            $this->indoorFile = $file;
            $this->insertedIndoor = true;
        }

        DB::table('indoor_main')->whereNull('file_id')->update(['file_id' => $this->indoorFile->id]);
    }

    private function writeFileCounts(): void
    {
        $linked = [
            'indoor_main' => [$this->indoorFile->id],
            'ecotox_pnec3' => array_column(self::ECOTOX_DATASETS, 0),
            'sars_cov_main' => array_values($this->sarsLinks),
        ];

        foreach (self::RANGES as $table => $module) {
            $linked[$table] = array_keys($module['files']);
        }

        foreach ($linked as $table => $fileIds) {
            $stats = DB::table($table)
                ->whereIn('file_id', $fileIds)
                ->groupBy('file_id')
                ->select('file_id')
                ->selectRaw('count(*) as records, min(id) as first_id, max(id) as last_id')
                ->get();

            $files = File::query()->whereIn('id', $fileIds)->get()->keyBy('id');

            foreach ($stats as $row) {
                $file = $files->get($row->file_id);
                $file->fill([
                    'number_of_records' => (int) $row->records,
                    'main_id_from' => (int) $row->first_id,
                    'main_id_to' => (int) $row->last_id,
                ]);

                if (! $file->isDirty()) {
                    continue;
                }

                // No other column of `files` changes, updated_at included.
                $file->timestamps = false;
                $file->save();

                if (! ($this->insertedIndoor && $file->id === $this->indoorFile->id)) {
                    $this->updatedFiles++;
                }
            }
        }
    }

    private function printSummary(): void
    {
        foreach (self::TABLES as $table) {
            $found = DB::table($table)
                ->selectRaw('count(file_id) as linked, count(*) - count(file_id) as without_file, count(distinct file_id) as files')
                ->first();

            $this->command?->info(sprintf(
                '%s: %d records linked in total, %d without a file, %d files',
                $table,
                $found->linked,
                $found->without_file,
                $found->files,
            ));
        }

        $this->command?->info(sprintf(
            $this->insertedIndoor
                ? 'files: %d rows updated, 1 row inserted (Indoor, files.id %d)'
                : 'files: %d rows updated, Indoor already there (files.id %d)',
            $this->updatedFiles,
            $this->indoorFile->id,
        ));
    }
}
