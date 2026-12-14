<?php

namespace App\Http\Controllers\Ecotox;

use App\Http\Controllers\Controller;
use App\Http\Requests\Ecotox\EcotoxSubstanceSearchRequest;
use App\Http\Requests\Ecotox\LowestPnecVoteRequest;
use App\Models\Backend\ExportDownload;
use App\Models\Backend\QueryLog;
use App\Models\DatabaseEntity;
use App\Models\Ecotox\EcotoxDerivation;
use App\Models\Ecotox\EcotoxFile;
use App\Models\Ecotox\EcotoxLowestPnecAdd;
use App\Models\Ecotox\LowestPNECMain;
use App\Models\Ecotox\PNEC3;
use App\Models\Susdat\Substance;
use App\Models\User;
use App\Services\Ecotox\LowestPnecVoteService;
use App\Support\EcotoxNumberFormat;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class EcotoxQualityController extends Controller
{
    /**
     * The four Quality Target blocks of a substance, shown as tabs: label, the `ecotox_pnec3.matrix_habitat` values of
     * its PNEC records and the legacy matrix number (`vote_matrix`, `lowesta_matrix`, `lowest_matrix`).
     *
     * Legacy compared the marine and sediment blocks against 'marinewater' and 'sediments', values the data never has,
     * so its marine and sediment blocks never showed a PNEC record. NDS 2.0 fixes that and uses the stored values
     * 'marine water', 'saltwater' and 'sediment' (decision A, 2026-11-29).
     *
     * @var array<string, array{label: string, habitats: list<string>, matrix: int}>
     */
    public const BLOCKS = [
        'freshwater' => ['label' => 'PNEC freshwater', 'habitats' => ['freshwater'], 'matrix' => 1],
        'marine' => ['label' => 'PNEC marine', 'habitats' => ['marine water', 'saltwater'], 'matrix' => 2],
        'sediment' => ['label' => 'PNEC sediment', 'habitats' => ['sediment'], 'matrix' => 3],
        'biota' => ['label' => 'PNEC biota', 'habitats' => ['biota'], 'matrix' => 4],
    ];

    /**
     * Sortable columns of the results table: key => label.
     *
     * @var array<string, string>
     */
    public const COLUMNS = [
        'pnec_id' => 'PNEC ID',
        'pnec_type' => 'PNEC type',
        'pnec_type_country' => 'PNEC type country',
        'institution' => 'Institution',
        'species' => 'Scientific name / Endpoint | Duration | Effect',
        'method' => 'Derivation method',
        'af' => 'AF',
        'justification' => 'Justification',
        'value' => 'PNEC value',
        'remarks' => 'Remarks',
        'editor' => 'Editor',
        'biotest_id' => 'Biotest ID',
        'pdf' => 'PDF',
    ];

    /**
     * Show the initial quality index page.
     */
    public function index(Request $request)
    {
        return view('ecotox.quality.index', [
            'result' => null,
            'request' => $request,
            'searchParameters' => [],
            'resultsObjectsCount' => 0,
            'query_log_id' => null,
        ]);
    }

    /**
     * Show the search filter form.
     */
    public function filter(Request $request)
    {
        return view('ecotox.quality.filter', [
            'request' => $request,
        ]);
    }

    /**
     * Process the search and display the Quality Target records of the substance, one tab per block.
     */
    public function search(EcotoxSubstanceSearchRequest $request)
    {
        $substance = $this->requestedSubstance($request);

        if ($substance === null) {
            $request->merge(['substances' => []]);
            session()->flash('info', EcotoxSubstanceSearchRequest::MESSAGE);

            return redirect()->route('ecotox.quality.search.filter');
        }

        $result = $this->result($request, $substance);
        $result['voting'] = $this->votingData($result, $substance);

        $database_key = 'ecotox.pnec3';
        $resultsObjectsCount = DatabaseEntity::where('code', $database_key)->first()->number_of_records ?? 0;

        // Log the search once, on its first request; tabs, sorting and the search box are the same search
        $queryLogId = null;
        if (! $request->hasAny(['page', 'tab', 'sort', 'q'])) {
            $now = now();
            $query = PNEC3::where('substance_id', $substance->id);
            $bindings = $query->getBindings();
            $sql = QueryLog::sqlWithBindings($query);

            try {
                $queryLogId = QueryLog::insertGetId([
                    'content' => json_encode(['request' => $request->all(), 'bindings' => $bindings]),
                    'query' => $sql,
                    'user_id' => auth()->check() ? auth()->id() : null,
                    ...QueryLog::visitorColumns(),
                    'total_count' => $resultsObjectsCount,
                    'actual_count' => $result['matched'],
                    'database_key' => $database_key,
                    'query_hash' => hash('sha256', $sql),
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);
            } catch (\Exception $e) {
                if (Auth::check() && Auth::user()->hasRole('super_admin')) {
                    session()->flash('failure', 'Query logging error: '.$e->getMessage());
                } else {
                    session()->flash('error', 'An error occurred while processing your request.');
                }
            }
        } else {
            $queryLogId = $this->ownQueryLogId($request, 'ecotox.pnec3');
        }

        return view('ecotox.quality.index', [
            'result' => $result,
            'resultsObjectsCount' => $resultsObjectsCount,
            'query_log_id' => $queryLogId,
            'request' => $request,
            'searchParameters' => ['substances' => collect([$substance->name])],
        ]);
    }

    /**
     * Save the current editor's votes of one matrix block (W31) and show the outcome on the same tab.
     */
    public function vote(LowestPnecVoteRequest $request, LowestPnecVoteService $service): RedirectResponse
    {
        $substance = Substance::findOrFail((int) $request->input('substance'));
        $matrix = (int) $request->input('matrix');
        $tab = collect(self::BLOCKS)->search(fn (array $block): bool => $block['matrix'] === $matrix);

        $votes = [];
        foreach ((array) $request->input('votes') as $key => $value) {
            $votes[(string) $key] = (int) $value;
        }

        $back = redirect()->route('ecotox.quality.search.search', ['substances' => [$substance->id], 'tab' => $tab]);

        try {
            $outcome = $service->save($request->user(), (int) $substance->code, $matrix, $votes);
        } catch (ValidationException $e) {
            return $back->withErrors($e->errors());
        }

        $labels = array_map(fn (string $key): string => $this->candidateLabel($key), $outcome['keys']);

        $message = match ($outcome['status']) {
            'winner' => 'Lowest PNEC saved: '.($labels[0] ?? '').' (sum '.$outcome['sum'].')',
            'tie' => 'Tie: candidates '.implode(', ', $labels).' have the same sum '.$outcome['sum'].'; no new Lowest PNEC',
            default => 'Votes saved; no candidate has a vote of 1 or more',
        };

        return $back->with('success', $message);
    }

    /**
     * The PNEC ID as the results table shows it, for a vote key.
     */
    private function candidateLabel(string $key): string
    {
        [$type, $id] = array_pad(explode(':', $key, 2), 2, '');

        return match ($type) {
            'der' => 'NORMAN PNEC '.$id,
            'calc' => 'Calculated',
            default => $id,
        };
    }

    /**
     * What the vote UI of the active tab needs, for the Ecotox editors only (null for everybody else): the current
     * user's votes, the sums of all editors and the editors who voted in the block.
     *
     * @param  array<string, mixed>  $result
     * @return ?array{matrix: int, substance: int, keys: list<string>, mine: array<string, int>, sums: array<string, int>, byUser: array<int, array<string, int>>, editors: array<int, string>, complete: bool}
     */
    private function votingData(array $result, Substance $substance): ?array
    {
        $user = Auth::user();

        if ($user === null || ! $user->hasAnyRole(LowestPnecVoteService::ROLES) || $result['activeTab'] === null || $result['candidateKeys'] === []) {
            return null;
        }

        $matrix = self::BLOCKS[$result['activeTab']]['matrix'];
        $votes = app(LowestPnecVoteService::class)->blockVotes((int) $substance->code, $matrix);
        $byUser = $votes['byUser'];
        $mine = $byUser[$user->id] ?? [];
        $keys = $result['candidateKeys'];

        $editorIds = array_values(array_unique([...array_keys($byUser), $user->id]));
        $names = $this->editorNames($editorIds);
        $editors = [];
        foreach ($editorIds as $id) {
            $editors[$id] = $names[$id] ?? ('User '.$id);
        }
        asort($editors);

        return [
            'matrix' => $matrix,
            'substance' => $substance->id,
            'keys' => $keys,
            'mine' => $mine,
            'sums' => $votes['sums'],
            'byUser' => $byUser,
            'editors' => $editors,
            'complete' => array_diff($keys, array_keys($mine)) === [],
        ];
    }

    /**
     * CSV of the rows of the active tab, as filtered and sorted on the results page (the PDF column is left out).
     */
    public function exportCsv(EcotoxSubstanceSearchRequest $request)
    {
        if (app()->bound('debugbar')) {
            app('debugbar')->disable();
        }
        DB::disableQueryLog();

        $substance = $this->requestedSubstance($request);

        if ($substance === null) {
            $request->merge(['substances' => []]);
            session()->flash('info', EcotoxSubstanceSearchRequest::MESSAGE);

            return redirect()->route('ecotox.quality.search.filter');
        }

        $result = $this->result($request, $substance);
        $activeTab = $result['activeTab'];
        $headers = [
            'PNEC ID', 'PNEC type', 'PNEC type country', 'Institution', 'Scientific name', 'Endpoint|Duration|Effect',
            'Derivation method', $result['afLabel'], 'Justification', 'PNEC value', 'Remarks', 'Editor', 'Biotest ID',
        ];
        $filename = 'quality_target_'.$substance->prefixed_code.'_'.($activeTab ?? 'none').'_'.now()->format('Ymd').'.csv';

        $exportDownload = $this->startExportRecord($request, $filename, 'ecotox.pnec3');
        $startedAt = microtime(true);

        return response()->streamDownload(function () use ($result, $headers, $exportDownload, $startedAt): void {
            try {
                $handle = fopen('php://output', 'w');
                $bytes = (int) fputcsv($handle, $headers);
                $rows = 0;

                foreach ($result['rows'] as $row) {
                    $bytes += (int) fputcsv($handle, array_map(fn ($v) => $v === null ? '' : (string) $v, [
                        $row['pnec_id'], $row['pnec_type'], $row['pnec_type_country'], $row['institution'], $row['species'],
                        $row['detail'], $row['method'], $row['af'], $row['justification'],
                        EcotoxNumberFormat::csv($row['value']), $row['remarks'], $row['editor'], $row['biotest_id'],
                    ]));
                    $rows++;
                }

                fclose($handle);
                $this->completeExportRecord($exportDownload, $rows, $bytes, $startedAt);
            } catch (\Throwable $e) {
                $this->failExportRecord($exportDownload, $e);

                throw $e;
            }
        }, $filename, ['Content-Type' => 'text/csv']);
    }

    /**
     * Registers a started CSV download of the logged-in user in `export_downloads`.
     */
    private function startExportRecord(Request $request, string $filename, string $databaseKey): ExportDownload
    {
        return ExportDownload::create([
            'user_id' => Auth::id(),
            'filename' => $filename,
            'format' => 'csv',
            'ip_address' => $request->ip(),
            'user_agent' => $request->userAgent(),
            'database_key' => $databaseKey,
            'status' => 'processing',
            'started_at' => now(),
        ]);
    }

    /**
     * Marks a registered CSV download as completed (rows and bytes counted while streaming).
     */
    private function completeExportRecord(ExportDownload $exportDownload, int $rows, int $bytes, float $startedAt): void
    {
        $units = ['B', 'KB', 'MB', 'GB'];
        $pow = $bytes > 0 ? min((int) floor(log($bytes, 1024)), count($units) - 1) : 0;

        $exportDownload->update([
            'status' => 'completed',
            'record_count' => $rows,
            'file_size_bytes' => $bytes,
            'file_size_formatted' => round($bytes / (1024 ** $pow), 2).' '.$units[$pow],
            'processing_time_seconds' => round(microtime(true) - $startedAt, 2),
            'completed_at' => now(),
        ]);
    }

    /**
     * Marks a registered CSV download as failed with the reason.
     */
    private function failExportRecord(ExportDownload $exportDownload, \Throwable $e): void
    {
        $exportDownload->update([
            'status' => 'failed',
            'message' => mb_substr($e->getMessage(), 0, 1000),
            'completed_at' => now(),
        ]);
    }

    /**
     * The first substance of the request, or null when there is none.
     */
    private function requestedSubstance(Request $request): ?Substance
    {
        $substances = $request->input('substances');

        if (is_string($substances)) {
            $decoded = json_decode($substances, true);
            $substances = is_array($decoded) ? $decoded : [$substances];
        }

        if (! is_array($substances) || $substances === []) {
            return null;
        }

        $id = reset($substances);

        return is_scalar($id) && ctype_digit((string) $id) ? Substance::find((int) $id) : null;
    }

    /**
     * Everything the results page and the CSV show: the tabs with their counts, the rows of the active tab (searched and
     * sorted) and the Lowest PNEC history of its matrix.
     *
     * @return array{substance: Substance, tabs: array<string, array{label: string, count: int}>, activeTab: ?string, matched: int, tabTotal: int, rows: list<array<string, mixed>>, searchText: string, sortColumn: string, sortDirection: string, afLabel: string, history: list<array<string, mixed>>, candidateKeys: list<string>}
     */
    private function result(Request $request, Substance $substance): array
    {
        $blocks = [];
        foreach (self::BLOCKS as $key => $block) {
            $blocks[$key] = $this->blockRows($substance, $block);
        }

        $tabs = [];
        foreach (self::BLOCKS as $key => $block) {
            if ($blocks[$key] !== []) {
                $tabs[$key] = ['label' => $block['label'], 'count' => count($blocks[$key])];
            }
        }

        $requested = $request->input('tab');
        $activeTab = is_string($requested) && isset($tabs[$requested]) ? $requested : array_key_first($tabs);

        $sort = $request->input('sort');
        $sortColumn = is_string($sort) && isset(self::COLUMNS[$sort]) && $sort !== 'pdf' ? $sort : 'pnec_id';
        $sortDirection = $request->input('direction') === 'desc' ? 'desc' : 'asc';

        $searchText = $request->input('q');
        $searchText = is_string($searchText) && mb_strlen(trim($searchText)) <= 255 ? trim($searchText) : '';

        $rows = [];
        $history = [];
        $candidateKeys = [];
        $tabTotal = 0;
        $matrix = 0;

        if ($activeTab !== null) {
            $matrix = self::BLOCKS[$activeTab]['matrix'];
            $rows = $blocks[$activeTab];
            $candidateKeys = array_values(array_unique(array_column($rows, 'vote_key')));
            $tabTotal = count($rows);
            $rows = $this->searched($rows, $searchText);
            $rows = $this->sorted($rows, $sortColumn, $sortDirection);
            $history = $this->lowestHistory($substance, $matrix);
        }

        return [
            'substance' => $substance,
            'tabs' => $tabs,
            'activeTab' => $activeTab,
            'matched' => array_sum(array_column($tabs, 'count')),
            'tabTotal' => $tabTotal,
            'rows' => $rows,
            'searchText' => $searchText,
            'sortColumn' => $sortColumn,
            'sortDirection' => $sortDirection,
            'afLabel' => $this->afLabel($matrix),
            'history' => $history,
            'candidateKeys' => $candidateKeys,
        ];
    }

    private function afLabel(int $matrix): string
    {
        return match ($matrix) {
            3 => 'Koc',
            4 => 'BCF',
            default => 'AF',
        };
    }

    /**
     * The rows of one block (legacy UNION of derivations, PNEC records and calculated values).
     *
     * @param  array{label: string, habitats: list<string>, matrix: int}  $block
     * @return list<array<string, mixed>>
     */
    private function blockRows(Substance $substance, array $block): array
    {
        $matrix = $block['matrix'];
        $rows = [];

        $derivations = EcotoxDerivation::where('substance_id', $substance->id)
            ->where('vote_matrix', (string) $matrix)
            ->where('der_active', 1)
            ->orderBy('der_id')
            ->get();

        $pnecs = PNEC3::where('substance_id', $substance->id)
            ->whereIn('matrix_habitat', $block['habitats'])
            ->where('use_study', 'Y')
            ->orderBy('norman_pnec_id')
            ->get();

        $calculated = collect();
        if ($derivations->isEmpty() && $pnecs->isEmpty()) {
            $calculated = EcotoxLowestPnecAdd::where('substance_id', $substance->id)
                ->where('lowesta_matrix', (string) $matrix)
                ->where('lowesta_active', 1)
                ->orderBy('lowesta_id')
                ->get();
        }

        $editorIds = $derivations->pluck('der_editor')
            ->merge($pnecs->pluck('editor'))
            ->merge($calculated->pluck('lowesta_editor'))
            ->filter()->unique()->values()->all();
        $editors = $this->editorNames($editorIds);

        foreach ($derivations as $d) {
            $af = $d->getRawOriginal('AF');
            $concentration = $d->getRawOriginal('concentration_value');
            $value = is_numeric($af) && (float) $af != 0.0 && is_numeric($concentration)
                ? (float) $concentration / (float) $af
                : 0;
            $ecotoxId = trim((string) $d->ecotox_id);

            $rows[] = $this->row([
                'pnec_id' => 'NORMAN PNEC '.$d->der_id,
                'pnec_link' => $ecotoxId !== '' ? 'biotest' : null,
                'pnec_link_id' => $ecotoxId,
                'pnec_type' => $d->pnec_type,
                'institution' => $d->institution,
                'species' => $d->scientific_name,
                'detail' => $this->detail($d->endpoint, $d->duration, $d->effect_measurement),
                'method' => $d->derivation_method,
                'af' => $af,
                'justification' => $d->justification,
                'value' => $value,
                'remarks' => $d->remarks,
                'editor' => $editors[$d->der_editor] ?? null,
                'biotest_id' => $ecotoxId,
                'biotest_link' => $ecotoxId !== '' ? 'biotest' : null,
                'der_id' => $d->der_id,
                'vote_key' => LowestPnecVoteService::key('der', $d->der_id),
            ]);
        }

        foreach ($pnecs as $p) {
            $ecotoxId = trim((string) $p->ecotox_id);
            $plain = in_array($ecotoxId, ['', 'n.a.', 'n.r.'], true);

            $rows[] = $this->row([
                'pnec_id' => $p->norman_pnec_id,
                'pnec_link' => 'pnec',
                'pnec_link_id' => $p->norman_pnec_id,
                'pnec_type' => $p->pnec_type,
                'pnec_type_country' => $p->pnec_type_country,
                'institution' => $p->institution,
                'species' => $p->scientific_name,
                'detail' => $this->detail($p->endpoint, $p->duration, $p->effect_measurement),
                'method' => $p->derivation_method,
                'af' => $p->getRawOriginal('AF'),
                'justification' => $p->justification,
                'value' => $p->getRawOriginal('value'),
                'remarks' => $p->remarks,
                'editor' => $editors[$p->editor] ?? null,
                'biotest_id' => $ecotoxId,
                'biotest_link' => $plain ? null : 'biotest',
                'vote_key' => LowestPnecVoteService::key('pnec', $p->norman_pnec_id),
            ]);
        }

        foreach ($calculated as $c) {
            $base = trim((string) $c->base_id);

            $rows[] = $this->row([
                'pnec_id' => 'Calculated',
                'pnec_type' => $c->lowesta_pnec_type,
                'institution' => $c->lowesta_institution,
                'species' => $c->lowesta_test_endpoint,
                'method' => $c->lowesta_derivation_method,
                'af' => $c->lowesta_AF,
                'justification' => $c->lowesta_justification,
                'value' => $c->lowesta_pnec_value,
                'remarks' => null,
                'editor' => $editors[$c->lowesta_editor] ?? null,
                'biotest_id' => $base,
                'vote_key' => LowestPnecVoteService::key('calc', $c->lowesta_id),
            ]);
        }

        return $rows;
    }

    /**
     * @param  array<string, mixed>  $values
     * @return array<string, mixed>
     */
    private function row(array $values): array
    {
        return $values + [
            'pnec_id' => '',
            'pnec_link' => null,
            'pnec_link_id' => null,
            'pnec_type' => null,
            'pnec_type_country' => null,
            'institution' => null,
            'species' => null,
            'detail' => null,
            'method' => null,
            'af' => null,
            'justification' => null,
            'value' => null,
            'remarks' => null,
            'editor' => null,
            'biotest_id' => '',
            'biotest_link' => null,
            'der_id' => null,
            'vote_key' => '',
        ];
    }

    private function detail(mixed $endpoint, mixed $duration, mixed $effect): string
    {
        return $endpoint.'|'.$duration.'|'.$effect;
    }

    /**
     * @param  list<int|string>  $ids
     * @return array<int, string>
     */
    private function editorNames(array $ids): array
    {
        if ($ids === []) {
            return [];
        }

        return User::whereIn('id', $ids)->get()
            ->mapWithKeys(fn (User $user): array => [$user->id => trim($user->full_name)])
            ->all();
    }

    /**
     * The text of the cells of a row as shown (used by the search box).
     *
     * @param  array<string, mixed>  $row
     * @return list<string>
     */
    private function cells(array $row): array
    {
        return [
            (string) $row['pnec_id'], (string) $row['pnec_type'], (string) $row['pnec_type_country'],
            (string) $row['institution'], $row['species'].' '.$row['detail'], (string) $row['method'],
            (string) $row['af'], (string) $row['justification'], EcotoxNumberFormat::legacyRound($row['value']),
            (string) $row['remarks'], (string) $row['editor'], (string) $row['biotest_id'],
        ];
    }

    /**
     * Every word has to appear in one of the visible cells (case-insensitive).
     *
     * @param  list<array<string, mixed>>  $rows
     * @return list<array<string, mixed>>
     */
    private function searched(array $rows, string $searchText): array
    {
        if ($searchText === '') {
            return $rows;
        }

        $words = array_slice(preg_split('/\s+/u', mb_strtolower($searchText)) ?: [], 0, 10);

        return array_values(array_filter($rows, function (array $row) use ($words): bool {
            $cells = array_map('mb_strtolower', $this->cells($row));

            foreach ($words as $word) {
                $found = false;
                foreach ($cells as $cell) {
                    if (str_contains($cell, $word)) {
                        $found = true;
                        break;
                    }
                }
                if (! $found) {
                    return false;
                }
            }

            return true;
        }));
    }

    /**
     * Sort in PHP: text lower-cased (natural order), the PNEC value numeric, empty cells last in both directions.
     *
     * @param  list<array<string, mixed>>  $rows
     * @return list<array<string, mixed>>
     */
    private function sorted(array $rows, string $column, string $direction): array
    {
        $key = function (array $row) use ($column): string|float|null {
            if ($column === 'value') {
                return is_numeric($row['value']) ? (float) $row['value'] : null;
            }
            $text = $column === 'species' ? trim($row['species'].' '.$row['detail']) : (string) ($row[$column] ?? '');
            $text = mb_strtolower(trim($text));

            return $text === '' ? null : $text;
        };

        usort($rows, function (array $a, array $b) use ($key, $direction, $column): int {
            $x = $key($a);
            $y = $key($b);

            if ($x === null || $y === null) {
                return $x === $y ? 0 : ($x === null ? 1 : -1);
            }

            $order = $column === 'value' ? $x <=> $y : strnatcmp($x, $y);

            return $direction === 'desc' ? -$order : $order;
        });

        return $rows;
    }

    /**
     * The Lowest PNEC history of a matrix (legacy `lowestPnecTableBodyVote`).
     *
     * @return list<array<string, mixed>>
     */
    private function lowestHistory(Substance $substance, int $matrix): array
    {
        $items = LowestPNECMain::where('sus_id', (int) $substance->code)
            ->where('lowest_matrix', (string) $matrix)
            ->orderBy('lowest_active')
            ->orderBy('lowest_id')
            ->get();

        $pnecIds = $items->map(fn (LowestPNECMain $l): ?string => $this->historyPnecId($l))->filter()->unique()->values()->all();
        $countries = $pnecIds === []
            ? collect()
            : PNEC3::whereIn('norman_pnec_id', $pnecIds)->pluck('pnec_type_country', 'norman_pnec_id');
        $editors = $this->editorNames($items->pluck('lowest_editor')->filter()->unique()->values()->all());

        return $items->map(function (LowestPNECMain $l, int $i) use ($countries, $editors): array {
            $pnecId = $this->historyPnecId($l);

            return [
                'number' => $i + 1,
                'pnec_type' => $l->lowest_pnec_type,
                'country' => $pnecId !== null ? ($countries[$pnecId] ?? null) : null,
                'institution' => $l->lowest_institution,
                'endpoint' => $l->lowest_test_endpoint,
                'af' => $l->getRawOriginal('lowest_AF'),
                'value' => $l->lowest_pnec_value,
                'editor' => $editors[$l->lowest_editor] ?? null,
                'base_id' => $l->lowest_base_id,
                'base_type' => $l->lowest_base_name === 'ecotox_id' ? 'biotest' : 'pnec',
                'sum_vote' => $l->lowest_sum_vote,
                'date' => $l->lowest_year?->format('d.m.Y H:i'),
                'active' => $l->lowest_active === 1,
            ];
        })->all();
    }

    private function historyPnecId(LowestPNECMain $l): ?string
    {
        $id = trim((string) $l->norman_pnec_id);

        return $id !== '' ? $id : null;
    }

    /**
     * Show the PNEC form for comparing PNEC2 and PNEC3 data.
     */
    public function showForm(string $id, Request $request)
    {
        // Check role-based access
        if (! Auth::check() || ! (Auth::user()->hasRole('super_admin') || Auth::user()->hasRole('admin') || Auth::user()->hasRole('ecotox'))) {
            abort(403, 'Access denied. Only super_admin, admin, and ecotox roles can access this page.');
        }

        // Fetch data from PNEC2 and PNEC3 models for the given norman_pnec_id
        $pnec2 = \App\Models\Ecotox\PNEC2::with(['substance'])
            ->where('norman_pnec_id', $id)
            ->first();

        $pnec3 = \App\Models\Ecotox\PNEC3::with(['substance'])
            ->where('norman_pnec_id', $id)
            ->first();

        if (! $pnec2 && ! $pnec3) {
            abort(404, 'PNEC record not found');
        }

        // Helper function to get value from models
        $getValue = function ($field) use ($pnec2, $pnec3) {
            return [
                'pnec2' => $pnec2?->$field ?? '',
                'pnec3' => $pnec3?->$field ?? '',
            ];
        };

        // Define the fields to display in the table
        $tableFields = [
            'Reference' => [
                'study_title' => 'Study Title',
                'authors' => 'Authors',
                'year' => 'Year',
                'bibliographic_source' => 'Bibliographic Source',
                'dossier_available' => 'Dossier Available',
            ],
            'Substance' => [
                'substance_name' => 'Substance Name',
                'cas' => 'CAS Number',
                'purity' => 'Purity',
                'supplier' => 'Supplier',
            ],
            'Test Information' => [
                'test_type' => 'Test Type',
                'acute_or_chronic' => 'Acute or Chronic',
                'matrix_habitat' => 'Matrix Habitat',
                'taxonomic_group' => 'Taxonomic Group',
                'scientific_name' => 'Scientific Name',
            ],
            'Test Conditions' => [
                'duration' => 'Duration',
                'exposure_regime' => 'Exposure Regime',
                'measured_or_nominal' => 'Measured or Nominal',
                'test_item' => 'Test Item',
            ],
            'Results' => [
                'endpoint' => 'Endpoint',
                'effect_measurement' => 'Effect Measurement',
                'value' => 'Value',
                'concentration_specification' => 'Concentration Specification',
            ],
            'Quality' => [
                'reliability_study' => 'Reliability Study',
                'reliability_score' => 'Reliability Score',
                'institution_study' => 'Institution Study',
                'vote' => 'Vote',
            ],
            'Regulatory' => [
                'legal_status' => 'Legal Status',
                'protected_asset' => 'Protected Asset',
                'pnec_type' => 'PNEC Type',
                'regulatory_context' => 'Regulatory Context',
            ],
        ];

        // Build table rows for the view
        $tableRows = [];
        $rowId = 0;

        foreach ($tableFields as $sectionName => $fields) {
            // Add section header
            $tableRows[] = [
                'id' => 'header-'.$rowId++,
                'type' => 'header',
                'title' => $sectionName.' Information',
            ];

            // Add data rows
            $index = 0;
            foreach ($fields as $fieldName => $displayName) {
                $values = $getValue($fieldName);

                $tableRows[] = [
                    'id' => 'data-'.$rowId++,
                    'type' => 'data',
                    'key' => $displayName,
                    'sectionName' => $sectionName,
                    'columnName' => $fieldName,
                    'pnec2' => $values['pnec2'],
                    'pnec3' => $values['pnec3'],
                    'pnec2File' => $fieldName === 'dossier_available' ? EcotoxFile::linkFor($values['pnec2'], EcotoxFile::SOURCE_DOSSIER) : null,
                    'pnec3File' => $fieldName === 'dossier_available' ? EcotoxFile::linkFor($values['pnec3'], EcotoxFile::SOURCE_DOSSIER) : null,
                    'isEditable' => false, // Set to true for fields that should be editable
                    'inputType' => 'text',
                    'dropdownOptions' => ['Yes', 'No', 'Unknown', 'Not applicable'],
                    'isOdd' => $index % 2 !== 0,
                    'hasChanges' => false, // Set to true if there are changes to track
                ];
                $index++;
            }
        }

        // Determine which record to use for primary information
        $primaryRecord = $pnec3 ?? $pnec2;

        $record = [
            'norman_pnec_id' => $id,
            'substance' => $primaryRecord->substance,
            'matrix_habitat' => $primaryRecord->matrix_habitat ?? '',
            'pnec_type' => $primaryRecord->pnec_type ?? '',
        ];

        return view('ecotox.quality.pnec-form', [
            'recordId' => $id,
            'record' => $record,
            'tableRows' => $tableRows,
            'isSuperAdmin' => Auth::check() && Auth::user()->hasRole('super_admin'),
            'searchParameters' => $request->all(),
            'returnUrl' => $this->safeReturnUrl($request->get('returnUrl')),
        ]);
    }

    /**
     * Return URL accepted only as a relative path or a link to this host.
     */
    private function safeReturnUrl(mixed $url): ?string
    {
        if (! is_string($url) || $url === '') {
            return null;
        }

        if (str_starts_with($url, '/') && ! str_starts_with($url, '//') && ! str_contains($url, '\\')) {
            return $url;
        }

        $host = parse_url($url, PHP_URL_HOST);
        if (is_string($host) && in_array(parse_url($url, PHP_URL_SCHEME), ['http', 'https'], true)
            && strcasecmp($host, request()->getHost()) === 0) {
            return $url;
        }

        return null;
    }

    /**
     * Get changes for a specific PNEC record and column.
     */
    public function getChanges(string $pnecId, string $columnName)
    {
        // Check role-based access
        if (! Auth::check() || ! (Auth::user()->hasRole('super_admin') || Auth::user()->hasRole('admin') || Auth::user()->hasRole('ecotox'))) {
            abort(403, 'Access denied');
        }

        // This would need to be implemented based on your change tracking system
        // For now, returning empty array
        return response()->json([]);
    }

    /**
     * Query log id carried in the page links, accepted only when it is this module's own log of the current user.
     */
    private function ownQueryLogId(Request $request, string $databaseKey): ?int
    {
        $id = $request->input('query_log_id');
        if (! is_numeric($id)) {
            return null;
        }

        $userId = Auth::id();

        $found = QueryLog::where('id', (int) $id)
            ->where('database_key', $databaseKey)
            ->when($userId === null, fn ($q) => $q->whereNull('user_id'), fn ($q) => $q->where('user_id', $userId))
            ->value('id');

        return $found === null ? null : (int) $found;
    }
}
