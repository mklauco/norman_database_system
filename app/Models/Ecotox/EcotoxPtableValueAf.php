<?php

declare(strict_types=1);

namespace App\Models\Ecotox;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * An allowed assessment factor per PNEC type qualifier (legacy ecotox.ptable_value_af).
 */
class EcotoxPtableValueAf extends Model
{
    use SoftDeletes;

    /**
     * @var string
     */
    protected $table = 'ecotox_ptable_value_af';

    /**
     * @var list<string>
     */
    protected $fillable = [
        'pnec_type_qualifier',
        'AF',
    ];

    /**
     * @var array<string, string>
     */
    protected $casts = [
        'AF' => 'integer',
    ];
}
