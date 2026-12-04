<?php

declare(strict_types=1);

namespace App\Models\Ecotox;

use App\Models\Susdat\Substance;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * Mirrors the legacy table ecotox.ecotox_lowestpnec_add; rows legacy no longer has are hidden by soft delete.
 */
class EcotoxLowestPnecAdd extends Model
{
    use SoftDeletes;

    /**
     * @var string
     */
    protected $table = 'ecotox_lowestpnec_add';

    /**
     * @var list<string>
     */
    protected $fillable = [
        'lowesta_id',
        'lowesta_matrix',
        'sus_id',
        'lowest_id',
        'lowesta_pnec_type',
        'lowesta_institution',
        'lowesta_test_endpoint',
        'lowesta_justification',
        'lowesta_AF',
        'lowesta_pnec_value',
        'lowesta_derivation_method',
        'lowesta_editor',
        'lowesta_active',
        'lowesta_year',
        'base_name',
        'base_id',
        'substance_id',
    ];

    /**
     * @var array<string, string>
     */
    protected $casts = [
        'lowesta_id' => 'integer',
        'sus_id' => 'integer',
        'lowest_id' => 'integer',
        'lowesta_pnec_value' => 'float',
        'lowesta_editor' => 'integer',
        'lowesta_active' => 'integer',
        'lowesta_year' => 'datetime',
        'substance_id' => 'integer',
    ];

    /**
     * @return BelongsTo<Substance, $this>
     */
    public function substance(): BelongsTo
    {
        return $this->belongsTo(Substance::class, 'substance_id');
    }
}
