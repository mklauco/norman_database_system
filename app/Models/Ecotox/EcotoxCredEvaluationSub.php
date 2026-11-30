<?php

declare(strict_types=1);

namespace App\Models\Ecotox;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * One expert's score and comment on one CRED sub-question of one record (legacy ecotox.cred_evaluation_sub); rows legacy no longer has are hidden by soft delete.
 */
class EcotoxCredEvaluationSub extends Model
{
    use SoftDeletes;

    /**
     * @var string
     */
    protected $table = 'ecotox_cred_evaluation_sub';

    /**
     * @var list<string>
     */
    protected $fillable = [
        'ecotox_id',
        'user_id',
        'cred_sub_question_number',
        'score',
        'cred_data_comment',
        'cred_data_date',
    ];

    /**
     * @var array<string, string>
     */
    protected $casts = [
        'user_id' => 'integer',
        'score' => 'integer',
        'cred_data_date' => 'datetime',
    ];

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * @return BelongsTo<EcotoxFinal, $this>
     */
    public function ecotoxRecord(): BelongsTo
    {
        return $this->belongsTo(EcotoxFinal::class, 'ecotox_id', 'ecotox_id');
    }
}
