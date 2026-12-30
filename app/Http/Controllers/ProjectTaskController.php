<?php

namespace App\Http\Controllers;

use App\Http\Requests\ProjectTaskRequest;
use App\Models\Department;
use App\Models\Project;
use App\Models\ProjectTask;
use App\Models\RecurringTask;
use App\Models\TaskAttachment;
use App\Models\User;
use App\Services\TaskAssignedEmail;
use App\Services\TaskCompletedEmail;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/** Tasks on a project's Planning page (Gantt / List / Board). Guarded by the projects permissions. */
class ProjectTaskController extends Controller
{
    // The project's organization_id is for ProjectTask::canBeSplitBy
    private const RELATIONS = ['department:id,name,tone', 'assignee:id,name', 'project:id,organization_id', 'parent:id,name', 'attachments.user:id,name', 'reporters:id,name'];

    public function index(Project $project): JsonResponse
    {
        // A project's recurring tasks add their due copies here too
        RecurringTask::createDueTasks();

        return response()->json($this->taskList($project));
    }

    public function store(ProjectTaskRequest $request, Project $project, TaskAssignedEmail $email): JsonResponse
    {
        $data = $request->validated();
        $data['sort_order'] = ProjectTask::nextSortOrder($project->id, (int) $data['department_id']);
        $data['created_by'] = $request->user()->id;

        $task = $project->tasks()->create($data);
        $task->saveReporters($data['reporter_ids'] ?? null);
        $email->send([$task], $request->user());

        return response()->json($this->present($task), 201);
    }

    public function show(Project $project, ProjectTask $task): JsonResponse
    {
        return response()->json($this->present($task));
    }

    public function update(ProjectTaskRequest $request, Project $project, ProjectTask $task, TaskAssignedEmail $email, TaskCompletedEmail $completed): JsonResponse
    {
        $data = $request->validated();

        // Moved to another department from the form: it goes to the bottom of that department
        if ((int) $data['department_id'] !== (int) $task->department_id) {
            $data['sort_order'] = ProjectTask::nextSortOrder($project->id, (int) $data['department_id']);
        }

        $task->update($data);
        $task->saveReporters($data['reporter_ids'] ?? null);
        // Given to someone else
        if ($task->wasChanged('assigned_to')) {
            $email->send([$task], $request->user());
        }
        $completed->sendIfJustCompleted($task, $request->user());

        return response()->json($this->present($task));
    }

    /** Board view: dropping a card on another column only changes its status. */
    public function updateStatus(Request $request, Project $project, ProjectTask $task, TaskCompletedEmail $completed): JsonResponse
    {
        $data = $request->validate(['status' => ['required', 'string', Rule::in(ProjectTask::STATUSES)]]);

        $task->update($data);
        $completed->sendIfJustCompleted($task, $request->user());

        return response()->json($this->present($task));
    }

    public function destroy(Project $project, ProjectTask $task): JsonResponse
    {
        $task->delete();

        return response()->json(['message' => 'Task deleted']);
    }

    /**
     * Drag and drop on the Gantt / List view. `task_ids` is the new top-to-bottom order of one
     * department's tasks. A task dragged in from another department is moved into this one.
     * Returns the project's whole task list so the page can re-sync.
     */
    public function reorder(Request $request, Project $project): JsonResponse
    {
        $data = $request->validate([
            'department_id' => ['required', 'integer', Rule::exists('departments', 'id')],
            'task_ids' => ['required', 'array', 'min:1'],
            'task_ids.*' => ['required', 'integer', 'distinct'],
        ]);

        $departmentId = (int) $data['department_id'];
        $ids = array_map('intval', $data['task_ids']);
        $tasks = $project->tasks()->whereIn('id', $ids)->get()->keyBy('id');

        if ($tasks->count() !== count($ids)) {
            throw ValidationException::withMessages(['task_ids' => 'Some of these tasks are not part of this project.']);
        }

        DB::transaction(function () use ($ids, $tasks, $departmentId) {
            foreach ($ids as $position => $id) {
                $task = $tasks[$id];
                if ((int) $task->department_id !== $departmentId) {
                    // A real move between departments: save through the model so the activity log records it
                    $task->update(['department_id' => $departmentId, 'sort_order' => $position]);
                } elseif ($task->sort_order !== $position) {
                    // Plain position changes aren't worth an activity log entry each
                    ProjectTask::whereKey($id)->update(['sort_order' => $position]);
                }
            }
        });

        return response()->json($this->taskList($project));
    }

    /**
     * Departments and users for the task form's pickers. Lives under read-projects, so planning
     * doesn't need the Departments or Users permissions. Only the user's own organization's people
     * (everyone for a super admin).
     */
    public function options(Request $request): JsonResponse
    {
        return response()->json([
            // The company's own departments (a super admin: every company's, named with the company)
            'departments' => Department::optionsFor($request->user()),
            'users' => User::sameOrganizationAs($request->user())->orderBy('name')->toBase()->get(['id', 'name', 'department_id']),
        ]);
    }

    private function taskList(Project $project): array
    {
        return $project->tasks()
            ->with(self::RELATIONS)
            ->get()
            ->map(fn (ProjectTask $task) => $this->present($task))
            ->all();
    }

    /** One task as the pages read it. Built by hand so Department's `employees` append doesn't run a count query per row. */
    private function present(ProjectTask $task): array
    {
        $task->loadMissing(self::RELATIONS);
        $viewer = request()->user()?->loadMissing('roles');

        return [
            'id' => $task->id,
            'project_id' => $task->project_id,
            'name' => $task->name,
            'description' => $task->description,
            'status' => $task->status,
            'start_date' => $task->start_date?->toDateString(),
            'due_date' => $task->due_date?->toDateString(),
            'due_time' => $task->due_time,
            'sort_order' => $task->sort_order,
            'department_id' => $task->department_id,
            'department' => $task->department ? [
                'id' => $task->department->id,
                'name' => $task->department->name,
                'tone' => $task->department->tone,
            ] : null,
            'assigned_to' => $task->assigned_to,
            'assignee' => $task->assignee ? ['id' => $task->assignee->id, 'name' => $task->assignee->name] : null,
            // A copy of a recurring task (completing it adds the next copy)
            'recurring_task_id' => $task->recurring_task_id,
            // Split into sub-tasks: the task this one was split from (its sub-tasks are in the same list)
            'parent_id' => $task->parent_id,
            'parent' => $task->parent ? ['id' => $task->parent->id, 'name' => $task->parent->name] : null,
            'can_split' => $task->status !== 'completed' && $task->canBeSplitBy($viewer),
            'reporters' => $task->reporters->map(fn (User $user) => ['id' => $user->id, 'name' => $user->name])->all(),
            // Files and links on a finished task, and whether the signed-in user may add some
            'attachments' => $task->attachments->map(fn (TaskAttachment $a) => $a->present($viewer))->all(),
            'can_attach' => $task->canGetAttachmentsFrom($viewer),
        ];
    }

}
