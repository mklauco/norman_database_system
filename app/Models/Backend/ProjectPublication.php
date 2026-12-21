<?php

declare(strict_types=1);

namespace App\Models\Backend;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ProjectPublication extends Model
{
    protected $table = 'project_publications';

    /**
     * @var list<string>
     */
    protected $fillable = [
        'project_id',
        'publication',
    ];

    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class);
    }
}
