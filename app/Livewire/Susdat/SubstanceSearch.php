<?php

declare(strict_types=1);

namespace App\Livewire\Susdat;

use App\Models\Susdat\Substance;
use Illuminate\Contracts\View\View;
use Illuminate\Database\QueryException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Livewire\Component;

class SubstanceSearch extends Component
{
    private const MIN_CHARS = 3;

    private const MAX_CHARS = 255;

    private const LIMIT = 50;

    private const STATEMENT_TIMEOUT_MS = 5000;

    private const SEARCH_TYPES = ['name', 'cas_number', 'stdinchikey', 'code'];

    public string $search = '';

    public string $searchType = 'name';

    /**
     * Refuses tampered values (wrong type, unknown search type) with a 400 before they are set.
     */
    public function updating(string $property, mixed $value): void
    {
        $valid = match ($property) {
            'search' => is_string($value),
            'searchType' => is_string($value) && in_array($value, self::SEARCH_TYPES, true),
            default => false,
        };

        abort_unless($valid, 400);
    }

    public function render(): View
    {
        $results = collect();
        $resultsAvailable = false;

        $startsWithMode = str_ends_with($this->search, '%');
        $searchTerm = $startsWithMode ? substr($this->search, 0, -1) : $this->search;

        if ($this->isSearchable($searchTerm)) {
            $resultsAvailable = true;
            $results = $this->find($searchTerm, $startsWithMode);
        }

        return view('livewire.susdat.substance-search', [
            'results' => $results,
            'resultsAvailable' => $resultsAvailable,
            'searchType' => $this->searchType,
        ]);
    }

    /**
     * A term is searchable when it is valid UTF-8 without NUL, longer than two and at most 255 characters.
     */
    private function isSearchable(string $term): bool
    {
        if (! in_array($this->searchType, self::SEARCH_TYPES, true)) {
            return false;
        }

        if (! mb_check_encoding($term, 'UTF-8') || str_contains($term, "\0")) {
            return false;
        }

        $length = mb_strlen($term);

        return $length >= self::MIN_CHARS && $length <= self::MAX_CHARS;
    }

    /**
     * @return Collection<int, Substance>
     */
    private function find(string $term, bool $startsWithMode): Collection
    {
        if ($this->searchType === 'code' && strtoupper(substr($term, 0, 2)) === 'NS') {
            $term = substr($term, 2);
        }

        $escaped = $this->escapeLike($term);
        $pattern = match (true) {
            $this->searchType === 'stdinchikey' => $escaped,
            $startsWithMode => $escaped.'%',
            default => '%'.$escaped.'%',
        };

        try {
            return DB::transaction(function () use ($pattern): Collection {
                DB::statement('SET LOCAL statement_timeout = '.self::STATEMENT_TIMEOUT_MS);

                return Substance::query()
                    ->whereRaw($this->searchType.'::text ILIKE ?', [$pattern])
                    ->orderBy('id')
                    ->limit(self::LIMIT)
                    ->get();
            });
        } catch (QueryException $e) {
            report($e);

            return collect();
        }
    }

    /**
     * Escapes the LIKE wildcards so the user's text is matched literally.
     */
    private function escapeLike(string $value): string
    {
        return str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $value);
    }
}
