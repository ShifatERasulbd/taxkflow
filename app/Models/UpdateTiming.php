<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Spatie\Activitylog\LogOptions;
use Spatie\Activitylog\Traits\LogsActivity;

/**
 * An update interval setting of one company (organization_id; null = the default the super admin sets for
 * companies without their own). Managed on /update-timings by the super admin, and by a company's people
 * whose roles hold the update-timings permissions (UpdateTimingController).
 */
class UpdateTiming extends Model
{
    use LogsActivity;

    /** "2 minutes", "30 min", "1 hour", "1.5 hours" */
    public const INTERVAL_PATTERN = '/^\s*(\d+(?:\.\d+)?)\s*(m|min|mins|minute|minutes|h|hr|hrs|hour|hours)\s*$/i';

    public const MIN_SECONDS = 60;

    public const MAX_SECONDS = 24 * 3600;

    protected $fillable = [
        'updateInterval',
        'organization_id',
    ];

    /** The interval in seconds; null when it can't be read */
    public static function parseSeconds(?string $interval): ?int
    {
        if (! $interval || ! preg_match(self::INTERVAL_PATTERN, $interval, $match)) {
            return null;
        }

        $minutes = (float) $match[1] * (str_starts_with(strtolower($match[2]), 'h') ? 60 : 1);

        return (int) round($minutes * 60);
    }

    /** 120 → "2 minutes", 3600 → "1 hour", 5400 → "90 minutes" */
    public static function label(int $seconds): string
    {
        $minutes = intdiv($seconds, 60);
        if ($minutes >= 60 && $minutes % 60 === 0) {
            $hours = intdiv($minutes, 60);

            return $hours === 1 ? '1 hour' : "{$hours} hours";
        }

        return $minutes === 1 ? '1 minute' : "{$minutes} minutes";
    }

    public function seconds(): ?int
    {
        $seconds = self::parseSeconds($this->updateInterval);

        return $seconds !== null && $seconds >= self::MIN_SECONDS ? min($seconds, self::MAX_SECONDS) : null;
    }

    /**
     * The timing a user's work updates follow: their company's own, else the default (no company). None for a
     * super admin or a company's owner, who aren't asked for updates.
     */
    public static function forUser(User $user): ?self
    {
        if ($user->isSuperAdmin() || $user->ownsOrganization()) {
            return null;
        }

        return static::query()
            ->where(fn (Builder $q) => $q->whereNull('organization_id')->when($user->organization_id, fn (Builder $q) => $q->orWhere('organization_id', $user->organization_id)))
            ->orderByRaw('organization_id is null') // the company's own first
            ->latest('updated_at')
            ->get()
            ->first(fn (self $timing) => $timing->seconds() !== null);
    }

    public function organization(): BelongsTo
    {
        return $this->belongsTo(Organization::class);
    }

    /** A super admin sees every company's; anyone else only their own company's (no company: the defaults) */
    public function scopeVisibleTo(Builder $query, User $user): Builder
    {
        if ($user->isSuperAdmin()) {
            return $query;
        }

        return $user->organization_id
            ? $query->where($query->qualifyColumn('organization_id'), $user->organization_id)
            : $query->whereNull($query->qualifyColumn('organization_id'));
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()
            ->useLogName('update_timing')
            ->logFillable()
            ->logOnlyDirty()
            ->dontSubmitEmptyLogs();
    }
}
