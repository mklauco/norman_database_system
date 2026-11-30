<?php

declare(strict_types=1);

namespace App\Models\Ecotox;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * One dropdown value of a PNEC record field (legacy ecotox.ptable_value).
 */
class EcotoxPtableValue extends Model
{
    use SoftDeletes;

    /**
     * @var string
     */
    protected $table = 'ecotox_ptable_value';

    /**
     * @var list<string>
     */
    protected $fillable = [
        'pval_id',
        'ptab_id',
        'pval_value',
    ];

    /**
     * @var array<string, string>
     */
    protected $casts = [
        'pval_id' => 'integer',
        'ptab_id' => 'integer',
    ];

    /**
     * @return BelongsTo<EcotoxPtableHeader, $this>
     */
    public function header(): BelongsTo
    {
        return $this->belongsTo(EcotoxPtableHeader::class, 'ptab_id', 'ptab_id');
    }
}
