<?php

namespace App\Http\Controllers\Ecotox;

use App\Http\Controllers\Controller;
use App\Models\Backend\QueryLog;
use App\Models\DatabaseEntity;
use App\Models\Ecotox\EcotoxFinal;
use App\Models\Ecotox\EcotoxHarmonised;
use App\Models\Susdat\Substance;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class EcotoxCREDEvaluationController extends Controller
{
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

    public function search(Request $request)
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
            session()->flash('info', 'Please select at least one substance to search.');

            return redirect()->route('ecotox.credevaluation.search.filter');
        }

        $main_request = $request->all();

        $database_key = 'ecotox.ecotox';
        $resultsObjectsCount = DatabaseEntity::where('code', $database_key)->first()->number_of_records ?? 0;

        if (! $request->has('page')) {
            $now = now();
            $bindings = $resultsObjects->getBindings();
            $sql = vsprintf(str_replace('?', "'%s'", $resultsObjects->toSql()), $bindings);

            $actual_count = QueryLog::where('query_hash', hash('sha256', $sql))
                ->where('total_count', $resultsObjectsCount)
                ->value('actual_count');

            try {
                QueryLog::insert([
                    'content' => json_encode(['request' => $main_request, 'bindings' => $bindings]),
                    'query' => $sql,
                    'user_id' => Auth::check() ? Auth::id() : null,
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
        }

        $resultsObjects = $resultsObjects->get();

        $references = EcotoxHarmonised::query()
            ->whereIn('ecotox_id', $resultsObjects->pluck('ecotox_id')->filter()->unique()->all())
            ->get(['ecotox_id', 'authors', 'year_publication', 'study_title', 'bibliographic_source'])
            ->keyBy('ecotox_id');

        $resultsObjects->each(function (EcotoxFinal $record): void {
            $record->effect_value_formatted = $this->formatEffectValue($record->concentration_value);
        });

        return view('ecotox.credevaluation.index', [
            'resultsObjects' => $resultsObjects,
            'references' => $references,
            'resultsObjectsCount' => $resultsObjectsCount,
            'query_log_id' => QueryLog::orderBy('id', 'desc')->first()->id ?? 0,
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

    private function formatEffectValue(mixed $value): string
    {
        if ($value === null || $value === '' || ! is_numeric($value)) {
            return '';
        }

        $number = (float) $value;
        $abs = abs($number);

        if ($abs >= 100) {
            $decimals = 0;
        } elseif ($abs >= 10) {
            $decimals = 1;
        } elseif ($abs >= 0.1) {
            $decimals = 2;
        } elseif ($abs >= 0.01) {
            $decimals = 3;
        } elseif ($abs >= 1e-12) {
            $decimals = (int) ceil(-log10($abs) - 1e-9) + 1;
            $decimals = min(13, max(4, $decimals));
        } else {
            $text = rtrim(rtrim(sprintf('%.20F', $number), '0'), '.');

            return $text === '' || $text === '-' ? '0' : $text;
        }

        $text = number_format(round($number, $decimals), $decimals, '.', ' ');
        if ($decimals > 0) {
            $text = rtrim(rtrim($text, '0'), '.');
        }

        return $text === '-0' ? '0' : $text;
    }
}
