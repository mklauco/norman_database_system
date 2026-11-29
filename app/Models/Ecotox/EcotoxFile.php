<?php

declare(strict_types=1);

namespace App\Models\Ecotox;

use App\Models\Backend\File;
use App\Models\Susdat\Substance;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * The Ecotox-only information of an uploaded file (legacy ecotox.upload_file); the general information is the related `files` row. Rows legacy no longer has are hidden by soft delete.
 */
class EcotoxFile extends Model
{
    use SoftDeletes;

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
