<?php

namespace App\Mail;

use App\Models\User;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

/** Tells $user about the task(s) $assignedBy gave them; several when a task was split into sub-tasks. Sent by EmailAssignedTasks. */
class TaskAssigned extends Mailable
{
    /** @param Collection<int, \App\Models\ProjectTask> $tasks with project, department, parent, reporters and recurringTask */
    public function __construct(
        public readonly User $user,
        public readonly Collection $tasks,
        public readonly ?User $assignedBy,
        public readonly string $tasksUrl,
    ) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: $this->tasks->count() === 1
            ? 'New task: '.Str::limit(Str::squish($this->tasks->first()->name), 120)
            : "You have {$this->tasks->count()} new tasks");
    }

    public function content(): Content
    {
        $count = $this->tasks->count() === 1 ? 'a task' : "{$this->tasks->count()} tasks";

        return new Content(
            view: 'emails.task-notice',
            text: 'emails.task-notice-text',
            with: [
                'appName' => config('app.name'),
                'intro' => $this->assignedBy ? "{$this->assignedBy->name} assigned you {$count}." : "You have been assigned {$count}.",
                // Each task as its name, description and label => value details
                'items' => $this->tasks->map(fn ($task) => [
                    'name' => $task->name,
                    'description' => Str::limit(trim((string) $task->description), 400),
                    'details' => array_filter([
                        'Sub-task of' => $task->parent?->name,
                        'Project' => $task->project?->name,
                        'Department' => $task->department?->name,
                        'Report to' => $task->reporters->pluck('name')->implode(', '),
                        'Start' => $task->start_date?->format('D, j M Y'),
                        'Due' => $task->due_date?->format('D, j M Y'),
                        'Repeats' => $task->recurringTask ? ucfirst($task->recurringTask->frequency) : null,
                    ]),
                ]),
                'button' => 'Open My Tasks',
                'buttonUrl' => $this->tasksUrl,
            ],
        );
    }
}
