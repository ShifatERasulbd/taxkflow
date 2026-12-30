<?php

namespace App\Jobs;

use App\Jobs\Concerns\DeliversMail;
use App\Mail\TaskCompleted;
use App\Models\ProjectTask;
use App\Models\User;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

/** Emails a task's creator, or one of its reporting persons, that it is finished (queued by TaskCompletedEmail), unless it was reopened or deleted since. */
class EmailCompletedTask implements ShouldQueue
{
    use DeliversMail, Queueable;

    /** Never run twice, so nobody gets the same mail twice; the second try is in deliver() */
    public int $tries = 1;

    public function __construct(
        public readonly int $taskId,
        public readonly int $userId,
        public readonly int $completedById,
        public readonly string $taskUrl,
    ) {}

    public function handle(): void
    {
        $task = ProjectTask::with(['project:id,name', 'department:id,name', 'parent:id,name', 'assignee:id,name'])->find($this->taskId);
        $user = User::find($this->userId);

        if (! $task || ! $user?->email || $task->status !== 'completed') {
            return;
        }

        $this->deliver(
            new TaskCompleted($user, $task, User::withTrashed()->find($this->completedById), $this->taskUrl),
            $user,
            ['mail' => 'finished task', 'task_id' => $task->id],
        );
    }
}
