<?php

namespace App\Http\Controllers\Ecotox;

use App\Http\Controllers\Controller;
use App\Http\Requests\Ecotox\LowestPnecDataRequest;
use App\Http\Requests\Ecotox\LowestPnecSearchRequest;
use App\Models\Backend\ExportDownload;
use App\Models\DatabaseEntity;
use App\Models\Ecotox\EcotoxFinal;
use App\Models\Ecotox\LowestPNEC;
use App\Models\Ecotox\LowestPNECMain;
use App\Models\Ecotox\PNEC3;
use App\Models\Susdat\Substance;
use App\Support\EcotoxNumberFormat;
use Carbon\Carbon;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;

class LowestPNECController extends Controller
{
    /**
     * Display the Lowest PNEC list (legacy lowestPnecsIndex.php); the table is filled by getData().
     */
    public function index(): View
    {
        return view('ecotox.lowestpnec.index', [
            'initial' => ['susId' => '', 'substanceName' => '', 'casNumber' => '', 'expPred' => ''],
        ]);
    }

    /**
     * AJAX endpoint of the Lowest PNEC list: only what the table shows, matrices 8-13 for admins only.
     */
    public function getData(LowestPnecDataRequest $request): JsonResponse
    {
        $perPage = (int) ($request->input('per_page') ?? LowestPnecDataRequest::DEFAULT_PER_PAGE);

        $query = $this->lowestPnecQuery(
            $request->string('sus_id')->toString(),
            $request->string('substance_name')->toString(),
            $request->string('cas_number')->toString(),
            (string) ($request->input('exp_pred') ?? ''),
            (string) ($request->input('sort') ?? 'name'),
            (string) ($request->input('direction') ?? 'asc'),
        );

        $matrices = $this->visibleMatrices();

        $results = $query->paginate($perPage)->through(function (LowestPNEC $record) use ($matrices): array {
            $row = [
                'id' => $record->id,
                'sus_id' => $record->sus_id,
                'prefixed_code' => 'NS'.trim((string) $record->getAttribute('substance_code')),
                'name' => $record->getAttribute('substance_name'),
                'cas' => $record->getAttribute('substance_cas'),
            ];
            foreach ($matrices as $n) {
                $row["value_{$n}"] = EcotoxNumberFormat::stored($record->{"lowest_pnec_value_{$n}"});
            }

            return $row;
        });

        return response()->json($results);
    }

    /**
     * The list page with the search fields filled in; the table is filled by getData().
     */
    public function search(LowestPnecSearchRequest $request): View
    {
        $susId = $request->string('sus_id')->trim()->toString();
        $substanceName = $request->string('substance_name')->trim()->toString();
        $casNumber = $request->string('cas_number')->trim()->toString();
        $expPred = (string) ($request->input('exp_pred') ?? '');

        return view('ecotox.lowestpnec.index', [
            'initial' => [
                'susId' => $susId,
                'substanceName' => $substanceName,
                'casNumber' => $casNumber,
                'expPred' => $expPred,
            ],
        ]);
    }

    /**
     * Matrix numbers (value columns) the current user may see: 1-7 for everybody, 8-13 for super_admin and admin.
     *
     * @return list<int>
     */
    private function visibleMatrices(): array
    {
        $user = Auth::user();
        $isAdmin = $user !== null && $user->hasAnyRole(['super_admin', 'admin']);

        return $isAdmin ? range(1, 13) : range(1, 7);
    }

    /**
     * The one query of the list (legacy view_lowestpnec_v0/v1/v2): rows whose substance exists, filtered by the
     * search fields and by the freshwater data type (lowest_exp_pred_1), sorted on the joined substance columns or the
     * numeric values (NULLs last), then by id.
     *
     * @return Builder<LowestPNEC>
     */
    private function lowestPnecQuery(string $susId, string $name, string $cas, string $expPred, string $sort, string $direction): Builder
    {
        $matrices = $this->visibleMatrices();
        $direction = strtolower($direction) === 'desc' ? 'desc' : 'asc';

        $valueColumns = array_map(fn (int $n): string => "ecotox_lowest_pnec.lowest_pnec_value_{$n}", $matrices);

        $query = LowestPNEC::query()
            ->join('susdat_substances as s', function ($join): void {
                $join->on('s.id', '=', 'ecotox_lowest_pnec.substance_id')->whereNull('s.deleted_at');
            })
            ->whereNotNull('ecotox_lowest_pnec.substance_id')
            ->select(['ecotox_lowest_pnec.id', 'ecotox_lowest_pnec.sus_id', ...$valueColumns])
            ->addSelect(['s.code as substance_code', 's.name as substance_name', 's.cas_number as substance_cas'])
            ->searchSubstance($susId, $name, $cas);

        if ($expPred === '1' || $expPred === '2') {
            $query->where('ecotox_lowest_pnec.lowest_exp_pred_1', (int) $expPred);
        }

        $expression = match (true) {
            $sort === 'sus_id' => 'ecotox_lowest_pnec.sus_id',
            $sort === 'cas' => "LOWER(NULLIF(RTRIM(s.cas_number), '')) COLLATE \"C\"",
            preg_match('/^value_(\d+)$/', $sort, $m) === 1 && in_array((int) $m[1], $matrices, true) => 'ecotox_lowest_pnec.lowest_pnec_value_'.(int) $m[1],
            default => "LOWER(NULLIF(RTRIM(s.name), '')) COLLATE \"C\"",
        };

        // $expression is picked from fixed strings above and $direction is asc or desc, never raw request text
        return $query->orderByRaw(sprintf('%s %s NULLS LAST', $expression, $direction))->orderBy('ecotox_lowest_pnec.id');
    }

    /**
     * Legacy ajaxStatisticsV.php: label and value label (with unit) of the twelve Lowest PNEC matrices.
     *
     * @var array<int, array{0: string, 1: string}>
     */
    private const MATRICES = [
        1 => ['Lowest PNEC Freshwater', 'Lowest PNEC Freshwater [µg/l]'],
        2 => ['Lowest PNEC Marine water', 'Lowest PNEC Marine water [µg/l]'],
        3 => ['Lowest PNEC Sediments', 'Lowest PNEC Sediments [µg/kg dw]'],
        4 => ['Lowest PNEC Biota (fish)', 'Lowest PNEC Biota (fish) [µg/kg ww]'],
        5 => ['Lowest PNEC Marine biota (fish)', 'Lowest PNEC Marine biota (fish) [µg/kg ww]'],
        6 => ['Lowest PNEC Biota (mollusc)', 'Lowest PNEC Biota (mollusc) [µg/kg ww]'],
        7 => ['Lowest PNEC Marine biota (mollusc)', 'Lowest PNEC Marine biota (mollusc) [µg/kg ww]'],
        9 => ['Lowest PNEC Biota (mammals - liver)', 'Lowest PNEC Biota (mammals - liver) [µg/kg ww]'],
        10 => ['Lowest PNEC Biota (mammals - muscle)', 'Lowest PNEC Biota (mammals - muscle) [µg/kg ww]'],
        11 => ['Lowest PNEC Biota (mammals - whole body)', 'Lowest PNEC Biota (mammals - whole body) [µg/kg ww]'],
        12 => ['Lowest PNEC Soil', 'Lowest PNEC Soil [µg/kg dw]'],
        13 => ['Lowest PNEC Biota (birds - liver)', 'Lowest PNEC Biota (birds - liver) [µg/kg ww]'],
    ];

    /**
     * Display the Lowest PNEC detail page of a substance (legacy ajaxStatisticsV.php).
     */
    public function show(string $sus_id): View
    {
        $susId = (int) $sus_id;
        $code = str_pad((string) $susId, 8, '0', STR_PAD_LEFT);

        $substance = Substance::query()->where('code', $code)->first();
        $rows = LowestPNECMain::query()
            ->with('editor')
            ->where('sus_id', $susId)
            ->where('lowest_active', 1)
            ->orderBy('lowest_id')
            ->orderBy('id')
            ->get();

        if (! $substance && ! $rows->isNotEmpty() && ! LowestPNECMain::query()->where('sus_id', $susId)->exists()) {
            abort(404);
        }

        [$koc, $bcf] = $this->kocAndBcf($substance);

        /** @var array<int, array<string, mixed>> $sections */
        $sections = [];
        /** @var array<int, float|null> $values */
        $values = [];

        foreach (self::MATRICES as $matrix => [$label, $valueLabel]) {
            $section = ['matrix' => $matrix, 'label' => $label, 'valueLabel' => $valueLabel, 'kind' => 'none', 'fields' => [], 'value' => null];
            $own = $rows->first(fn (LowestPNECMain $row): bool => (string) $row->lowest_matrix === (string) $matrix);

            if ($own) {
                $section['kind'] = 'own';
                $built = $this->buildOwnFields($own, $rows, $valueLabel);
                if ($built !== null) {
                    $section['fields'] = $built['fields'];
                    $section['value'] = $built['value'];
                }
            } else {
                $borrowed = $this->borrowedSource($matrix, $values, $koc, $bcf);
                if ($borrowed !== null) {
                    [$sourceMatrix, $value] = $borrowed;
                    $section['kind'] = 'borrowed';
                    $section['value'] = $value;
                    $section['fields'] = $this->borrowFields($sections[$sourceMatrix]['fields'], $valueLabel, $value);
                }
            }

            $values[$matrix] = $section['value'];
            $sections[$matrix] = $section;
        }

        return view('ecotox.lowestpnec.show', [
            'sections' => $sections,
            'sus_id' => $susId,
            'prefixedCode' => $substance?->prefixed_code ?? 'NS'.$code,
            'substanceName' => (string) ($substance?->name ?? ''),
            'casNumber' => trim(str_replace('CAS_RN: ', '', (string) ($substance?->cas_number ?? ''))),
            'stdInChIKey' => (string) ($substance?->stdinchikey ?? ''),
        ]);
    }

    /**
     * Koc and BCF of the substance: the experimental value when non-zero, else the predicted one (legacy getKocBCF()).
     *
     * @return array{0: float|null, 1: float|null}
     */
    private function kocAndBcf(?Substance $substance): array
    {
        if (! $substance) {
            return [null, null];
        }

        $row = DB::table('susdat_usepa')->where('substance_id', $substance->id)->first();
        if (! $row) {
            return [null, null];
        }

        $koc = $row->usepa_Koc_min_experimental ?: $row->usepa_Koc_min_predicted;
        $bcf = $row->usepa_BCF_experimental ?: $row->usepa_BCF_predicted;

        return [$koc ? (float) $koc : null, $bcf ? (float) $bcf : null];
    }

    /**
     * Which section a section without an own row borrows from, and its value (legacy :203-266, values truthy as in PHP).
     *
     * @param  array<int, float|null>  $values  values of the sections already built
     * @return array{0: int, 1: float}|null
     */
    private function borrowedSource(int $matrix, array $values, ?float $koc, ?float $bcf): ?array
    {
        $v = fn (int $n): ?float => ($values[$n] ?? null) ?: null;

        return match ($matrix) {
            2 => $v(1) ? [1, $v(1) / 10] : null,
            3 => $koc && $v(1) ? [1, $v(1) * 2.6 * (0.615 + 0.019 * $koc)] : null,
            4 => $bcf && $v(1) ? [1, $v(1) * $bcf] : null,
            5 => $v(2) && $bcf ? [2, $v(2) * $bcf] : ($v(1) && $bcf ? [1, $v(1) * $bcf / 10] : null),
            6 => $v(4) ? [4, $v(4) / 4] : null,
            7 => $v(5) ? [5, $v(5) / 4] : null,
            default => null,
        };
    }

    /**
     * The fields of a borrowed section: the source fields, its own value line, without Date, Sum of votes and Expert.
     *
     * @param  array<int, array<string, mixed>>  $sourceFields
     * @return array<int, array<string, mixed>>
     */
    private function borrowFields(array $sourceFields, string $valueLabel, float $value): array
    {
        $fields = [];
        foreach ($sourceFields as $field) {
            if ($field['kind'] === 'tail') {
                continue;
            }
            if ($field['kind'] === 'value' || $field['kind'] === 'borrowed') {
                $field = ['label' => $valueLabel, 'text' => EcotoxNumberFormat::legacyRound($value), 'url' => null, 'kind' => 'borrowed'];
            }
            $fields[] = $field;
        }

        return $fields;
    }

    /**
     * The provenance row and the record behind the own row of a matrix, as legacy :121-131.
     *
     * L24: for a PNEC base the row is the substance's active row with that base id; for a derivation base legacy's
     * second query has no matrix or id filter, so it is the substance's FIRST active row of any matrix, joined with the
     * biotest of THAT row. Change the rule here only.
     *
     * @param  Collection<int, LowestPNECMain>  $rows  the substance's active rows, lowest lowest_id first
     * @return array{row: LowestPNECMain, record: \Illuminate\Database\Eloquent\Model|null, pnec: bool}|null
     */
    private function resolveBaseRecord(LowestPNECMain $own, Collection $rows): ?array
    {
        if ($own->lowest_base_name === 'norman_pnec_id') {
            $baseId = (string) $own->lowest_base_id;
            $row = $rows->first(fn (LowestPNECMain $r): bool => (string) $r->lowest_base_id === $baseId);
            $record = PNEC3::query()->where('norman_pnec_id', $baseId)->orderBy('id')->first();

            return $row && $record ? ['row' => $row, 'record' => $record, 'pnec' => true] : null;
        }

        $row = $rows->first();

        return $row
            ? ['row' => $row, 'record' => EcotoxFinal::query()->where('ecotox_id', $row->lowest_base_id)->orderBy('id')->first(), 'pnec' => false]
            : null;
    }

    /**
     * The fields of a section with an own row, in legacy order and labels.
     *
     * @param  Collection<int, LowestPNECMain>  $rows
     * @return array{fields: array<int, array<string, mixed>>, value: float|null}|null
     */
    private function buildOwnFields(LowestPNECMain $own, Collection $rows, string $valueLabel): ?array
    {
        $base = $this->resolveBaseRecord($own, $rows);
        if ($base === null) {
            return null;
        }

        /** @var LowestPNECMain $row */
        $row = $base['row'];
        $attributes = $base['record']?->getAttributes() ?? [];
        $rec = fn (string $item): string => (string) ($attributes[$item] ?? '');
        $raw = fn (string $item): string => (string) ($row->getRawOriginal($item) ?? '');

        $derId = $raw('der_id');
        $pnecId = is_numeric($derId) && (float) $derId != 0.0 ? 'NORMAN PNEC '.$derId : $raw('norman_pnec_id');
        $linkField = fn (string $label, string $text): array => ['label' => $label, 'text' => $text, 'url' => $this->safeUrl($text), 'kind' => 'field'];
        $field = fn (string $label, string $text, string $kind = 'field'): array => ['label' => $label, 'text' => $text, 'url' => null, 'kind' => $kind];

        $sourceLink = $rec('data_source_link');
        $dossier = $rec('dossier_available');
        $value = $row->lowest_pnec_value;

        $fields = [
            $field('NORMAN PNEC ID', $pnecId),
            $field('NORMAN Dataset ID', $rec('norman_dataset_id')),
            $field('Data source name', $rec('data_source_name')),
            $sourceLink !== 'n.r.' && $sourceLink !== 'n.a.' ? $linkField('Data source link', $sourceLink) : $field('Data source link', $sourceLink),
            $field('Data source ID', $rec('data_source_id')),
            $field('Study title', $rec('study_title')),
            $field('Author(s)', $rec('authors')),
            $field('Date', $rec('year')),
            $field('Bibliographic source', $rec('bibliographic_source')),
            str_starts_with($dossier, 'http') ? $linkField('Dossier available?', $dossier) : $field('Dossier available?', $dossier),
            $field('Country or Region', $rec('country_or_region')),
            $field('Institution (PNEC)', $raw('lowest_institution')),
            $field('Environmental medium', $rec('matrix_habitat')),
            $field('Legal status', $rec('legal_status')),
            $field('Protected asset', $rec('protected_asset')),
            $field('PNEC type', $raw('lowest_pnec_type')),
            $field('PNEC type (country specific name)', $rec('pnec_type_country')),
            $field('Monitoring frequency', $rec('monitoring_frequency')),
            $field('Taxonomic group', $rec('taxonomic_group')),
            ...$this->keyEndpointFields($raw('lowest_test_endpoint')),
            $field('Applied AF', $raw('lowest_AF')),
            $field('Justification', $rec('justification')),
            $field('Derivation method', $raw('lowest_derivation_method')),
            $field($valueLabel, EcotoxNumberFormat::legacyRound($value), 'value'),
            $field('Biotest ID', $rec('ecotox_id')),
            $field('Remarks', $rec('remarks')),
            $field('Reliability of the key study', $rec('reliability_study')),
            $field('Reliability score system used', $rec('reliability_score')),
            $field('Institution (key study)', $rec('institution_study')),
            $field('Date', $row->lowest_year ? $row->lowest_year->format('d. m. Y') : '', 'tail'),
            $field('Sum of votes', $raw('lowest_sum_vote'), 'tail'),
            $field('Expert', $row->editor ? $row->editor->full_name : '', 'tail'),
        ];

        return ['fields' => $fields, 'value' => $value === null ? null : (float) $value];
    }

    /**
     * Legacy prints the key endpoint only when it splits into two parts at "<br>" and three at "|" (L25): the
     * scientific name is printed with two parts, the other three lines only with three parts as well.
     *
     * @return array<int, array<string, mixed>>
     */
    private function keyEndpointFields(string $text): array
    {
        $line = fn (string $label, string $value): array => ['label' => $label, 'text' => $value, 'url' => null, 'kind' => 'field'];
        $parts = explode('<br>', $text);
        if (count($parts) !== 2) {
            return [];
        }

        $fields = [$line('Scientific name', $parts[0])];
        $details = explode('|', $parts[1]);
        if (count($details) === 3) {
            $fields[] = $line('Endpoint', $details[0]);
            $fields[] = $line('Duration', $details[1]);
            $fields[] = $line('Effect', $details[2]);
        }

        return $fields;
    }

    /**
     * The address of a link field, or null when it is not a web address.
     */
    private function safeUrl(string $text): ?string
    {
        $text = trim($text);
        if ($text === '') {
            return null;
        }
        if (preg_match('#^https?://#i', $text)) {
            return $text;
        }

        return preg_match('#^[a-z][a-z0-9+.-]*:#i', $text) ? null : 'https://'.$text;
    }

    /**
     * Start direct CSV download for LowestPNEC data (no queue needed due to manageable dataset)
     */
    public function startDownloadJob(Request $request)
    {
        if (! Auth::check()) {
            session()->flash('error', 'You must be logged in to download the CSV file.');

            return back();
        }

        try {
            // Generate filename
            $filename = 'lowestpnec_export_uid_'.Auth::id().'_'.now()->format('YmdHis').'.csv';

            // Get request information for logging
            $ip = request()->ip();
            $userAgent = request()->userAgent();

            // Create an export download record for tracking
            $exportDownload = ExportDownload::create([
                'user_id' => Auth::id(),
                'filename' => $filename,
                'format' => 'csv',
                'ip_address' => $ip,
                'user_agent' => $userAgent,
                'database_key' => 'ecotox.pnec',
                'status' => 'processing',
                'started_at' => Carbon::now(),
            ]);

            // Process the export directly (no queue needed for manageable dataset)
            $startTime = microtime(true);
            $directory = 'exports/lowestpnec';

            // Make sure the directory exists
            Storage::makeDirectory($directory);

            $path = Storage::path("{$directory}/{$filename}");
            $handle = fopen($path, 'w');

            if (! $handle) {
                throw new \Exception("Unable to open file for writing: {$path}");
            }

            // Write CSV headers
            $headers = [
                'ID',
                'Norman SusDat ID',
                'Substance Name',
                'Freshwater PNEC [µg/l]',
                'Marine water PNEC [µg/l]',
                'Sediments PNEC [µg/kg dw]',
                'Biota (fish) PNEC [µg/kg ww]',
                'Marine biota (fish) PNEC [µg/kg ww]',
                'Biota (mollusc) PNEC [µg/kg ww]',
                'Marine biota (mollusc) PNEC [µg/kg ww]',
                'Biota (WFD) PNEC [µg/kg ww]',
                'Data Type',
                'Export Date',
            ];
            fputcsv($handle, $headers);

            // Build the query with same filters as getData method
            $baseQuery = LowestPNEC::with('substance')->searchSubstance(
                $request->string('sus_id')->toString(),
                $request->string('substance_name')->toString(),
                $request->string('cas_number')->toString(),
            );

            $expPred = $request->get('exp_pred', '');

            if (! empty($expPred)) {
                $baseQuery->where('lowest_exp_pred', (int) $expPred);
            }

            // Process records in chunks to manage memory
            $totalExported = 0;
            $exportDate = Carbon::now()->format('Y-m-d H:i:s');

            $baseQuery->orderBy('id', 'asc')->chunk(500, function ($records) use ($handle, $exportDate, &$totalExported) {
                foreach ($records as $record) {
                    $row = [
                        $record->id,
                        $record->substance ? $record->substance->prefixed_code : 'Unknown',
                        $record->substance ? $record->substance->name : 'Unknown',
                        EcotoxNumberFormat::csv($record->lowest_pnec_value_1),
                        EcotoxNumberFormat::csv($record->lowest_pnec_value_2),
                        EcotoxNumberFormat::csv($record->lowest_pnec_value_3),
                        EcotoxNumberFormat::csv($record->lowest_pnec_value_4),
                        EcotoxNumberFormat::csv($record->lowest_pnec_value_5),
                        EcotoxNumberFormat::csv($record->lowest_pnec_value_6),
                        EcotoxNumberFormat::csv($record->lowest_pnec_value_7),
                        EcotoxNumberFormat::csv($record->lowest_pnec_value_8),
                        $record->lowest_exp_pred == 1 ? 'Experimental' : 'Predicted',
                        $exportDate,
                    ];
                    fputcsv($handle, $row);
                    $totalExported++;
                }
            });

            fclose($handle);

            // Get file size and processing time
            $fileSize = Storage::size("{$directory}/{$filename}");
            $formattedFileSize = $this->formatBytes($fileSize);
            $processingTime = round(microtime(true) - $startTime, 2);

            // Update the export download record with completion metrics
            $exportDownload->update([
                'status' => 'completed',
                'record_count' => $totalExported,
                'file_size_bytes' => $fileSize,
                'file_size_formatted' => $formattedFileSize,
                'processing_time_seconds' => $processingTime,
                'completed_at' => Carbon::now(),
            ]);

            Log::info("LowestPNEC export complete: {$totalExported} records exported in {$processingTime} seconds. File size: {$formattedFileSize}");

            // Redirect directly to download since processing is complete
            return redirect()->route('ecotox.lowestpnec.csv.download', ['filename' => $filename]);

        } catch (\Exception $e) {
            Log::error('LowestPNEC export failed: '.$e->getMessage());

            // Update export download record if it exists
            if (isset($exportDownload)) {
                $exportDownload->update([
                    'status' => 'failed',
                    'message' => $e->getMessage(),
                    'completed_at' => Carbon::now(),
                ]);
            }

            session()->flash('error', 'Export failed: '.$e->getMessage());

            return back();
        }
    }

    /**
     * Download the generated CSV file
     */
    public function downloadCsv($filename)
    {
        $directory = 'exports/lowestpnec';
        $path = Storage::path("{$directory}/{$filename}");

        // Debug logging for file availability
        Log::info("Download request for: {$filename}", [
            'path' => $path,
            'exists' => file_exists($path),
            'directory_contents' => Storage::files($directory),
        ]);

        if (! file_exists($path)) {
            // Try to find similar files for debugging
            $similarFiles = collect(Storage::files($directory))
                ->filter(function ($file) use ($filename) {
                    $fileBasename = basename($file);
                    $requestBasename = basename($filename);

                    // Check if the filename pattern matches (same user and similar timestamp)
                    return str_contains($fileBasename, explode('_', $requestBasename)[3] ?? '') ||
                           str_contains($fileBasename, explode('_', $requestBasename)[2] ?? '');
                })
                ->values();

            Log::warning("File not found: {$filename}", [
                'path' => $path,
                'similar_files' => $similarFiles->toArray(),
                'user_id' => Auth::id(),
            ]);

            return response()->json([
                'error' => 'File not found',
                'message' => 'The requested CSV file does not exist. It may have expired or failed to generate.',
                'similar_files' => $similarFiles->map(function ($file) {
                    return basename($file);
                }),
            ], 404);
        }

        return response()->download($path, $filename, [
            'Content-Type' => 'text/csv',
        ]);
    }

    /**
     * Format bytes to human-readable file size
     */
    protected function formatBytes($bytes, $precision = 2): string
    {
        $units = ['B', 'KB', 'MB', 'GB', 'TB'];

        $bytes = max($bytes, 0);
        $pow = floor(($bytes ? log($bytes) : 0) / log(1024));
        $pow = min($pow, count($units) - 1);

        $bytes /= (1 << (10 * $pow));

        return round($bytes, $precision).' '.$units[$pow];
    }

    public function countAll()
    {
        DatabaseEntity::where('code', 'ecotox.pnec')->update([
            'last_update' => LowestPNEC::max('updated_at'),
            'number_of_records' => LowestPNEC::count(),
        ]);
        session()->flash('success', 'Database counts updated successfully');

        return redirect()->back();
    }
}
