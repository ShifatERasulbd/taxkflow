<?php

namespace App\Services;

use App\Jobs\EmailCompletedTask;
use App\Models\ProjectTask;
use App\Models\User;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Emails the person who created a task (or sub-task), and its reporting persons, when someone else finishes it: on My Tasks, on Planning or by
 * editing it. Sent in the background (MailWorker); a mail problem never stops the task from being saved.
 */
class TaskCompletedEmail
{
    public function __construct(private readonly MailWorker $worker) {}

    /** Call right after $task->update(): does nothing unless that update finished the task */
    public function sendIfJustCompleted(ProjectTask $task, User $completedBy): void
    {
        if (! $task->wasChanged('status') || $task->status !== 'completed') {
            return;
        }

        try {
            $recipients = $task->reporters()->pluck('users.id')->push($task->created_by)
                ->filter()->map(fn ($id) => (int) $id)->unique()->reject(fn (int $id) => $id === (int) $completedBy->id);
            if ($recipients->isEmpty()) {
                return;
            }

            // The address this request came in on, as the worker has no request to take it from
            foreach ($recipients as $userId) {
                EmailCompletedTask::dispatch($task->id, $userId, $completedBy->id, url("/task/tasks/{$task->id}/edit"))->onQueue(MailWorker::QUEUE);
            }
            $this->worker->start();
        } catch (Throwable $e) {
            Log::warning('Could not queue a finished-task email.', ['task_id' => $task->id, 'error' => $e->getMessage()]);
        }
    }
}
