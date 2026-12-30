<?php

namespace App\Services;

use App\Jobs\EmailAssignedTasks;
use App\Models\ProjectTask;
use App\Models\User;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Emails people the tasks they are given: Create Task, Edit Task and Planning (a new task, or one that changes hands)
 * and "Split into sub-tasks" (one mail per person, however many they get). Not for tasks people give themselves, nor
 * for the later copies of a recurring task: the first mail says that it repeats.
 *
 * Sent in the background (MailWorker); a mail problem never stops a task from being saved.
 */
class TaskAssignedEmail
{
    public function __construct(private readonly MailWorker $worker) {}

    /** Call once the tasks are saved, outside any transaction. @param iterable<ProjectTask> $tasks */
    public function send(iterable $tasks, User $assignedBy): void
    {
        try {
            $perPerson = collect($tasks)
                ->filter(fn (ProjectTask $task) => $task->assigned_to
                    && (int) $task->assigned_to !== (int) $assignedBy->id
                    && $task->status !== 'completed')
                ->groupBy('assigned_to');

            foreach ($perPerson as $userId => $theirs) {
                // The address this request came in on, as the worker has no request to take it from
                EmailAssignedTasks::dispatch((int) $userId, $theirs->pluck('id')->all(), $assignedBy->id, url('/task/my-tasks'))
                    ->onQueue(MailWorker::QUEUE);
            }

            if ($perPerson->isNotEmpty()) {
                $this->worker->start();
            }
        } catch (Throwable $e) {
            Log::warning('Could not queue the new-task emails.', ['error' => $e->getMessage()]);
        }
    }
}
