<?php

declare(strict_types=1);

namespace App\Http\Controllers\Backend;

use App\Http\Controllers\Controller;
use App\Http\Requests\Backend\AttachFileRequest;
use App\Http\Requests\Backend\DeleteVersionRequest;
use App\Http\Requests\Backend\ProcessVersionRequest;
use App\Http\Requests\Backend\RejectVersionRequest;
use App\Http\Requests\Backend\ReplaceVersionFileRequest;
use App\Http\Requests\Backend\RestoreVersionRequest;
use App\Http\Requests\Backend\StoreFileVersionRequest;
use App\Http\Requests\Backend\UnprocessVersionRequest;
use App\Http\Requests\Backend\UnrejectVersionRequest;
use App\Http\Requests\Backend\UpdateExistingDatasetVersionRequest;
use App\Http\Requests\Backend\UpdateFileVersionRequest;
use App\Models\Backend\File;
use App\Models\Backend\FileVersion;
use App\Services\Backend\FileVersionService;
use Closure;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Throwable;

/**
 * Actions of the versions table on the dataset page. The service does the work, the Form Requests check the input.
 */
class FileVersionController extends Controller
{
    /**
     * Routes of the shared upload limit that belong to a window of the versions table.
     */
    private const UPLOAD_WINDOWS = [
        'files.versions.store' => 'add',
        'files.versions.attach-file' => 'attach',
        'files.versions.replace-file' => 'replace',
    ];

    public function __construct(private readonly FileVersionService $versions) {}

    public function store(StoreFileVersionRequest $request, File $file): RedirectResponse
    {
        return $this->done($file, 'add', null, 'Version added.', fn () => $this->versions->addVersion(
            $file,
            $request->validated(),
            $request->file('file'),
            $request->user(),
        ));
    }

    public function attachFile(AttachFileRequest $request, File $file): RedirectResponse
    {
        return $this->done($file, 'attach', FileVersionService::firstRecordedId($file->id), 'File attached.', fn () => $this->versions->attachFile(
            $file,
            $request->validated(),
            $request->file('file'),
            $request->user(),
        ));
    }

    public function update(UpdateFileVersionRequest $request, File $file, FileVersion $version): RedirectResponse
    {
        return $this->done($file, 'edit', $version->id, 'Version saved.', fn () => $this->versions->updateVersion(
            $file,
            $version,
            $request->validated(),
            $request->user(),
        ));
    }

    public function updateExistingDataset(UpdateExistingDatasetVersionRequest $request, File $file): RedirectResponse
    {
        return $this->done($file, 'edit', null, 'Version saved.', fn () => $this->versions->updateExistingDataset(
            $file,
            $request->validated(),
            $request->user(),
        ));
    }

    public function replaceFile(ReplaceVersionFileRequest $request, File $file, FileVersion $version): RedirectResponse
    {
        return $this->done($file, 'replace', $version->id, 'File replaced.', fn () => $this->versions->replaceFile(
            $file,
            $version,
            $request->validated(),
            $request->file('file'),
            $request->user(),
        ));
    }

    public function process(ProcessVersionRequest $request, File $file, FileVersion $version): RedirectResponse
    {
        return $this->done($file, 'process', $version->id, 'The version is switched on. The dataset now holds its file.', fn () => $this->versions->process(
            $file,
            $version,
            $request->validated(),
            $request->user(),
        ));
    }

    public function unprocess(UnprocessVersionRequest $request, File $file, FileVersion $version): RedirectResponse
    {
        return $this->done($file, 'unprocess', $version->id, 'The version is switched off.', fn () => $this->versions->unprocess(
            $file,
            $version,
            $request->user(),
        ));
    }

    public function reject(RejectVersionRequest $request, File $file, FileVersion $version): RedirectResponse
    {
        return $this->done($file, 'reject', $version->id, 'The version is rejected.', fn () => $this->versions->reject(
            $file,
            $version,
            $request->validated(),
            $request->user(),
        ));
    }

    public function unreject(UnrejectVersionRequest $request, File $file, FileVersion $version): RedirectResponse
    {
        return $this->done($file, 'unreject', $version->id, 'The rejection is undone.', fn () => $this->versions->unreject(
            $file,
            $version,
            $request->user(),
        ));
    }

    public function delete(DeleteVersionRequest $request, File $file, FileVersion $version): RedirectResponse
    {
        return $this->done($file, 'delete', $version->id, 'The version is marked as deleted.', fn () => $this->versions->markDeleted(
            $file,
            $version,
        ));
    }

    public function restore(RestoreVersionRequest $request, File $file, FileVersion $version): RedirectResponse
    {
        return $this->done($file, 'restore', $version->id, 'The version is restored.', fn () => $this->versions->restore(
            $file,
            $version,
        ));
    }

    /**
     * Downloads the file of a version under its exact file name.
     */
    public function download(File $file, FileVersion $version): StreamedResponse|RedirectResponse
    {
        if ($version->isFileMissing()) {
            return redirect()->back()->with('error', 'File not found');
        }

        return Storage::disk('public')->download(
            $version->file_path,
            FileVersionService::downloadName($version->file_name, $version->file_path),
        );
    }

    /**
     * The answer to a request over the upload limit. A request of a window returns to it, with the typed text and the
     * message, "Upload New File" returns to its form.
     */
    public static function tooManyUploads(Request $request, int $seconds): RedirectResponse
    {
        $message = "Too many uploads, please try again in {$seconds} seconds.";
        $window = self::UPLOAD_WINDOWS[$request->route()?->getName()] ?? null;

        if ($window === null) {
            return back()->withInput()->with('error', $message);
        }

        $fileId = (int) self::routeKey($request->route('file'));
        $versionId = match ($window) {
            'replace' => (int) self::routeKey($request->route('version')),
            'attach' => FileVersionService::firstRecordedId($fileId),
            default => null,
        };

        return redirect()->to(FileVersionService::returnUrl($fileId, $request->input('return_to')))
            ->withInput()
            ->with('version_window', ['key' => $window, 'version_id' => $versionId])
            ->withErrors(['version' => $message], 'version');
    }

    private static function routeKey(mixed $parameter): mixed
    {
        return $parameter instanceof Model ? $parameter->getKey() : $parameter;
    }

    /**
     * Runs the action. A refusal reopens the window on the dataset page with the typed text. Any other failure is
     * reported and shown as a clear message in the same window, never as an error page and never with its text.
     */
    private function done(File $file, string $window, ?int $versionId, string $message, Closure $action): RedirectResponse
    {
        try {
            $action();
        } catch (ValidationException $exception) {
            $this->reopenWindow($window, $versionId);

            throw $exception->redirectTo(FileVersionService::returnUrl($file, request()->input('return_to')));
        } catch (Throwable $exception) {
            if (FileVersionService::mustPropagate($exception)) {
                throw $exception;
            }

            report($exception);
            $this->reopenWindow($window, $versionId);

            return redirect()->to(FileVersionService::returnUrl($file, request()->input('return_to')))
                ->withInput()
                ->withErrors(['version' => 'The change could not be saved. Nothing was saved. Try once more. If it keeps failing, tell the administrator.'], 'version');
        }

        return redirect()->to(FileVersionService::returnUrl($file, request()->input('return_to')))->with('success', $message);
    }

    private function reopenWindow(string $window, ?int $versionId): void
    {
        session()->flash('version_window', ['key' => $window, 'version_id' => $versionId]);
    }
}
