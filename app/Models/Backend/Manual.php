<?php

declare(strict_types=1);

namespace App\Models\Backend;

use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use OwenIt\Auditing\Auditable as AuditableTrait;
use OwenIt\Auditing\Contracts\Auditable;

class Manual extends Model implements Auditable
{
    use AuditableTrait;

    /**
     * Roles a manual can be shown to: role name => label.
     *
     * @var array<string, string>
     */
    public const ROLES = [
        'admin' => 'Administrators',
        'super_admin' => 'Super administrators',
    ];

    protected $table = 'manuals';

    /**
     * @var list<string>
     */
    protected $fillable = [
        'slug',
        'title',
        'description',
        'content',
        'roles',
        'route_names',
        'is_active',
        'created_by',
        'updated_by',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'roles' => 'array',
            'route_names' => 'array',
            'is_active' => 'boolean',
        ];
    }

    public function getRouteKeyName(): string
    {
        return 'slug';
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function updater(): BelongsTo
    {
        return $this->belongsTo(User::class, 'updated_by');
    }

    /**
     * Super administrators see every manual, administrators the active ones meant for them, others none.
     */
    public function scopeVisibleTo(Builder $query, ?User $user): Builder
    {
        if ($user === null) {
            return $query->whereRaw('1 = 0');
        }

        if ($user->hasRole('super_admin')) {
            return $query;
        }

        if ($user->hasRole('admin')) {
            return $query->where('is_active', true)->whereJsonContains('roles', 'admin');
        }

        return $query->whereRaw('1 = 0');
    }

    public function scopeForRoute(Builder $query, string $routeName): Builder
    {
        return $query->whereJsonContains('route_names', $routeName);
    }

    public function isVisibleTo(?User $user): bool
    {
        if ($user === null) {
            return false;
        }

        if ($user->hasRole('super_admin')) {
            return true;
        }

        return $user->hasRole('admin')
            && $this->is_active
            && in_array('admin', $this->roles ?? [], true);
    }
}
