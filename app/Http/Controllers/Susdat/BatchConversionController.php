<?php

namespace App\Http\Controllers\Susdat;

use App\Http\Controllers\Controller;
use App\Models\Susdat\Substance;
use App\Services\Backend\DirectDownloadRecorder;
use App\Support\SpreadsheetCell;
use Illuminate\Database\QueryException;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Spatie\SimpleExcel\SimpleExcelWriter;

class BatchConversionController extends Controller
{
    private const MAX_IDENTIFIERS = 1000;

    private const MAX_PARTIAL_MATCHES = 50;

    private const MAX_TOTAL_RESULT_ROWS = 5000;

    private const MAX_NAME_LENGTH = 2000;

    private const QUERY_TIMEOUT_MS = 5000;

    private const REQUEST_TIME_BUDGET_SECONDS = 20;

    private const NOT_SEARCHED_RESULT_LIMIT = 'not searched: result limit reached';

    private const NOT_SEARCHED_TIME_LIMIT = 'not searched: time limit reached';

    private const NAME_COLUMNS = ['name', 'name_dashboard', 'name_chemspider', 'name_iupac'];

    /**
     * Show the batch conversion form
     */
    public function index()
    {
        return view('susdat.batch.index');
    }

    /**
     * Process the batch conversion
     */
    public function convert(Request $request)
    {
        $request->validate([
            'identifiers' => 'required|string|max:10000',
            'input_type' => 'required|in:cas_no,substance_name,std_inchikey,susdat_id',
            'exact_match' => 'boolean',
        ]);

        $identifiers = array_filter(
            array_map('trim', explode("\n", $request->identifiers)),
            function ($value) {
                return ! empty($value);
            }
        );

        if (count($identifiers) > self::MAX_IDENTIFIERS) {
            return back()
                ->withInput()
                ->withErrors(['identifiers' => 'Please submit at most '.self::MAX_IDENTIFIERS.' identifiers at a time.']);
        }

        $inputType = $request->input_type;
        $exactMatch = $request->boolean('exact_match');
        $startedAt = microtime(true);
        // SUSID lookups are always exact, whatever the checkbox says
        $lookupExact = $exactMatch || $inputType === 'susdat_id';
        $results = [];
        $notice = null;

        // Normalise every line first; lines failing the format check are "not found" without any query
        $normalised = [];
        foreach ($identifiers as $lineKey => $identifier) {
            $normalised[$lineKey] = $this->normaliseIdentifier($identifier, $inputType, $lookupExact);
        }

        $exactMatches = null;
        $exactFailed = false;
        if ($lookupExact) {
            $values = array_values(array_unique(array_filter($normalised, fn ($value) => $value !== null)));
            if ($values !== []) {
                try {
                    $exactMatches = $this->findExactMatches($values, $inputType);
                } catch (QueryException $e) {
                    report($e);
                    $exactFailed = true;
                }
            }
        }

        $stopReason = null;
        $stopLine = null;

        foreach ($identifiers as $lineKey => $identifier) {
            if ($stopReason !== null) {
                $results[] = $this->notSearchedRow($identifier, $stopReason === 'rows' ? self::NOT_SEARCHED_RESULT_LIMIT : self::NOT_SEARCHED_TIME_LIMIT);

                continue;
            }

            if (count($results) >= self::MAX_TOTAL_RESULT_ROWS) {
                $stopReason = 'rows';
                $stopLine = $lineKey + 1;
                $results[] = $this->notSearchedRow($identifier, self::NOT_SEARCHED_RESULT_LIMIT);

                continue;
            }

            $value = $normalised[$lineKey];
            $substances = collect();

            if ($value === null) {
                // failed the format check: not found, no query
            } elseif ($lookupExact) {
                if ($exactFailed) {
                    $results[] = $this->notSearchedRow($identifier, self::NOT_SEARCHED_TIME_LIMIT);

                    continue;
                }
                $substances = collect($exactMatches[$value] ?? []);
            } else {
                if (microtime(true) - $startedAt > self::REQUEST_TIME_BUDGET_SECONDS) {
                    $stopReason = 'time';
                    $stopLine = $lineKey + 1;
                    $results[] = $this->notSearchedRow($identifier, self::NOT_SEARCHED_TIME_LIMIT);

                    continue;
                }
                try {
                    $substances = $this->findPartialMatches($value, $inputType);
                } catch (QueryException $e) {
                    report($e);
                    $results[] = $this->notSearchedRow($identifier, self::NOT_SEARCHED_TIME_LIMIT);

                    continue;
                }
            }

            if ($substances->count() > 0) {
                foreach ($substances as $substance) {
                    $results[] = [
                        'input' => $identifier,
                        'susdat_id' => $substance->code,
                        'substance_id' => $substance->id,
                        'substance_name' => $substance->name,
                        'cas_no' => $substance->cas_number,
                        'std_inchikey' => $substance->stdinchikey,
                        'found' => true,
                        'note' => null,
                    ];
                }
            } else {
                $results[] = [
                    'input' => $identifier,
                    'susdat_id' => null,
                    'substance_name' => null,
                    'cas_no' => null,
                    'std_inchikey' => null,
                    'found' => false,
                    'note' => null,
                ];
            }
        }

        if ($stopReason === 'rows') {
            $notice = 'Result limit of '.number_format(self::MAX_TOTAL_RESULT_ROWS, 0, '.', ' ').' rows reached; lines from '.$stopLine.' on were not searched. Use exact match or split the list.';
        } elseif ($stopReason === 'time') {
            $notice = 'Time limit reached; lines from '.$stopLine.' on were not searched. Use exact match or split the list.';
        }

        // Store form data in session for update functionality
        session([
            'batch_conversion_data' => [
                'identifiers' => $request->identifiers,
                'input_type' => $inputType,
                'exact_match' => $exactMatch,
            ],
            'batch_conversion_results' => $results,
            'batch_conversion_input_type' => $inputType,
            'batch_conversion_exact_match' => $exactMatch,
        ]);

        // Sort results by code (susdat_id)
        usort($results, function ($a, $b) {
            // Handle null values (not found substances)
            if ($a['susdat_id'] === null && $b['susdat_id'] === null) {
                return 0;
            }
            if ($a['susdat_id'] === null) {
                return 1;
            }
            if ($b['susdat_id'] === null) {
                return -1;
            }

            return strcmp($a['susdat_id'], $b['susdat_id']);
        });

        return view('susdat.batch.results', compact('results', 'inputType', 'exactMatch', 'notice'));
    }

    /**
     * Show the batch conversion form with pre-filled data from previous conversion
     */
    public function update()
    {
        $formData = session('batch_conversion_data', []);

        return view('susdat.batch.index', compact('formData'));
    }

    /**
     * Download results as CSV file
     */
    public function downloadCsv(Request $request, DirectDownloadRecorder $downloads)
    {
        $results = session('batch_conversion_results', []);

        if (empty($results)) {
            return redirect()->back()->with('error', 'No results available for download.');
        }

        $filename = 'batch_conversion_results_'.date('Y-m-d_H-i-s').'.csv';
        $downloads->record('susdat', $filename, 'csv', count($results), 'SUSDAT batch conversion');

        return response()->streamDownload(function () use ($results) {
            $output = fopen('php://output', 'w');

            // Add header row with input identifier as first column
            fputcsv($output, [
                'Input Identifier',
                'SUSDAT ID',
                'Substance Name',
                'CAS No.',
                'StdInChIKey',
            ]);

            // Add data rows with input identifier as first column
            foreach ($results as $result) {
                if ($result['found']) {
                    fputcsv($output, SpreadsheetCell::row([
                        $result['input'],
                        'NS'.$result['susdat_id'],
                        $result['substance_name'] ?? '-',
                        $result['cas_no'] ?? '-',
                        $result['std_inchikey'] ?? '-',
                    ]));
                } elseif (! empty($result['note'])) {
                    fputcsv($output, SpreadsheetCell::row([
                        $result['input'],
                        '-',
                        $result['note'],
                        '-',
                        '-',
                    ]));
                }
            }

            fclose($output);
        }, $filename, [
            'Content-Type' => 'text/csv',
        ]);
    }

    /**
     * Download results as XLSX file
     */
    public function downloadXlsx(Request $request, DirectDownloadRecorder $downloads)
    {
        $results = session('batch_conversion_results', []);

        if (empty($results)) {
            return redirect()->back()->with('error', 'No results available for download.');
        }

        $filename = 'batch_conversion_results_'.date('Y-m-d_H-i-s').'.xlsx';
        $tempPath = storage_path('app/temp/'.$filename);

        // Ensure temp directory exists
        if (! file_exists(storage_path('app/temp'))) {
            mkdir(storage_path('app/temp'), 0755, true);
        }

        // Prepare data for export
        $exportData = [];
        foreach ($results as $result) {
            if ($result['found']) {
                $exportData[] = [
                    'Input Identifier' => $result['input'],
                    'SUSDAT ID' => 'NS'.$result['susdat_id'],
                    'Substance Name' => $result['substance_name'] ?? '-',
                    'CAS No.' => $result['cas_no'] ?? '-',
                    'StdInChIKey' => $result['std_inchikey'] ?? '-',
                ];
            } elseif (! empty($result['note'])) {
                $exportData[] = [
                    'Input Identifier' => $result['input'],
                    'SUSDAT ID' => '-',
                    'Substance Name' => $result['note'],
                    'CAS No.' => '-',
                    'StdInChIKey' => '-',
                ];
            }
        }

        $downloads->record('susdat', $filename, 'xlsx', count($exportData), 'SUSDAT batch conversion');

        // Create XLSX file
        $writer = SimpleExcelWriter::create($tempPath);
        $writer->addRows(SpreadsheetCell::rows($exportData));
        $writer->close();

        return response()->download($tempPath, $filename)->deleteFileAfterSend(true);
    }

    /**
     * Build a result row for a line that was not searched (limit reached).
     *
     * @return array<string, mixed>
     */
    private function notSearchedRow(string $identifier, string $note): array
    {
        return [
            'input' => $identifier,
            'susdat_id' => null,
            'substance_name' => null,
            'cas_no' => null,
            'std_inchikey' => null,
            'found' => false,
            'note' => $note,
        ];
    }

    /**
     * Check and normalise one input line; null means the line cannot match anything (no query is run).
     * For exact mode the value is uppercased, for SUSID it is the zero-padded code.
     */
    private function normaliseIdentifier(string $identifier, string $inputType, bool $exactMatch): ?string
    {
        $value = trim($identifier);

        switch ($inputType) {
            case 'cas_no':
                if ($exactMatch) {
                    return preg_match('/^\d{2,7}-\d{2}-\d$/', $value) === 1 ? $value : null;
                }

                return preg_match('/^[\d-]{3,12}$/', $value) === 1 ? $value : null;

            case 'std_inchikey':
                $value = strtoupper($value);
                if ($exactMatch) {
                    return preg_match('/^[A-Z]{14}-[A-Z]{10}-[A-Z]$/', $value) === 1 ? $value : null;
                }

                return preg_match('/^[A-Z-]{3,27}$/', $value) === 1 ? $value : null;

            case 'substance_name':
                if (! mb_check_encoding($value, 'UTF-8')) {
                    return null;
                }
                $value = trim((string) preg_replace('/[\x00-\x1F\x7F]/u', '', $value));
                $length = mb_strlen($value);
                if ($length > self::MAX_NAME_LENGTH || $length < ($exactMatch ? 1 : 3)) {
                    return null;
                }

                return $exactMatch ? mb_strtoupper($value) : $value;

            case 'susdat_id':
                if (preg_match('/^(?:NS)?(\d+)$/i', $value, $matches) !== 1) {
                    return null;
                }
                $digits = ltrim($matches[1], '0');
                if (strlen($digits) > 8) {
                    return null;
                }

                return str_pad($digits, 8, '0', STR_PAD_LEFT);

            default:
                return null;
        }
    }

    /**
     * Run one combined exact-match query for all checked values and group the rows by normalised value.
     *
     * @param  array<int, string>  $values
     * @return array<string, array<int, Substance>>
     *
     * @throws QueryException
     */
    private function findExactMatches(array $values, string $inputType): array
    {
        $nameColumns = self::NAME_COLUMNS;
        $columns = ['id', 'code', 'name', 'cas_number', 'stdinchikey'];

        $rows = $this->runLimited(function () use ($values, $inputType, $nameColumns, $columns): Collection {
            $query = Substance::query();

            switch ($inputType) {
                case 'cas_no':
                    $query->select($columns)->whereIn(DB::raw('upper(btrim(cas_number))'), $values);
                    break;
                case 'std_inchikey':
                    $query->select($columns)->whereIn(DB::raw('upper(btrim(stdinchikey))'), $values);
                    break;
                case 'susdat_id':
                    $query->select($columns)->whereIn('code', $values);
                    break;
                default:
                    $query->select(array_values(array_unique(array_merge($columns, $nameColumns))))
                        ->where(function ($q) use ($values, $nameColumns): void {
                            foreach ($nameColumns as $column) {
                                $q->orWhereIn(DB::raw('upper(btrim('.$column.'))'), $values);
                            }
                        });
            }

            return $query->orderBy('id')->get();
        });

        $grouped = [];
        foreach ($rows as $row) {
            $keys = match ($inputType) {
                'cas_no' => [$this->upperTrim($row->cas_number)],
                'std_inchikey' => [$this->upperTrim($row->stdinchikey)],
                'susdat_id' => [(string) $row->code],
                default => array_map(fn (string $column) => $this->upperTrim($row->{$column}), $nameColumns),
            };
            foreach (array_unique($keys) as $key) {
                if ($key !== '' && in_array($key, $values, true)) {
                    $grouped[$key][] = $row;
                }
            }
        }

        return $grouped;
    }

    private function upperTrim(?string $value): string
    {
        return mb_strtoupper(trim((string) $value, ' '));
    }

    /**
     * One partial-match query (ILIKE, limited) for a single checked value.
     *
     * @throws QueryException
     */
    private function findPartialMatches(string $value, string $inputType): Collection
    {
        $partial = '%'.$this->escapeLike($value).'%';
        $columns = ['id', 'code', 'name', 'cas_number', 'stdinchikey'];

        return $this->runLimited(function () use ($partial, $inputType, $columns): Collection {
            $query = Substance::query()->select($columns);

            switch ($inputType) {
                case 'cas_no':
                    $query->where('cas_number', 'ILIKE', $partial);
                    break;
                case 'std_inchikey':
                    $query->where('stdinchikey', 'ILIKE', $partial);
                    break;
                case 'substance_name':
                    $query->where(function ($q) use ($partial): void {
                        foreach (self::NAME_COLUMNS as $column) {
                            $q->orWhere($column, 'ILIKE', $partial);
                        }
                    });
                    break;
                default:
                    return collect();
            }

            return $query->limit(self::MAX_PARTIAL_MATCHES)->get();
        });
    }

    /**
     * Run a query inside a transaction with a statement timeout.
     *
     * @param  callable(): Collection  $callback
     *
     * @throws QueryException
     */
    private function runLimited(callable $callback): Collection
    {
        return DB::transaction(function () use ($callback): Collection {
            DB::statement('SET LOCAL statement_timeout = '.self::QUERY_TIMEOUT_MS);

            return $callback();
        });
    }

    /**
     * Escape the LIKE wildcards (backslash, percent, underscore) so user input matches literally
     * (backslash is the default ESCAPE character in PostgreSQL).
     */
    private function escapeLike(string $value): string
    {
        return addcslashes($value, '\\%_');
    }
}
