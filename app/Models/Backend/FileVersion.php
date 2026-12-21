<?php

declare(strict_types=1);

namespace App\Models\Backend;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Storage;
use OwenIt\Auditing\Auditable as AuditableTrait;
use OwenIt\Auditing\Contracts\Auditable;

/**
 * One version of an uploaded DCT dataset (one row of `files`). Rows are only added or changed, never deleted.
 */
class FileVersion extends Model implements Auditable
{
    use AuditableTrait;

    public const STATUS_PROCESSED = 'Processed, in the DB';

    public const STATUS_NOT_PROCESSED_YET = 'Not processed yet';

    public const STATUS_NOT_PROCESSED = 'Not processed';

    public const STATUS_REJECTED = 'Rejected';

    public const STATUS_DELETED = 'Deleted';

    protected $table = 'file_versions';

    /**
     * Only the service and the controllers fill these, always from validated() with explicit fields.
     *
     * @var list<string>
     */
    protected $fillable = [
        'file_id',
        'is_first_recorded',
        'is_older_version',
        'version_name',
        'file_name',
        'file_path',
        'file_size',
        'mime_type',
        'checksum',
        'is_file_replaced',
        'sender_first_name',
        'sender_last_name',
        'sender_email',
        'sender_organisation',
        'received_by',
        'received_at',
        'email_text',
        'change_notes',
        'uploaded_by',
        'uploaded_at',
        'is_processed',
        'processed_by',
        'processed_at',
        'processing_notes',
        'is_rejected',
        'rejection_reason',
        'files_record',
        'is_deleted',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'file_id' => 'integer',
            'is_first_recorded' => 'boolean',
            'is_older_version' => 'boolean',
            'file_size' => 'integer',
            'is_file_replaced' => 'boolean',
            'received_by' => 'integer',
            'received_at' => 'date:Y-m-d',
            'uploaded_by' => 'integer',
            'uploaded_at' => 'datetime',
            'is_processed' => 'boolean',
            'processed_by' => 'integer',
            'processed_at' => 'date:Y-m-d',
            'is_rejected' => 'boolean',
            'files_record' => 'array',
            'is_deleted' => 'boolean',
        ];
    }

    /**
     * Changes made by seeders and artisan commands are audited too, like for File.
     */
    public static function isAuditingEnabled(): bool
    {
        return (bool) Config::get('audit.enabled', true);
    }

    public function file(): BelongsTo
    {
        return $this->belongsTo(File::class);
    }

    public function receiver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'received_by');
    }

    public function uploader(): BelongsTo
    {
        return $this->belongsTo(User::class, 'uploaded_by');
    }

    public function processor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'processed_by');
    }

    /**
     * Rejected and Deleted are shown instead of the first three statuses, Deleted wins.
     */
    public function status(bool $datasetHasProcessedVersion): string
    {
        return match (true) {
            $this->is_deleted => self::STATUS_DELETED,
            $this->is_rejected => self::STATUS_REJECTED,
            $this->is_processed => self::STATUS_PROCESSED,
            $datasetHasProcessedVersion => self::STATUS_NOT_PROCESSED,
            default => self::STATUS_NOT_PROCESSED_YET,
        };
    }

    /**
     * A copy of a `files` row of a dataset that existed before version tracking.
     */
    public function isCopy(): bool
    {
        return is_array($this->files_record) && $this->files_record !== [];
    }

    public function isFileMissing(): bool
    {
        if ($this->file_path === null || $this->file_path === '') {
            return true;
        }

        return ! Storage::disk('public')->exists($this->file_path);
    }

    /**
     * The file of a copy can never be replaced.
     */
    public function isFileFrozen(): bool
    {
        return $this->isCopy();
    }

    public function firstRecordedSentence(): ?string
    {
        if (! $this->is_first_recorded) {
            return null;
        }

        if ($this->isCopy()) {
            $date = $this->created_at?->format('Y-m-d') ?? 'Unknown';

            return "Already in NDS when version tracking started for this dataset on {$date}. Who sent it was not recorded.";
        }

        return 'First file uploaded for this dataset.';
    }

    public function senderName(): ?string
    {
        $name = trim(trim((string) $this->sender_first_name).' '.trim((string) $this->sender_last_name));

        return $name === '' ? null : $name;
    }

    public function label(): string
    {
        $name = trim((string) $this->version_name);

        if ($name !== '') {
            return $name;
        }

        return $this->is_first_recorded ? 'First recorded' : 'Version '.$this->id;
    }

    public function getFormattedFileSizeAttribute(): ?string
    {
        if (! $this->file_size) {
            return null;
        }

        $bytes = $this->file_size;
        $units = ['B', 'KB', 'MB', 'GB', 'TB'];

        for ($i = 0; $bytes > 1024 && $i < count($units) - 1; $i++) {
            $bytes /= 1024;
        }

        return round($bytes, 2).' '.$units[$i];
    }
}
