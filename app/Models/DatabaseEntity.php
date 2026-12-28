<?php

namespace App\Models;

use App\Models\Backend\DisplaySection;
use App\Models\Backend\File;
use App\Models\Backend\Template;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class DatabaseEntity extends Model
{
    use HasFactory;

    /**
     * The table associated with the model.
     *
     * @var string
     */
    protected $table = 'database_entities';

    /**
     * The attributes that are mass assignable.
     *
     * @var array
     */
    protected $fillable = [
        'name',
        'description',
        'image_path',
        'code',
        'dashboard_route_name',
        'last_update',
        'number_of_records',
        'records_counted_at',
        'parent_id',
        'show_in_dashboard',
        'has_templates',
        'is_public',
    ];

    /**
     * The attributes that should be cast.
     *
     * @var array
     */
    protected $casts = [
        'last_update' => 'datetime',
        'records_counted_at' => 'datetime',
        'number_of_records' => 'integer',
        'parent_id' => 'integer',
        'show_in_dashboard' => 'boolean',
        'has_templates' => 'boolean',
        'is_public' => 'boolean',
    ];

    /**
     * Get the templates associated with this database entity.
     */
    public function templates(): HasMany
    {
        return $this->hasMany(Template::class, 'database_entity_id');
    }

    /**
     * Get the files associated with this database entity.
     */
    public function files(): HasMany
    {
        return $this->hasMany(File::class, 'database_entity_id');
    }

    /**
     * Get the parent database entity.
     */
    public function parent()
    {
        return $this->belongsTo(DatabaseEntity::class, 'parent_id');
    }

    /**
     * Get the child database entities.
     */
    public function children()
    {
        return $this->hasMany(DatabaseEntity::class, 'parent_id');
    }

    /**
     * Get the display sections for this database entity.
     */
    public function displaySections(): HasMany
    {
        return $this->hasMany(DisplaySection::class, 'database_entity_id');
    }

    /**
     * Scope to the databases offered in the picker of the file list: top level only, without
     * those whose dashboard is an external address, as they never have files here.
     */
    public function scopeForFilePicker(Builder $query): Builder
    {
        return $query->whereNull('parent_id')
            ->where(function (Builder $local): void {
                $local->whereNull('dashboard_route_name')
                    ->orWhere('dashboard_route_name', 'not ilike', 'http%');
            });
    }

    /**
     * Same rule as the module.access middleware: a public module is open to everyone (guests included);
     * a non-public one needs admin, super_admin or the module's own role, which is named after the
     * entity code (routes/web.php always declares `module.access:<code>,<code>`).
     */
    public function canBeAccessedBy(?User $user): bool
    {
        if ($this->is_public) {
            return true;
        }

        return $user !== null && $user->hasAnyRole(['super_admin', 'admin', (string) $this->code]);
    }

    /**
     * Get the route for the database entity dashboard.
     *
     * @return string|null
     */
    public function getDashboardRouteAttribute()
    {
        if (! $this->dashboard_route_name) {
            return null;
        }

        try {
            return route($this->dashboard_route_name);
        } catch (\Exception $e) {
            return null;
        }
    }
}
