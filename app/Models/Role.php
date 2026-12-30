<?php

namespace App\Models;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Spatie\Activitylog\LogOptions;
use Spatie\Activitylog\Traits\LogsActivity;

class Role extends Model
{
    use HasFactory, SoftDeletes, LogsActivity;

    /** Holds every permission automatically (User::isSuperAdmin); its slug never changes. */
    public const SUPER_ADMIN = 'super-admin';

    /** The shared role every company's owner gets when they register their company (CompanySignup). */
    public const ADMIN = 'admin';

    protected $fillable = [
        'name',
        'slug',
        'organization_id',
        'department_id',
    ];

    /** The company the role belongs to; null = a shared role, managed by the super admin */
    public function organization(): BelongsTo
    {
        return $this->belongsTo(Organization::class);
    }

    /** Optional tag: the company's department the role is for */
    public function department(): BelongsTo
    {
        return $this->belongsTo(Department::class);
    }

    /** Every role for a super admin; anyone else only their own company's (the shared ones, without a company) */
    public function scopeVisibleTo(Builder $query, User $user): Builder
    {
        if ($user->isSuperAdmin()) {
            return $query;
        }

        return $user->organization_id
            ? $query->where($query->qualifyColumn('organization_id'), $user->organization_id)
            : $query->whereNull($query->qualifyColumn('organization_id'));
    }

    public function permissions(): BelongsToMany
    {
        return $this->belongsToMany(Permission::class, 'permission_role');
    }

    public function users(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'role_user');
    }

    /**
     * Check if role has a specific permission
     */
    public function hasPermission(string $permissionSlug): bool
    {
        return $this->permissions()->where('slug', $permissionSlug)->exists();
    }

    /**
     * Check if role has any CRUD action for a resource
     */
    public function hasResourceAccess(string $resource): bool
    {
        return $this->permissions()
            ->where('category', $resource)
            ->exists();
    }

    /**
     * Check if role can perform a specific action on a resource
     */
    public function canPerformAction(string $action, string $resource): bool
    {
        return $this->hasPermission("{$action}-{$resource}");
    }

    /**
     * Get all CRUD actions available for a specific resource
     */
    public function getResourceActions(string $resource): array
    {
        return $this->permissions()
            ->where('category', $resource)
            ->pluck('slug')
            ->mapWithKeys(function ($slug) {
                preg_match('/^(create|read|update|delete)-(.+)$/', $slug, $matches);
                return [$matches[1] ?? 'unknown' => true];
            })
            ->toArray();
    }

     public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()
            ->useLogName('Role')
          ->logFillable()
            ->logOnlyDirty()
            ->dontSubmitEmptyLogs();
    }
}





