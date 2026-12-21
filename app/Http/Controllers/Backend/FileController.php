<?php

namespace App\Http\Controllers\Backend;

use App\Actions\EmpodatSuspect\QueueEmpodatSuspectCommand;
use App\Enums\DctMatrix;
use App\Http\Controllers\Controller;
use App\Http\Requests\Backend\FileListRequest;
use App\Http\Requests\Backend\StoreFileRequest;
use App\Http\Requests\Backend\UpdateFileRequest;
use App\Models\Backend\File;
use App\Models\Backend\Project;
use App\Models\Backend\Template;
use App\Models\DatabaseEntity;
use App\Services\Backend\FileVersionService;
use App\Services\EmpodatSuspect\PrioritisationCoverage;
use App\Services\FileRescanService;
use App\Support\SpreadsheetCell;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Throwable;

class FileController extends Controller
{
    /**
     * Latest audit entries shown in the History section of a file page.
     */
    private const SHOW_PAGE_AUDITS = 20;

    /**
     * Allowlist key for the prioritisation rebuild, resolved server-side in
     * config/empodat_suspect_commands.php. Never a command string.
     */
    private const PRIORITISATION_COMMAND_KEY = 'refresh_prioritisation';

    public function __construct(private readonly FileVersionService $versions) {}

    /**
     * Display a listing of the files.
     *
     * @return View
     */
    public function index(FileListRequest $request)
    {
        $perPage = (int) ($request->validated('per_page') ?? 100);
        $search = $request->validated('search') ?? '';
        $sort = $request->validated('sort') ?? 'id';
        $direction = $request->validated('direction') ?? 'desc';
        $databaseEntityId = $request->validated('database_entity_id') ?? '';
        $versionFilter = $request->validated('version_filter') ?? '';

        $query = File::with(['template', 'databaseEntity', 'uploader', 'project', 'processedVersion'])
            ->withCount('versions');

        // Apply search
        if (! empty($search)) {
            $query->where(function ($q) use ($search) {
                $q->where('name', 'ilike', '%'.$this->escapeLike((string) $search).'%')
                    ->orWhere('original_name', 'ilike', '%'.$this->escapeLike((string) $search).'%')
                    ->orWhere('description', 'ilike', '%'.$this->escapeLike((string) $search).'%');
            });
        }

        // Apply database entity filter
        if (! empty($databaseEntityId)) {
            $query->where('database_entity_id', $databaseEntityId);
        }

        if ($versionFilter === FileListRequest::VERSION_FILTER_NEW_NOT_PROCESSED) {
            $query->withNewVersionNotProcessed();
        }

        // Apply sorting - only allow safe columns
        $allowedSortColumns = ['id', 'name', 'original_name', 'file_size', 'uploaded_at', 'created_at', 'updated_at'];
        if (in_array($sort, $allowedSortColumns)) {
            $query->orderBy($sort, $direction);
        } else {
            $query->orderBy('id', 'desc');
        }

        $files = $query->paginate($perPage)->appends($request->except('page'));
        $databaseEntities = DatabaseEntity::whereNull('parent_id')->orderBy('id')->get();

        $queue = app(QueueEmpodatSuspectCommand::class);
        $empodatSuspectEntityId = $queue->empodatSuspectEntityId();
        $showingEmpodatSuspect = $empodatSuspectEntityId !== null
            && (int) $databaseEntityId === $empodatSuspectEntityId;

        // Row counts are readable by any admin; triggering a rebuild stays
        // super_admin only (enforced on the route, not just in the view).
        $showPrioritisationCoverage = $showingEmpodatSuspect
            && Auth::user()?->hasAnyRole(['admin', 'super_admin']) === true;

        // How long a rebuild took is operational detail for whoever can
        // trigger one, not part of "how much data does this file contribute".
        $showBuildDuration = $showPrioritisationCoverage
            && Auth::user()?->hasRole('super_admin') === true;

        return view('backend.files.index', [
            'files' => $files,
            'columns' => $this->getVisibleColumns(),
            'search' => $search,
            'perPage' => $perPage,
            'sort' => $sort,
            'direction' => $direction,
            'databaseEntities' => $databaseEntities,
            'databaseEntityId' => $databaseEntityId,
            'versionFilter' => $versionFilter,
            'showingEmpodatSuspect' => $showingEmpodatSuspect,
            // Only worth a query when the column is actually on screen.
            'hasActiveEmpodatSuspectRun' => $showingEmpodatSuspect && $queue->hasActiveRun(),
            'showPrioritisationCoverage' => $showPrioritisationCoverage,
            'showBuildDuration' => $showBuildDuration,
            'prioritisationCoverage' => $showPrioritisationCoverage
                ? app(PrioritisationCoverage::class)->forFiles($files->pluck('id')->all())
                : [],
        ]);
    }

    /**
     * Get file data for AJAX requests.
     *
     * @return JsonResponse
     */
    public function getFileData(FileListRequest $request)
    {
        $perPage = (int) ($request->validated('per_page') ?? 100);
        $search = $request->validated('search') ?? '';
        $sort = $request->validated('sort') ?? 'id';
        $direction = $request->validated('direction') ?? 'desc';
        $entityId = $request->validated('database_entity_id') ?? '';
        $projectId = $request->validated('project_id') ?? '';
        $versionFilter = $request->validated('version_filter') ?? '';

        $query = File::with(['template', 'databaseEntity', 'uploader', 'project', 'processedVersion'])
            ->withCount('versions');

        // Apply search
        if (! empty($search)) {
            $query->where(function ($q) use ($search) {
                $q->where('name', 'ilike', '%'.$this->escapeLike((string) $search).'%')
                    ->orWhere('original_name', 'ilike', '%'.$this->escapeLike((string) $search).'%')
                    ->orWhere('description', 'ilike', '%'.$this->escapeLike((string) $search).'%');
            });
        }

        // Apply filters
        if (! empty($entityId)) {
            $query->byDatabaseEntity($entityId);
        }

        if (! empty($projectId)) {
            $query->byProject($projectId);
        }

        if ($versionFilter === FileListRequest::VERSION_FILTER_NEW_NOT_PROCESSED) {
            $query->withNewVersionNotProcessed();
        }

        // Apply sorting
        if (in_array($sort, ['id', 'name', 'original_name', 'file_size', 'uploaded_at', 'created_at', 'updated_at'])) {
            $query->orderBy($sort, $direction);
        }

        $results = $query->paginate($perPage);

        return response()->json($results);
    }

    /**
     * Escapes the LIKE wildcards so the user's text is matched literally.
     */
    private function escapeLike(string $value): string
    {
        return str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $value);
    }

    /**
     * Get visible columns for the table.
     *
     * @return array
     */
    private function getVisibleColumns()
    {
        return [
            'id',
            'name',
            'project',
            'database_entity',
            'template',
            'size',
            'uploaded_by',
            'uploaded_at',
        ];
    }

    /**
     * Show the form for creating a new dataset with its first version.
     *
     * @return View
     */
    public function create()
    {
        $templates = Template::where('is_active', true)->orderBy('name')->get();
        $databaseEntities = DatabaseEntity::orderBy('name')->get();
        $projects = Project::orderBy('name')->get();
        $receivers = $this->versions->receivers();
        $this->rememberCreateOrigin();
        $backUrl = $this->createOriginUrl() ?? route('files.index');

        return view('backend.files.upsert', compact(
            'templates',
            'databaseEntities',
            'projects',
            'receivers',
            'backUrl',
        ));
    }

    /**
     * Store a new dataset together with its first recorded version.
     *
     * @return RedirectResponse
     */
    public function store(StoreFileRequest $request)
    {
        try {
            $file = $this->versions->createDataset(
                $this->withNewMatrixColumns($request->validated()),
                $request->file('file'),
                $request->user(),
            );
        } catch (Throwable $exception) {
            if (FileVersionService::mustPropagate($exception)) {
                throw $exception;
            }

            report($exception);

            return redirect()->route('files.create')
                ->withInput()
                ->with('error', 'The file could not be saved. Nothing was saved. Choose the file again and try once more. If it keeps failing, tell the administrator.');
        }

        $origin = $this->createOriginUrl();
        session()->forget('files_create_origin');

        if ($origin !== null) {
            return redirect()->to($origin)->with('success', 'Dataset '.$file->id.' uploaded.');
        }

        return redirect()->route('files.show', $file)
            ->with('success', 'Dataset '.$file->id.' uploaded.');
    }

    /**
     * Remembers the list of datasets (with its filters) when the upload page is opened from it. Any other previous
     * page (the upload page itself after an error) keeps what is remembered.
     */
    private function rememberCreateOrigin(): void
    {
        $previous = parse_url(url()->previous());

        if (! is_array($previous) || ($previous['host'] ?? null) !== request()->getHost()) {
            return;
        }

        if (($previous['path'] ?? '') === route('files.index', [], false)) {
            session(['files_create_origin' => $previous['query'] ?? '']);
        }
    }

    /**
     * The remembered list of datasets, or null when the upload page was not opened from it.
     */
    private function createOriginUrl(): ?string
    {
        $query = session('files_create_origin');

        if (! is_string($query)) {
            return null;
        }

        return route('files.index').($query === '' ? '' : '?'.$query);
    }

    /**
     * The one Matrix list of a new dataset fills list_type (the name) and matrice_dct (the code). Empty clears both.
     *
     * @param  array<string, mixed>  $validated
     * @return array<string, mixed>
     */
    private function withNewMatrixColumns(array $validated): array
    {
        $choice = $validated['matrix'] ?? null;
        unset($validated['matrix']);

        if ($choice === null || $choice === '') {
            return ['list_type' => null, 'matrice_dct' => null] + $validated;
        }

        $matrix = DctMatrix::from((int) $choice);

        return ['list_type' => $matrix->label(), 'matrice_dct' => $matrix->value] + $validated;
    }

    /**
     * Display the specified file.
     *
     * @return View
     */
    public function show(File $file)
    {
        // Load only essential relationships without heavy queries
        $file->load(['template', 'databaseEntity', 'uploader', 'project']);

        $page = $this->versions->pageData($file);
        [$audits, $auditsTotal] = $this->versions->datasetAudits(
            $file,
            $page['versions']->keyBy('id'),
            self::SHOW_PAGE_AUDITS,
        );

        return view('backend.files.show', $page + compact('file', 'audits', 'auditsTotal'));
    }

    /**
     * Show the form for editing the specified file.
     *
     * @return View
     */
    public function edit(File $file)
    {
        $templates = Template::query()
            ->where('is_active', true)
            ->orWhere('id', $file->template_id)
            ->orderBy('name')
            ->get();
        $databaseEntities = DatabaseEntity::orderBy('name')->get();
        $projects = Project::orderBy('name')->get();
        $file->load(['databaseEntity', 'uploader']);
        $this->rememberOrigin($file);
        $backUrl = $this->originUrl($file);

        return view('backend.files.edit', $this->versions->pageData($file) + compact(
            'file',
            'backUrl',
            'templates',
            'databaseEntities',
            'projects',
        ));
    }

    /**
     * Update the specified file in storage. The file itself is never changed here, a different file is a new version.
     *
     * @return RedirectResponse
     */
    public function update(UpdateFileRequest $request, File $file)
    {
        $validated = $request->validated();
        $validated = $this->withMatrixColumns($validated, $file);
        $validated = $this->withRecordCount($validated);

        $data = FileVersionService::withoutUnchanged($validated, $file);

        $file->fill(Arr::only($data, FileVersionService::DATASET_FIELDS));

        if (array_key_exists('is_protected', $data)) {
            $file->is_protected = (bool) $data['is_protected'];
        }

        if (array_key_exists('number_of_records', $data)) {
            $file->number_of_records = $data['number_of_records'] ?? 0;
        }

        if (array_key_exists('is_deleted', $data)) {
            $file->is_deleted = (bool) $data['is_deleted'];
        }

        $file->save();

        return redirect()->to($this->originUrl($file))
            ->with('success', 'Dataset '.$file->id.' saved.');
    }

    /**
     * Remembers the page the edit page was opened from: the list with its filters, or the view page of the dataset.
     * Any other previous page (the edit page itself after a version action, a login) keeps what is remembered.
     */
    private function rememberOrigin(File $file): void
    {
        $previous = parse_url(url()->previous());

        if (! is_array($previous) || ($previous['host'] ?? null) !== request()->getHost()) {
            return;
        }

        $path = $previous['path'] ?? '';

        if ($path === route('files.index', [], false)) {
            session(['files_edit_origin.'.$file->id => ['page' => 'list', 'query' => $previous['query'] ?? '']]);
        } elseif ($path === route('files.show', $file, false)) {
            session(['files_edit_origin.'.$file->id => ['page' => 'view', 'query' => '']]);
        }
    }

    /**
     * Where "Save dataset" and "Cancel" go. Only the two known pages are possible, without an origin the view page.
     */
    private function originUrl(File $file): string
    {
        $origin = session('files_edit_origin.'.$file->id);

        if (($origin['page'] ?? null) !== 'list') {
            return route('files.show', $file);
        }

        $query = $origin['query'] ?? '';

        return route('files.index').($query === '' ? '' : '?'.$query);
    }

    /**
     * The one Matrix list stands for the columns list_type and matrice_dct. "keep" and the stored official pair
     * change nothing, a code sets both, an empty choice clears both. Without the input nothing changes.
     *
     * @param  array<string, mixed>  $validated
     * @return array<string, mixed>
     */
    private function withMatrixColumns(array $validated, File $file): array
    {
        if (! array_key_exists('matrix', $validated)) {
            return $validated;
        }

        $choice = $validated['matrix'];
        unset($validated['matrix']);

        if ($choice === 'keep') {
            return $validated;
        }

        if ($choice === null || $choice === '') {
            return ['list_type' => null, 'matrice_dct' => null] + $validated;
        }

        $matrix = DctMatrix::from((int) $choice);

        if (DctMatrix::isOfficialPair($file->list_type, $file->matrice_dct) && (int) $file->matrice_dct === $matrix->value) {
            return $validated;
        }

        return ['list_type' => $matrix->label(), 'matrice_dct' => $matrix->value] + $validated;
    }

    /**
     * One count on the page: when it is the number the page showed, neither number_of_records nor analysis_number
     * changes, otherwise both get the submitted number.
     *
     * @param  array<string, mixed>  $validated
     * @return array<string, mixed>
     */
    private function withRecordCount(array $validated): array
    {
        $shown = $validated['count_shown'] ?? null;
        unset($validated['count_shown']);

        if (! array_key_exists('number_of_records', $validated)) {
            return $validated;
        }

        if (FileVersionService::comparable($validated['number_of_records']) === FileVersionService::comparable($shown)) {
            unset($validated['number_of_records']);

            return $validated;
        }

        $count = $validated['number_of_records'] ?? 0;

        return ['number_of_records' => $count, 'analysis_number' => $count] + $validated;
    }

    /**
     * Soft delete the specified file.
     *
     * @return RedirectResponse
     */
    public function destroy(File $file)
    {
        $file->softDelete();

        return redirect()->route('files.index')
            ->with('success', 'File deleted successfully');
    }

    /**
     * Permanently delete the specified file.
     *
     * @return RedirectResponse
     */
    public function forceDestroy(File $file)
    {
        // Delete the file from storage
        if ($file->file_path && Storage::disk('public')->exists($file->file_path)) {
            Storage::disk('public')->delete($file->file_path);
        }

        // Delete the file record and its relationships
        $file->empodatRecords()->detach();
        $file->delete();

        return redirect()->route('files.index')
            ->with('success', 'File permanently deleted');
    }

    /**
     * Restore a soft deleted file.
     *
     * @return RedirectResponse
     */
    public function restore(File $file)
    {
        $file->restore();

        return redirect()->route('files.index')
            ->with('success', 'File restored successfully');
    }

    /**
     * Show deleted files.
     *
     * @return View
     */
    public function deleted()
    {
        $files = File::with(['template', 'databaseEntity', 'uploader', 'project'])
            ->deleted()
            ->orderBy('updated_at', 'desc')
            ->paginate(20);

        return view('backend.files.deleted', compact('files'));
    }

    /**
     * Download the file.
     *
     * @return BinaryFileResponse|RedirectResponse
     */
    public function download(File $file)
    {
        if (! $file->file_path || ! Storage::disk('public')->exists($file->file_path)) {
            return redirect()->back()
                ->with('error', 'File not found');
        }

        return Storage::disk('public')->download(
            $file->file_path,
            FileVersionService::downloadName($file->original_name, $file->file_path)
        );
    }

    /**
     * Build the filtered query used for exports (mirrors index filters).
     */
    private function buildExportQuery(FileListRequest $request)
    {
        $search = $request->validated('search') ?? '';
        $databaseEntityId = $request->validated('database_entity_id') ?? '';
        $sort = $request->validated('sort') ?? 'id';
        $direction = $request->validated('direction') ?? 'desc';

        $versionFilter = $request->validated('version_filter') ?? '';

        $query = File::with(['databaseEntity', 'uploader', 'project', 'processedVersion'])
            ->withCount('versions');

        if ($versionFilter === FileListRequest::VERSION_FILTER_NEW_NOT_PROCESSED) {
            $query->withNewVersionNotProcessed();
        }

        if (! empty($search)) {
            $query->where(function ($q) use ($search) {
                $q->where('name', 'ilike', '%'.$this->escapeLike((string) $search).'%')
                    ->orWhere('original_name', 'ilike', '%'.$this->escapeLike((string) $search).'%')
                    ->orWhere('description', 'ilike', '%'.$this->escapeLike((string) $search).'%');
            });
        }

        if (! empty($databaseEntityId)) {
            $query->where('database_entity_id', $databaseEntityId);
        }

        $allowedSortColumns = ['id', 'name', 'original_name', 'file_size', 'uploaded_at', 'created_at', 'updated_at'];
        if (in_array($sort, $allowedSortColumns)) {
            $query->orderBy($sort, $direction);
        } else {
            $query->orderBy('id', 'desc');
        }

        return $query;
    }

    /**
     * Export the filtered files list as CSV.
     */
    public function exportCsv(FileListRequest $request): StreamedResponse
    {
        if (app()->bound('debugbar')) {
            app('debugbar')->disable();
        }
        DB::disableQueryLog();

        $query = $this->buildExportQuery($request);
        $filename = 'files_'.now()->format('Ymd_His').'.csv';

        $headers = [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'Content-Disposition' => 'attachment; filename="'.$filename.'"',
        ];

        return response()->stream(function () use ($query) {
            $out = fopen('php://output', 'w');
            // UTF-8 BOM for Excel
            fwrite($out, "\xEF\xBB\xBF");

            fputcsv($out, [
                'ID', 'File Name', 'Project', 'Database', 'ID From', 'ID To',
                'Records', 'Protected', 'Deleted', 'Uploaded By', 'Date', 'Version',
            ]);

            $query->chunk(500, function ($files) use ($out) {
                foreach ($files as $file) {
                    fputcsv($out, SpreadsheetCell::row([
                        $file->id,
                        $file->original_name ?? $file->name ?? '',
                        $file->project->name ?? '',
                        $file->databaseEntity->name ?? '',
                        $file->main_id_from,
                        $file->main_id_to,
                        $file->number_of_records ?? 0,
                        $file->is_protected ? 'Yes' : 'No',
                        $file->is_deleted ? 'Yes' : 'No',
                        $file->uploader ? trim($file->uploader->first_name.' '.$file->uploader->last_name) : '',
                        $file->uploaded_at ? $file->uploaded_at->format('Y-m-d') : '',
                        $file->versions_count > 0 ? $file->version_label : '',
                    ]));
                }
            });

            fclose($out);
        }, 200, $headers);
    }

    /**
     * Export the filtered files list as Markdown table (download as .md).
     */
    public function exportMarkdown(FileListRequest $request): StreamedResponse
    {
        if (app()->bound('debugbar')) {
            app('debugbar')->disable();
        }
        DB::disableQueryLog();

        $query = $this->buildExportQuery($request);
        $filename = 'files_'.now()->format('Ymd_His').'.md';

        $headers = [
            'Content-Type' => 'text/markdown; charset=UTF-8',
            'Content-Disposition' => 'attachment; filename="'.$filename.'"',
        ];

        $escape = function ($value): string {
            $value = (string) ($value ?? '');
            $value = str_replace(['|', "\r\n", "\n", "\r"], ['\\|', ' ', ' ', ' '], $value);

            return trim($value);
        };

        $formatNum = function ($value): string {
            if ($value === null || $value === '') {
                return '-';
            }

            return number_format((float) $value, 0, '.', ' ');
        };

        return response()->stream(function () use ($query, $escape, $formatNum) {
            $out = fopen('php://output', 'w');

            $columns = ['ID', 'File Name', 'Project', 'Database', 'ID From', 'ID To', 'Records', 'Protected', 'Deleted', 'Uploaded By', 'Date', 'Version'];
            fwrite($out, '| '.implode(' | ', $columns)." |\n");
            fwrite($out, '|'.str_repeat(' --- |', count($columns))."\n");

            $query->chunk(500, function ($files) use ($out, $escape, $formatNum) {
                foreach ($files as $file) {
                    $row = [
                        $file->id,
                        $escape($file->original_name ?? $file->name ?? '-'),
                        $escape($file->project->name ?? '-'),
                        $escape($file->databaseEntity->name ?? '-'),
                        $formatNum($file->main_id_from),
                        $formatNum($file->main_id_to),
                        $formatNum($file->number_of_records ?? 0),
                        $file->is_protected ? 'Yes' : 'No',
                        $file->is_deleted ? 'Yes' : 'No',
                        $escape($file->uploader ? trim($file->uploader->first_name.' '.$file->uploader->last_name) : '-'),
                        $file->uploaded_at ? $file->uploaded_at->format('Y-m-d') : '-',
                        $file->versions_count > 0 ? $escape($file->version_label) : '',
                    ];
                    fwrite($out, '| '.implode(' | ', $row)." |\n");
                }
            });

            fclose($out);
        }, 200, $headers);
    }

    /**
     * Filter files by project.
     *
     * @return View
     */
    public function filterByProject(Request $request)
    {
        $projectId = $request->get('project_id');

        $query = File::with(['template', 'databaseEntity', 'uploader', 'project'])
            ->orderBy('created_at', 'desc');

        if ($projectId) {
            $query->byProject($projectId);
        }

        $files = $query->paginate(20);
        $projects = Project::orderBy('name')->get();

        return view('backend.files.index', compact('files', 'projects', 'projectId'));
    }

    /**
     * Filter files by database entity.
     *
     * @return View
     */
    public function filterByEntity(Request $request)
    {
        $entityId = $request->get('database_entity_id');

        $query = File::with(['template', 'databaseEntity', 'uploader', 'project'])
            ->orderBy('created_at', 'desc');

        if ($entityId) {
            $query->byDatabaseEntity($entityId);
        }

        $files = $query->paginate(20);
        $databaseEntities = DatabaseEntity::orderBy('name')->get();

        return view('backend.files.index', compact('files', 'databaseEntities', 'entityId'));
    }

    /**
     * Count the records of a dataset again in the table of its database. Super administrators only.
     *
     * @return RedirectResponse
     */
    public function rescan(File $file, FileRescanService $rescanService)
    {
        $file->loadMissing('databaseEntity');
        $result = $rescanService->rescan($file);

        return redirect()->back()->with($result['success'] ? 'success' : 'error', $result['message']);
    }

    /**
     * Queue a prioritisation rebuild for one EMPODAT Suspect source file.
     *
     * Runs `empodat-suspect:refresh-prioritisation --file=<id>` through the
     * same allowlist, queue and run-history path as the Commands page — see
     * App\Actions\EmpodatSuspect\QueueEmpodatSuspectCommand.
     *
     * Every precondition the button encodes is re-checked here. The button is
     * only rendered for super-admins on EMPODAT Suspect rows, but a rendered
     * button is not a fact about the request that arrives afterwards.
     */
    public function refreshPrioritisation(File $file, QueueEmpodatSuspectCommand $queue): RedirectResponse
    {
        if (! Auth::user()?->hasRole('super_admin')) {
            abort(403);
        }

        if (! $queue->isEmpodatSuspectFile($file)) {
            return redirect()->back()->with('error', 'Prioritisation can only be rebuilt for EMPODAT Suspect files.');
        }

        if ($queue->hasActiveRun()) {
            return redirect()->back()->with('error',
                'Another EMPODAT Suspect command is already queued or running. Wait for it to finish.');
        }

        $arguments = $queue->defaultArgumentsFor(self::PRIORITISATION_COMMAND_KEY);
        $arguments['file'] = $file->id;

        $queue->queue(self::PRIORITISATION_COMMAND_KEY, $arguments, Auth::id());

        return redirect()->back()->with('success',
            "Queued prioritisation rebuild for file {$file->id}. Every run rebuilds the shared basin lookup first "
            .'(~4 minutes on production) before touching this file, so rebuilding several files is cheaper as one '
            .'unfiltered run from EMPODAT Suspect → Commands.');
    }
}
