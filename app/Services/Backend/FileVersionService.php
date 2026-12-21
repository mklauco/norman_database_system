<?php

declare(strict_types=1);

namespace App\Services\Backend;

use App\Models\Backend\File;
use App\Models\Backend\FileVersion;
use App\Models\User;
use DateTimeInterface;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Arr;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use OwenIt\Auditing\Models\Audit;
use RuntimeException;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Throwable;

/**
 * Everything that changes versions of uploaded DCT files (specification sections 2, 3 and 4).
 *
 * Every action is one transaction that locks the `files` row first and re-reads the version inside the lock.
 * No physical file is ever deleted, moved or overwritten, except the newly stored file of a request that failed.
 * Every change is saved through Eloquent models, so that the audit log sees it.
 */
class FileVersionService
{
    public const UPLOAD_FOLDER = 'uploads';

    /**
     * Delivery details a person may send for a version.
     *
     * @var list<string>
     */
    public const DELIVERY_FIELDS = [
        'version_name',
        'sender_first_name',
        'sender_last_name',
        'sender_email',
        'sender_organisation',
        'received_by',
        'received_at',
        'email_text',
        'change_notes',
    ];

    /**
     * Processing details, changed by a super_admin only.
     *
     * @var list<string>
     */
    public const PROCESSING_FIELDS = ['processed_by', 'processed_at', 'processing_notes'];

    /**
     * Fields of the dataset that come from the form.
     *
     * @var list<string>
     */
    public const DATASET_FIELDS = [
        'name',
        'description',
        'template_id',
        'database_entity_id',
        'project_id',
        'processing_notes',
        'is_protected',
        'number_of_records',
        'uploaded_by',
        'doi',
        'main_id_from',
        'main_id_to',
        'analysis_number',
        'source_id_from',
        'source_id_to',
        'source_number',
        'method_id_from',
        'method_id_to',
        'method_number',
        'list_type',
        'note',
        'matrice_dct',
    ];

    /**
     * Time zone of the people who use the pages. "Today" and "not in the future" are decided in it.
     */
    public const TIMEZONE = 'Europe/Bratislava';

    private const DISK = 'public';

    /**
     * Midnight of today in the time zone of the people who use the pages.
     */
    public static function today(): Carbon
    {
        return now(self::TIMEZONE)->startOfDay();
    }

    /**
     * Line breaks of every text are saved and counted as one LF, whatever the browser sent.
     */
    public static function normaliseLineBreaks(string $text): string
    {
        return str_replace(["\r\n", "\r"], "\n", $text);
    }

    /**
     * A value in the form in which an input and a stored value are compared: no outer spaces, one kind of line break.
     */
    public static function comparable(mixed $value): string
    {
        if ($value === null) {
            return '';
        }

        if ($value instanceof DateTimeInterface) {
            return $value->format('Y-m-d');
        }

        if (is_bool($value)) {
            return $value ? '1' : '0';
        }

        if (! is_scalar($value)) {
            return "\0not-a-scalar";
        }

        return trim(self::normaliseLineBreaks((string) $value));
    }

    /**
     * Drops the fields whose value only differs from the stored one by line breaks or outer spaces, so that
     * old values are never rewritten and no empty audit entry appears.
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    public static function withoutUnchanged(array $data, Model $current): array
    {
        return array_filter(
            $data,
            fn (mixed $value, string $field): bool => self::comparable($value) !== self::comparable($current->getAttribute($field)),
            ARRAY_FILTER_USE_BOTH,
        );
    }

    /**
     * Exceptions that the framework turns into the right answer (403, 404, 422, login, a prepared response).
     * Every other exception of an action is reported and shown as a clear message.
     */
    public static function mustPropagate(Throwable $exception): bool
    {
        return $exception instanceof ValidationException
            || $exception instanceof AuthorizationException
            || $exception instanceof AuthenticationException
            || $exception instanceof ModelNotFoundException
            || $exception instanceof HttpExceptionInterface
            || $exception instanceof HttpResponseException;
    }

    /**
     * The id of the first recorded version of a dataset, the one that "Attach file" fills.
     */
    public static function firstRecordedId(int $fileId): ?int
    {
        $id = FileVersion::query()->where('file_id', $fileId)->where('is_first_recorded', true)->value('id');

        return $id === null ? null : (int) $id;
    }

    /**
     * Users who can be named as the receiver of a delivery.
     *
     * @return EloquentCollection<int, User>
     */
    public function receivers(): EloquentCollection
    {
        return $this->usersWithRole(['admin', 'super_admin']);
    }

    /**
     * Users who can be named as the person who loaded a version into the database.
     *
     * @return EloquentCollection<int, User>
     */
    public function processors(): EloquentCollection
    {
        return $this->usersWithRole(['super_admin']);
    }

    /**
     * The dataset page a version action returns to. Only the two known pages are possible, any other value gives the
     * view page.
     */
    public static function returnUrl(File|int|string $file, mixed $returnTo): string
    {
        return route($returnTo === 'edit' ? 'files.edit' : 'files.show', $file);
    }

    /**
     * Data for the versions table of the dataset page.
     *
     * @return array{versions: EloquentCollection<int, FileVersion>, datasetHasProcessedVersion: bool, versionAudits: Collection<int, Collection<int, Audit>>, receivers: EloquentCollection<int, User>, processors: EloquentCollection<int, User>, currentFileMissing: bool, fallbackFileName: ?string}
     */
    public function pageData(File $file): array
    {
        $versions = $file->versions()
            ->with(['receiver', 'uploader', 'processor'])
            ->orderByDesc('id')
            ->get();

        $versionAudits = $versions->isEmpty()
            ? collect()
            : Audit::query()
                ->where('auditable_type', FileVersion::class)
                ->whereIn('auditable_id', $versions->pluck('id'))
                ->with('user')
                ->orderByDesc('id')
                ->get()
                ->groupBy('auditable_id');

        $this->decorateAudits($versionAudits->flatten(), $versions->keyBy('id'));

        return [
            'versions' => $versions,
            'datasetHasProcessedVersion' => $versions->contains('is_processed', true),
            'versionAudits' => $versionAudits,
            'receivers' => $this->receivers(),
            'processors' => $this->processors(),
            'currentFileMissing' => ! $file->existsOnDisk(),
            'fallbackFileName' => $versions->firstWhere('is_first_recorded', true)?->file_name,
        ];
    }

    /**
     * The latest audit entries of the dataset and of all its versions.
     *
     * @return array{0: Collection<int, Audit>, 1: int}
     */
    public function datasetAudits(File $file, Collection $versionsById, int $limit): array
    {
        $query = Audit::query()->where(function ($any) use ($file, $versionsById): void {
            $any->where(fn ($own) => $own
                ->where('auditable_type', File::class)
                ->where('auditable_id', $file->id))
                ->orWhere(fn ($versions) => $versions
                    ->where('auditable_type', FileVersion::class)
                    ->whereIn('auditable_id', $versionsById->keys()));
        });

        $audits = (clone $query)->with('user')->orderByDesc('id')->limit($limit)->get();
        $this->decorateAudits($audits, $versionsById);

        return [$audits, $query->count()];
    }

    /**
     * Sets dataset_id and version_label on audit entries of File and FileVersion, with one query at most.
     *
     * @param  iterable<Audit>  $audits
     * @param  Collection<int, FileVersion>|null  $versionsById
     */
    public function decorateAudits(iterable $audits, ?Collection $versionsById = null): void
    {
        if ($versionsById === null) {
            $ids = collect($audits)
                ->where('auditable_type', FileVersion::class)
                ->pluck('auditable_id')
                ->unique()
                ->values();

            $versionsById = $ids->isEmpty()
                ? collect()
                : FileVersion::query()
                    ->whereIn('id', $ids)
                    ->get(['id', 'file_id', 'version_name', 'is_first_recorded'])
                    ->keyBy('id');
        }

        foreach ($audits as $audit) {
            if ($audit->auditable_type === FileVersion::class) {
                $version = $versionsById->get($audit->auditable_id);
                $audit->setAttribute('dataset_id', $version?->file_id);
                $audit->setAttribute('version_label', $version?->label());
            } else {
                $audit->setAttribute('dataset_id', $audit->auditable_id);
                $audit->setAttribute('version_label', null);
            }
        }
    }

    /**
     * "Upload New File": the dataset and its first recorded version in one transaction.
     *
     * @param  array<string, mixed>  $data  validated() of the request
     */
    public function createDataset(array $data, UploadedFile $upload, User $user): File
    {
        $stored = [];

        try {
            return DB::transaction(function () use ($data, $upload, $user, &$stored): File {
                $checksum = $this->checksumOfUpload($upload);
                $this->guardDuplicates($checksum, null, (bool) ($data['confirm_duplicate'] ?? false), 'default');

                $columns = $this->uploadColumns($upload, $stored[] = $this->storeUpload($upload), $checksum);
                $now = now();

                $file = new File(Arr::only($data, self::DATASET_FIELDS));
                $file->forceFill([
                    'name' => $data['name'] ?? $columns['file_name'],
                    'original_name' => $columns['file_name'],
                    'file_path' => $columns['file_path'],
                    'file_size' => $columns['file_size'],
                    'mime_type' => $columns['mime_type'],
                    'uploaded_by' => $data['uploaded_by'] ?? $user->id,
                    'uploaded_at' => $now,
                    'is_deleted' => false,
                    'is_protected' => (bool) ($data['is_protected'] ?? false),
                    'number_of_records' => $data['number_of_records'] ?? 0,
                ])->save();

                FileVersion::create(Arr::only($data, self::DELIVERY_FIELDS) + $columns + [
                    'file_id' => $file->id,
                    'is_first_recorded' => true,
                    'is_older_version' => false,
                    'is_file_replaced' => false,
                    'uploaded_by' => $user->id,
                    'uploaded_at' => $now,
                    'is_processed' => false,
                    'is_rejected' => false,
                    'is_deleted' => false,
                ]);

                return $file;
            });
        } catch (Throwable $e) {
            $this->discardStored($stored);

            throw $e;
        }
    }

    /**
     * "Add version": a new version, or an older version when is_older_version is set. `files` does not change.
     *
     * @param  array<string, mixed>  $data  validated() of the request
     */
    public function addVersion(File $file, array $data, UploadedFile $upload, User $user): FileVersion
    {
        $stored = [];

        try {
            return DB::transaction(function () use ($file, $data, $upload, $user, &$stored): FileVersion {
                $locked = $this->lockFile($file);
                $this->copyDatasetIfNeeded($locked);

                $checksum = $this->checksumOfUpload($upload);
                $this->guardDuplicates($checksum, $locked->id, (bool) ($data['confirm_duplicate'] ?? false));

                $columns = $this->uploadColumns($upload, $stored[] = $this->storeUpload($upload), $checksum);

                return FileVersion::create(Arr::only($data, self::DELIVERY_FIELDS) + $columns + [
                    'file_id' => $locked->id,
                    'is_first_recorded' => false,
                    'is_older_version' => (bool) ($data['is_older_version'] ?? false),
                    'is_file_replaced' => false,
                    'uploaded_by' => $user->id,
                    'uploaded_at' => now(),
                    'is_processed' => false,
                    'is_rejected' => false,
                    'is_deleted' => false,
                ]);
            });
        } catch (Throwable $e) {
            $this->discardStored($stored);

            throw $e;
        }
    }

    /**
     * "Attach file": fills the missing file of the first recorded version of an existing dataset.
     *
     * @param  array<string, mixed>  $data  validated() of the request
     */
    public function attachFile(File $file, array $data, UploadedFile $upload, User $user): FileVersion
    {
        $stored = [];

        try {
            return DB::transaction(function () use ($file, $data, $upload, $user, &$stored): FileVersion {
                $locked = $this->lockFile($file);

                $first = FileVersion::query()
                    ->where('file_id', $locked->id)
                    ->where('is_first_recorded', true)
                    ->lockForUpdate()
                    ->first();

                if ($first === null) {
                    if ($locked->existsOnDisk()) {
                        throw $this->refuse('The file of this dataset is not missing, there is nothing to attach.');
                    }

                    $first = $this->copyDataset($locked);
                }

                if (! $first->isCopy()) {
                    throw $this->refuse('Only the missing file of a dataset that existed before version tracking can be attached. Use "Replace file" instead.');
                }

                if (! $first->isFileMissing()) {
                    throw $this->refuse('The file of this version is not missing, there is nothing to attach.');
                }

                $checksum = $this->checksumOfUpload($upload);
                $this->guardDuplicates($checksum, $locked->id, (bool) ($data['confirm_duplicate'] ?? false));

                $first->fill($this->uploadColumns($upload, $stored[] = $this->storeUpload($upload), $checksum) + [
                    'uploaded_by' => $user->id,
                    'uploaded_at' => now(),
                ])->save();

                if ($this->filesHolds($first)) {
                    $this->syncFile($locked, $first);
                }

                return $first;
            });
        } catch (Throwable $e) {
            $this->discardStored($stored);

            throw $e;
        }
    }

    /**
     * "Replace file": the version takes a new file. The old file stays on the disk.
     *
     * A deleted version and the frozen file of a copy are refused.
     *
     * @param  array<string, mixed>  $data  validated() of the request
     */
    public function replaceFile(File $file, FileVersion $version, array $data, UploadedFile $upload, User $user): FileVersion
    {
        $stored = [];

        try {
            return DB::transaction(function () use ($file, $version, $data, $upload, $user, &$stored): FileVersion {
                $locked = $this->lockFile($file);
                $current = $this->lockVersion($locked, $version);

                if ($current->is_deleted) {
                    throw $this->refuse('A deleted version cannot be changed. Restore it first.');
                }

                if ($current->isFileFrozen()) {
                    throw $this->refuse('The file of this version was copied from the dataset and cannot be replaced. Add a new version instead.');
                }

                $checksum = $this->checksumOfUpload($upload);
                $this->guardDuplicates($checksum, $locked->id, (bool) ($data['confirm_duplicate'] ?? false));

                $holds = $this->filesHolds($current);

                $current->fill($this->uploadColumns($upload, $stored[] = $this->storeUpload($upload), $checksum) + [
                    'is_file_replaced' => true,
                    'uploaded_by' => $user->id,
                    'uploaded_at' => now(),
                ])->save();

                if ($holds) {
                    $this->syncFile($locked, $current);
                }

                return $current;
            });
        } catch (Throwable $e) {
            $this->discardStored($stored);

            throw $e;
        }
    }

    /**
     * "Edit": delivery details, and processing details for a super_admin. A deleted version is refused.
     *
     * @param  array<string, mixed>  $data  validated() of the request
     */
    public function updateVersion(File $file, FileVersion $version, array $data, User $user): FileVersion
    {
        return DB::transaction(function () use ($file, $version, $data, $user): FileVersion {
            $locked = $this->lockFile($file);
            $current = $this->lockVersion($locked, $version);

            if ($current->is_deleted) {
                throw $this->refuse('A deleted version cannot be changed. Restore it first.');
            }

            $current->fill($this->changedDetails($data, $current, $user))->save();

            return $current;
        });
    }

    /**
     * "Edit" of an existing dataset without a recorded version: its current file becomes the first recorded version,
     * together with the details. Without any change nothing is recorded.
     *
     * @param  array<string, mixed>  $data  validated() of the request
     */
    public function updateExistingDataset(File $file, array $data, User $user): FileVersion
    {
        return DB::transaction(function () use ($file, $data, $user): FileVersion {
            $locked = $this->lockFile($file);

            if (FileVersion::query()->where('file_id', $locked->id)->exists()) {
                throw $this->refuse('Somebody has recorded a version of this dataset in the meantime. Close this window and edit that version.');
            }

            $first = $this->copyDataset($locked);
            $details = $this->changedDetails($data, $first, $user);

            if ($details === []) {
                throw $this->refuse('Nothing was filled in, so nothing was saved.');
            }

            $first->fill($details)->save();

            return $first;
        });
    }

    /**
     * The details that differ from the stored ones. Processing details only for a super_admin.
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function changedDetails(array $data, FileVersion $version, User $user): array
    {
        $allowed = $user->hasRole('super_admin')
            ? [...self::DELIVERY_FIELDS, ...self::PROCESSING_FIELDS]
            : self::DELIVERY_FIELDS;

        return self::withoutUnchanged(Arr::only($data, $allowed), $version);
    }

    /**
     * Switches the "Processed" toggle on. The other version that is on is switched off first.
     *
     * @param  array<string, mixed>  $data  validated() of the request
     */
    public function process(File $file, FileVersion $version, array $data, User $user): FileVersion
    {
        $this->requireSuperAdmin($user);

        return DB::transaction(function () use ($file, $version, $data): FileVersion {
            $locked = $this->lockFile($file);
            $current = $this->lockVersion($locked, $version);

            if ($current->is_deleted || $current->is_rejected) {
                throw $this->refuse('A deleted or rejected version cannot be switched on.');
            }

            if ($current->is_processed) {
                throw $this->refuse('This version is already switched on.');
            }

            FileVersion::query()
                ->where('file_id', $locked->id)
                ->where('is_processed', true)
                ->where('id', '!=', $current->id)
                ->lockForUpdate()
                ->get()
                ->each(function (FileVersion $other): void {
                    $other->is_processed = false;
                    $other->save();
                });

            $current->fill(['is_processed' => true] + self::withoutUnchanged(Arr::only($data, self::PROCESSING_FIELDS), $current))->save();
            $this->syncFile($locked, $current);

            return $current;
        });
    }

    /**
     * Switches the toggle off. `files` takes the file of the first recorded version. processed_* values stay.
     */
    public function unprocess(File $file, FileVersion $version, User $user): FileVersion
    {
        $this->requireSuperAdmin($user);

        return DB::transaction(function () use ($file, $version): FileVersion {
            $locked = $this->lockFile($file);
            $current = $this->lockVersion($locked, $version);

            if (! $current->is_processed) {
                throw $this->refuse('This version is not switched on.');
            }

            $current->is_processed = false;
            $current->save();

            $first = FileVersion::query()
                ->where('file_id', $locked->id)
                ->where('is_first_recorded', true)
                ->first();

            if ($first !== null) {
                $this->syncFile($locked, $first);
            }

            return $current;
        });
    }

    /**
     * Rejects a version that was delivered but will not be used. It stays and can be undone.
     *
     * @param  array<string, mixed>  $data  validated() of the request
     */
    public function reject(File $file, FileVersion $version, array $data, User $user): FileVersion
    {
        $this->requireSuperAdmin($user);

        return DB::transaction(function () use ($file, $version, $data): FileVersion {
            $locked = $this->lockFile($file);
            $current = $this->lockVersion($locked, $version);

            if ($current->is_deleted) {
                throw $this->refuse('A deleted version cannot be rejected. Restore it first.');
            }

            if ($current->is_rejected) {
                throw $this->refuse('This version is already rejected.');
            }

            if ($current->is_processed) {
                throw $this->refuse('This version is in the database. Switch it off first.');
            }

            $current->fill([
                'is_rejected' => true,
                'rejection_reason' => $data['rejection_reason'] ?? null,
            ])->save();

            return $current;
        });
    }

    /**
     * Undoes a rejection. The reason stays in the row and in the audit log.
     */
    public function unreject(File $file, FileVersion $version, User $user): FileVersion
    {
        $this->requireSuperAdmin($user);

        return DB::transaction(function () use ($file, $version): FileVersion {
            $locked = $this->lockFile($file);
            $current = $this->lockVersion($locked, $version);

            if (! $current->is_rejected) {
                throw $this->refuse('This version is not rejected.');
            }

            $current->is_rejected = false;
            $current->save();

            return $current;
        });
    }

    /**
     * Marks a version uploaded by mistake as deleted. The row and its file stay.
     */
    public function markDeleted(File $file, FileVersion $version): FileVersion
    {
        return DB::transaction(function () use ($file, $version): FileVersion {
            $locked = $this->lockFile($file);
            $current = $this->lockVersion($locked, $version);

            if ($current->is_deleted) {
                throw $this->refuse('This version is already marked as deleted.');
            }

            if ($current->is_first_recorded) {
                throw $this->refuse('The first recorded version cannot be marked as deleted.');
            }

            if ($current->is_processed) {
                throw $this->refuse('This version is in the database. Switch it off first.');
            }

            $current->is_deleted = true;
            $current->save();

            return $current;
        });
    }

    /**
     * Restores a version marked as deleted, unless the same file is already another version of the dataset.
     */
    public function restore(File $file, FileVersion $version): FileVersion
    {
        return DB::transaction(function () use ($file, $version): FileVersion {
            $locked = $this->lockFile($file);
            $current = $this->lockVersion($locked, $version);

            if (! $current->is_deleted) {
                throw $this->refuse('This version is not marked as deleted.');
            }

            if ($current->checksum !== null && FileVersion::query()
                ->where('file_id', $locked->id)
                ->where('checksum', $current->checksum)
                ->where('is_deleted', false)
                ->exists()) {
                throw $this->refuse('The same file is already another version of this dataset.');
            }

            $current->is_deleted = false;
            $current->save();

            return $current;
        });
    }

    /**
     * File name for the download header. The exact name, except characters that no header can carry.
     */
    public static function downloadName(?string $name, ?string $path): string
    {
        $name = trim((string) $name);

        if ($name === '') {
            $name = basename((string) $path);
        }

        $name = preg_replace('/[\x00-\x1F\x7F\/\\\\]/', '_', $name) ?? '';

        return $name === '' ? 'download' : $name;
    }

    /**
     * @param  list<string>  $roles
     * @return EloquentCollection<int, User>
     */
    private function usersWithRole(array $roles): EloquentCollection
    {
        return User::query()
            ->role($roles)
            ->select('users.id', 'users.first_name', 'users.last_name')
            ->orderBy('users.last_name')
            ->orderBy('users.first_name')
            ->get();
    }

    private function requireSuperAdmin(User $user): void
    {
        if (! $user->hasRole('super_admin')) {
            throw new AuthorizationException('Only a super_admin can do this.');
        }
    }

    private function lockFile(File $file): File
    {
        return File::query()->whereKey($file->getKey())->lockForUpdate()->firstOrFail();
    }

    private function lockVersion(File $file, FileVersion $version): FileVersion
    {
        return FileVersion::query()
            ->whereKey($version->getKey())
            ->where('file_id', $file->getKey())
            ->lockForUpdate()
            ->firstOrFail();
    }

    /**
     * A refusal that the page shows in the window, as a validation error of the "version" bag.
     */
    private function refuse(string $message, string $bag = 'version'): ValidationException
    {
        return ValidationException::withMessages(['version' => $message])->errorBag($bag);
    }

    /**
     * The same file in the same dataset is refused (a deleted version does not count). The same file in other
     * datasets is refused once, with the list of those datasets, until the person confirms it.
     */
    private function guardDuplicates(string $checksum, ?int $fileId, bool $confirmed, string $bag = 'version'): void
    {
        $rows = FileVersion::query()
            ->where('checksum', $checksum)
            ->where('is_deleted', false)
            ->pluck('file_id')
            ->unique();

        if ($fileId !== null && $rows->contains($fileId)) {
            throw $this->refuse('The same file is already a version of this dataset.', $bag);
        }

        $others = $rows->reject(fn (int $id): bool => $id === $fileId)->values();

        if ($others->isNotEmpty() && ! $confirmed) {
            session()->flash('duplicate_file_ids', $others->all());

            throw ValidationException::withMessages([
                'confirm_duplicate' => 'The same file is already in another dataset. Tick "Upload it anyway" and choose the file again to continue.',
            ])->errorBag($bag);
        }
    }

    /**
     * Copies the `files` row of an existing dataset as its first recorded version, once.
     */
    private function copyDatasetIfNeeded(File $locked): void
    {
        if (! FileVersion::query()->where('file_id', $locked->id)->exists()) {
            $this->copyDataset($locked);
        }
    }

    /**
     * The copy starts as processed, with empty processed_by and processed_at. Null values are copied as null.
     * The physical file is not touched. The checksum is calculated only when the file is on the disk.
     */
    private function copyDataset(File $locked): FileVersion
    {
        $row = (array) DB::table('files')->where('id', $locked->id)->first();
        $path = $row['file_path'] ?? null;
        $onDisk = is_string($path) && $path !== '' && Storage::disk(self::DISK)->exists($path);

        return FileVersion::create([
            'file_id' => $locked->id,
            'is_first_recorded' => true,
            'is_older_version' => false,
            'file_name' => $row['original_name'] ?? null,
            'file_path' => $path,
            'file_size' => $row['file_size'] ?? null,
            'mime_type' => $row['mime_type'] ?? null,
            'checksum' => $onDisk ? $this->checksumOfStored($path) : null,
            'is_file_replaced' => false,
            'uploaded_by' => $row['uploaded_by'] ?? null,
            'uploaded_at' => $row['uploaded_at'] ?? null,
            'is_processed' => true,
            'processing_notes' => $row['processing_notes'] ?? null,
            'is_rejected' => false,
            'files_record' => $row,
            'is_deleted' => false,
        ]);
    }

    /**
     * `files` holds the version that is in the database, or the first recorded one when none is.
     */
    private function filesHolds(FileVersion $version): bool
    {
        if ($version->is_processed) {
            return true;
        }

        return $version->is_first_recorded
            && ! FileVersion::query()->where('file_id', $version->file_id)->where('is_processed', true)->exists();
    }

    /**
     * `files` takes the file of a version and nothing else.
     */
    private function syncFile(File $file, FileVersion $source): void
    {
        $file->forceFill([
            'file_path' => $source->file_path,
            'original_name' => $source->file_name,
            'file_size' => $source->file_size,
            'mime_type' => $source->mime_type,
            'uploaded_at' => $source->uploaded_at,
        ])->save();
    }

    /**
     * @return array{file_name: string, file_path: string, file_size: int, mime_type: ?string, checksum: string}
     */
    private function uploadColumns(UploadedFile $upload, string $path, string $checksum): array
    {
        return [
            'file_name' => $upload->getClientOriginalName(),
            'file_path' => $path,
            'file_size' => (int) $upload->getSize(),
            'mime_type' => $upload->getMimeType(),
            'checksum' => $checksum,
        ];
    }

    /**
     * Stores the upload under a random name that was never used, with a safe extension.
     */
    private function storeUpload(UploadedFile $upload): string
    {
        $disk = Storage::disk(self::DISK);
        $extension = strtolower(pathinfo($upload->getClientOriginalName(), PATHINFO_EXTENSION));

        do {
            $path = self::UPLOAD_FOLDER.'/'.Str::uuid()->toString().'.'.$extension;
        } while ($disk->exists($path));

        $stored = $upload->storeAs(self::UPLOAD_FOLDER, basename($path), self::DISK);

        if (! is_string($stored)) {
            throw new RuntimeException('The uploaded file could not be stored.');
        }

        return $stored;
    }

    /**
     * Removes the files stored by a request that failed. Nothing else is ever deleted.
     *
     * @param  list<string>  $paths
     */
    private function discardStored(array $paths): void
    {
        foreach ($paths as $path) {
            Storage::disk(self::DISK)->delete($path);
        }
    }

    private function checksumOfUpload(UploadedFile $upload): string
    {
        $hash = hash_file('sha256', (string) $upload->getRealPath());

        if ($hash === false) {
            throw new RuntimeException('The checksum of the uploaded file could not be calculated.');
        }

        return $hash;
    }

    private function checksumOfStored(string $path): ?string
    {
        $stream = Storage::disk(self::DISK)->readStream($path);

        if (! is_resource($stream)) {
            return null;
        }

        $context = hash_init('sha256');
        hash_update_stream($context, $stream);
        fclose($stream);

        return hash_final($context);
    }
}
