<?php

namespace App\Http\Controllers;

use App\Models\ProjectTask;
use App\Models\User;
use App\Services\SubtaskPlanner;
use App\Services\TaskAssignedEmail;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * "Split into sub-tasks" (My Tasks cards, a project's Planning page): the app's own SubtaskPlanner
 * suggests smaller tasks (suggest), the user reviews and edits the list, and store() adds them as
 * ordinary tasks with `parent_id` set. Each shows on its assignee's My Tasks, the boards, the Gantt
 * and the calendar. Who may split a task: ProjectTask::canBeSplitBy.
 */
class SubtaskController extends Controller
{
    public function suggest(Request $request, ProjectTask $task, SubtaskPlanner $planner): JsonResponse
    {
        $this->ensureSplittable($request, $task);
        $data = $request->validate([
            'note' => ['nullable', 'string', 'max:500'],
            // Which "Suggest again" this is (0 = the first suggestion)
            'variant' => ['nullable', 'integer', 'min:0', 'max:1000'],
        ]);

        $people = $this->people($request->user(), $task);
        $plan = $planner->suggest($task, $people, $data['note'] ?? null, (int) ($data['variant'] ?? 0), $request->user()->id);

        return response()->json([
            'task' => [
                'id' => $task->id,
                'name' => $task->name,
                'start_date' => $task->start_date->toDateString(),
                'due_date' => $task->due_date->toDateString(),
            ],
            'subtasks' => $plan['subtasks'],
            // What the suggestion rests on ("Recognised: planning + design"), shown above the list
            'basis' => $plan['basis'],
            // The review list's assignee picker
            'people' => $people->map(fn (array $p) => ['id' => $p['id'], 'name' => $p['name'], 'department' => $p['department']])->values(),
        ]);
    }

    /** Saves the reviewed list: new pending tasks on the same project and department, right below the task. */
    public function store(Request $request, ProjectTask $task, TaskAssignedEmail $email): JsonResponse
    {
        $this->ensureSplittable($request, $task);
        $user = $request->user();
        $peopleIds = $this->people($user, $task)->pluck('id')->all();

        $data = $request->validate([
            'subtasks' => ['required', 'array', 'min:1', 'max:15'],
            'subtasks.*.name' => ['required', 'string', 'max:150'],
            'subtasks.*.description' => ['nullable', 'string', 'max:5000'],
            'subtasks.*.assigned_to' => ['required', 'integer', Rule::in($peopleIds)],
            'subtasks.*.start_date' => ['required', 'date_format:Y-m-d'],
            'subtasks.*.due_date' => ['required', 'date_format:Y-m-d', 'after_or_equal:subtasks.*.start_date'],
        ], [
            'subtasks.required' => 'Keep at least one sub-task to add.',
            'subtasks.*.name.required' => 'Every sub-task needs a name.',
            'subtasks.*.assigned_to.in' => 'Pick someone from the list for every sub-task.',
            'subtasks.*.due_date.after_or_equal' => 'A sub-task can\'t be due before it starts.',
        ]);

        $created = DB::transaction(function () use ($data, $task, $user): Collection {
            $rows = $data['subtasks'];
            // Stand-alone: 0 keeps them in start-date order, until they have been dragged into another order
            $last = (int) $task->subtasks()->max('sort_order');
            $sortOrder = $last > 0 ? $last + 1 : 0;

            // On the Planning page they sit right below the task (and any sub-tasks it already has)
            if ($task->project_id && $task->department_id) {
                $inGroup = fn () => ProjectTask::query()->where('project_id', $task->project_id)->where('department_id', $task->department_id);
                $after = (int) $inGroup()->where(fn ($q) => $q->whereKey($task->id)->orWhere('parent_id', $task->id))->max('sort_order');
                $inGroup()->where('sort_order', '>', $after)->toBase()->increment('sort_order', count($rows));
                $sortOrder = $after + 1;
            }

            return collect($rows)->values()->map(fn (array $row, int $i) => ProjectTask::create([
                'project_id' => $task->project_id,
                'department_id' => $task->department_id,
                'parent_id' => $task->id,
                'assigned_to' => (int) $row['assigned_to'],
                'created_by' => $user->id,
                'name' => trim($row['name']),
                'description' => $row['description'] ?? null,
                'status' => 'pending',
                'start_date' => $row['start_date'],
                'due_date' => $row['due_date'],
                'sort_order' => $sortOrder > 0 ? $sortOrder + $i : 0,
            ]));
        });
        $email->send($created, $user);

        return response()->json([
            'message' => $created->count().' '.Str::plural('sub-task', $created->count()).' added.',
            'ids' => $created->pluck('id'),
        ], 201);
    }

    /**
     * My Tasks: the sub-tasks dragged into a new order. `subtask_ids` may be only some of them (the ones on the
     * user's board): they swap places among themselves and the rest stay where they are. Project tasks swap their
     * `sort_order` values, so the Planning page shows the same order and its other tasks don't move.
     */
    public function reorder(Request $request, ProjectTask $task): JsonResponse
    {
        $this->ensureSplittable($request, $task);
        $data = $request->validate([
            'subtask_ids' => ['required', 'array', 'min:1'],
            'subtask_ids.*' => ['required', 'integer', 'distinct'],
        ]);
        $ids = array_map('intval', $data['subtask_ids']);

        $order = DB::transaction(function () use ($task, $ids): array {
            $current = $task->subtasks()->lockForUpdate()->get(['id', 'sort_order']);
            if ($current->whereIn('id', $ids)->count() !== count($ids)) {
                throw ValidationException::withMessages(['subtask_ids' => 'These sub-tasks have changed. Refresh the page and try again.']);
            }

            $queue = $ids;
            $order = [];
            $previous = null;
            foreach ($current as $row) {
                $id = in_array($row->id, $ids, true) ? array_shift($queue) : $row->id;
                // Equal places (never ordered before) are spread out
                $place = $previous === null ? $row->sort_order : max($row->sort_order, $previous + 1);
                $order[$id] = $previous = $place;
            }

            // Plain position changes aren't worth an activity log entry each
            foreach ($current as $row) {
                if ($order[$row->id] !== $row->sort_order) {
                    ProjectTask::whereKey($row->id)->update(['sort_order' => $order[$row->id]]);
                }
            }

            return $order;
        });

        return response()->json([
            'order' => collect($order)->map(fn (int $place, int $id) => ['id' => $id, 'sort_order' => $place])->values(),
        ]);
    }

    private function ensureSplittable(Request $request, ProjectTask $task): void
    {
        // A deleted project's tasks are gone from every page
        abort_if($task->project_id && ! $task->project()->exists(), 404);
        $task->loadMissing(['project:id,name,organization_id', 'department:id,name', 'assignee:id,organization_id']);

        abort_if($task->parent_id !== null, 422, 'This is already a sub-task, so it can\'t be split again.');
        abort_unless($task->canBeSplitBy($request->user()), 403, 'You can\'t split this task into sub-tasks.');
        abort_if($task->status === 'completed', 422, 'This task is already completed.');
    }

    /**
     * Who the sub-tasks may go to, as on Create Task: without assign-task (or, for a project's task,
     * create-projects, as on the Planning page) only the user themselves; else the people of the
     * task's company (its project's organization, else its assignee's), the task's department first.
     * With each person's open tasks during the task's dates, so the work can be spread out.
     *
     * @return Collection<int, array{id: int, name: string, department_id: ?int, department: ?string, open_tasks: int}>
     */
    private function people(User $user, ProjectTask $task): Collection
    {
        $canAssign = $user->hasPermission('assign-task') || ($task->project_id && $user->hasPermission('create-projects'));
        $organizationId = $task->project?->organization_id ?? $task->assignee?->organization_id ?? $user->organization_id;

        $people = User::query()
            ->with('department:id,name')
            ->when(
                $canAssign,
                fn ($q) => $q->sameOrganizationAs($user)->where(fn ($q) => $q
                    ->when($organizationId, fn ($q) => $q->where('organization_id', $organizationId))
                    ->orWhereIn('id', array_filter([$task->assigned_to, $user->id]))),
                fn ($q) => $q->whereKey($user->id),
            )
            ->orderByRaw('case when department_id = ? then 0 else 1 end', [$task->department_id ?? 0])
            ->orderBy('name')
            ->limit(60)
            ->get(['id', 'name', 'department_id']);

        $openTasks = ProjectTask::query()
            ->whereIn('assigned_to', $people->modelKeys())
            ->where('status', '<>', 'completed')
            ->whereKeyNot($task->id)
            ->whereDate('start_date', '<=', $task->due_date)
            ->whereDate('due_date', '>=', $task->start_date)
            ->selectRaw('assigned_to, count(*) as total')
            ->groupBy('assigned_to')
            ->toBase()
            ->pluck('total', 'assigned_to');

        return $people->map(fn (User $person) => [
            'id' => $person->id,
            'name' => $person->name,
            'department_id' => $person->department_id,
            'department' => $person->department?->name,
            'open_tasks' => (int) ($openTasks[$person->id] ?? 0),
        ])->values();
    }
}
