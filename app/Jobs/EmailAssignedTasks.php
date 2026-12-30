<?php

namespace App\Jobs;

use App\Jobs\Concerns\DeliversMail;
use App\Mail\TaskAssigned;
use App\Models\ProjectTask;
use App\Models\User;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

/**
 * Emails one person the tasks they were just given (queued by TaskAssignedEmail). Tasks that were deleted, finished or
 * given to someone else before this ran are left out.
 */
class EmailAssignedTasks implements ShouldQueue
{
    use DeliversMail, Queueable;

    /** Never run twice, so nobody gets the same mail twice; the second try is in deliver() */
    public int $tries = 1;

    /** @param list<int> $taskIds */
    public function __construct(
        public readonly int $userId,
        public readonly array $taskIds,
        public readonly ?int $assignedById,
        public readonly string $tasksUrl,
    ) {}

    public function handle(): void
    {
        $user = User::find($this->userId);
        $tasks = ProjectTask::query()
            ->with(['project:id,name', 'department:id,name', 'parent:id,name', 'reporters:id,name', 'recurringTask:id,frequency'])
            ->whereKey($this->taskIds)
            ->where('assigned_to', $this->userId)
            ->where('status', '!=', 'completed')
            ->where(fn ($q) => $q->whereNull('project_id')->orWhereHas('project'))
            ->orderBy('start_date')->orderBy('id')
            ->get();

        if (! $user?->email || $tasks->isEmpty()) {
            return;
        }

        $mail = new TaskAssigned($user, $tasks, User::find($this->assignedById), $this->tasksUrl);
        $this->deliver($mail, $user, ['mail' => 'new task', 'task_ids' => $tasks->modelKeys()]);
    }
}
