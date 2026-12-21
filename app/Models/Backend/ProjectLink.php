<?php

declare(strict_types=1);

namespace App\Models\Backend;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ProjectLink extends Model
{
    protected $table = 'project_links';

    /**
     * @var list<string>
     */
    protected $fillable = [
        'project_id',
        'link',
    ];

    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class);
    }
}
