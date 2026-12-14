<?php

namespace App\Livewire\Empodat;

use App\Models\Backend\QueryLog;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Livewire\Attributes\Locked;
use Livewire\Component;

/**
 * Counts the records matched by a logged EMPODAT search.
 *
 * Every public property is locked: Livewire keeps them in the page, and an unlocked one
 * could be changed by the browser. The SQL text of the search is never a property, so it
 * never leaves the server.
 */
class QueryCounter extends Component
{
    #[Locked]
    public $queryId; // The ID of the query to execute

    #[Locked]
    public $countResult; // The result of the COUNT operation

    #[Locked]
    public $isLoaded = false; // Flag to indicate if the query has been executed

    #[Locked]
    public $count_again = true; // Flag to indicate if the query has been executed

    #[Locked]
    public $empodatsCount;

    #[Locked]
    public $loadingMessage = null;

    public function mount($queryId, $empodatsCount, $count_again)
    {
        $this->queryId = $queryId;
        $this->count_again = $count_again;
        $this->empodatsCount = $empodatsCount;
    }

    public function init()
    {
        // 1. Fetch the QueryLog record
        $q = QueryLog::find($this->queryId);

        // If the record doesn't exist, bail out
        if (! $q) {
            $this->countResult = 'Query not found.';

            return;
        }

        $sqlQuery = $q->query;

        // 2. If user wants to recount
        if ($sqlQuery && $this->count_again) {
            // Reuse an earlier count only when the database total has not changed since it was taken
            $actualCount = $q->total_count === null ? null : QueryLog::where('query_hash', hash('sha256', $sqlQuery))
                ->where('total_count', $q->total_count)
                ->where('actual_count', '>', 0)
                ->whereNotNull('content->countExecutionTime')
                ->latest('id')
                ->value('actual_count');

            // Start measuring time
            $startTime = microtime(true);

            // 2a. If an 'actual_count' is already known, use that
            if ($actualCount) {
                $this->countResult = $actualCount;
                $executionTimeKey = 'loadExecutionTime';
            }
            // 2b. Otherwise, run a fresh COUNT query
            else {
                // Extend execution time and disable memory-consuming features
                set_time_limit(600);
                if (app()->bound('debugbar')) {
                    app('debugbar')->disable();
                }
                DB::disableQueryLog();

                $countQuery = "SELECT COUNT(*) as count FROM ({$sqlQuery}) as subquery";
                try {
                    $this->countResult = DB::transaction(function () use ($countQuery) {
                        DB::statement('SET LOCAL statement_timeout = 300000');

                        return DB::select($countQuery)[0]->count;
                    });
                } catch (QueryException $e) {
                    if (($e->errorInfo[0] ?? $e->getCode()) !== '57014') {
                        throw $e;
                    }

                    $this->countResult = 'Count of records for this search took longer than 5 minutes and was cancelled.';
                    $this->isLoaded = true;

                    return;
                }

                $executionTimeKey = 'countExecutionTime';
            }

            // End time measurement and store it
            $executionTime = microtime(true) - $startTime;

            // Update JSON content
            $content = json_decode($q->content, true);
            $content['count'] = $this->countResult;
            $content[$executionTimeKey] = number_format($executionTime, 2, '.', '').' s';

            // Persist changes
            $q->content = json_encode($content);
            $q->actual_count = $this->countResult;
            $q->save();
        }
        // 3. If *not* recounting, just use the previous actual_count
        else {
            $this->countResult = $q->actual_count ?? 'Count of records for this search has failed.';
        }

        // 4. Indicate data has been loaded
        $this->isLoaded = true;
    }

    public function render()
    {
        return view('livewire.empodat.query-counter', [
            'countResult' => $this->countResult,
            'isLoaded' => $this->isLoaded,
            'queryId' => $this->queryId,
            'loadingMessage' => $this->loadingMessage,
            'empodatsCount' => $this->empodatsCount,
        ]);
    }
}
