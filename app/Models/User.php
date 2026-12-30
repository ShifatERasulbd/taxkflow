<?php

namespace App\Models;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Laravel\Sanctum\HasApiTokens;
use Spatie\Activitylog\LogOptions;
use Spatie\Activitylog\Traits\LogsActivity;

class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasApiTokens, HasFactory, Notifiable, SoftDeletes, LogsActivity;

    protected $fillable = [
        'name',
        'email',
        'password',
        'country_code',
        'state',
        'city',
    ];

    /** Kept out of every JSON response (/api/user, /api/login, /api/users, /api/register). */
    protected $hidden = [
        'password',
        'remember_token',
    ];

    protected $appends = [
        'role_slugs',
        'permission_slugs',
    ];

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'profile_completed_at' => 'datetime',
            'password' => 'hashed',
        ];
    }

    public function roles(): BelongsToMany
    {
        return $this->belongsToMany(Role::class, 'role_user');
    }

    public function hasRole(string $slug): bool
    {
        if ($this->relationLoaded('roles')) {
            return $this->roles->contains(fn (Role $role) => $role->slug === $slug);
        }

        return $this->roles()->where('slug', $slug)->exists();
    }

    public function getRoleSlugsAttribute(): array
    {
        if (! $this->relationLoaded('roles')) {
            $this->load('roles:id,slug');
        }

        return $this->roles
            ->pluck('slug')
            ->filter()
            ->values()
            ->all();
    }

    /** Page permissions given to this user directly on the Users page, on top of their roles' ones. */
    public function directPermissions(): BelongsToMany
    {
        return $this->belongsToMany(Permission::class, 'permission_user')->withTimestamps();
    }

    /** Everything this user may do: their roles' permissions, the ones given to them directly, and every company member's defaults. */
    public function getPermissionSlugsAttribute(): array
    {
        if (! $this->relationLoaded('roles')) {
            $this->load('roles.permissions:id,slug');
        }

        // Every permission, whatever the role was given: ones added later or unticked on Roles included
        if ($this->isSuperAdmin()) {
            return Permission::query()->orderBy('id')->pluck('slug')->all();
        }

        if (! $this->relationLoaded('directPermissions')) {
            $this->load('directPermissions:id,slug');
        }

        return $this->roles
            ->flatMap(fn (Role $role) => $role->permissions->pluck('slug'))
            ->merge($this->directPermissions->pluck('slug'))
            ->merge($this->organization_id !== null ? Permission::COMPANY_DEFAULTS : [])
            ->filter()
            ->unique()
            ->values()
            ->all();
    }

    public function department()
    {
        return $this->belongsTo(Department::class);
    }

    /** The customer company this user owns or was added to on My Team; null for staff. */
    public function organization(): BelongsTo
    {
        return $this->belongsTo(Organization::class);
    }

    /**
     * The users someone may give a task to: everyone for a super admin, anyone else only the people
     * of their own organization (and themselves).
     */
    public function scopeSameOrganizationAs(Builder $query, User $user): Builder
    {
        if ($user->isSuperAdmin()) {
            return $query;
        }

        // An empty whereIn matches nothing, so a user without an organization only gets themselves
        return $query->where(fn (Builder $q) => $q
            ->whereIn($q->qualifyColumn('organization_id'), array_filter([$user->organization_id]))
            ->orWhere($q->qualifyColumn('id'), $user->id));
    }

    public function ownsOrganization(): bool
    {
        return $this->organization_id !== null && $this->organization?->isOwnedBy($this) === true;
    }

    /** Runs this company: its owner, or a member of it holding the Admin role */
    public function isAdminOf(?int $organizationId): bool
    {
        return $organizationId !== null
            && $this->organization_id !== null
            && (int) $this->organization_id === $organizationId
            && ($this->hasRole(Role::ADMIN) || $this->ownsOrganization());
    }

    /** The signed-in user as the SPA reads it (/api/user, /api/session, register, profile). */
    public function toProfileArray(): array
    {
        return $this->load(['roles.permissions:id,name,slug', 'organization:id,name,size,owner_id'])->toArray();
    }

    /**
     * A super admin has all access automatically: every permission, Gate and policy check passes.
     * Only the shared (company-less) role can carry this slug: the roles_super_admin_is_shared CHECK
     * constraint and RoleController keep a company from ever making one.
     */
    public function isSuperAdmin(): bool
    {
        return $this->hasRole(Role::SUPER_ADMIN);
    }

    public function hasPermission(string $slug): bool
    {
        return $this->isSuperAdmin() || in_array($slug, $this->permission_slugs, true);
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()
            ->useLogName('user')
            ->logFillable()
            ->logOnlyDirty()
            ->dontSubmitEmptyLogs();
    }
}