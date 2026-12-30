<?php

namespace App\Mail;

use App\Models\ProjectTask;
use App\Models\User;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Support\Str;

/** Tells $user that a task they created, or are a reporting person of, was finished by $completedBy. Sent by EmailCompletedTask. */
class TaskCompleted extends Mailable
{
    public function __construct(
        public readonly User $user,
        public readonly ProjectTask $task,
        public readonly ?User $completedBy,
        public readonly string $taskUrl,
    ) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: 'Task completed: '.Str::limit(Str::squish($this->task->name), 120));
    }

    public function content(): Content
    {
        $task = $this->task;

        return new Content(
            view: 'emails.task-notice',
            text: 'emails.task-notice-text',
            with: [
                'appName' => config('app.name'),
                'intro' => ($this->completedBy?->name ?? 'Someone')
                    .((int) $task->created_by === (int) $this->user->id ? ' completed a task you created.' : ' completed a task that is reported to you.'),
                'items' => [[
                    'name' => $task->name,
                    'description' => '',
                    'details' => array_filter([
                        'Sub-task of' => $task->parent?->name,
                        'Project' => $task->project?->name,
                        'Department' => $task->department?->name,
                        'Assigned to' => $task->assignee?->name,
                        'Due' => $task->due_date?->format('D, j M Y'),
                    ]),
                ]],
                'button' => 'Open the task',
                'buttonUrl' => $this->taskUrl,
            ],
        );
    }
}
