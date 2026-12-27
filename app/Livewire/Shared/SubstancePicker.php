<?php

declare(strict_types=1);

namespace App\Livewire\Shared;

use App\Models\Susdat\Substance;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Database\QueryException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Livewire\Attributes\Locked;
use Livewire\Component;

class SubstancePicker extends Component
{
    private const INLINE_LIMIT = 30;

    private const DIALOG_PER_PAGE = 50;

    private const MIN_CHARS = 3;

    private const MAX_CHARS = 255;

    private const MAX_SELECTED = 500;

    private const BATCH_MAX = 200;

    private const BATCH_MAX_CHARS = 10000;

    private const BATCH_LISTED = 10;

    private const STATEMENT_TIMEOUT_MS = 5000;

    private const SCOPES = ['all', 'ecotox', 'pnec', 'quality', 'hazards'];

    private const SEARCH_TYPES = ['any', 'cas_number', 'name', 'stdinchikey', 'code'];

    public bool $multiple = true;

    #[Locked]
    public string $scope = 'all';

    public ?string $search = '';

    public string $searchType = 'any';

    /** @var array<int, int> */
    #[Locked]
    public array $selectedIds = [];

    public bool $dialogOpen = false;

    /** @var array<int, int> */
    #[Locked]
    public array $tempIds = [];

    public int $dialogPage = 1;

    public string $dialogSort = 'name';

    public string $dialogDir = 'asc';

    #[Locked]
    public bool $experimentalFilter = false;

    public bool $experimentalOnly = false;

    #[Locked]
    public bool $batchInput = false;

    public ?string $batchText = '';

    /** @var array<string, mixed> */
    #[Locked]
    public array $batchFeedback = [];

    public function mount(bool $multiple = true, string $scope = 'all', mixed $existingSubstances = [], bool $experimentalFilter = false, bool $batchInput = false): void
    {
        $this->multiple = $multiple;
        $this->experimentalFilter = $experimentalFilter;
        $this->scope = in_array($scope, self::SCOPES, true) ? $scope : 'all';
        $this->batchInput = $batchInput && $multiple && $this->scope === 'all';

        $ids = $this->normaliseIds($existingSubstances);

        if ($ids === []) {
            return;
        }

        $found = Substance::query()->canonicalOnly()->whereIn('id', $ids)->pluck('id')->map(fn ($id): int => (int) $id)->all();
        $ordered = array_values(array_filter($ids, fn (int $id): bool => in_array($id, $found, true)));

        $this->selectedIds = $this->multiple ? $ordered : array_slice($ordered, 0, 1);
    }

    /**
     * Accepts null, an array, a scalar id or a JSON encoded array.
     *
     * @return array<int, int>
     */
    private function normaliseIds(mixed $value): array
    {
        if (is_string($value)) {
            $trimmed = trim($value);
            if (str_starts_with($trimmed, '[')) {
                $decoded = json_decode($trimmed, true);
                $value = is_array($decoded) ? $decoded : [];
            } else {
                $value = $trimmed === '' ? [] : [$trimmed];
            }
        }

        if (is_int($value)) {
            $value = [$value];
        }

        if (! is_array($value)) {
            return [];
        }

        $ids = [];
        foreach ($value as $item) {
            if (is_scalar($item) && is_numeric($item) && (int) $item > 0 && (string) (int) $item === trim((string) $item)) {
                $ids[] = (int) $item;
            }
        }

        $ids = array_values(array_unique($ids));

        return $this->multiple ? $ids : array_slice($ids, 0, 1);
    }

    public function updating(string $property, mixed $value): void
    {
        $valid = match ($property) {
            'search', 'batchText' => $value === null || is_string($value),
            'searchType' => is_string($value),
            'experimentalOnly' => is_bool($value),
            default => true,
        };

        abort_unless($valid, 400);
    }

    /**
     * Validates a client supplied id: a positive whole number, as int or digit string.
     */
    private function validId(mixed $id): int
    {
        $valid = is_int($id)
            ? $id > 0
            : (is_string($id) && ctype_digit($id) && strlen($id) <= 18);

        abort_unless($valid && (int) $id > 0, 400);

        return (int) $id;
    }

    public function updatedSearchType(string $value): void
    {
        if (! in_array($value, self::SEARCH_TYPES, true)) {
            $this->searchType = 'any';
        }
    }

    public function pick(mixed $id): void
    {
        $id = $this->validId($id);

        if ($id <= 0) {
            return;
        }

        if ($this->multiple) {
            if (in_array($id, $this->selectedIds, true)) {
                $this->selectedIds = array_values(array_diff($this->selectedIds, [$id]));
            } else {
                $this->selectedIds[] = $id;
            }

            return;
        }

        $this->selectedIds = [$id];
        $this->search = '';
    }

    public function removeSubstance(mixed $id): void
    {
        $id = $this->validId($id);

        $this->selectedIds = array_values(array_diff($this->selectedIds, [$id]));
    }

    public function clearSelection(): void
    {
        $this->selectedIds = [];
        $this->batchFeedback = [];
    }

    /**
     * Adds the substances from the pasted list of SusDat IDs to the selection.
     */
    public function addBatch(): void
    {
        abort_unless($this->batchInput, 400);

        $text = (string) $this->batchText;
        $this->batchFeedback = [];

        if (mb_strlen($text) > self::BATCH_MAX_CHARS) {
            $this->batchFeedback = ['error' => 'The list is too long. A maximum of '.self::BATCH_MAX.' substances can be selected.'];

            return;
        }

        $tokens = preg_split('/[,;\s\x{00A0}\x{2007}\x{202F}]+/u', $text, -1, PREG_SPLIT_NO_EMPTY);

        if ($tokens === false) {
            $this->batchFeedback = ['error' => 'The list contains characters that cannot be read.'];

            return;
        }

        if ($tokens === []) {
            return;
        }

        $entries = $this->parseBatch($tokens);
        $rows = $this->rowsByCode(array_values(array_filter(array_column($entries, 'code'))));

        $ids = [];
        $notFound = [];
        $duplicates = [];
        $unresolved = [];

        foreach ($entries as $entry) {
            $matches = $entry['code'] === null ? collect() : $rows->get('c'.$entry['code'], collect());
            $active = $matches->whereNull('canonical_id');

            if ($active->isNotEmpty()) {
                foreach ($active as $row) {
                    $ids[] = (int) $row->id;
                }

                continue;
            }

            $unresolved[] = $entry['token'];
            $valid = $matches->pluck('canonical')->filter()->first();

            if ($valid === null) {
                $notFound[] = $entry['token'];
            } else {
                $duplicates[] = ['code' => $entry['code'], 'use' => trim((string) $valid->code)];
            }
        }

        $new = array_values(array_diff($ids, $this->selectedIds));
        $total = count($this->selectedIds) + count($new);

        if ($new !== [] && $total > self::BATCH_MAX) {
            $this->batchFeedback = ['error' => 'A maximum of '.self::BATCH_MAX.' substances can be selected. Your list would make it '.number_format($total, 0, '.', ' ').'.'];

            return;
        }

        $this->selectedIds = array_merge($this->selectedIds, $new);
        $this->batchText = implode(', ', $unresolved);
        $this->batchFeedback = [
            'added' => count($new),
            'already' => count($ids) - count($new),
            'notFound' => $notFound,
            'duplicates' => $duplicates,
        ];
    }

    /**
     * One entry per distinct token, in the order of the list; `code` is null for an invalid token.
     *
     * @param  array<int, string>  $tokens
     * @return array<int, array{token: string, code: ?string}>
     */
    private function parseBatch(array $tokens): array
    {
        $entries = [];

        foreach ($tokens as $token) {
            $code = preg_match('/^(?:NS)?([0-9]{8})$/iD', $token, $match) === 1 ? $match[1] : null;
            $key = $code === null ? 't'.mb_strtoupper($token) : 'c'.$code;
            $entries[$key] ??= ['token' => $token, 'code' => $code];
        }

        return array_values($entries);
    }

    /**
     * Substances with the given codes, grouped by 'c' followed by the code.
     *
     * @param  array<int, string>  $codes
     * @return Collection<string, Collection<int, Substance>>
     */
    private function rowsByCode(array $codes): Collection
    {
        if ($codes === []) {
            return collect();
        }

        return Substance::query()
            ->select(['id', 'code', 'canonical_id'])
            ->with('canonical:id,code')
            ->whereIn('code', $codes)
            ->orderBy('id')
            ->get()
            ->toBase()
            ->groupBy(fn (Substance $row): string => 'c'.$row->code);
    }

    public function openDialog(): void
    {
        $this->tempIds = $this->selectedIds;
        $this->dialogPage = 1;
        $this->dialogSort = 'name';
        $this->dialogDir = 'asc';
        $this->dialogOpen = true;
    }

    public function closeDialog(): void
    {
        $this->dialogOpen = false;
        $this->tempIds = [];
    }

    public function toggleTemp(mixed $id): void
    {
        $id = $this->validId($id);

        if ($id <= 0) {
            return;
        }

        if (! $this->multiple) {
            $this->tempIds = [$id];

            return;
        }

        if (in_array($id, $this->tempIds, true)) {
            $this->tempIds = array_values(array_diff($this->tempIds, [$id]));
        } else {
            $this->tempIds[] = $id;
        }
    }

    public function applyTemp(): void
    {
        $this->selectedIds = $this->multiple
            ? array_values(array_unique($this->tempIds))
            : array_slice($this->tempIds, 0, 1);

        if (! $this->multiple) {
            $this->search = '';
        }

        $this->closeDialog();
    }

    public function sortBy(string $column): void
    {
        if (! in_array($column, $this->allowedSorts(), true)) {
            return;
        }

        if ($this->dialogSort === $column) {
            $this->dialogDir = $this->dialogDir === 'asc' ? 'desc' : 'asc';
        } else {
            $this->dialogSort = $column;
            $this->dialogDir = 'asc';
        }

        $this->dialogPage = 1;
    }

    /**
     * Columns the dialog may be sorted by in the current scope.
     *
     * @return array<int, string>
     */
    private function allowedSorts(): array
    {
        return $this->scope === 'all' ? ['name', 'cas_number', 'code'] : ['name', 'cas_number', 'code', 'records'];
    }

    public function previousPage(): void
    {
        $this->dialogPage = max(1, $this->dialogPage - 1);
    }

    public function nextPage(): void
    {
        $this->dialogPage++;
    }

    public function render(): View
    {
        $term = $this->cleanTerm($this->search);
        $searchable = mb_strlen($term) >= self::MIN_CHARS;

        $results = collect();
        $total = 0;
        $dialogRows = collect();
        $lastPage = 1;

        if ($searchable) {
            try {
                DB::transaction(function () use ($term, &$results, &$total, &$dialogRows, &$lastPage): void {
                    DB::statement('SET LOCAL statement_timeout = '.self::STATEMENT_TIMEOUT_MS);

                    $filtered = $this->filteredQuery($term);
                    $total = (clone $filtered)->count();
                    $results = $this->withRecords($filtered)
                        ->orderBy('name')
                        ->orderBy('id')
                        ->limit(self::INLINE_LIMIT)
                        ->get();

                    if ($this->dialogOpen) {
                        $lastPage = max(1, (int) ceil($total / self::DIALOG_PER_PAGE));
                        $this->dialogPage = min(max(1, $this->dialogPage), $lastPage);

                        $sort = in_array($this->dialogSort, $this->allowedSorts(), true) ? $this->dialogSort : 'name';
                        $dir = $this->dialogDir === 'desc' ? 'desc' : 'asc';

                        $dialogRows = $this->withRecords($this->filteredQuery($term))
                            ->orderBy($sort, $dir)
                            ->orderBy('id')
                            ->forPage($this->dialogPage, self::DIALOG_PER_PAGE)
                            ->get();
                    }
                });
            } catch (QueryException $e) {
                report($e);
                $results = collect();
                $total = 0;
                $dialogRows = collect();
                $lastPage = 1;
            }
        }

        return view('livewire.shared.substance-picker', [
            'searchable' => $searchable,
            'term' => $term,
            'results' => $results,
            'total' => $total,
            'inlineLimit' => self::INLINE_LIMIT,
            'selected' => $this->loadSelected(),
            'dialogRows' => $dialogRows,
            'lastPage' => $lastPage,
            'hasRecords' => $this->scope !== 'all',
            'batchListed' => self::BATCH_LISTED,
        ]);
    }

    /**
     * Trimmed search text, cut to the maximum length, without control characters.
     */
    private function cleanTerm(mixed $value): string
    {
        if (! is_string($value)) {
            return '';
        }

        $clean = preg_replace('/[\\x00-\\x1F\\x7F]/u', '', $value) ?? '';

        return trim(mb_substr(trim($clean), 0, self::MAX_CHARS));
    }

    /**
     * @return Collection<int, Substance>
     */
    private function loadSelected(): Collection
    {
        if ($this->selectedIds === []) {
            return collect();
        }

        $rows = $this->withRecords(Substance::query()->canonicalOnly())
            ->whereIn('id', array_slice($this->selectedIds, 0, self::MAX_SELECTED))
            ->get()
            ->keyBy('id');

        return collect($this->selectedIds)
            ->map(fn (int $id): ?Substance => $rows->get($id))
            ->filter()
            ->values();
    }

    /**
     * Substances matching the search term and the scope (no select list).
     *
     * @return Builder<Substance>
     */
    private function filteredQuery(string $term): Builder
    {
        $query = Substance::query()->canonicalOnly();

        $scopeRows = $this->scopeRows();
        if ($scopeRows !== null) {
            $query->whereExists($scopeRows->selectRaw('1'));
        }

        if ($this->experimentalFilter && $this->scope === 'ecotox' && $this->experimentalOnly) {
            $query->whereExists(
                DB::table('ecotox_main_3')
                    ->whereColumn('ecotox_main_3.substance_id', 'susdat_substances.id')
                    ->where('ecotox_main_3.test_type', 'experimental result')
            );
        }

        $type = in_array($this->searchType, self::SEARCH_TYPES, true) ? $this->searchType : 'any';

        if ($type === 'any') {
            $like = '%'.$this->escapeLike($term).'%';
            $dashless = str_replace('-', '', $term);
            $code = preg_replace('/^NS/i', '', $term) ?? $term;
            $query->where(function (Builder $q) use ($like, $dashless, $code): void {
                $q->where('susdat_substances.name', 'ilike', $like)
                    ->orWhere('susdat_substances.cas_number', 'ilike', $like);
                if ($dashless !== '') {
                    $q->orWhereRaw("REPLACE(susdat_substances.cas_number, '-', '') ILIKE ?", ['%'.$this->escapeLike($dashless).'%']);
                }
                if ($code !== '') {
                    $q->orWhere('susdat_substances.code', 'ilike', '%'.$this->escapeLike($code).'%');
                }
            });
        } elseif ($type === 'cas_number') {
            $dashless = str_replace('-', '', $term);
            $query->where(function (Builder $q) use ($term, $dashless): void {
                $q->where('susdat_substances.cas_number', 'ilike', '%'.$this->escapeLike($term).'%');
                if ($dashless !== '') {
                    $q->orWhereRaw("REPLACE(susdat_substances.cas_number, '-', '') ILIKE ?", ['%'.$this->escapeLike($dashless).'%']);
                }
            });
        } elseif ($type === 'stdinchikey') {
            $query->where('susdat_substances.stdinchikey', 'ilike', $this->escapeLike($term).'%');
        } elseif ($type === 'code') {
            $code = preg_replace('/^NS/i', '', $term) ?? $term;
            $query->where('susdat_substances.code', 'ilike', '%'.$this->escapeLike($code).'%');
        } else {
            $query->where('susdat_substances.name', 'ilike', '%'.$this->escapeLike($term).'%');
        }

        return $query;
    }

    /**
     * Adds the select list and, for restricted scopes, the `records` count.
     *
     * @param  Builder<Substance>  $query
     * @return Builder<Substance>
     */
    private function withRecords(Builder $query): Builder
    {
        $query->select([
            'susdat_substances.id',
            'susdat_substances.code',
            'susdat_substances.name',
            'susdat_substances.cas_number',
            'susdat_substances.stdinchikey',
        ]);

        $scopeRows = $this->scopeRows();
        if ($scopeRows !== null) {
            if ($this->scope === 'hazards') {
                $scopeRows->selectRaw('COUNT(*)');
            } else {
                $scopeRows->select($this->scopeTable().'.record_count');
            }

            $query->selectSub($scopeRows->limit(1), 'records');
        }

        return $query;
    }

    private function scopeTable(): string
    {
        return match ($this->scope) {
            'ecotox' => 'ecotox_main_3_substance_distinct',
            'pnec', 'quality' => 'ecotox_pnec3_substance_distinct',
            default => 'hazards_comptox_substance_data',
        };
    }

    /**
     * Correlated rows that restrict a scope; null for the unrestricted scope.
     */
    private function scopeRows(): ?QueryBuilder
    {
        if (! in_array($this->scope, ['ecotox', 'pnec', 'quality', 'hazards'], true)) {
            return null;
        }

        $table = $this->scopeTable();

        if ($this->scope === 'hazards') {
            return DB::table($table)
                ->whereColumn($table.'.susdat_substance_id', 'susdat_substances.id')
                ->whereNull($table.'.withdrawn_at');
        }

        $rows = DB::table($table)->whereColumn($table.'.substance_id', 'susdat_substances.id');

        if ($this->scope === 'quality') {
            $rows->where($table.'.record_count', '>', 0);
        }

        return $rows;
    }

    /**
     * Escapes the LIKE wildcards so the user's text is matched literally.
     */
    private function escapeLike(string $value): string
    {
        return str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $value);
    }
}
