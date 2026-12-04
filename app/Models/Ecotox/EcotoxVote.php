<?php

declare(strict_types=1);

namespace App\Models\Ecotox;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * Mirrors the legacy table ecotox.ecotox_vote; rows legacy no longer has are hidden by soft delete.
 */
class EcotoxVote extends Model
{
    use SoftDeletes;

    /**
     * @var string
     */
    protected $table = 'ecotox_vote';

    /**
     * @var list<string>
     */
    protected $fillable = [
        'ecotox_id',
        'type_matrix',
        'user_id',
        'key_value',
    ];

    /**
     * @var array<string, string>
     */
    protected $casts = [
        'type_matrix' => 'integer',
        'user_id' => 'integer',
    ];
}
