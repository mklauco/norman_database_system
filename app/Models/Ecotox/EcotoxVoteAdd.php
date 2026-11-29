<?php

declare(strict_types=1);

namespace App\Models\Ecotox;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * Mirrors the legacy table ecotox.ecotox_vote_add; rows legacy no longer has are hidden by soft delete.
 */
class EcotoxVoteAdd extends Model
{
    use SoftDeletes;

    /**
     * @var string
     */
    protected $table = 'ecotox_vote_add';

    /**
     * @var list<string>
     */
    protected $fillable = [
        'der_id',
        'ecotox_id',
        'key_value',
    ];

    /**
     * @var array<string, string>
     */
    protected $casts = [
        'der_id' => 'integer',
    ];
}
