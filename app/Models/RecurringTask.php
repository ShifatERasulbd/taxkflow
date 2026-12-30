<?php

namespace App\Models;

use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Spatie\Activitylog\LogOptions;
use Spatie\Activitylog\Traits\LogsActivity;

/**
 * A task that repeats. The task saved from Create Task is the first copy; on each later repeat date
 * createDueTasks() adds a new pending copy (a ProjectTask with recurring_task_id) for the same person,
 * or sooner: completing the open copy adds the next one right away (addNextCopyAfterCompleting()).
 *  - daily: every day; weekly: on the chosen weekdays; monthly / yearly: on starts_on's day
 *    (the 31st falls back to a shorter month's last day, Feb 29 to Feb 28).
 *  - Copies start from today on: dates missed while paused, or while nothing ran, are not back-filled.
 */
class RecurringTask extends Model
{
    use LogsActivity;

    public const FREQUENCIES = ['daily', 'weekly', 'monthly', 'yearly'];

    public const STATUSES = ['active', 'paused', 'completed'];

    protected $fillable = [
        'project_id',
        'department_id',
        'assigned_to',
        'reporter_ids',
        'created_by',
        'name',
        'description',
        'frequency',
        'weekdays',
        'starts_on',
        'ends_on',
        'duration_days',
        'due_time',
        'next_date',
        'status',
    ];

    protected $casts = [
        'weekdays' => 'array',
        'reporter_ids' => 'array',
        'starts_on' => 'date:Y-m-d',
        'ends_on' => 'date:Y-m-d',
        'next_date' => 'date:Y-m-d',
        'duration_days' => 'integer',
    ];

    /** Trashed projects drop out (the default), so their recurring tasks stop making copies. */
    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class);
    }

    public function department(): BelongsTo
    {
        return $this->belongsTo(Department::class);
    }

    public function assignee(): BelongsTo
    {
        return $this->belongsTo(User::class, 'assigned_to')->withTrashed();
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by')->withTrashed();
    }

    /** Every copy made so far, the first one (the task saved from the form) included. */
    public function tasks(): HasMany
    {
        return $this->hasMany(ProjectTask::class);
    }

    /** Recurring tasks this user may see: their own (assigned or created), or all with read-all-recurring-tasks. */
    public function scopeVisibleTo(Builder $query, User $user): Builder
    {
        if ($user->hasPermission('read-all-recurring-tasks')) {
            return $query;
        }

        return $query->where(fn (Builder $q) => $q->where('assigned_to', $user->id)->orWhere('created_by', $user->id));
    }

    /** Pause / resume: whoever set it up, or update-recurring-tasks holders (an assignee can't switch off work given to them). */
    public function canBeUpdatedBy(User $user): bool
    {
        return (int) $this->created_by === (int) $user->id || $user->hasPermission('update-recurring-tasks');
    }

    public function canBeDeletedBy(User $user): bool
    {
        return (int) $this->created_by === (int) $user->id || $user->hasPermission('delete-recurring-tasks');
    }

    /** Weekly repeat days as ints, 0 (Sunday) – 6 (Saturday); defaults to the first copy's weekday. */
    public function repeatDays(): array
    {
        $days = array_map('intval', $this->weekdays ?? []);

        return $days ?: [$this->starts_on->dayOfWeek];
    }

    /** The first repeat date after $date, or null when that would be past ends_on. */
    public function occurrenceAfter(CarbonInterface $date): ?Carbon
    {
        $date = Carbon::parse($date)->startOfDay();

        $next = match ($this->frequency) {
            'daily' => $date->copy()->addDay(),
            'weekly' => $this->nextWeekday($date),
            'monthly' => $this->nextAnchored($date, fn (int $n) => $this->starts_on->copy()->addMonthsNoOverflow($n)),
            'yearly' => $this->nextAnchored($date, fn (int $n) => $this->starts_on->copy()->addYearsNoOverflow($n)),
        };

        return $this->ends_on && $next->gt($this->ends_on) ? null : $next;
    }

    /** First copy on or after today (but never before the first copy itself). */
    public function firstOccurrenceFromToday(?CarbonInterface $today = null): ?Carbon
    {
        $today = Carbon::parse($today ?? today())->startOfDay();
        $from = $this->starts_on->copy()->max($today->copy()->subDay());

        return $this->occurrenceAfter($from);
    }

    /**
     * The repeat dates between $from and $to whose copy hasn't been added yet (next_date on), for the
     * Calendar. None while paused or completed, since those add no copies.
     *
     * @return list<Carbon>
     */
    public function upcomingOccurrences(CarbonInterface $from, CarbonInterface $to): array
    {
        if ($this->status !== 'active' || ! $this->next_date) {
            return [];
        }

        $from = Carbon::parse($from)->startOfDay();
        $to = Carbon::parse($to)->startOfDay();
        $date = $this->next_date->gte($from) ? $this->next_date->copy() : $this->occurrenceAfter($from->copy()->subDay());

        $dates = [];
        while ($date && $date->lte($to)) {
            $dates[] = $date;
            $date = $this->occurrenceAfter($date);
        }

        return $dates;
    }

    private function nextWeekday(Carbon $date): Carbon
    {
        $days = $this->repeatDays();

        for ($i = 1; $i <= 7; $i++) {
            $day = $date->copy()->addDays($i);
            if (in_array($day->dayOfWeek, $days, true)) {
                return $day;
            }
        }

        return $date->copy()->addWeek(); // unreachable: one of the next 7 days always matches
    }

    /** The nth month / year after starts_on that falls after $date, so the repeat day never drifts. */
    private function nextAnchored(Carbon $date, callable $nth): Carbon
    {
        $n = 1;
        while (($day = $nth($n))->lte($date)) {
            $n++;
        }

        return $day;
    }

    /**
     * Start a schedule from the task saved on Create Task ($task holds its validated fields). The next
     * copy is the first repeat date after it — or, for a back-dated start, the first one from today.
     */
    public static function startFrom(array $task, string $frequency, ?array $weekdays, ?string $endsOn, User $creator): self
    {
        $start = Carbon::parse($task['start_date'])->startOfDay();
        $due = Carbon::parse($task['due_date'])->startOfDay();

        $rule = new self([
            'project_id' => $task['project_id'] ?? null,
            'department_id' => $task['department_id'],
            'assigned_to' => $task['assigned_to'],
            'reporter_ids' => $task['reporter_ids'] ?? null,
            'created_by' => $creator->id,
            'name' => $task['name'],
            'description' => $task['description'] ?? null,
            'frequency' => $frequency,
            'weekdays' => $frequency === 'weekly' ? array_values(array_unique(array_map('intval', $weekdays ?? []))) : null,
            'starts_on' => $start,
            'ends_on' => $endsOn ? Carbon::parse($endsOn)->startOfDay() : null,
            'duration_days' => (int) round($start->diffInDays($due)),
            'due_time' => $task['due_time'] ?? null,
        ]);

        $next = $rule->firstOccurrenceFromToday();
        $rule->next_date = $next;
        $rule->status = $next ? 'active' : 'completed';
        $rule->save();

        return $rule;
    }

    /**
     * Add the copy of every active recurring task whose next date has come. Runs hourly from the
     * scheduler and again when My Tasks / the Calendar / Recurring Tasks / Planning load, so copies
     * appear even where no scheduler runs. Only the latest missed date gets a copy, so a long gap
     * doesn't flood My Tasks. Returns the number of copies made.
     */
    public static function createDueTasks(?CarbonInterface $today = null): int
    {
        $today = Carbon::parse($today ?? today())->startOfDay();

        $ids = static::query()
            ->where('status', 'active')
            ->whereNotNull('next_date')
            ->whereDate('next_date', '<=', $today)
            ->pluck('id');

        $created = 0;
        foreach ($ids as $id) {
            $created += DB::transaction(function () use ($id, $today): int {
                // Locked and re-checked: two page loads at once must not both make the copy
                $rule = static::query()->lockForUpdate()->find($id);
                if (! $rule || $rule->status !== 'active' || ! $rule->next_date || $rule->next_date->gt($today)) {
                    return 0;
                }

                return $rule->addNextCopy($today) ? 1 : 0;
            });
        }

        return $created;
    }

    /**
     * Completing a copy brings the next one forward: it's added right away, dated on its own repeat date,
     * rather than when that date comes. So until the schedule ends the person always has the next one on
     * My Tasks. Nothing while another copy is still open, or the schedule is paused or has ended.
     * ProjectTask calls this whenever a copy is saved as completed.
     */
    public static function addNextCopyAfterCompleting(ProjectTask $task): void
    {
        DB::transaction(function () use ($task): void {
            // Locked like createDueTasks(), so the two never add the same copy
            $rule = static::query()->lockForUpdate()->find($task->recurring_task_id);
            if (! $rule || $rule->status !== 'active' || ! $rule->next_date) {
                return;
            }

            if ($rule->tasks()->where('status', '!=', 'completed')->exists()) {
                return;
            }

            $rule->addNextCopy(today());
        });
    }

    /**
     * Add the copy for next_date, or for the latest repeat date up to $today when some were missed, and
     * move next_date on (completed once there is none left). Returns false, adding nothing, while its
     * project is in the trash or its person is deleted: it waits without skipping. Call it inside a
     * transaction that holds this row's lock.
     */
    private function addNextCopy(CarbonInterface $today): bool
    {
        if (($this->project_id && ! $this->project()->exists()) || ! $this->assignee()->withoutTrashed()->exists()) {
            return false;
        }

        $date = $this->next_date->copy();
        while (($after = $this->occurrenceAfter($date)) && $after->lte($today)) {
            $date = $after;
        }

        $copy = $this->tasks()->create([
            'project_id' => $this->project_id,
            'department_id' => $this->department_id,
            'assigned_to' => $this->assigned_to,
            // The copy is the schedule's creator's task (not whoever's page load happened to add it)
            'created_by' => $this->created_by,
            'name' => $this->name,
            'description' => $this->description,
            'status' => 'pending',
            'start_date' => $date->toDateString(),
            'due_date' => $date->copy()->addDays($this->duration_days)->toDateString(),
            'due_time' => $this->due_time,
            'sort_order' => ProjectTask::nextSortOrder($this->project_id, (int) $this->department_id),
        ]);
        // Those whose account is still there
        $copy->saveReporters(User::query()->findMany($this->reporter_ids ?? [])->modelKeys());

        $next = $this->occurrenceAfter($date);
        $this->update(['next_date' => $next, 'status' => $next ? 'active' : 'completed']);

        return true;
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()
            ->useLogName('recurring_task')
            ->logFillable()
            ->logExcept(['next_date'])
            ->logOnlyDirty()
            ->dontSubmitEmptyLogs();
    }
}
