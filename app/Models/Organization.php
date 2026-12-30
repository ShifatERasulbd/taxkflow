<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Spatie\Activitylog\LogOptions;
use Spatie\Activitylog\Traits\LogsActivity;

/**
 * A customer's own company (see the create_organizations_table migration): its users, and the
 * projects that are for it. Replaces the old Company (client companies), which nothing uses any more.
 */
class Organization extends Model
{
    use LogsActivity;

    // owner_id is set in code (CompanySignup, OrganizationController), never from request input
    protected $fillable = [
        'name',
        'size',
    ];

    public function owner(): BelongsTo
    {
        return $this->belongsTo(User::class, 'owner_id');
    }

    public function members(): HasMany
    {
        return $this->hasMany(User::class);
    }

    /** The projects that are for this organization (Project::organization). */
    public function projects(): HasMany
    {
        return $this->hasMany(Project::class);
    }

    public function isOwnedBy(User $user): bool
    {
        return (int) $this->owner_id === (int) $user->id;
    }

    /**
     * The registered company with this name, if there is one. Names match whatever their case, spacing
     * and punctuation, so "ArbellaFashion" and "arbella-fashion" both find "Arbella Fashion".
     * $exceptId leaves one company out: its own, when a company is renamed.
     */
    public static function findByName(string $name, ?int $exceptId = null): ?self
    {
        $key = self::nameKey($name);

        if ($key === '') {
            return null;
        }

        // Compared here rather than in SQL: MySQL 5.7 hosting has no REGEXP_REPLACE
        return self::query()
            ->select(['id', 'name'])
            ->when($exceptId, fn ($query) => $query->whereKeyNot($exceptId))
            ->lazyById(500)
            ->first(fn (self $organization) => self::nameKey($organization->name) === $key);
    }

    /** "Arbella Fashion" → "arbellafashion": letters and digits only, lower case */
    public static function nameKey(string $name): string
    {
        return mb_strtolower(preg_replace('/[^\p{L}\p{N}]+/u', '', $name) ?? '');
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()
            ->useLogName('organization')
            ->logFillable()
            ->logOnlyDirty()
            ->dontSubmitEmptyLogs();
    }
}
