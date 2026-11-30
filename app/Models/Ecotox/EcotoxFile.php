<?php

declare(strict_types=1);

namespace App\Models\Ecotox;

use App\Models\Backend\File;
use App\Models\Susdat\Substance;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Facades\Auth;

/**
 * The Ecotox-only information of an uploaded file (legacy ecotox.upload_file); the general information is the related `files` row. Rows legacy no longer has are hidden by soft delete.
 */
class EcotoxFile extends Model
{
    use SoftDeletes;

    /**
     * Legacy `upload_file.file_source`: the file id is held by `ecotox_main_3.study_available`.
     */
    public const SOURCE_STUDY = 1;

    /**
     * Legacy `upload_file.file_source`: the file id is held by `ecotox_pnec3.dossier_available` (and the derivation).
     */
    public const SOURCE_DOSSIER = 2;

    /**
     * Roles that may download (legacy fileAccess.php: login and edit access or admin).
     */
    public const DOWNLOAD_ROLES = ['super_admin', 'admin', 'ecotox'];

    /**
     * @var string
     */
    protected $table = 'ecotox_files';

    /**
     * @var list<string>
     */
    protected $fillable = [
        'file_id',
        'legacy_file_id',
        'file_source',
        'sus_id',
        'substance_id',
    ];

    /**
     * @var array<string, string>
     */
    protected $casts = [
        'file_id' => 'integer',
        'legacy_file_id' => 'integer',
        'file_source' => 'integer',
        'sus_id' => 'integer',
        'substance_id' => 'integer',
    ];

    /**
     * The uploaded file a record field points to (the field holds the legacy file id): its original name, and the
     * download address when the current user may download; null when the value is not a known file id of that source.
     *
     * @return array{name: string, url: ?string}|null
     */
    public static function linkFor(mixed $value, int $source): ?array
    {
        $text = trim((string) $value);
        if ($text === '' || ! ctype_digit($text) || (int) $text === 0) {
            return null;
        }

        $name = self::query()
            ->with('file:id,original_name')
            ->where('legacy_file_id', (int) $text)
            ->where('file_source', $source)
            ->first()?->file?->original_name;

        if ($name === null || $name === '') {
            return null;
        }

        $user = Auth::user();
        $mayDownload = $user !== null && $user->hasAnyRole(self::DOWNLOAD_ROLES);

        return [
            'name' => (string) $name,
            'url' => $mayDownload ? route('ecotox.file.download', ['source' => $source, 'fileId' => (int) $text]) : null,
        ];
    }

    /**
     * @return BelongsTo<File, $this>
     */
    public function file(): BelongsTo
    {
        return $this->belongsTo(File::class, 'file_id');
    }

    /**
     * @return BelongsTo<Substance, $this>
     */
    public function substance(): BelongsTo
    {
        return $this->belongsTo(Substance::class, 'substance_id');
    }
}
