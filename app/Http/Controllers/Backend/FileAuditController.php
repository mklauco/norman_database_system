<?php

declare(strict_types=1);

namespace App\Http\Controllers\Backend;

use App\Http\Controllers\Controller;
use App\Http\Requests\Backend\FileAuditIndexRequest;
use App\Models\Backend\File;
use App\Models\Backend\FileVersion;
use App\Models\User;
use App\Services\Backend\FileVersionService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Storage;
use Illuminate\View\View;
use OwenIt\Auditing\Models\Audit;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Audit log of the uploaded DCT files: who changed which file, when, and from what to what.
 */
class FileAuditController extends Controller
{
    /**
     * user_id filter value that selects changes made by seeders and commands (no user).
     */
    public const SYSTEM_USER = 0;

    public function __construct(private readonly FileVersionService $versions) {}

    public function index(FileAuditIndexRequest $request): View
    {
        $userId = $request->filled('user_id') ? $request->integer('user_id') : null;
        $fileId = $request->filled('file_id') ? $request->integer('file_id') : null;

        $audits = Audit::query()
            ->whereIn('auditable_type', [File::class, FileVersion::class])
            ->with('user')
            ->when($fileId !== null, fn ($query) => $query->where(fn ($any) => $any
                ->where(fn ($own) => $own->where('auditable_type', File::class)->where('auditable_id', $fileId))
                ->orWhere(fn ($versions) => $versions
                    ->where('auditable_type', FileVersion::class)
                    ->whereIn('auditable_id', FileVersion::query()->select('id')->where('file_id', $fileId)))))
            ->when($userId === self::SYSTEM_USER, fn ($query) => $query->whereNull('user_id'))
            ->when($userId !== null && $userId !== self::SYSTEM_USER, fn ($query) => $query
                ->where('user_id', $userId)
                ->where('user_type', User::class))
            ->orderByDesc('id')
            ->paginate(50)
            ->withQueryString();

        $this->versions->decorateAudits($audits->getCollection());

        $users = User::query()
            ->whereIn('id', Audit::query()
                ->select('user_id')
                ->whereIn('auditable_type', [File::class, FileVersion::class])
                ->where('user_type', User::class))
            ->select('id', 'first_name', 'last_name')
            ->orderBy('last_name')
            ->orderBy('first_name')
            ->get();

        $file = $fileId !== null ? File::find($fileId) : null;

        return view('backend.files.audits', compact('audits', 'users', 'userId', 'fileId', 'file'));
    }

    /**
     * Downloads the file that an edit replaced, as it was before the change.
     *
     * Serves the audit entries of datasets and of their versions.
     */
    public function downloadPrevious(Audit $audit): StreamedResponse|RedirectResponse
    {
        $path = $audit->old_values['file_path'] ?? null;

        if (! in_array($audit->auditable_type, [File::class, FileVersion::class], true) || ! is_string($path) || $path === '') {
            abort(404);
        }

        $nameKey = $audit->auditable_type === FileVersion::class ? 'file_name' : 'original_name';
        $oldName = $audit->old_values[$nameKey] ?? null;
        $name = FileVersionService::downloadName(is_string($oldName) ? $oldName : null, $path);
        $historyPath = File::historyPath($path);

        if (Storage::disk('local')->exists($historyPath)) {
            return Storage::disk('local')->download($historyPath, $name);
        }

        if (Storage::disk('public')->exists($path)) {
            return Storage::disk('public')->download($path, $name);
        }

        return redirect()->back()->with('error', 'The previous file is no longer on disk.');
    }
}
