<?php

declare(strict_types=1);

namespace App\Models\Ecotox;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * The country or region of an institution (legacy ecotox.ptable_value_region).
 */
class EcotoxPtableValueRegion extends Model
{
    use SoftDeletes;

    /**
     * @var string
     */
    protected $table = 'ecotox_ptable_value_region';

    /**
     * @var list<string>
     */
    protected $fillable = [
        'institution',
        'country_or_region',
    ];
}
