<?php

declare(strict_types=1);

namespace App\Models\Ecotox;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * The qualifier, compartment and institution of a PNEC type (legacy ecotox.ptable_value_pnec_type).
 */
class EcotoxPtableValuePnecType extends Model
{
    use SoftDeletes;

    /**
     * @var string
     */
    protected $table = 'ecotox_ptable_value_pnec_type';

    /**
     * @var list<string>
     */
    protected $fillable = [
        'pnec_type',
        'pnec_type_qualifier',
        'matrix_habitat',
        'institution',
    ];
}
