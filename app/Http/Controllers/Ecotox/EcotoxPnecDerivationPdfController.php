<?php

declare(strict_types=1);

namespace App\Http\Controllers\Ecotox;

use App\Http\Controllers\Controller;
use App\Models\List\DataSourceOrganisation;
use App\Models\Susdat\Substance;
use App\Models\User;
use App\Services\Ecotox\PnecDerivationBlock;
use App\Support\EcotoxNumberFormat;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use stdClass;

/**
 * PDF per PNEC derivation, port of legacy ecotox/qualityTargetPdf.php?derID=.
 */
class EcotoxPnecDerivationPdfController extends Controller
{
    public function __invoke(int $derId): Response
    {
        $derivation = DB::table('ecotox_derivation')
            ->where('der_id', $derId)
            ->whereNull('deleted_at')
            ->orderBy('id')
            ->first();
        abort_if($derivation === null, 404);

        $substance = $derivation->substance_id !== null ? Substance::query()->find((int) $derivation->substance_id) : null;
        $substanceId = $substance?->id;

        $acute = $substanceId !== null ? $this->blockRecords($substanceId, PnecDerivationBlock::FreshwaterAcute, (int) $derivation->der_editor) : [];
        $chronic = $substanceId !== null ? $this->blockRecords($substanceId, PnecDerivationBlock::FreshwaterChronic, (int) $derivation->der_editor) : [];

        $referenceKeys = array_values(array_unique(array_merge(array_column($acute, 'ecotox_id'), array_column($chronic, 'ecotox_id'))));
        $references = $referenceKeys === [] ? [] : DB::table('ecotox_main_harmonised')
            ->whereIn('ecotox_id', $referenceKeys)
            ->select(['reference_id', 'authors', 'year_publication', 'study_title', 'bibliographic_source'])
            ->distinct()
            ->get()
            ->all();

        $hasKeyStudy = filled($derivation->ecotox_id);

        $pdf = Pdf::loadView('ecotox.pnecderivation.pdf', [
            'derivation' => $derivation,
            'substance' => $substance,
            'subscript' => $this->subscript($derivation),
            'author' => $this->author((int) $derivation->der_editor),
            'structureImage' => $this->structureImage($substance),
            'logo' => is_file(public_path('images/norman-logo.png')) ? public_path('images/norman-logo.png') : null,
            'acute' => $acute,
            'chronic' => $chronic,
            'references' => $references,
            'annex1' => $substanceId !== null ? $this->notUsedRecords($substanceId) : [],
            'annex2' => $this->annex2($derivation),
            'annex3' => $hasKeyStudy ? $this->annex3((string) $derivation->ecotox_id) : [],
            'hasKeyStudy' => $hasKeyStudy,
            'round' => fn (mixed $value): string => EcotoxNumberFormat::legacyRound($value),
        ])->setPaper('a4', 'landscape');

        $pdf->render();
        $dompdf = $pdf->getDomPDF();
        $canvas = $dompdf->getCanvas();
        $canvas->page_text(
            $canvas->get_width() / 2 - 20,
            $canvas->get_height() - 28,
            'Page {PAGE_NUM}/{PAGE_COUNT}',
            $dompdf->getFontMetrics()->getFont('DejaVu Sans', 'normal'),
            8,
        );

        return $pdf->stream('NORMAN_PNEC_'.$derId.'.pdf');
    }

    private function subscript(stdClass $derivation): string
    {
        $text = match ((int) $derivation->vote_matrix) {
            1 => 'fw ',
            2 => 'mw ',
            default => '',
        };

        return $text.($derivation->acute_or_chronic ?? '');
    }

    /**
     * @return array{name: string, organisation: string}|null
     */
    private function author(int $userId): ?array
    {
        $user = User::query()->find($userId, ['id', 'first_name', 'last_name', 'organisation_id', 'organisation_other']);
        if ($user === null) {
            return null;
        }

        $organisation = $user->organisation_id !== null
            ? DataSourceOrganisation::query()->find($user->organisation_id, ['id', 'name'])?->name
            : null;

        return [
            'name' => trim($user->first_name.' '.$user->last_name),
            'organisation' => (string) ($organisation ?: $user->organisation_other),
        ];
    }

    private function structureImage(?Substance $substance): ?string
    {
        if ($substance === null) {
            return null;
        }

        $path = storage_path('app/public/substances/'.$substance->prefixed_code.'.png');

        return is_file($path) ? $path : null;
    }

    /**
     * Records of a block with the editor's vote. Legacy always uses the freshwater blocks (typeID 1 and 2) and vote type_matrix 1, even for marine derivations (qualityTargetPdf.php:315, 334, 536).
     *
     * @return list<array<string, mixed>>
     */
    private function blockRecords(int $substanceId, PnecDerivationBlock $block, int $editorId): array
    {
        $records = DB::table('ecotox_main_3')
            ->where('substance_id', $substanceId)
            ->whereRaw('LOWER(RTRIM(acute_or_chronic)) IN ('.$this->placeholders($block->recordTargetTypes()).')', $block->recordTargetTypes())
            ->whereRaw('LOWER(RTRIM(matrix_habitat)) IN ('.$this->placeholders($block->recordCompartments()).')', $block->recordCompartments())
            ->whereRaw("LOWER(RTRIM(use_study)) = 'y'")
            ->whereRaw("COALESCE(RTRIM(test_type), '') <> ''")
            ->orderBy('taxonomic_group')
            ->orderBy('matrix_habitat')
            ->orderBy('test_type')
            ->get()
            ->map(fn (stdClass $row): array => (array) $row)
            ->all();

        $votes = $records === [] ? collect() : DB::table('ecotox_vote')
            ->whereIn('ecotox_id', array_column($records, 'ecotox_id'))
            ->where('user_id', $editorId)
            ->where('type_matrix', 1)
            ->whereNull('deleted_at')
            ->orderBy('id')
            ->pluck('key_value', 'ecotox_id');

        return array_map(fn (array $row): array => $row + ['vote' => $votes[$row['ecotox_id']] ?? ''], $records);
    }

    /**
     * @param  list<string>  $values
     */
    private function placeholders(array $values): string
    {
        return implode(',', array_fill(0, count($values), '?'));
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function notUsedRecords(int $substanceId): array
    {
        return DB::table('ecotox_main_3')
            ->where('substance_id', $substanceId)
            ->whereRaw("LOWER(RTRIM(use_study)) = 'n'")
            ->orderBy('taxonomic_group')
            ->orderBy('matrix_habitat')
            ->orderBy('test_type')
            ->get()
            ->map(fn (stdClass $row): array => (array) $row)
            ->all();
    }

    /**
     * @return list<array{group: string, rows: list<array{label: string, value: string}>}>
     */
    private function annex2(stdClass $derivation): array
    {
        $columns = Schema::getColumnListing('ecotox_derivation');
        $headers = DB::table('ecotox_ptable_header')
            ->whereNull('deleted_at')
            ->orderBy('ptab_order_pnec_derivation')
            ->orderBy('ptab_id')
            ->get();

        $groups = [];
        foreach ($headers as $header) {
            $name = (string) $header->ptab_name;
            $value = in_array($name, $columns, true) ? $derivation->{$name} : null;

            if ($name === 'dossier_available' && is_numeric($value) && (int) $value !== 0) {
                $value = $this->dossierFileName((int) $value) ?? $value;
            }

            $group = (string) $header->ptab_group;
            if ($groups === [] || array_key_last($groups) !== $group) {
                $groups[] = ['group' => $group, 'rows' => []];
            }
            $groups[array_key_last($groups)]['rows'][] = [
                'label' => (string) $header->ptab_h,
                'value' => (string) ($value ?? ''),
            ];
        }

        return $groups;
    }

    private function dossierFileName(int $legacyFileId): ?string
    {
        $fileId = DB::table('ecotox_files')
            ->where('legacy_file_id', $legacyFileId)
            ->where('file_source', 2)
            ->whereNull('deleted_at')
            ->value('file_id');

        return $fileId === null ? null : DB::table('files')->where('id', $fileId)->value('original_name');
    }

    /**
     * @return list<array{group: string, rows: list<array{label: string, original: string, final: string}>}>
     */
    private function annex3(string $ecotoxId): array
    {
        $original = (array) (DB::table('ecotox_main_original')->where('ecotox_id', $ecotoxId)->first() ?? []);
        $final = (array) (DB::table('ecotox_main_3')->where('ecotox_id', $ecotoxId)->first() ?? []);

        $groups = [];
        foreach (DB::table('ecotox_comparative_table_configs')->orderBy('order')->orderBy('id')->get() as $config) {
            $group = (string) $config->group;
            if ($groups === [] || array_key_last($groups) !== $group) {
                $groups[] = ['group' => $group, 'rows' => []];
            }
            $groups[array_key_last($groups)]['rows'][] = [
                'label' => (string) $config->header,
                'original' => $this->scalar($original[$config->column_name] ?? null),
                'final' => $this->scalar($final[$config->column_name] ?? null),
            ];
        }

        return $groups;
    }

    private function scalar(mixed $value): string
    {
        return is_scalar($value) ? (string) $value : '';
    }
}
