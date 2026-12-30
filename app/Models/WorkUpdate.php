<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One update a person owes at their company's Update Timing (App\Services\WorkUpdateSchedule): made when it falls
 * due (due_at), filled when they give it (body, submitted_at). An unfilled row is an update not given yet.
 */
class WorkUpdate extends Model
{
    /** Given within this long after it fell due counts as on time (the prompt needs a moment to fill in) */
    public const ON_TIME_GRACE_SECONDS = 120;

    protected $fillable = [
        'user_id',
        'organization_id',
        'project_task_id',
        'body',
        'interval_seconds',
        'due_at',
        'submitted_at',
    ];

    protected $casts = [
        'interval_seconds' => 'integer',
        'due_at' => 'datetime',
        'submitted_at' => 'datetime',
    ];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function task(): BelongsTo
    {
        return $this->belongsTo(ProjectTask::class, 'project_task_id');
    }

    /** Due and not given yet */
    public function scopeOpen(Builder $query): Builder
    {
        return $query->whereNull('submitted_at');
    }

    public function scopeGiven(Builder $query): Builder
    {
        return $query->whereNotNull('submitted_at');
    }

    /** Seconds it was given after falling due (0 when on the dot or early); null while not given */
    public function lateSeconds(): ?int
    {
        if (! $this->submitted_at) {
            return null;
        }

        return $this->due_at ? max(0, $this->submitted_at->getTimestamp() - $this->due_at->getTimestamp()) : 0;
    }
}
