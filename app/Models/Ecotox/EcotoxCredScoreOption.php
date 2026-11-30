<?php

declare(strict_types=1);

namespace App\Models\Ecotox;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * A CRED answer option and its points (legacy ecotox.cred_score_options): 1 not reported, 2 not applicable, 3 not fulfilled (0), 4 partially fulfilled (0.5), 5 fulfilled (1).
 */
class EcotoxCredScoreOption extends Model
{
    use SoftDeletes;

    /**
     * @var string
     */
    protected $table = 'ecotox_cred_score_options';

    /**
     * @var list<string>
     */
    protected $fillable = [
        'score',
        'score_name',
        'score_point',
    ];

    /**
     * @var array<string, string>
     */
    protected $casts = [
        'score' => 'integer',
        'score_point' => 'decimal:1',
    ];
}
