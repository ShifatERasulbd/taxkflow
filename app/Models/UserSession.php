<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One stretch of time a user had the app open, kept by App\Services\OnlineTimeTracker.
 * A day's online time is the sum of duration_seconds over its rows (one user, one work_date).
 * logged_out_at stays null while the stretch is still running.
 */
class UserSession extends Model
{
    protected $table = 'table_user_session';

    protected $fillable = [
        'user_id',
        'work_date',
        'logged_in_at',
        'last_seen_at',
        'logged_out_at',
        'duration_seconds',
        'timezone',
    ];

    protected $casts = [
        'work_date' => 'date:Y-m-d',
        'logged_in_at' => 'datetime',
        'last_seen_at' => 'datetime',
        'logged_out_at' => 'datetime',
        'duration_seconds' => 'integer',
    ];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
