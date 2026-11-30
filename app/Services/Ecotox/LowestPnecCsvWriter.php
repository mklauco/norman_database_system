<?php

declare(strict_types=1);

namespace App\Services\Ecotox;

use App\Models\Ecotox\EcotoxFinal;
use App\Models\Ecotox\LowestPNEC;
use App\Models\Ecotox\LowestPNECMain;
use App\Models\Ecotox\PNEC3;
use App\Models\User;
use App\Support\EcotoxNumberFormat;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Str;

/**
 * Writes the Lowest PNEC CSV (legacy ajaxExportV.php): substance, matrix values (dates after matrices 1-5), matrices
 * 8-13 for admins, then the provenance of the substance's first active Lowest PNEC row (legacy: only the first found).
 * Values as stored in NDS 2.0 (0 as "0", empty as empty); the provenance is looked up in bulk per chunk.
 */
class LowestPnecCsvWriter
{
    /**
     * Storage directory of the files written by the queued export (cleaned by exports:cleanup).
     */
    public const DIRECTORY = 'exports/ecotox';

    public const CHUNK_SIZE = 1000;

    /**
     * Legacy value column labels (legacy "//" written as "/").
     *
     * @var array<int, string>
     */
    private const LABELS = [
        1 => 'Lowest PNEC Freshwater [µg/l]',
        2 => 'Lowest PNEC Marine water [µg/l]',
        3 => 'Lowest PNEC Sediments [µg/kg dw]',
        4 => 'Lowest PNEC Biota (fish) [µg/kg ww]',
        5 => 'Lowest PNEC Marine biota (fish) [µg/kg ww]',
        6 => 'Lowest PNEC Biota (mollusc) [µg/kg ww]',
        7 => 'Lowest PNEC Marine biota (mollusc) [µg/kg ww]',
        8 => 'Lowest PNEC Biota (WFD) [ug/kg ww]',
        9 => 'Lowest PNEC Biota (mammals - liver) [µg/kg ww]',
        10 => 'Lowest PNEC Biota (mammals - muscle) [µg/kg ww]',
        11 => 'Lowest PNEC Biota (mammals - whole body) [µg/kg ww]',
        12 => 'Lowest PNEC Soil [µg/kg dw]',
        13 => 'Lowest PNEC Biota (birds - liver) [µg/kg ww]',
    ];

    /**
     * Legacy header of the provenance block.
     *
     * @var list<string>
     */
    private const PROVENANCE_HEADER = [
        'NORMAN PNEC ID', 'NORMAN Dataset ID', 'Data source name', 'Data source link', 'Data source ID', 'Study title',
        'Author(s)', 'Publication year', 'Bibliographic source', 'Dossier available?', 'Country or Region',
        'Institution (PNEC)', 'Environmental medium', 'Legal status', 'Protected asset',
        'PNEC type (country specific name)', 'PNEC type', 'Monitoring frequency', 'Taxonomic group', 'Scientific name',
        'Applied AF', 'Justification', 'Derivation method', 'Lowest PNECfw [µg/l]', 'Biotest ID', 'Remarks',
        'Reliability of the key study', 'Reliability score system used', 'Institution (key study)',
        'PNEC Quality Class', 'Key endpoint', 'Effect measurement', 'Title of Dossier', 'Bibliographic source', 'Date',
        'Sum of votes', 'Expert',
    ];

    /**
     * A new export file name with a random part.
     */
    public static function newFilename(): string
    {
        return 'ecotox_lowest_pnec_'.now()->format('Ymd_His').'_'.Str::lower(Str::random(16)).'.csv';
    }

    /**
     * Matrix numbers the user's export has: 1-7 for everybody, 8-13 for super_admin and admin.
     *
     * @return list<int>
     */
    public static function matricesFor(?User $user): array
    {
        return $user !== null && $user->hasAnyRole(['super_admin', 'admin']) ? range(1, 13) : range(1, 7);
    }

    /**
     * @param  list<int>  $matrices
     * @return list<string>
     */
    public function header(array $matrices): array
    {
        $header = ['Norman SusDat ID', 'Substance', 'CAS No.'];
        foreach ($matrices as $n) {
            $header[] = self::LABELS[$n];
            if ($n <= 5) {
                $header[] = 'Date';
            }
        }

        return [...$header, ...self::PROVENANCE_HEADER];
    }

    /**
     * Write the header and every row of the list query to the open handle.
     *
     * @param  resource  $handle
     * @param  Builder<LowestPNEC>  $query  the list query (LowestPNECController::lowestPnecQuery), sorted
     * @param  list<int>  $matrices
     * @return array{rows: int, bytes: int}
     */
    public function write($handle, Builder $query, array $matrices): array
    {
        $bytes = (int) fputcsv($handle, $this->header($matrices));
        $rows = 0;

        $query = clone $query;
        $query->addSelect(array_map(fn (int $n): string => "ecotox_lowest_pnec.lowest_date_{$n}", range(1, 5)));

        $query->chunk(self::CHUNK_SIZE, function (Collection $records) use ($handle, $matrices, &$rows, &$bytes): void {
            $provenance = $this->provenance($records->pluck('sus_id')->unique()->all());

            foreach ($records as $record) {
                $bytes += (int) fputcsv($handle, $this->row($record, $matrices, $provenance[$record->sus_id] ?? array_fill(0, count(self::PROVENANCE_HEADER), '')));
                $rows++;
            }
        });

        return ['rows' => $rows, 'bytes' => $bytes];
    }

    /**
     * @param  list<int>  $matrices
     * @param  list<string>  $provenance
     * @return list<string>
     */
    private function row(LowestPNEC $record, array $matrices, array $provenance): array
    {
        $row = [
            'NS'.trim((string) $record->getAttribute('substance_code')),
            trim((string) $record->getAttribute('substance_name')),
            trim(str_replace('CAS_RN:', '', (string) $record->getAttribute('substance_cas'))),
        ];
        foreach ($matrices as $n) {
            $row[] = EcotoxNumberFormat::csv($record->getAttribute("lowest_pnec_value_{$n}"));
            if ($n <= 5) {
                $row[] = substr((string) $record->getRawOriginal("lowest_date_{$n}"), 0, 10);
            }
        }

        return [...$row, ...$provenance];
    }

    /**
     * The provenance block of each substance of the chunk: its first active Lowest PNEC row by matrix, with the base
     * record (PNEC derivation or biotest) and the editor, all fetched in bulk. "First" is legacy `ORDER BY lowest_matrix`
     * on a text column (1, 10, 11, 12, 13, 2, …), kept as legacy; it differs from numeric order for 6 824 substances.
     *
     * @param  list<int>  $susIds
     * @return array<int, list<string>>
     */
    private function provenance(array $susIds): array
    {
        $first = [];
        $rows = LowestPNECMain::query()
            ->whereIn('sus_id', $susIds)
            ->where('lowest_active', 1)
            ->orderByRaw('lowest_matrix COLLATE "C"')
            ->orderBy('lowest_id')
            ->orderBy('id')
            ->get();
        foreach ($rows as $row) {
            $first[$row->sus_id] ??= $row;
        }

        $pnecIds = $ecotoxIds = $editorIds = [];
        foreach ($first as $row) {
            if ($row->lowest_base_name === 'norman_pnec_id') {
                $pnecIds[] = (string) $row->lowest_base_id;
            } else {
                $ecotoxIds[] = (string) $row->lowest_base_id;
            }
            $editorIds[] = $row->lowest_editor;
        }

        $pnec = $pnecIds === [] ? collect() : PNEC3::query()->whereIn('norman_pnec_id', array_unique($pnecIds))->orderByDesc('id')->get()->keyBy('norman_pnec_id');
        $ecotox = $ecotoxIds === [] ? collect() : EcotoxFinal::query()->whereIn('ecotox_id', array_unique($ecotoxIds))->orderByDesc('id')->get()->keyBy('ecotox_id');
        $editors = User::query()->whereIn('id', array_filter(array_unique($editorIds)))->get()->keyBy('id');

        $blocks = [];
        foreach ($first as $susId => $row) {
            $base = $row->lowest_base_name === 'norman_pnec_id' ? $pnec->get((string) $row->lowest_base_id) : $ecotox->get((string) $row->lowest_base_id);
            $blocks[$susId] = $this->provenanceBlock($row, $base?->getAttributes() ?? [], $editors->get($row->lowest_editor)?->full_name ?? '');
        }

        return $blocks;
    }

    /**
     * @param  array<string, mixed>  $rec  attributes of the base record
     * @return list<string>
     */
    private function provenanceBlock(LowestPNECMain $row, array $rec, string $editor): array
    {
        $r = fn (string $item): string => (string) ($rec[$item] ?? '');
        $raw = fn (string $item): string => (string) ($row->getRawOriginal($item) ?? '');
        $derId = $raw('der_id');
        $pnecId = is_numeric($derId) && (float) $derId != 0.0 ? 'NORMAN PNEC '.$derId : $raw('norman_pnec_id');

        return [
            $pnecId,
            $r('norman_dataset_id'),
            $r('data_source_name'),
            $r('data_source_link'),
            $r('data_source_id'),
            $r('study_title'),
            $r('authors'),
            $r('year') !== '' ? $r('year') : $r('year_publication'),
            $r('bibliographic_source'),
            $r('dossier_available'),
            $r('country_or_region'),
            $raw('lowest_institution'),
            $r('matrix_habitat'),
            $r('legal_status'),
            $r('protected_asset'),
            $r('pnec_type_country'),
            $raw('lowest_pnec_type'),
            $r('monitoring_frequency'),
            $r('taxonomic_group'),
            $r('scientific_name'),
            $raw('lowest_AF'),
            $r('justification'),
            $raw('lowest_derivation_method'),
            EcotoxNumberFormat::csv($row->getRawOriginal('lowest_pnec_value')),
            $r('ecotox_id'),
            $r('remarks'),
            $r('reliability_study'),
            $r('reliability_score'),
            $r('institution_study'),
            $r('pnec_quality_class'),
            $r('endpoint'),
            $r('effect_measurement'),
            $r('study_title'),
            $r('bibliographic_source'),
            $row->lowest_year ? $row->lowest_year->format('Y-m-d') : '',
            $raw('lowest_sum_vote'),
            $editor,
        ];
    }
}
