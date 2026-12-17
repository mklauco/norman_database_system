<?php

namespace App\Http\Controllers\Ecotox;

use App\Http\Controllers\Controller;
use App\Http\Requests\Ecotox\EcotoxSubstanceSearchRequest;
use App\Models\Backend\QueryLog;
use App\Models\DatabaseEntity;
use App\Models\Ecotox\EcotoxFinal;
use App\Models\Ecotox\EcotoxHarmonised;
use App\Models\Susdat\Substance;
use App\Support\EcotoxNumberFormat;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class EcotoxCREDEvaluationController extends Controller
{
    /**
     * The most records one CRED search page lists (the page has no paging).
     */
    private const MAX_ROWS = 10000;

    /**
     * Display a listing of the resource.
     */
    public function index()
    {
        return redirect()->route('ecotox.credevaluation.home.index');
    }

    public function filter(Request $request)
    {
        return view('ecotox.credevaluation.filter', [
            'request' => $request,
        ]);
    }

    public function search(EcotoxSubstanceSearchRequest $request)
    {
        $searchParameters = [];

        $resultsObjects = EcotoxFinal::query()
            ->select([
                'ecotox_id', 'matrix_habitat', 'taxonomic_group', 'scientific_name', 'endpoint', 'duration',
                'effect_measurement', 'test_type', 'exposure_regime', 'ph', 'test_item', 'purity',
                'concentration_qualifier', 'concentration_value', 'measured_or_nominal', 'reliability_study',
                'existing_rational_reliability', 'reliability_score', 'institution_study', 'reference_id',
                'acute_or_chronic', 'use_study', 'color_tx', 'cred', 'substance_id',
            ])
            ->whereIn('use_study', ['y', 'Y', 'yes', 'YES', 'Yes'])
            ->orderBy('ecotox_id', 'asc');

        if (! empty($request->input('substances'))) {
            $substances = $request->input('substances');
            if (is_string($substances)) {
                $substances = json_decode($substances, true);
            }
            if (! is_array($substances)) {
                $substances = [$substances];
            }
            $resultsObjects = $resultsObjects->whereIn('substance_id', $substances);
            $searchParameters['substances'] = Substance::whereIn('id', $substances)->pluck('name');
        } else {
            $request->merge(['substances' => []]);
            return redirect()->route('ecotox.credevaluation.search.filter')->withErrors(['substances' => EcotoxSubstanceSearchRequest::MESSAGE]);
        }

        $main_request = $request->all();

        $database_key = 'ecotox.ecotox';
        $resultsObjectsCount = DatabaseEntity::where('code', $database_key)->first()->number_of_records ?? 0;

        $queryLogId = null;
        if (! $request->has('page')) {
            $now = now();
            $bindings = $resultsObjects->getBindings();
            $sql = QueryLog::sqlWithBindings($resultsObjects);

            $actual_count = QueryLog::where('query_hash', hash('sha256', $sql))
                ->where('total_count', $resultsObjectsCount)
                ->value('actual_count');

            try {
                $queryLogId = QueryLog::insertGetId([
                    'content' => json_encode(['request' => $main_request, 'bindings' => $bindings]),
                    'query' => $sql,
                    'user_id' => Auth::check() ? Auth::id() : null,
                    ...QueryLog::visitorColumns(),
                    'total_count' => $resultsObjectsCount,
                    'actual_count' => is_null($actual_count) ? $resultsObjects->count() : $actual_count,
                    'database_key' => $database_key,
                    'query_hash' => hash('sha256', $sql),
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);
            } catch (\Exception $e) {
                if (Auth::check()) {
                    session()->flash('error', 'An error occurred while processing your request.');
                }
            }
        } else {
            $queryLogId = $this->ownQueryLogId($request, 'ecotox.ecotox');
        }

        $resultsObjects = $resultsObjects->limit(self::MAX_ROWS + 1)->get();

        if ($resultsObjects->count() > self::MAX_ROWS) {
            $resultsObjects = $resultsObjects->take(self::MAX_ROWS)->values();
            session()->now('info', sprintf('Only the first %s records are shown. Narrow your search by selecting fewer substances.', number_format(self::MAX_ROWS, 0, '.', ' ')));
        }

        $references = EcotoxHarmonised::query()
            ->whereIn('ecotox_id', $resultsObjects->pluck('ecotox_id')->filter()->unique()->all())
            ->get(['ecotox_id', 'authors', 'year_publication', 'study_title', 'bibliographic_source'])
            ->keyBy('ecotox_id');

        $resultsObjects->each(function (EcotoxFinal $record): void {
            $record->effect_value_formatted = EcotoxNumberFormat::legacyRound($record->concentration_value);
        });

        return view('ecotox.credevaluation.index', [
            'resultsObjects' => $resultsObjects,
            'references' => $references,
            'resultsObjectsCount' => $resultsObjectsCount,
            'query_log_id' => $queryLogId,
            'request' => $request,
            'searchParameters' => $searchParameters,
        ], $main_request);
    }

    public function countAll()
    {
        DatabaseEntity::where('code', 'ecotox.ecotox')->update([
            'last_update' => EcotoxFinal::max('updated_at'),
            'number_of_records' => EcotoxFinal::count(),
        ]);
        session()->flash('success', 'Database counts updated successfully');

        return redirect()->back();
    }

    public function showForm(string $recordId, Request $request)
    {
        $record = EcotoxFinal::where('ecotox_id', $recordId)->first();
        abort_if($record === null, 404);

        return view('ecotox.credevaluation.cred-form', [
            'record' => $record,
            'returnUrl' => $this->safeReturnUrl($request->query('returnUrl')),
        ]);
    }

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
