<?php

declare(strict_types=1);

namespace App\Http\Controllers\Bioactivity;

use App\Http\Controllers\Controller;
use App\Http\Requests\Bioactivity\BioactivitySearchRequest;
use App\Models\Bioactivity\Bioactivity;
use App\Models\Susdat\Substance;
use App\Services\Bioactivity\BioactivityRecordFormatter;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;
use Illuminate\View\View;
use Spatie\SimpleExcel\SimpleExcelWriter;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class BioactivitySearchController extends Controller
{
    public function __construct(private readonly BioactivityRecordFormatter $formatter) {}

    public function filter(Request $request): View
    {
        $substances = Substance::query()
            ->whereIn('id', Bioactivity::query()->select('substance_id'))
            ->orderBy('name')
            ->get(['id', 'name', 'cas_number']);
        $endpoints = DB::table('list_bioactivity_endpoints')
            ->whereIn('id', Bioactivity::query()->select('endpoint_id'))
            ->orderBy('endpoint_order')->orderBy('name')->get(['id', 'name']);
        $assays = DB::table('list_bioactivity_assay_names')
            ->whereIn('id', Bioactivity::query()->select('assay_name_id'))
            ->orderBy('name')->get(['id', 'name']);
        $otherAssays = Bioactivity::query()->whereNotNull('assay_name_other')
            ->where('assay_name_other', '!=', '')
            ->distinct()->orderBy('assay_name_other')->pluck('assay_name_other');
        $effectTypes = DB::table('list_bioactivity_assay_names')
            ->whereIn('id', Bioactivity::query()->select('assay_name_id'))
            ->where('assay_effect_type', '!=', '')
            ->distinct()->orderBy('assay_effect_type')->pluck('assay_effect_type');
        $adverseEffects = DB::table('list_bioactivity_chemical_adverse_effects')
            ->whereIn('substance_id', Bioactivity::query()->select('substance_id'))
            ->distinct()->orderBy('chemical_adverse_effect_endpoint')->pluck('chemical_adverse_effect_endpoint');

        return view('bioactivity.filter', compact('substances', 'endpoints', 'assays', 'otherAssays', 'effectTypes', 'adverseEffects', 'request'));
    }

    public function search(BioactivitySearchRequest $request): View
    {
        $filters = $request->validated();
        $results = $this->resultsQuery($filters)->orderBy('id')->paginate(50);
        unset($filters['page']);

        return view('bioactivity.results', compact('results', 'filters'));
    }

    public function export(BioactivitySearchRequest $request): BinaryFileResponse
    {
        $filters = $request->validated();
        $directory = storage_path('app/temp');
        File::ensureDirectoryExists($directory);

        $filename = 'bioactivity_search_'.now()->format('Y-m-d_H-i-s').'.xlsx';
        $path = $directory.'/'.Str::uuid().'.xlsx';
        $writer = SimpleExcelWriter::create($path);
        $sections = $this->formatter->sections(new Bioactivity);
        $headers = array_keys(array_merge(...array_values($sections)));
        $writer->addHeader($headers);

        $query = $this->resultsQuery($filters)
            ->with($this->formatter->relations())
            ->lazyById(250);

        foreach ($query as $record) {
            $row = array_merge(...array_values($this->formatter->sections($record)));
            $writer->addRow($row);
        }

        $writer->close();

        return response()->download($path, $filename)->deleteFileAfterSend(true);
    }

    /**
     * @param  array<string, mixed>  $filters
     * @return Builder<Bioactivity>
     */
    private function resultsQuery(array $filters): Builder
    {
        $criteria = [];
        $batch = array_values(array_unique(array_filter(array_map('trim', preg_split('/\r\n|\r|\n/', $filters['batch'] ?? '')), fn (string $value): bool => $value !== '')));

        if ($batch !== []) {
            $criteria[] = function (Builder $query) use ($batch): void {
                $query->whereIn('cas_number', $batch)
                    ->orWhereHas('substance', function (Builder $substances) use ($batch): void {
                        $substances->whereIn('cas_number', $batch)
                            ->orWhereIn('smiles', $batch)
                            ->orWhereIn('stdinchikey', $batch);
                    });
            };
        }

        if (! empty($filters['compounds'])) {
            $criteria[] = fn (Builder $query) => $query->whereIn('substance_id', $filters['compounds']);
        }
        if (! empty($filters['endpoints'])) {
            $criteria[] = fn (Builder $query) => $query->whereIn('endpoint_id', $filters['endpoints']);
        }
        if (! empty($filters['adverse_effects'])) {
            $criteria[] = fn (Builder $query) => $query->whereIn('substance_id', DB::table('list_bioactivity_chemical_adverse_effects')
                ->select('substance_id')->whereIn('chemical_adverse_effect_endpoint', $filters['adverse_effects']));
        }
        if (! empty($filters['effect_types'])) {
            $criteria[] = fn (Builder $query) => $query->whereIn('assay_name_id', DB::table('list_bioactivity_assay_names')
                ->select('id')->whereIn('assay_effect_type', $filters['effect_types']));
        }
        if (! empty($filters['assays'])) {
            $assays = array_map('strval', $filters['assays']);
            $assayIds = array_values(array_filter($assays, fn (string $value): bool => ctype_digit($value)));
            $otherNames = array_map(fn (string $value): string => substr($value, 6), array_filter($assays, fn (string $value): bool => str_starts_with($value, 'other:')));
            $criteria[] = function (Builder $query) use ($assayIds, $otherNames): void {
                if ($assayIds !== []) {
                    $query->whereIn('assay_name_id', $assayIds);
                }
                if ($otherNames !== []) {
                    $query->orWhereIn('assay_name_other', $otherNames);
                }
            };
        }

        $query = Bioactivity::query();
        if ($criteria !== []) {
            $query->where(function (Builder $group) use ($criteria, $filters): void {
                foreach ($criteria as $criterion) {
                    if (($filters['criteria'] ?? 'AND') === 'OR') {
                        $group->orWhere($criterion);
                    } else {
                        $group->where($criterion);
                    }
                }
            });
        }

        return $query;
    }
}
