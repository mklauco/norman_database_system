<?php

declare(strict_types=1);

namespace App\Models\Ecotox;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * Mirrors the legacy table ecotox.ecotox_vote_lowest_add; rows legacy no longer has are hidden by soft delete.
 */
class EcotoxVoteLowestAdd extends Model
{
    use SoftDeletes;

    /**
     * @var string
     */
    protected $table = 'ecotox_vote_lowest_add';

    /**
     * @var list<string>
     */
    protected $fillable = [
        'lowest_id',
        'der_id',
        'norman_pnec_id',
        'lowesta_id',
        'key_value',
    ];

    /**
     * @var array<string, string>
     */
    protected $casts = [
        'lowest_id' => 'integer',
        'key_value' => 'integer',
    ];
}
