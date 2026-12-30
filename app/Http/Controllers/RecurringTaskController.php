<?php

namespace App\Http\Controllers;

use App\Models\RecurringTask;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * The Task module's Recurring Tasks page (routes need read-recurring-tasks or read-all-recurring-tasks).
 * Recurring tasks are made from Create Task ("Repeat this task"), so there is no store here. A user
 * sees the recurring tasks assigned to or set up by them (read-all-recurring-tasks: all of them);
 * whoever set one up, or update-recurring-tasks / delete-recurring-tasks holders, may pause, resume
 * or delete it.
 */
class RecurringTaskController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        RecurringTask::createDueTasks();
        $user = $request->user();

        $rules = RecurringTask::query()
            ->visibleTo($user)
            // a trashed project's recurring tasks are hidden with the project (they come back with it)
            ->where(fn (Builder $q) => $q->whereNull('project_id')->orWhereHas('project'))
            ->with(['project:id,name', 'department:id,name,tone', 'assignee:id,name', 'creator:id,name'])
            ->withCount('tasks')
            ->withMax('tasks', 'start_date')
            ->orderByRaw("FIELD(status, 'active', 'paused', 'completed')")
            ->orderBy('next_date')
            ->orderBy('name')
            ->get()
            ->map(fn (RecurringTask $rule) => $this->present($rule, $user));

        return response()->json($rules);
    }

    /** Pause or resume. A resumed task picks up from today: dates missed while paused get no copy. */
    public function updateStatus(Request $request, RecurringTask $recurringTask): JsonResponse
    {
        $user = $request->user();
        $this->authorizeVisible($recurringTask, $user);
        abort_unless($recurringTask->canBeUpdatedBy($user), 403, 'Only the person who set up this recurring task can pause or resume it.');
        abort_if($recurringTask->status === 'completed', 422, 'This recurring task has ended.');

        $data = $request->validate(['status' => ['required', 'string', Rule::in(['active', 'paused'])]]);

        if ($data['status'] === 'active' && $recurringTask->status === 'paused') {
            $today = today();
            if (! $recurringTask->next_date || $recurringTask->next_date->lt($today)) {
                $recurringTask->next_date = $recurringTask->firstOccurrenceFromToday($today);
            }
            if (! $recurringTask->next_date) {
                $data['status'] = 'completed'; // its end date passed while it was paused
            }
        }

        $recurringTask->update($data);
        RecurringTask::createDueTasks();

        return response()->json($this->present($recurringTask->fresh(), $user));
    }

    /** Stops new copies; the copies already made stay on My Tasks and the Calendar. */
    public function destroy(Request $request, RecurringTask $recurringTask): JsonResponse
    {
        $user = $request->user();
        $this->authorizeVisible($recurringTask, $user);
        abort_unless($recurringTask->canBeDeletedBy($user), 403, 'Only the person who set up this recurring task can delete it.');

        $recurringTask->delete();

        return response()->json(['message' => 'Recurring task deleted.']);
    }

    private function authorizeVisible(RecurringTask $rule, User $user): void
    {
        abort_unless(RecurringTask::query()->visibleTo($user)->whereKey($rule->id)->exists(), 404);
    }

    private function present(RecurringTask $rule, User $user): array
    {
        $rule->loadMissing(['project:id,name', 'department:id,name,tone', 'assignee:id,name', 'creator:id,name']);
        if (! isset($rule->tasks_count)) {
            $rule->loadCount('tasks')->loadMax('tasks', 'start_date');
        }

        // Paused / ended tasks have no upcoming copy to show
        $next = $rule->status === 'active' ? $rule->next_date : null;
        $lastStart = $rule->tasks_max_start_date;

        return [
            'id' => $rule->id,
            'name' => $rule->name,
            'description' => $rule->description,
            'frequency' => $rule->frequency,
            'weekdays' => $rule->frequency === 'weekly' ? $rule->repeatDays() : null,
            'starts_on' => $rule->starts_on?->toDateString(),
            'ends_on' => $rule->ends_on?->toDateString(),
            'duration_days' => $rule->duration_days,
            'due_time' => $rule->due_time,
            'status' => $rule->status,
            'next_start' => $next?->toDateString(),
            'next_due' => $next?->copy()->addDays($rule->duration_days)->toDateString(),
            'copies' => (int) $rule->tasks_count,
            'last_start' => $lastStart ? substr((string) $lastStart, 0, 10) : null,
            'project' => $rule->project ? ['id' => $rule->project->id, 'name' => $rule->project->name] : null,
            'department' => $rule->department ? [
                'id' => $rule->department->id,
                'name' => $rule->department->name,
                'tone' => $rule->department->tone,
            ] : null,
            'assignee' => $rule->assignee ? ['id' => $rule->assignee->id, 'name' => $rule->assignee->name] : null,
            'created_by' => $rule->creator ? ['id' => $rule->creator->id, 'name' => $rule->creator->name] : null,
            'can_update' => $rule->canBeUpdatedBy($user),
            'can_delete' => $rule->canBeDeletedBy($user),
        ];
    }
}
