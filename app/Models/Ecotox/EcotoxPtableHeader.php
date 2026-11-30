<?php

declare(strict_types=1);

namespace App\Models\Ecotox;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * One PNEC record field of the PNEC derivation tool and the Quality Target edit form (legacy ecotox.ptable_header).
 */
class EcotoxPtableHeader extends Model
{
    use SoftDeletes;

    /**
     * @var string
     */
    protected $table = 'ecotox_ptable_header';

    /**
     * @var list<string>
     */
    protected $fillable = [
        'ptab_id',
        'ptab_group',
        'ptab_h',
        'ptab_edit',
        'ptab_type',
        'ptab_name',
        'ptab_description',
        'ptab_mandatory_upload',
        'tab_id',
        'ptab_mandatory_pnec_derivation',
        'ptab_edit_pnec_derivation',
        'ptab_pnec_derivation',
        'ptab_order',
        'ptab_order_pnec_derivation',
        'p_tab_show',
    ];

    /**
     * @var array<string, string>
     */
    protected $casts = [
        'ptab_id' => 'integer',
        'ptab_edit' => 'integer',
        'tab_id' => 'integer',
        'ptab_order' => 'integer',
        'ptab_order_pnec_derivation' => 'integer',
        'p_tab_show' => 'integer',
    ];

    /**
     * @return HasMany<EcotoxPtableValue, $this>
     */
    public function values(): HasMany
    {
        return $this->hasMany(EcotoxPtableValue::class, 'ptab_id', 'ptab_id');
    }
}
