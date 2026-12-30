<?php

namespace App\Services;

use App\Models\ProjectTask;
use App\Models\UpdateTiming;
use App\Models\User;
use App\Models\WorkUpdate;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Work updates at the company's Update Timing (UpdateTiming::forUser): while someone is online, an update falls due
 * every interval, counted from the later of their last update and the start of their current stretch online
 * (OnlineTimeTracker), so time offline never makes one due. The app asks for it (WorkUpdatePrompt.jsx) and they
 * can't carry on until they give it.
 *
 * The moment an update falls due its row is made (due_at), so one ignored, or left when they log out, still counts
 * from then: it stays due, next time too, until it's given. Lateness is measured from due_at.
 */
class WorkUpdateSchedule
{
    public function __construct(private readonly OnlineTimeTracker $tracker)
    {
    }

    /**
     * What the user's prompt needs: whether they're asked for updates at all (`required`), when the next is due,
     * whether one is due now, and their open tasks for the "which task" picker.
     * Makes the row of an update the moment it falls due.
     */
    public function status(User $user): array
    {
        $timing = UpdateTiming::forUser($user);
        $now = Carbon::now();
        $status = [
            'required' => false,
            'server_time' => $now->toIso8601String(),
            'last_update_at' => $this->lastGiven($user)?->submitted_at?->toIso8601String(),
        ];

        if (! $timing) {
            return $status;
        }

        $seconds = $timing->seconds();
        $due = DB::transaction(function () use ($user, $seconds, $now) {
            // One request at a time per user (several tabs), so an update falls due only once
            DB::table('users')->where('id', $user->id)->lockForUpdate()->value('id');

            $open = WorkUpdate::query()->where('user_id', $user->id)->open()->oldest('due_at')->first();
            if ($open) {
                return $open;
            }

            $dueAt = $this->nextDueAt($user, $seconds);
            if ($dueAt->greaterThan($now)) {
                return $dueAt;
            }

            return WorkUpdate::query()->create([
                'user_id' => $user->id,
                'organization_id' => $user->organization_id,
                'interval_seconds' => $seconds,
                'due_at' => $dueAt,
            ]);
        });

        $dueAt = $due instanceof WorkUpdate ? $due->due_at : $due;

        return [
            ...$status,
            'required' => true,
            'interval_seconds' => $seconds,
            'interval_label' => UpdateTiming::label($seconds),
            'due' => $due instanceof WorkUpdate,
            'due_at' => $dueAt->toIso8601String(),
            'tasks' => $this->openTasks($user),
        ];
    }

    /** Gives the update that's due (or, if none is, one on its own); returns the new status */
    public function give(User $user, string $body, ?int $taskId): array
    {
        $timing = UpdateTiming::forUser($user);
        $seconds = $timing?->seconds() ?? 0;

        DB::transaction(function () use ($user, $body, $taskId, $seconds) {
            DB::table('users')->where('id', $user->id)->lockForUpdate()->value('id');
            $now = Carbon::now();

            $update = WorkUpdate::query()->where('user_id', $user->id)->open()->oldest('due_at')->first()
                ?? new WorkUpdate([
                    'user_id' => $user->id,
                    'organization_id' => $user->organization_id,
                    'interval_seconds' => $seconds,
                    'due_at' => $now,
                ]);

            $update->fill(['body' => $body, 'project_task_id' => $taskId, 'submitted_at' => $now])->save();
        });

        return $this->status($user);
    }

    /**
     * A person's updates in the last $days days of their own days (newest first), the ones not given included,
     * for My Team / All Tasks → a person.
     */
    public function history(User $user, int $days, ?string $timezone): array
    {
        $timezone = $this->tracker->timezoneOf($user, $timezone);
        $since = Carbon::now()->setTimezone($timezone)->startOfDay()->subDays($days - 1)->setTimezone(config('app.timezone'));
        $timing = UpdateTiming::forUser($user);

        $updates = WorkUpdate::query()
            ->where('user_id', $user->id)
            ->where(fn (Builder $q) => $q->where('due_at', '>=', $since)->orWhere('submitted_at', '>=', $since))
            ->with(['task:id,name,project_id', 'task.project:id,name'])
            ->orderByRaw('coalesce(submitted_at, due_at) desc')
            ->get()
            ->map(fn (WorkUpdate $u) => [
                'id' => $u->id,
                'body' => $u->body,
                'task' => $u->task ? [
                    'id' => $u->task->id,
                    'name' => $u->task->name,
                    'project' => $u->task->project?->name,
                ] : null,
                'due_at' => $u->due_at?->toIso8601String(),
                'submitted_at' => $u->submitted_at?->toIso8601String(),
                'late_seconds' => $u->lateSeconds(),
                'on_time' => $u->submitted_at ? $u->lateSeconds() <= WorkUpdate::ON_TIME_GRACE_SECONDS : null,
                'interval_label' => UpdateTiming::label($u->interval_seconds ?: 60),
            ]);

        return [
            'timezone' => $timezone,
            'days' => $days,
            // What they're asked for now (null: not asked for updates)
            'interval_label' => $timing ? UpdateTiming::label($timing->seconds()) : null,
            'given' => $updates->whereNotNull('submitted_at')->count(),
            'on_time' => $updates->where('on_time', true)->count(),
            'not_given' => $updates->whereNull('submitted_at')->count(),
            'updates' => $updates->values(),
        ];
    }

    /** From the later of their last update and the start of their current stretch online; offline: not before now + interval */
    private function nextDueAt(User $user, int $seconds): Carbon
    {
        $session = $this->tracker->liveSession($user);
        if (! $session) {
            return Carbon::now()->addSeconds($seconds);
        }

        $from = $session->logged_in_at->copy();
        $last = $this->lastGiven($user)?->submitted_at;
        if ($last && $last->greaterThan($from)) {
            $from = $last->copy();
        }

        return $from->addSeconds($seconds);
    }

    private function lastGiven(User $user): ?WorkUpdate
    {
        return WorkUpdate::query()->where('user_id', $user->id)->given()->latest('submitted_at')->first();
    }

    /** [{ id, name, project }] of the tasks assigned to them that aren't completed (a deleted project's drop off) */
    private function openTasks(User $user): array
    {
        return ProjectTask::query()
            ->with('project:id,name')
            ->where('assigned_to', $user->id)
            ->where('status', '!=', 'completed')
            ->where(fn (Builder $q) => $q->whereNull('project_id')->orWhereHas('project'))
            ->orderBy('due_date')
            ->limit(100)
            ->get(['id', 'name', 'project_id'])
            ->map(fn (ProjectTask $t) => ['id' => $t->id, 'name' => $t->name, 'project' => $t->project?->name])
            ->all();
    }
}
