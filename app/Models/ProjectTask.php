<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Spatie\Activitylog\LogOptions;
use Spatie\Activitylog\Traits\LogsActivity;

class ProjectTask extends Model
{
    use LogsActivity;

    /** Status values a task can have (the Planning page's status pills / board columns). */
    public const STATUSES = ['pending', 'in_progress', 'completed'];

    /** Same as MAX_REPORTERS in ReportersField.jsx */
    public const MAX_REPORTERS = 10;

    protected $fillable = [
        'project_id',
        'department_id',
        'assigned_to',
        // Set in code (the controllers, RecurringTask copies), never from request input
        'created_by',
        'recurring_task_id',
        // Set in code (SubtaskController), never from request input
        'parent_id',
        'name',
        'description',
        'status',
        'start_date',
        'due_date',
        'due_time',
        'sort_order',
    ];

    // Y-m-d keeps the JSON free of time/timezone parts, so the Gantt never shifts a bar by a day
    protected $casts = [
        'start_date' => 'date:Y-m-d',
        'due_date' => 'date:Y-m-d',
        'sort_order' => 'integer',
    ];

    protected static function booted(): void
    {
        // A task's sub-tasks go with it, through the model so the activity log records each one
        static::deleting(function (ProjectTask $task): void {
            $task->subtasks()->get()->each->delete();
            // ...and its files, which the database's cascade would leave on the disk
            $task->attachments()->get()->each->delete();
        });

        // Completing a recurring task's copy (My Tasks, Planning, the task form) adds its next copy
        static::saved(function (ProjectTask $task): void {
            if ($task->recurring_task_id && $task->status === 'completed' && ($task->wasRecentlyCreated || $task->wasChanged('status'))) {
                RecurringTask::addNextCopyAfterCompleting($task);
            }
        });
    }

    /**
     * Position for a task added to a department: the bottom of that department's group on the
     * project's Planning page. Stand-alone tasks (no project) have no such list and get 0.
     */
    public static function nextSortOrder(?int $projectId, int $departmentId): int
    {
        if (! $projectId) {
            return 0;
        }

        $max = static::where('project_id', $projectId)->where('department_id', $departmentId)->max('sort_order');

        return $max === null ? 0 : $max + 1;
    }

    /** Null for a stand-alone task made from the Task module. */
    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class);
    }

    public function department(): BelongsTo
    {
        return $this->belongsTo(Department::class);
    }

    /** The assignee keeps showing on the task after that user is (soft) deleted. */
    public function assignee(): BelongsTo
    {
        return $this->belongsTo(User::class, 'assigned_to')->withTrashed();
    }

    /** Who created the task; a recurring task's copies count as made by whoever set up the schedule. */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by')->withTrashed();
    }

    /** The company the task counts for: its project's, else its assignee's (as TaskController::COMPANY_OF_TASK) */
    public function organizationId(): ?int
    {
        $id = $this->project?->organization_id ?? $this->assignee?->organization_id;

        return $id === null ? null : (int) $id;
    }

    /** Editing and deleting from the Task module (TaskController): the task's creator, its company's admins, or a super admin. */
    public function canBeEditedBy(?User $user): bool
    {
        return $user !== null
            && ($user->isSuperAdmin()
                || ($this->created_by !== null && (int) $this->created_by === (int) $user->id)
                || $user->isAdminOf($this->organizationId()));
    }

    /**
     * "Split into sub-tasks" (SubtaskController): the task's creator or a super admin (as Edit Task),
     * the person it is assigned to, or, for a project's task, whoever may add tasks to that project
     * (create-projects, and the project is their organization's). A sub-task isn't split again.
     * Reads the `project` relation; the controllers load it with its organization_id.
     */
    public function canBeSplitBy(?User $user): bool
    {
        if ($user === null || $this->parent_id !== null) {
            return false;
        }

        if ($this->canBeEditedBy($user) || ($this->assigned_to !== null && (int) $this->assigned_to === (int) $user->id)) {
            return true;
        }

        $project = $this->project_id ? $this->project : null;

        return $project !== null
            && $user->hasPermission('create-projects')
            && ($user->isSuperAdmin() || ($user->organization_id !== null && (int) $project->organization_id === (int) $user->organization_id));
    }

    /** The reporting persons: they may see the task, and are emailed when it is finished (TaskCompletedEmail) */
    public function reporters(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'task_reporters')->withTrashed()->orderByPivot('id');
    }

    /** Makes these its reporting persons, in this order; null (not sent) leaves them as they are. @param list<int>|null $ids */
    public function saveReporters(?array $ids): void
    {
        if ($ids !== null) {
            $this->reporters()->detach();
            $this->reporters()->attach($ids);
            $this->unsetRelation('reporters');
        }
    }

    /** Files and links added once the task was finished (TaskAttachmentController) */
    public function attachments(): HasMany
    {
        return $this->hasMany(TaskAttachment::class)->orderBy('id');
    }

    /** Adding files and links: a finished task, by the person it is assigned to, its creator or a super admin. */
    public function canGetAttachmentsFrom(?User $user): bool
    {
        return $user !== null
            && $this->status === 'completed'
            && ((int) $this->assigned_to === (int) $user->id || $this->canBeEditedBy($user));
    }

    /**
     * Everyone the pages show this task to: its assignee, creator and reporting persons, the assignee and reporting
     * persons of the task it was split from,
     * readers of its project, whoever may open its assignee on My Team, and a super admin.
     */
    public function canBeSeenBy(?User $user): bool
    {
        if ($user === null || ($this->project_id && ! $this->project()->exists())) {
            return false;
        }

        if ($this->canBeEditedBy($user)
            || in_array((int) $user->id, [(int) $this->assigned_to, (int) $this->parent?->assigned_to], true)) {
            return true;
        }

        if (self::whereKey(array_filter([$this->id, $this->parent_id]))->whereHas('reporters', fn ($q) => $q->whereKey($user->id))->exists()) {
            return true;
        }

        if ($this->project_id && $user->hasPermission('read-projects')
            && Project::visibleTo($user)->whereKey($this->project_id)->exists()) {
            return true;
        }

        return $user->organization !== null
            && (int) $this->assignee?->organization_id === (int) $user->organization_id
            && ($user->organization->isOwnedBy($user) || $user->hasPermission('read-team'));
    }

    /** The task this one was split from (null for an ordinary task). */
    public function parent(): BelongsTo
    {
        return $this->belongsTo(self::class, 'parent_id');
    }

    /** The smaller tasks this one was split into: in the order they were dragged into, else by start date (as KanbanBoard.jsx). */
    public function subtasks(): HasMany
    {
        return $this->hasMany(self::class, 'parent_id')->orderBy('sort_order')->orderBy('start_date')->orderBy('id');
    }

    /** `subtasks_count` / `subtasks_completed_count`, for the "2/5 sub-tasks done" chip. */
    public function scopeWithSubtaskCounts(Builder $query): Builder
    {
        return $query->withCount(self::subtaskCounts());
    }

    /** The same counts for one task already loaded (a no-op when the query brought them). */
    public function loadSubtaskCounts(): static
    {
        return array_key_exists('subtasks_count', $this->attributes) ? $this : $this->loadCount(self::subtaskCounts());
    }

    private static function subtaskCounts(): array
    {
        return [
            'subtasks',
            'subtasks as subtasks_completed_count' => fn (Builder $q) => $q->where('status', 'completed'),
        ];
    }

    /** Set on every copy of a recurring task (the first one too); null once that schedule is deleted. */
    public function recurringTask(): BelongsTo
    {
        return $this->belongsTo(RecurringTask::class);
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()
            ->useLogName('project_task')
            ->logFillable()
            ->logExcept(['sort_order'])
            ->logOnlyDirty()
            ->dontSubmitEmptyLogs();
    }
}
