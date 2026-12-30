<?php

// app/Models/Department.php (full file)
namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Collection;

/**
 * A department belongs to a company (organization_id), or is shared (null): made by the super admin, and
 * available to every company. A company's people see and use their own company's departments plus the
 * shared ones, but only the super admin changes or deletes a shared one (manageableBy); a company only
 * picks which of its own people work in it, and sees only its own people among its members.
 */
class Department extends Model
{
    protected $guarded = ['id'];

    protected $appends = ['employees'];

    public function users()
    {
        return $this->hasMany(User::class);
    }

    public function organization(): BelongsTo
    {
        return $this->belongsTo(Organization::class);
    }

    /** Every department for a super admin; anyone else their own company's plus the shared ones */
    public function scopeVisibleTo(Builder $query, User $user): Builder
    {
        return $user->isSuperAdmin() ? $query : $query->availableTo($user->organization_id);
    }

    /** Whose details (name, status, ...) the user may change, and which they may delete: their own company's (a super admin: any) */
    public function scopeManageableBy(Builder $query, User $user): Builder
    {
        return $user->isSuperAdmin() ? $query : $query->forOrganization($user->organization_id);
    }

    public function isManageableBy(User $user): bool
    {
        if ($user->isSuperAdmin()) {
            return true;
        }

        return $this->organization_id === null
            ? $user->organization_id === null
            : (int) $this->organization_id === (int) $user->organization_id;
    }

    /**
     * The company whose people the user handles as this department's members: their own (a super admin:
     * the department's company, null = anyone). DepartmentRequest::assignableUsers turns it into people.
     */
    public function memberOrganizationFor(User $user): ?int
    {
        return $user->isSuperAdmin() ? $this->organization_id : $user->organization_id;
    }

    /** A company's own departments plus the shared ones (null: only the shared ones) */
    public function scopeAvailableTo(Builder $query, ?int $organizationId): Builder
    {
        $column = $query->qualifyColumn('organization_id');

        return $query->where(fn (Builder $q) => $q->whereNull($column)->when($organizationId, fn (Builder $q) => $q->orWhere($column, $organizationId)));
    }

    /** One company's departments; null = the shared ones */
    public function scopeForOrganization(Builder $query, ?int $organizationId): Builder
    {
        return $organizationId
            ? $query->where($query->qualifyColumn('organization_id'), $organizationId)
            : $query->whereNull($query->qualifyColumn('organization_id'));
    }

    /**
     * The task forms' department pickers: [{id, name, tone, status}]. A super admin sees every company's,
     * so theirs are named "Sales · Avant Fashion" to tell two companies' "Sales" apart.
     */
    public static function optionsFor(User $user): Collection
    {
        $superAdmin = $user->isSuperAdmin();

        return static::query()
            ->visibleTo($user)
            ->with('organization:id,name')
            ->orderBy('id')
            ->get(['id', 'organization_id', 'name', 'tone', 'status'])
            ->map(fn (Department $d) => [
                'id' => $d->id,
                'name' => $superAdmin && $d->organization ? "{$d->name} · {$d->organization->name}" : $d->name,
                'tone' => $d->tone,
                'status' => $d->status,
            ]);
    }

    // Keeps the `employees` key your React pages already read.
    public function getEmployeesAttribute(): int
    {
        return $this->users_count ?? $this->users()->count();
    }
}
