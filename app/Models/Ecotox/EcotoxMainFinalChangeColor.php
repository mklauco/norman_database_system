<?php

declare(strict_types=1);

namespace App\Models\Ecotox;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * Mirrors the legacy table ecotox.ecotox3_change_color (the colour of each edited cell of ecotox_main_3); rows legacy no longer has are hidden by soft delete.
 */
class EcotoxMainFinalChangeColor extends Model
{
    use SoftDeletes;

    /**
     * @var string
     */
    protected $table = 'ecotox_main_3_change_colors';

    /**
     * @var list<string>
     */
    protected $fillable = [
        'ecotox_id',
        'column_name',
        'color',
        'user_id',
    ];

    /**
     * @var array<string, string>
     */
    protected $casts = [
        'color' => 'integer',
        'user_id' => 'integer',
    ];

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
