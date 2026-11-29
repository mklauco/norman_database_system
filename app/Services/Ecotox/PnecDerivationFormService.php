<?php

declare(strict_types=1);

namespace App\Services\Ecotox;

use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;
use RuntimeException;

/**
 * The legacy derivation form (ajaxPnecDerivation.php case 9, lines 400-781) with its dependent lists
 * (institution to region, institution and matrix to PNEC types, PNEC type to assessment factors),
 * the SSD rule and the dossier file of the derivation (ajaxQualityTargetsFile.php, ajaxQualityTargetsFileSave.php).
 *
 * Row order: `ptab_order_pnec_derivation`, then `ptab_id`. Legacy orders by `ptab_order_pnec_derivation` alone and two rows
 * share the order 36, so their legacy order is undefined; `ptab_id` makes it fixed.
 *
 * Dossier: legacy checked nothing on upload. Here the type (pdf, doc, docx, xls, xlsx, csv, txt, zip) and the size (50 MB)
 * are checked, a deliberate change. The stored id is the legacy-style file id (`ecotox_files.legacy_file_id`), as legacy
 * stored `upload_file.file_id` in `ecotox_derivation.dossier_available`; `files.id` = 8000 + that id (block of
 * EcotoxFileLegacySyncSeeder, `files_id_seq` is never touched).
 *
 * @phpstan-type FormField array{ptab_id: int, group: string, label: string, description: ?string, name: string, type: string, editable: bool, mandatory: bool, value: ?string, options: ?list<string>, kind: string}
 */
final class PnecDerivationFormService
{
    public const ROLES = ['super_admin', 'admin', 'ecotox'];

    public const DOSSIER_SOURCE = 2;

    public const MAX_DOSSIER_KB = 51200;

    private const BLOCK_START = 8000;

    private const BLOCK_END = 8999;

    private const STORAGE_DIR = 'ecotox_upload';

    private const DISK = 'public';

    private const ENTITY_CODE = 'ecotox';

    private const LOCK_KEY = 8_000_002;

    /**
     * @return list<FormField>
     */
    public function fields(int $derId, User $user): array
    {
        $derivation = DB::table('ecotox_derivation')->where('der_id', $derId)->whereNull('deleted_at')->first();
        abort_if($derivation === null, 404);

        $substance = $derivation->substance_id === null ? null : DB::table('susdat_substances')
            ->where('id', $derivation->substance_id)
            ->first(['id', 'code', 'name', 'cas_number']);
        $ecotoxId = (string) $derivation->ecotox_id;

        $record = (array) (DB::table('ecotox_main_3')->where('ecotox_id', $ecotoxId)->first() ?? []);
        $columns = Schema::getColumnListing('ecotox_main_3');

        $vote = DB::table('ecotox_vote_add')
            ->where('der_id', $derId)
            ->where('ecotox_id', $ecotoxId)
            ->whereNull('deleted_at')
            ->value('key_value');

        $substanceName = (string) ($substance->name ?? '');
        $fullName = trim($user->first_name.' '.$user->last_name);

        $overrides = [
            'pnec_type' => (string) $derivation->pnec_type,
            'vote' => $vote === null ? '0' : (string) $vote,
            'authors' => $fullName,
            'date' => date('d. m. Y'),
            'value' => '',
            'study_title' => 'Quality Criteria for '.$substanceName.' derived from the NORMAN Network',
            'bibliographic_source' => 'NORMAN Network, Report "NORMAN PNEC '.$derId.'", Paris',
            'substance_name' => $substanceName,
            'cas' => (string) ($substance->cas_number ?? ''),
            'sus_id' => $substance === null ? '' : 'NS'.trim((string) $substance->code),
        ];

        $headers = DB::table('ecotox_ptable_header')
            ->whereNull('deleted_at')
            ->where('p_tab_show', 1)
            ->where('ptab_order_pnec_derivation', '>', 0)
            ->orderBy('ptab_order_pnec_derivation')
            ->orderBy('ptab_id')
            ->get();

        $fields = [];
        foreach ($headers as $header) {
            $name = (string) $header->ptab_name;
            $type = (string) $header->ptab_type;
            $editable = $this->isTruthy($header->ptab_edit_pnec_derivation);
            $mandatory = strtolower(trim((string) $header->ptab_mandatory_pnec_derivation)) === 'mandatory';

            if (array_key_exists($name, $overrides)) {
                $value = $overrides[$name];
            } elseif (in_array($name, $columns, true) && isset($record[$name])) {
                $value = (string) $record[$name];
            } else {
                $value = '';
            }

            $options = null;
            $kind = 'fixed';

            if (in_array($name, ['substance_name', 'cas', 'sus_id', 'effect'], true)) {
                $kind = 'fixed';
            } elseif ($name === 'dossier_available') {
                $kind = 'dossier';
                $value = '';
            } elseif ($editable && $type === 'dropdown') {
                $kind = 'input';
                $options = $this->dropdownOptions((int) $header->ptab_id);
                $value = $this->selectedOption($options, $value);
            } elseif ($editable && in_array($type, ['text', 'numeric', 'date'], true)) {
                $kind = 'input';
            } elseif ($editable && $type === 'no') {
                $kind = 'expert';
                $value = $fullName;
            } elseif ($editable) {
                $value = '???';
            }

            $fields[] = [
                'ptab_id' => (int) $header->ptab_id,
                'group' => (string) $header->ptab_group,
                'label' => (string) $header->ptab_h,
                'description' => $header->ptab_description === null || $header->ptab_description === '' ? null : (string) $header->ptab_description,
                'name' => $name,
                'type' => $type,
                'editable' => $kind === 'input',
                'mandatory' => $mandatory,
                'value' => $value === '' && $kind !== 'input' ? null : $value,
                'options' => $options,
                'kind' => $kind,
            ];
        }

        return $fields;
    }

    /**
     * @return array{regions: array<string,string>, pnecTypes: array<string, array<string, list<string>>>, typeQualifier: array<string,string>, afByQualifier: array<string, list<int>>}
     */
    public function lookups(): array
    {
        $regions = [];
        $rows = DB::table('ecotox_ptable_value_region')->whereNull('deleted_at')->orderBy('id')->get(['institution', 'country_or_region']);
        foreach ($rows as $row) {
            $regions[(string) $row->institution] = (string) $row->country_or_region;
        }

        $pnecTypes = [];
        $typeQualifier = [];
        $rows = DB::table('ecotox_ptable_value_pnec_type')
            ->whereNull('deleted_at')
            ->whereNotNull('institution')
            ->where('institution', '<>', '')
            ->orderBy('institution')
            ->orderBy('matrix_habitat')
            ->orderBy('id')
            ->get(['pnec_type', 'pnec_type_qualifier', 'matrix_habitat', 'institution']);
        foreach ($rows as $row) {
            $pnecTypes[(string) $row->institution][(string) $row->matrix_habitat][] = (string) $row->pnec_type;
            if ($this->isTruthy($row->pnec_type_qualifier)) {
                $typeQualifier[(string) $row->pnec_type] = (string) $row->pnec_type_qualifier;
            }
        }

        $afByQualifier = [];
        $rows = DB::table('ecotox_ptable_value_af')
            ->whereNull('deleted_at')
            ->orderBy('pnec_type_qualifier')
            ->orderBy('id')
            ->get(['pnec_type_qualifier', 'AF']);
        foreach ($rows as $row) {
            $afByQualifier[(string) $row->pnec_type_qualifier][] = (int) $row->AF;
        }

        return [
            'regions' => $regions,
            'pnecTypes' => $pnecTypes,
            'typeQualifier' => $typeQualifier,
            'afByQualifier' => $afByQualifier,
        ];
    }

    public function countryFor(string $institution): string
    {
        return $this->lookups()['regions'][$institution] ?? '';
    }

    /**
     * @return list<string>
     */
    public function pnecTypesFor(string $institution, string $matrixHabitat): array
    {
        return ['', ...($this->lookups()['pnecTypes'][$institution][$matrixHabitat] ?? [])];
    }

    /**
     * @return list<string>
     */
    public function afFor(string $pnecType): array
    {
        $lookups = $this->lookups();
        $qualifier = $lookups['typeQualifier'][$pnecType] ?? null;
        if ($qualifier === null) {
            return [''];
        }

        return ['', ...array_map('strval', $lookups['afByQualifier'][$qualifier] ?? [])];
    }

    public function pnecValue(string $concentration, string $af): string
    {
        $concentration = trim($concentration);
        $af = trim($af);
        if (! is_numeric($concentration) || ! is_numeric($af) || (float) $af == 0.0) {
            return '';
        }

        $result = (float) $concentration / (float) $af;
        $text = var_export($result, true);
        if (stripos($text, 'e') !== false) {
            return rtrim(rtrim(sprintf('%.20F', $result), '0'), '.');
        }

        return str_contains($text, '.') ? rtrim(rtrim($text, '0'), '.') : $text;
    }

    /**
     * @return array<string, string>
     */
    public function ssdOverrides(string $pnecType): array
    {
        $position = strpos($pnecType, 'SSD');
        if ($position === false || $position <= 0) {
            return [];
        }

        return [
            'taxonomic_group' => 'SSD',
            'scientific_name' => 'HC5',
            'duration' => '',
            'exposure_regime' => '',
            'measured_or_nominal' => '',
            'ecotox_id' => '',
            'effect_measurement' => 'Mortality',
        ];
    }

    /**
     * @return list<array{legacy_file_id: int, files_id: int, name: string, uploaded_by: string, date: string}>
     */
    public function dossierFiles(int $substanceId): array
    {
        $rows = DB::table('ecotox_files as ef')
            ->join('files as f', 'f.id', '=', 'ef.file_id')
            ->leftJoin('users as u', 'u.id', '=', 'f.uploaded_by')
            ->where('ef.file_source', self::DOSSIER_SOURCE)
            ->where('ef.substance_id', $substanceId)
            ->whereNull('ef.deleted_at')
            ->orderBy('f.original_name')
            ->orderBy('ef.legacy_file_id')
            ->get(['ef.legacy_file_id', 'ef.file_id', 'f.original_name', 'f.uploaded_at', 'f.created_at', 'u.first_name', 'u.last_name']);

        $files = [];
        foreach ($rows as $row) {
            $moment = $row->uploaded_at ?? $row->created_at;
            $files[] = [
                'legacy_file_id' => (int) $row->legacy_file_id,
                'files_id' => (int) $row->file_id,
                'name' => (string) $row->original_name,
                'uploaded_by' => trim((string) $row->first_name.' '.(string) $row->last_name),
                'date' => $moment === null ? '' : date('d.m.Y', strtotime((string) $moment)),
            ];
        }

        return $files;
    }

    public function storeDossier(UploadedFile $file, int $substanceId, User $user): int
    {
        abort_unless($user->hasAnyRole(self::ROLES), 403);

        Validator::make(['file' => $file], [
            'file' => ['required', 'file', 'mimes:pdf,doc,docx,xls,xlsx,csv,txt,zip', 'max:'.self::MAX_DOSSIER_KB],
        ])->validate();

        $code = DB::table('susdat_substances')->where('id', $substanceId)->value('code');
        if ($code === null || ! is_numeric(trim((string) $code))) {
            throw ValidationException::withMessages(['file' => 'The substance has no SusDat code.']);
        }
        $susId = (int) trim((string) $code);

        $entityId = DB::table('database_entities')->where('code', self::ENTITY_CODE)->value('id');
        if ($entityId === null) {
            throw new RuntimeException("`database_entities` has no row with code '".self::ENTITY_CODE."'.");
        }

        $originalName = basename($file->getClientOriginalName());
        $savedName = md5(time().$originalName);
        $directory = self::STORAGE_DIR.'/'.$susId;
        $path = $directory.'/'.$savedName;
        $size = $file->getSize();
        $mime = $file->getMimeType();
        $stored = false;

        try {
            return DB::transaction(function () use ($file, $substanceId, $user, $susId, $entityId, $originalName, $directory, $savedName, $path, $size, $mime, &$stored): int {
                DB::select('SELECT pg_advisory_xact_lock(?)', [self::LOCK_KEY]);

                $legacyId = 1 + (int) DB::table('ecotox_files')->max('legacy_file_id');
                $filesId = self::BLOCK_START + $legacyId;
                if ($filesId > self::BLOCK_END) {
                    throw new RuntimeException('The block of Ecotox file ids 8000-8999 is full.');
                }

                Storage::disk(self::DISK)->putFileAs($directory, $file, $savedName);
                $stored = true;

                $now = now();
                DB::table('files')->insert([
                    'id' => $filesId,
                    'name' => $originalName,
                    'original_name' => $originalName,
                    'file_path' => $path,
                    'file_size' => $size === false ? null : $size,
                    'mime_type' => is_string($mime) && $mime !== '' ? $mime : null,
                    'database_entity_id' => $entityId,
                    'uploaded_by' => $user->id,
                    'uploaded_at' => $now,
                    'is_deleted' => false,
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);

                DB::table('ecotox_files')->insert([
                    'file_id' => $filesId,
                    'legacy_file_id' => $legacyId,
                    'file_source' => self::DOSSIER_SOURCE,
                    'sus_id' => $susId,
                    'substance_id' => $substanceId,
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);

                return $legacyId;
            });
        } catch (\Throwable $e) {
            if ($stored) {
                Storage::disk(self::DISK)->delete($path);
            }

            throw $e;
        }
    }

    /**
     * @return list<string>
     */
    private function dropdownOptions(int $ptabId): array
    {
        return DB::table('ecotox_ptable_value')
            ->where('ptab_id', $ptabId)
            ->whereNull('deleted_at')
            ->orderBy('pval_id')
            ->pluck('pval_value')
            ->map(fn ($value): string => $value === null ? '' : (string) $value)
            ->all();
    }

    /**
     * @param  list<string>  $options
     */
    private function selectedOption(array $options, string $current): string
    {
        foreach ($options as $option) {
            if (mb_strtolower($option) === mb_strtolower($current)) {
                return $option;
            }
        }

        return $options[0] ?? $current;
    }

    private function isTruthy(mixed $value): bool
    {
        return $value !== null && $value !== '' && $value !== '0' && $value !== 0 && $value !== false;
    }
}
