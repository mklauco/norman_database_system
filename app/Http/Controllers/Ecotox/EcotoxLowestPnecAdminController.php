<?php

declare(strict_types=1);

namespace App\Http\Controllers\Ecotox;

use App\Http\Controllers\Controller;
use App\Http\Requests\Ecotox\EcotoxAdminPageRequest;
use App\Models\Backend\ExportDownload;
use App\Services\Ecotox\LowestPnecVoteService;
use App\Support\EcotoxNumberFormat;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Legacy Admin Area of the Lowest PNEC: list of multiple lowest PNEC (adminLowestPnecMulti.php) with the manual
 * "make active" override (ajaxAdminLowestPnecNoActive.php), the summary list (adminLowestPnec.php) and the
 * recalculation of the vote totals (adminVerified.php).
 */
class EcotoxLowestPnecAdminController extends Controller
{
    private const MULTIPLE_PER_PAGE = 100;

    private const SUMMARY_PER_PAGE = 200;

    /**
     * Legacy matrix names of the 13 matrices.
     *
     * @var array<int, string>
     */
    public const MATRICES = [
        1 => 'Freshwater',
        2 => 'Marine water',
        3 => 'Sediments',
        4 => 'Biota (fish)',
        5 => 'Marine biota (fish)',
        6 => 'Biota (mollusc)',
        7 => 'Marine biota (mollusc)',
        8 => 'Biota (WFD)',
        9 => 'Biota (mammals - liver)',
        10 => 'Biota (mammals - muscle)',
        11 => 'Biota (mammals - whole body)',
        12 => 'Soil',
        13 => 'Biota (birds - liver)',
    ];

    /**
     * Quality Target tab of the matrices that have one.
     *
     * @var array<int, string>
     */
    private const TABS = [1 => 'freshwater', 2 => 'marine', 3 => 'sediment', 4 => 'biota'];

    private const HEADERS = [
        'ID', 'PNEC ID', 'DataSet', 'SusDat ID', 'Original SusDat ID', 'Substance name', 'PNEC type', 'Institution',
        'Derivation method', 'AF', 'Date', 'Editor', 'Value', 'Sum of votes', 'Active',
    ];

    /**
     * The NORMAN SusDat ID of a legacy `sus_id` (the SusDat code number): "NS" and 8 digits.
     */
    public static function ns(int|string|null $susId): string
    {
        return $susId === null || $susId === '' ? '' : 'NS'.str_pad((string) (int) $susId, 8, '0', STR_PAD_LEFT);
    }

    /**
     * List of multiple lowest PNEC of one matrix.
     */
    public function multiple(EcotoxAdminPageRequest $request): View
    {
        [$matrix, $all] = $this->multipleInput($request);
        [$cte, $bindings] = $this->multipleCte($matrix, $all);

        $totals = DB::selectOne($cte.' SELECT COUNT(*) AS rows_count, COUNT(DISTINCT sus_id) AS substances FROM m WHERE n >= 2', $bindings);
        $page = max(1, (int) $request->query('page', '1'));

        $rows = DB::select(
            $cte.$this->multipleSelect().' ORDER BY m.sus_id, m.norman_pnec_id LIMIT '.self::MULTIPLE_PER_PAGE.' OFFSET '.(($page - 1) * self::MULTIPLE_PER_PAGE),
            $bindings,
        );

        $paginator = new LengthAwarePaginator($rows, (int) $totals->rows_count, self::MULTIPLE_PER_PAGE, $page, [
            'path' => route('ecotox.admin.multiple'),
            'query' => ['matrix' => $matrix, 'q' => $all ? 1 : 0],
        ]);

        return view('ecotox.admin.multiple', [
            'rows' => $paginator,
            'matrix' => $matrix,
            'all' => $all,
            'matrices' => self::MATRICES,
            'substances' => (int) $totals->substances,
            'totalRows' => (int) $totals->rows_count,
            'tabs' => self::TABS,
        ]);
    }

    /**
     * CSV of the whole current matrix and switch.
     */
    public function exportMultiple(Request $request): StreamedResponse
    {
        if (app()->bound('debugbar')) {
            app('debugbar')->disable();
        }
        DB::disableQueryLog();

        [$matrix, $all] = $this->multipleInput($request);
        [$cte, $bindings] = $this->multipleCte($matrix, $all);
        $filename = 'lowest_pnec_multiple_matrix'.$matrix.($all ? '_all' : '_active').'_'.now()->format('Ymd').'.csv';

        $exportDownload = ExportDownload::create([
            'user_id' => Auth::id(),
            'filename' => $filename,
            'format' => 'csv',
            'ip_address' => $request->ip(),
            'user_agent' => $request->userAgent(),
            'database_key' => 'ecotox.pnec',
            'status' => 'processing',
            'started_at' => now(),
        ]);
        $startedAt = microtime(true);

        return response()->streamDownload(function () use ($cte, $bindings, $exportDownload, $startedAt): void {
            try {
                $handle = fopen('php://output', 'w');
                $bytes = (int) fputcsv($handle, self::HEADERS);
                $rows = 0;

                foreach (DB::cursor($cte.$this->multipleSelect().' ORDER BY m.sus_id, m.norman_pnec_id', $bindings) as $row) {
                    $bytes += (int) fputcsv($handle, [
                        $row->lowest_id, $row->norman_pnec_id, $row->dataset_id, self::ns($row->sus_id),
                        self::ns($row->sus_id_origin), $row->substance_name, $row->lowest_pnec_type,
                        $row->lowest_institution, $row->lowest_derivation_method, $row->lowest_af,
                        $row->lowest_year === null ? '' : date('d.m.Y', strtotime($row->lowest_year)), $row->editor_name,
                        EcotoxNumberFormat::csv($row->lowest_pnec_value), $row->votes, $row->is_active ? 'yes' : 'no',
                    ]);
                    $rows++;
                }

                fclose($handle);
                $this->completeExport($exportDownload, $rows, $bytes, $startedAt);
            } catch (\Throwable $e) {
                $exportDownload->update([
                    'status' => 'failed',
                    'message' => mb_substr($e->getMessage(), 0, 1000),
                    'completed_at' => now(),
                ]);

                throw $e;
            }
        }, $filename, ['Content-Type' => 'text/csv']);
    }

    /**
     * Makes the row the active Lowest PNEC of its substance and matrix.
     */
    public function setActive(Request $request, LowestPnecVoteService $service, int $lowestId): RedirectResponse
    {
        $result = $service->setActive($request->user(), $lowestId);
        $row = DB::table('ecotox_lowestpnec_main')->where('lowest_id', $lowestId)->first(['norman_pnec_id', 'der_id', 'lowesta_id', 'sus_id']);
        $label = $row->norman_pnec_id ?: ($row->der_id ?: $row->lowesta_id);

        $message = $result['changed']
            ? 'Lowest PNEC '.$label.' of '.self::ns($row->sus_id).' is now active.'
            : 'Lowest PNEC '.$label.' of '.self::ns($row->sus_id).' was already the active one.';

        return redirect()->back()->with('success', $message);
    }

    /**
     * List of lowest PNEC - summary: substances with more than one row.
     */
    public function summary(EcotoxAdminPageRequest $request): View
    {
        $grouped = DB::table('ecotox_lowestpnec_main')
            ->whereNull('deleted_at')
            ->whereNotNull('sus_id')
            ->groupBy('sus_id')
            ->havingRaw('COUNT(*) > 1')
            ->selectRaw('sus_id, COUNT(*) AS items, MIN(substance_id) AS substance_id');

        $rows = DB::query()->fromSub($grouped, 'g')
            ->leftJoin('susdat_substances as s', 's.id', '=', 'g.substance_id')
            ->orderByDesc('g.items')
            ->orderBy('g.sus_id')
            ->select('g.sus_id', 'g.items', 'g.substance_id', 's.name')
            ->paginate(self::SUMMARY_PER_PAGE)
            ->withQueryString();

        return view('ecotox.admin.summary', ['rows' => $rows]);
    }

    /**
     * Settings page of the vote totals recalculation.
     */
    public function verified(): View
    {
        return view('ecotox.admin.verified');
    }

    /**
     * Recalculates the stored vote totals of the active Lowest PNEC rows.
     */
    public function recalculate(Request $request, LowestPnecVoteService $service): RedirectResponse
    {
        $result = $service->recalculateVoteTotals($request->user());

        return redirect()->route('ecotox.admin.verified')
            ->with('success', 'Vote totals recalculated: '.$result['checked'].' active rows checked, '.$result['changed'].' changed.')
            ->with('recalculated_examples', $result['examples']);
    }

    /**
     * @return array{0: int, 1: bool} matrix 1-13 and the "all rows" switch
     */
    private function multipleInput(Request $request): array
    {
        $matrix = (int) $request->query('matrix', '1');

        return [array_key_exists($matrix, self::MATRICES) ? $matrix : 1, (string) $request->query('q', '0') === '1'];
    }

    /**
     * The groups (substance, PNEC id) of the matrix with votes, only substances with two or more groups.
     *
     * @return array{0: string, 1: list<string>}
     */
    private function multipleCte(int $matrix, bool $all): array
    {
        $cte = 'WITH v AS (
                SELECT norman_pnec_id, SUM(key_value) AS votes FROM ecotox_vote_lowest
                WHERE deleted_at IS NULL AND norman_pnec_id IS NOT NULL GROUP BY norman_pnec_id
            ), g AS (
                SELECT l.sus_id, l.norman_pnec_id,
                    COALESCE(MAX(l.lowest_id) FILTER (WHERE l.lowest_active = 1), MAX(l.lowest_id)) AS lowest_id,
                    BOOL_OR(l.lowest_active = 1) AS is_active, MAX(v.votes) AS votes
                FROM ecotox_lowestpnec_main l
                JOIN v ON v.norman_pnec_id = l.norman_pnec_id
                WHERE l.deleted_at IS NULL AND l.lowest_matrix = ?'.($all ? '' : ' AND l.lowest_active = 1').'
                GROUP BY l.sus_id, l.norman_pnec_id
            ), m AS (
                SELECT g.*, COUNT(*) OVER (PARTITION BY g.sus_id) AS n, COUNT(*) FILTER (WHERE g.is_active) OVER (PARTITION BY g.sus_id) AS active_groups FROM g
            ) ';

        return [$cte, [(string) $matrix]];
    }

    private function multipleSelect(): string
    {
        return 'SELECT m.sus_id, m.norman_pnec_id, m.lowest_id, m.is_active, m.active_groups, m.votes, l.substance_id, l.sus_id_origin,
                l.lowest_pnec_type, l.lowest_institution, l.lowest_derivation_method, l."lowest_AF" AS lowest_af,
                l.lowest_year, l.lowest_pnec_value, s.name AS substance_name, p.norman_dataset_id AS dataset_id,
                TRIM(CONCAT(u.first_name, \' \', u.last_name)) AS editor_name
            FROM m
            JOIN ecotox_lowestpnec_main l ON l.lowest_id = m.lowest_id
            LEFT JOIN susdat_substances s ON s.id = l.substance_id
            LEFT JOIN ecotox_pnec3 p ON p.norman_pnec_id = m.norman_pnec_id
            LEFT JOIN users u ON u.id = l.lowest_editor
            WHERE m.n >= 2';
    }

    /**
     * Marks a registered CSV download as completed.
     */
    private function completeExport(ExportDownload $exportDownload, int $rows, int $bytes, float $startedAt): void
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
}
