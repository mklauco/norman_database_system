<?php

declare(strict_types=1);

namespace App\Http\Controllers\Ecotox;

use App\Http\Controllers\Controller;
use App\Models\Ecotox\EcotoxComparativeTableConfig;
use App\Models\Ecotox\EcotoxFile;
use App\Models\Ecotox\EcotoxFinal;
use App\Models\Ecotox\EcotoxOriginal;
use App\Models\Ecotox\EcotoxPtableHeader;
use App\Models\Ecotox\PNEC2;
use App\Models\Ecotox\PNEC3;
use App\Models\User;
use App\Support\EcotoxNumberFormat;
use Illuminate\Http\JsonResponse;

/**
 * The record popups of the Quality Target page (legacy modalWindow(): original, group and final database entry of one
 * PNEC record or one biotest record). Public, JSON only with the record's own fields.
 */
class EcotoxQualityRecordController extends Controller
{
    /**
     * @return JsonResponse {title: string, rows: list<array{parameter: string, description: ?string, original: ?string, group: ?string, final: ?string, original_url: ?string, final_url: ?string}>}
     */
    public function pnec(string $normanPnecId): JsonResponse
    {
        $original = PNEC2::query()->where('norman_pnec_id', $normanPnecId)->first();
        $final = PNEC3::query()->with('substance:id,name,code')->where('norman_pnec_id', $normanPnecId)->first();

        if ($original === null && $final === null) {
            return response()->json(['error' => 'Record not found'], 404);
        }

        $originalValues = $original?->getAttributes() ?? [];
        $finalValues = $final?->getAttributes() ?? [];
        $name = $final?->substance?->name ?? $final?->substance_name;

        $rows = [];
        $headers = EcotoxPtableHeader::query()
            ->orderBy('ptab_order_pnec_derivation')
            ->orderBy('ptab_id')
            ->get(['ptab_name', 'ptab_h', 'ptab_group', 'ptab_description']);

        foreach ($headers as $header) {
            $field = (string) $header->ptab_name;
            $rows[] = [
                'parameter' => (string) $header->ptab_h,
                'description' => $this->blank($header->ptab_description),
                'original' => $original === null ? '' : $this->susdatCode($field, $final?->substance?->prefixed_code) ?? $this->pnecValue($field, $originalValues),
                'group' => $this->blank($header->ptab_group),
                'final' => $final === null ? '' : $this->susdatCode($field, $final->substance?->prefixed_code) ?? $this->pnecValue($field, $finalValues),
                'original_url' => $this->fileUrl($field, 'dossier_available', $originalValues, EcotoxFile::SOURCE_DOSSIER),
                'final_url' => $this->fileUrl($field, 'dossier_available', $finalValues, EcotoxFile::SOURCE_DOSSIER),
            ];
        }

        return response()->json(['title' => 'Substance: '.($name ?? ''), 'rows' => $rows]);
    }

    /**
     * @return JsonResponse {title: string, rows: list<array{parameter: string, description: ?string, original: ?string, group: ?string, final: ?string, original_url: ?string, final_url: ?string}>}
     */
    public function biotest(string $ecotoxId): JsonResponse
    {
        $original = EcotoxOriginal::query()->with('substance:id,name,code')->where('ecotox_id', $ecotoxId)->first();
        $final = EcotoxFinal::query()->with('substance:id,name,code')->where('ecotox_id', $ecotoxId)->first();

        if ($original === null && $final === null) {
            return response()->json(['error' => 'Record not found'], 404);
        }

        $originalValues = $original?->getAttributes() ?? [];
        $finalValues = $final?->getAttributes() ?? [];
        $name = $final?->substance?->name ?? $original?->substance?->name;

        $rows = [];
        $configs = EcotoxComparativeTableConfig::query()
            ->orderBy('order')
            ->orderBy('id')
            ->get(['column_name', 'header', 'group', 'description']);

        foreach ($configs as $config) {
            $field = (string) $config->column_name;
            $rows[] = [
                'parameter' => (string) $config->header,
                'description' => $this->blank($config->description),
                'original' => $original === null ? '' : $this->susdatCode($field, $original->substance?->prefixed_code) ?? $this->studyValue($field, $originalValues),
                'group' => $this->blank($config->group),
                'final' => $final === null ? '' : $this->susdatCode($field, $final->substance?->prefixed_code) ?? $this->studyValue($field, $finalValues),
                'original_url' => $this->fileUrl($field, 'study_available', $originalValues, EcotoxFile::SOURCE_STUDY),
                'final_url' => $this->fileUrl($field, 'study_available', $finalValues, EcotoxFile::SOURCE_STUDY),
            ];
        }

        return response()->json(['title' => 'Substance: '.($name ?? ''), 'rows' => $rows]);
    }

    /**
     * One PNEC field as text; `expert` is the editor's name and a dossier file id its file name (as legacy).
     *
     * @param  array<string, mixed>  $values
     */
    private function pnecValue(string $field, array $values): string
    {
        if ($field === 'expert') {
            $editor = $values['editor'] ?? null;

            return $editor === null || $editor === '' ? '' : (string) User::query()->find($editor)?->full_name;
        }

        $text = $this->plain($values[$field] ?? null);

        if ($field === 'dossier_available') {
            return EcotoxFile::linkFor($text, EcotoxFile::SOURCE_DOSSIER)['name'] ?? $text;
        }

        return $text;
    }

    /**
     * One biotest field as text; a study file id is shown as its file name (as legacy).
     *
     * @param  array<string, mixed>  $values
     */
    private function studyValue(string $field, array $values): string
    {
        $text = $this->plain($values[$field] ?? null);

        if ($field === 'study_available') {
            return EcotoxFile::linkFor($text, EcotoxFile::SOURCE_STUDY)['name'] ?? $text;
        }

        return $text;
    }

    /**
     * The download address of the file the field holds, for users who may download; null otherwise.
     *
     * @param  array<string, mixed>  $values
     */
    private function fileUrl(string $field, string $fileField, array $values, int $source): ?string
    {
        if ($field !== $fileField || $values === []) {
            return null;
        }

        return EcotoxFile::linkFor($values[$field] ?? null, $source)['url'] ?? null;
    }

    /**
     * The SusDat ID is shown as the NS code (legacy `sus_id` holds the code number); null for any other field.
     */
    private function susdatCode(string $field, ?string $prefixedCode): ?string
    {
        return $field === 'sus_id' && $prefixedCode !== null ? $prefixedCode : null;
    }

    private function plain(mixed $value): string
    {
        if ($value === null || $value === false) {
            return '';
        }

        return is_float($value) ? EcotoxNumberFormat::stored($value) : (string) $value;
    }

    private function blank(mixed $value): ?string
    {
        $text = trim((string) $value);

        return $text === '' ? null : $text;
    }
}
