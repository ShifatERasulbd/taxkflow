<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Spatie\Activitylog\LogOptions;
use Spatie\Activitylog\Traits\LogsActivity;

class Project extends Model
{
    use HasFactory, SoftDeletes, LogsActivity;

    /** Status values a project can have; "pending" is shown as "Planning". */
    public const STATUSES = ['pending', 'in_progress', 'on_hold', 'completed'];

    protected $fillable = [
        'name',
        'description',
        'status',
        'organization_id',
        'start_date',
        'end_date',
    ];

    // Y-m-d keeps the JSON free of time/timezone parts, so the pages never shift a date by a day
    protected $casts = [
        'start_date' => 'date:Y-m-d',
        'end_date' => 'date:Y-m-d',
    ];

    /** The organization (a customer's own company) the project is for; null for projects made before. */
    public function organization(): BelongsTo
    {
        return $this->belongsTo(Organization::class);
    }

    /** Planning tasks, in their drag-and-drop order. */
    public function tasks(): HasMany
    {
        return $this->hasMany(ProjectTask::class)->orderBy('sort_order')->orderBy('id');
    }

    /**
     * The projects a user may see: every one for a super admin, anyone else only their own
     * organization's (none when they have no organization).
     */
    public function scopeVisibleTo(Builder $query, ?User $user): Builder
    {
        if ($user?->isSuperAdmin()) {
            return $query;
        }

        // An empty whereIn matches nothing; where('organization_id', null) would match the projects without one
        return $query->whereIn($query->qualifyColumn('organization_id'), array_filter([$user?->organization_id]));
    }

    /** {project} in a URL (project pages, Planning tasks): another organization's project is a 404. */
    public function resolveRouteBinding($value, $field = null): ?Model
    {
        return $this->resolveRouteBindingQuery(static::query()->visibleTo(auth()->user()), $value, $field)->first();
    }

    /** Projects that aren't completed yet. */
    public function scopeOpen(Builder $query): Builder
    {
        return $query->where('status', '!=', 'completed');
    }

    /** Open projects whose end date has passed. */
    public function scopeOverdue(Builder $query): Builder
    {
        return $query->open()->whereDate('end_date', '<', today());
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()
            ->useLogName('project')
            ->logFillable()
            ->logOnlyDirty()
            ->dontSubmitEmptyLogs();
    }
}
