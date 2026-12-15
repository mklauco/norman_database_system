<?php

namespace App\Livewire\Empodat;

use App\Models\Backend\File;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Livewire\Attributes\Locked;
use Livewire\Component;

class FileSearchTest extends Component
{
    private const MIN_CHARS = 3;

    private const MAX_CHARS = 255;

    private const MAX_RESULTS = 200;

    private const MAX_SELECTED = 500;

    private const STATEMENT_TIMEOUT_MS = 5000;

    public $search = '';

    public $selectedFileIds = [];       // Track selected file IDs

    #[Locked]
    public $selectedFiles = [];         // Store selected file data

    #[Locked]
    public $existingFiles = [];         // For initialization

    #[Locked]
    public $currentResults = [];        // Store current search results

    public function mount($existingFiles = [])
    {
        if (! empty($existingFiles)) {
            $this->selectedFileIds = is_array($existingFiles) ? $existingFiles : [$existingFiles];
            $this->applyFileFilter();
        }
    }

    public function render()
    {
        $results = [];
        $resultsAvailable = false;

        $searchTerm = is_string($this->search) ? $this->search : '';
        $searchTerm = preg_replace('/[\\x00-\\x1F\\x7F]/u', '', $searchTerm) ?? '';
        $searchTerm = trim(mb_substr(trim($searchTerm), 0, self::MAX_CHARS));

        if (mb_strlen($searchTerm) >= self::MIN_CHARS) {
            $like = '%'.str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $searchTerm).'%';

            try {
                $results = DB::transaction(function () use ($like) {
                    DB::statement('SET LOCAL statement_timeout = '.self::STATEMENT_TIMEOUT_MS);

                    return File::orderBy('original_name', 'asc')
                        ->empodat()
                        ->visibleTo(auth()->user())
                        ->where(function ($query) use ($like) {
                            $query->where('name', 'ilike', $like)
                                ->orWhere('original_name', 'ilike', $like);
                        })
                        ->limit(self::MAX_RESULTS)
                        ->get();
                });
            } catch (QueryException $e) {
                report($e);
                $results = collect();
            }

            $resultsAvailable = true;

            // Store current results for select all functionality
            $this->currentResults = $results->pluck('id')->toArray();
        }

        return view('livewire.empodat.file-search-test', [
            'results' => $results,
            'resultsAvailable' => $resultsAvailable,
            'selectedFiles' => $this->selectedFiles,
            'idRangesText' => $this->idRangesText(),
        ]);
    }

    /**
     * Legacy-style summary of the chosen files' record ID ranges,
     * e.g. "ID from 1 to 5 & 10 to 20" (ordered by the lower bound).
     */
    private function idRangesText(): string
    {
        $ranges = collect($this->selectedFiles)
            ->filter(fn (array $file): bool => $file['from'] !== null && $file['to'] !== null)
            ->sortBy('from')
            ->map(fn (array $file): string => $file['from'].' to '.$file['to']);

        return $ranges->isEmpty() ? '' : 'ID from '.$ranges->implode(' & ');
    }

    public function applyFileFilter()
    {
        $ids = is_array($this->selectedFileIds) ? $this->selectedFileIds : [];
        $ids = array_filter($ids, fn ($id): bool => is_scalar($id) && ctype_digit((string) $id) && strlen((string) $id) <= 18);
        $this->selectedFileIds = array_slice(array_values(array_unique(array_map('intval', $ids))), 0, self::MAX_SELECTED);

        $ranges = File::empodatIdRanges($this->selectedFileIds)->keyBy('id');

        $this->selectedFiles = File::whereIn('id', $this->selectedFileIds)
            ->empodat()
            ->visibleTo(auth()->user())
            ->get()
            ->map(function ($file) use ($ranges) {
                return [
                    'id' => $file->id,
                    'name' => $file->original_name ?: $file->name,
                    'size' => $this->formatFileSize($file->file_size),
                    'type' => $file->mime_type,
                    'uploaded_at' => optional($file->uploaded_at)->format('Y-m-d'),
                    'from' => $ranges->get($file->id)['from'] ?? null,
                    'to' => $ranges->get($file->id)['to'] ?? null,
                ];
            })
            ->toArray();

        $this->search = '';
        $this->currentResults = [];
    }

    public function selectAllDisplayed()
    {
        // Merge current results with already selected IDs
        $this->selectedFileIds = array_unique(array_merge(
            $this->selectedFileIds,
            $this->currentResults
        ));

        $this->applyFileFilter();
    }

    public function removeFile($fileId)
    {
        $this->selectedFileIds = array_filter($this->selectedFileIds, function ($id) use ($fileId) {
            return (string) $id !== (string) $fileId;
        });

        // Re-index array to avoid gaps
        $this->selectedFileIds = array_values($this->selectedFileIds);

        $this->applyFileFilter();
    }

    public function clearFilters()
    {
        $this->search = '';
        $this->selectedFileIds = [];
        $this->selectedFiles = [];
        $this->currentResults = [];
    }

    private function formatFileSize($bytes)
    {
        if ($bytes <= 0) {
            return '0 B';
        }

        $units = ['B', 'KB', 'MB', 'GB'];
        $power = floor(log($bytes, 1024));
        $power = min($power, count($units) - 1);

        return number_format($bytes / pow(1024, $power), 1).' '.$units[$power];
    }
}
