<?php

namespace App\Http\Controllers;

use App\Http\Requests\ProjectTaskRequest;
use App\Models\Department;
use App\Models\Organization;
use App\Models\Project;
use App\Models\ProjectTask;
use App\Models\RecurringTask;
use App\Models\TaskAttachment;
use App\Models\User;
use App\Services\TaskAssignedEmail;
use App\Services\TaskCompletedEmail;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * The Task Management module.
 *  - My Tasks (mine / updateMyStatus): the tasks assigned to the signed-in user. The routes need
 *    read-my-tasks / update-my-tasks, and only the assignee may move a task there.
 *  - Overview / Calendar (calendar): the routes need read-overview or read-calendar.
 *  - Create Task (options / store): a task for a department and a user, optionally on a project.
 *    The routes need create-task, which lets a user create tasks for themselves; assign-task adds
 *    giving tasks to other people and putting them on a project. With "Repeat this task" ticked the
 *    task is also the first copy of a RecurringTask, which adds a new copy on every repeat date.
 *  - All Tasks (index / company / userTasks): super admin only. Every company, then a company's
 *    projects and people, then all the tasks of one person.
 */
class TaskController extends Controller
{
    // The organization_ids are for ProjectTask::canBeEditedBy / canBeSplitBy
    private const RELATIONS = ['project:id,name,organization_id', 'department:id,name,tone', 'assignee:id,name,organization_id', 'creator:id,name', 'recurringTask:id,frequency', 'parent:id,name', 'attachments.user:id,name', 'reporters:id,name'];

    /** All Tasks: the company a task counts for, its project's organization, else its assignee's (taskCountsBy) */
    private const COMPANY_OF_TASK = 'coalesce(projects.organization_id, users.organization_id)';

    /**
     * All Tasks (super admin only; the routes add the super-admin middleware): every company with its
     * task counts. A company's tasks are those on its projects, plus the stand-alone ones given to its
     * people. `without_company` holds the rest: staff (users of no organization) and projects made
     * for no organization.
     */
    public function index(): JsonResponse
    {
        RecurringTask::createDueTasks();

        $counts = $this->taskCountsBy(self::COMPANY_OF_TASK);

        $companies = Organization::query()
            ->with('owner:id,name')
            ->withCount(['members', 'projects'])
            ->orderBy('name')
            ->get()
            ->map(fn (Organization $organization) => [
                'id' => $organization->id,
                'name' => $organization->name,
                'size' => $organization->size,
                'owner' => $organization->owner ? ['id' => $organization->owner->id, 'name' => $organization->owner->name] : null,
                'members_count' => $organization->members_count,
                'projects_count' => $organization->projects_count,
                'tasks' => $this->presentCounts($counts->get($organization->id)),
            ]);

        return response()->json([
            'companies' => $companies,
            'without_company' => [
                'id' => 'none',
                'name' => 'Without a Company',
                'members_count' => User::query()->whereNull('organization_id')->count(),
                'projects_count' => Project::query()->whereNull('organization_id')->count(),
                'tasks' => $this->presentCounts($counts->get('')),
            ],
        ]);
    }

    /**
     * All Tasks → one company (`none`: the staff and projects outside every company): its projects
     * and its people, each with the counts of their tasks.
     */
    public function company(string $company): JsonResponse
    {
        RecurringTask::createDueTasks();

        $organization = $company === 'none' ? null : Organization::with('owner:id,name,email')->findOrFail($company);
        $inCompany = fn ($query, string $column) => $organization
            ? $query->where($column, $organization->id)
            : $query->whereNull($column);

        $projectCounts = $this->taskCountsBy('project_tasks.project_id', fn ($q) => $inCompany($q, 'projects.organization_id'));
        $projects = $inCompany(Project::query(), 'organization_id')
            ->orderBy('name')
            ->get(['id', 'name', 'status', 'start_date', 'end_date'])
            ->map(fn (Project $project) => [
                'id' => $project->id,
                'name' => $project->name,
                'status' => $project->status,
                'start_date' => $project->start_date?->toDateString(),
                'end_date' => $project->end_date?->toDateString(),
                'tasks' => $this->presentCounts($projectCounts->get($project->id)),
            ]);

        // Everything assigned to each person, whichever project it is on
        $userCounts = $this->taskCountsBy('project_tasks.assigned_to', fn ($q) => $inCompany($q, 'users.organization_id'));
        $members = $inCompany(User::query(), 'organization_id')
            ->with(['department:id,name', 'roles:id,name'])
            ->orderBy('name')
            ->get(['id', 'name', 'email', 'department_id', 'organization_id'])
            ->map(fn (User $member) => [
                'id' => $member->id,
                'name' => $member->name,
                'email' => $member->email,
                'is_owner' => $organization?->isOwnedBy($member) ?? false,
                'department' => $member->department ? ['id' => $member->department->id, 'name' => $member->department->name] : null,
                'roles' => $member->roles->pluck('name')->values(),
                'tasks' => $this->presentCounts($userCounts->get($member->id)),
            ]);

        return response()->json([
            'company' => $organization ? [
                'id' => $organization->id,
                'name' => $organization->name,
                'size' => $organization->size,
                'owner' => $organization->owner ? $organization->owner->only(['id', 'name', 'email']) : null,
            ] : ['id' => 'none', 'name' => 'Without a Company', 'size' => null, 'owner' => null],
            // The same figures as this company's card on the companies list
            'tasks' => $this->presentCounts($this->taskCountsBy(self::COMPANY_OF_TASK)->get($organization?->id ?? '')),
            'projects' => $projects,
            'members' => $members,
        ]);
    }

    /** All Tasks → one person: every task assigned to them, on any project or stand-alone. */
    public function userTasks(User $user): JsonResponse
    {
        RecurringTask::createDueTasks();
        $user->load(['organization:id,name', 'department:id,name']);

        $tasks = ProjectTask::query()
            ->with(self::RELATIONS)
            ->withSubtaskCounts()
            ->where('assigned_to', $user->id)
            ->where(fn (Builder $q) => $q->whereNull('project_id')->orWhereHas('project'))
            ->orderBy('due_date')
            ->orderBy('id')
            ->get()
            ->map(fn (ProjectTask $task) => $this->present($task) + [
                'created_at' => $task->created_at?->toIso8601String(),
                'updated_at' => $task->updated_at?->toIso8601String(),
            ]);

        return response()->json([
            'user' => [
                'id' => $user->id,
                'name' => $user->name,
                'email' => $user->email,
                'organization' => $user->organization ? ['id' => $user->organization->id, 'name' => $user->organization->name] : null,
                'department' => $user->department ? ['id' => $user->department->id, 'name' => $user->department->name] : null,
            ],
            'tasks' => $tasks,
        ]);
    }

    /**
     * total / completed / overdue of the live tasks (a deleted project's tasks drop off, as on My
     * Tasks) per `$groupBy`, an SQL expression over project_tasks, projects and users; keyed by it.
     */
    private function taskCountsBy(string $groupBy, ?\Closure $scope = null): Collection
    {
        return ProjectTask::query()
            ->leftJoin('projects', fn ($join) => $join->on('projects.id', '=', 'project_tasks.project_id')->whereNull('projects.deleted_at'))
            ->leftJoin('users', 'users.id', '=', 'project_tasks.assigned_to')
            ->where(fn ($q) => $q->whereNull('project_tasks.project_id')->orWhereNotNull('projects.id'))
            ->when($scope, $scope)
            ->selectRaw("{$groupBy} as group_key, count(*) as total")
            ->selectRaw("sum(case when project_tasks.status = 'completed' then 1 else 0 end) as completed")
            ->selectRaw(
                "sum(case when project_tasks.status <> 'completed' and project_tasks.due_date < ? then 1 else 0 end) as overdue",
                [today()->toDateString()],
            )
            ->groupBy('group_key')
            ->toBase()
            ->get()
            ->keyBy('group_key');
    }

    private function presentCounts(?object $row): array
    {
        $total = (int) ($row->total ?? 0);
        $completed = (int) ($row->completed ?? 0);

        return [
            'total' => $total,
            'completed' => $completed,
            'open' => $total - $completed,
            'overdue' => (int) ($row->overdue ?? 0),
        ];
    }
    public function mine(Request $request): JsonResponse
    {
        RecurringTask::createDueTasks();

        $tasks = ProjectTask::query()
            ->with(self::RELATIONS)
            ->withSubtaskCounts()
            ->where('assigned_to', $request->user()->id)
            // stand-alone tasks, and tasks of projects that still exist (a deleted project's tasks drop off)
            ->where(fn (Builder $q) => $q->whereNull('project_id')->orWhereHas('project'))
            ->orderBy('due_date')
            ->orderBy('id')
            ->get()
            ->map(fn (ProjectTask $task) => $this->present($task));

        return response()->json($tasks);
    }

    public function calendar(Request $request): JsonResponse
    {
        $user = $request->user();
        RecurringTask::createDueTasks();

        $tasks = ProjectTask::query()
            ->with(self::RELATIONS)
            ->withSubtaskCounts()
            ->where(function (Builder $query) use ($user): void {
                $query->where('assigned_to', $user->id);

                if ($user->hasPermission('read-projects')) {
                    $query->orWhereHas('project', fn (Builder $project) => $project->visibleTo($user));
                }
            })
            ->where(fn (Builder $query) => $query->whereNull('project_id')->orWhereHas('project'))
            ->orderBy('due_date')
            ->orderBy('id')
            ->get()
            ->map(fn (ProjectTask $task) => $this->present($task));

        return response()->json($tasks);
    }

    /**
     * Calendar: the repeat dates of recurring tasks whose copy hasn't been added yet, between `from`
     * and `to` (the days on screen, at most 62), shaped like the tasks of calendar() with
     * `scheduled: true`. The same tasks as calendar(): the user's own, plus their organization's
     * project ones for read-projects holders.
     */
    public function scheduled(Request $request): JsonResponse
    {
        $data = $request->validate([
            'from' => ['required', 'date_format:Y-m-d'],
            'to' => ['required', 'date_format:Y-m-d', 'after_or_equal:from'],
        ]);
        $user = $request->user();
        $from = Carbon::parse($data['from']);
        $to = Carbon::parse($data['to'])->min($from->copy()->addDays(62));

        // Adds today's copies first, so every date left is still to come
        RecurringTask::createDueTasks();

        $occurrences = RecurringTask::query()
            ->with(['project:id,name', 'department:id,name,tone', 'assignee:id,name,deleted_at'])
            ->where('status', 'active')
            ->whereDate('next_date', '<=', $to)
            ->where(fn (Builder $q) => $q->whereNull('ends_on')->orWhereDate('ends_on', '>=', $from))
            ->where(function (Builder $query) use ($user): void {
                $query->where('assigned_to', $user->id);

                if ($user->hasPermission('read-projects')) {
                    $query->orWhereHas('project', fn (Builder $project) => $project->visibleTo($user));
                }
            })
            // While its project is in the trash the schedule waits (createDueTasks), so nothing is ahead
            ->where(fn (Builder $q) => $q->whereNull('project_id')->orWhereHas('project'))
            ->get()
            // ...and the same while its person is deleted
            ->reject(fn (RecurringTask $rule) => ! $rule->assignee || $rule->assignee->trashed())
            ->flatMap(fn (RecurringTask $rule) => array_map(fn (Carbon $date) => [
                'id' => "recurring-{$rule->id}-{$date->toDateString()}",
                'scheduled' => true,
                'name' => $rule->name,
                'description' => $rule->description,
                'status' => 'pending',
                'start_date' => $date->toDateString(),
                'due_date' => $date->copy()->addDays($rule->duration_days)->toDateString(),
                'project' => $rule->project ? ['id' => $rule->project->id, 'name' => $rule->project->name] : null,
                'department' => $rule->department ? [
                    'id' => $rule->department->id,
                    'name' => $rule->department->name,
                    'tone' => $rule->department->tone,
                ] : null,
                'assignee' => ['id' => $rule->assignee->id, 'name' => $rule->assignee->name],
                'recurring' => ['id' => $rule->id, 'frequency' => $rule->frequency],
            ], $rule->upcomingOccurrences($from, $to)))
            ->sortBy('start_date')
            ->values();

        return response()->json($occurrences);
    }

    /** Dragging a card to another column on the My Tasks board. */
    public function updateMyStatus(Request $request, ProjectTask $task, TaskCompletedEmail $completed): JsonResponse
    {
        abort_unless($request->user()->isSuperAdmin() || (int) $task->assigned_to === (int) $request->user()->id, 403, 'This task is not assigned to you.');
        abort_if($task->project_id && ! $task->project()->exists(), 404);

        $data = $request->validate(['status' => ['required', 'string', Rule::in(ProjectTask::STATUSES)]]);
        $task->update($data);
        $completed->sendIfJustCompleted($task, $request->user());

        return response()->json($this->present($task));
    }

    /**
     * Pickers for the Create Task form. create-task holders may create tasks for themselves; only
     * assign-task holders may give tasks to other people or put them on a project, so only they get
     * those lists.
     */
    public function options(Request $request): JsonResponse
    {
        $user = $request->user();
        $canAssign = $user->hasPermission('assign-task');

        return response()->json([
            'can_assign' => $canAssign,
            // The company's own departments (a super admin: every company's, named with the company)
            'departments' => Department::optionsFor($request->user()),
            'users' => User::query()
                ->when(! $canAssign, fn ($q) => $q->whereKey($user->id), fn ($q) => $q->sameOrganizationAs($user))
                ->orderBy('name')->toBase()->get(['id', 'name', 'department_id']),
            // Reporting persons can be anyone in the company, whoever the task may be given to
            'reporters' => User::query()->sameOrganizationAs($user)->orderBy('name')->toBase()->get(['id', 'name', 'department_id']),
            'projects' => $canAssign ? Project::visibleTo($user)->orderBy('name')->toBase()->get(['id', 'name', 'status']) : [],
        ]);
    }

    public function store(ProjectTaskRequest $request, TaskAssignedEmail $email): JsonResponse
    {
        $data = $request->validated();

        // Without assign-task a user may only create stand-alone tasks for themselves
        if (! $request->user()->hasPermission('assign-task')) {
            $errors = [];
            if ((int) $data['assigned_to'] !== (int) $request->user()->id) {
                $errors['assigned_to'] = 'You can only create tasks for yourself.';
            }
            if (! empty($data['project_id'])) {
                $errors['project_id'] = 'Only roles with the Create Task: Assign to Others permission can add tasks to a project.';
            }
            if ($errors) {
                throw ValidationException::withMessages($errors);
            }
        }

        $repeat = $request->boolean('repeat');
        $data = collect($data)->except(['repeat', 'repeat_frequency', 'repeat_weekdays', 'repeat_until'])->all();
        $data['sort_order'] = ProjectTask::nextSortOrder($data['project_id'] ?? null, (int) $data['department_id']);
        $data['created_by'] = $request->user()->id;

        $task = DB::transaction(function () use ($request, $data, $repeat): ProjectTask {
            if ($repeat) {
                $data['recurring_task_id'] = RecurringTask::startFrom(
                    $data,
                    $request->input('repeat_frequency'),
                    $request->input('repeat_weekdays'),
                    $request->input('repeat_until'),
                    $request->user(),
                )->id;
            }

            $task = ProjectTask::create($data);
            $task->saveReporters($data['reporter_ids'] ?? null);

            return $task;
        });
        $email->send([$task], $request->user());

        return response()->json($this->present($task), 201);
    }

    /** Edit Task form; whoever may see the task but not edit it gets it read-only (`can_edit`), e.g. its reporting persons. */
    public function show(Request $request, ProjectTask $task): JsonResponse
    {
        if (! $task->canBeSeenBy($request->user())) {
            $this->ensureEditable($request, $task);
        }

        return response()->json($this->present($task));
    }

    /**
     * Saving the Edit Task form. ProjectTaskRequest already let only those who may edit it (ProjectTask::canBeEditedBy)
     * through. Editing a recurring task's copy changes that copy only; the schedule is edited under
     * Recurring Tasks.
     */
    public function update(ProjectTaskRequest $request, ProjectTask $task, TaskAssignedEmail $email, TaskCompletedEmail $completed): JsonResponse
    {
        $this->ensureEditable($request, $task);

        $data = collect($request->validated())
            ->only(['project_id', 'department_id', 'assigned_to', 'name', 'description', 'status', 'start_date', 'due_date', 'due_time'])
            ->all();
        $data['project_id'] ??= null;

        // As on Create Task: without assign-task only stand-alone tasks for themselves, though a task
        // may keep the person and project it already has
        if (! $request->user()->hasPermission('assign-task')) {
            $errors = [];
            if (! in_array((int) $data['assigned_to'], [(int) $request->user()->id, (int) $task->assigned_to], true)) {
                $errors['assigned_to'] = 'You can only give this task to yourself.';
            }
            if ($data['project_id'] && (int) $data['project_id'] !== (int) $task->project_id) {
                $errors['project_id'] = 'Only roles with the Create Task: Assign to Others permission can add tasks to a project.';
            }
            if ($errors) {
                throw ValidationException::withMessages($errors);
            }
        }

        // Moved to another project or department: it goes to the bottom of that department's list there
        if ((int) $data['project_id'] !== (int) $task->project_id || (int) $data['department_id'] !== (int) $task->department_id) {
            $data['sort_order'] = ProjectTask::nextSortOrder($data['project_id'], (int) $data['department_id']);
        }

        $task->update($data);
        $task->saveReporters($request->validated('reporter_ids'));
        // Given to someone else
        if ($task->wasChanged('assigned_to')) {
            $email->send([$task], $request->user());
        }
        $completed->sendIfJustCompleted($task, $request->user());

        return response()->json($this->present($task->fresh()));
    }

    /** Whoever may edit a task may delete it; its sub-tasks, files and links go with it (ProjectTask::booted) */
    public function destroy(Request $request, ProjectTask $task): JsonResponse
    {
        $this->ensureEditable($request, $task);
        $task->delete();

        return response()->json(['message' => 'Task deleted.']);
    }

    private function ensureEditable(Request $request, ProjectTask $task): void
    {
        // A deleted project's tasks are gone from every page
        abort_if($task->project_id && ! $task->project()->exists(), 404);
        abort_unless($task->canBeEditedBy($request->user()), 403, 'Only the person who created this task or a company admin can edit it.');
    }

    private function present(ProjectTask $task): array
    {
        $task->loadMissing(self::RELATIONS)->loadSubtaskCounts();
        // Roles loaded once, or isSuperAdmin() would query them again for every task
        $viewer = request()->user()?->loadMissing('roles');

        return [
            'id' => $task->id,
            'name' => $task->name,
            'description' => $task->description,
            'status' => $task->status,
            'start_date' => $task->start_date?->toDateString(),
            'due_date' => $task->due_date?->toDateString(),
            'due_time' => $task->due_time,
            'project' => $task->project ? ['id' => $task->project->id, 'name' => $task->project->name] : null,
            'department' => $task->department ? [
                'id' => $task->department->id,
                'name' => $task->department->name,
                'tone' => $task->department->tone,
            ] : null,
            'assignee' => $task->assignee ? ['id' => $task->assignee->id, 'name' => $task->assignee->name] : null,
            // A copy of a recurring task (null once that schedule is deleted)
            'recurring' => $task->recurringTask ? ['id' => $task->recurringTask->id, 'frequency' => $task->recurringTask->frequency] : null,
            // The Edit Task form's fields, and whether the signed-in user may open it
            'project_id' => $task->project_id,
            'department_id' => $task->department_id,
            'assigned_to' => $task->assigned_to,
            'creator' => $task->creator ? ['id' => $task->creator->id, 'name' => $task->creator->name] : null,
            'can_edit' => $task->canBeEditedBy($viewer),
            // Split into sub-tasks: the task this one was split from, and the ones it was split into
            'parent_id' => $task->parent_id,
            'parent' => $task->parent ? ['id' => $task->parent->id, 'name' => $task->parent->name] : null,
            'subtasks' => ['total' => (int) $task->subtasks_count, 'completed' => (int) $task->subtasks_completed_count],
            // Its place among its task's sub-tasks (SubtaskController::reorder)
            'sort_order' => (int) $task->sort_order,
            'can_split' => $task->status !== 'completed' && $task->canBeSplitBy($viewer),
            'reporters' => $task->reporters->map(fn (User $user) => ['id' => $user->id, 'name' => $user->name])->all(),
            // Files and links on a finished task, and whether the signed-in user may add some
            'attachments' => $task->attachments->map(fn (TaskAttachment $a) => $a->present($viewer))->all(),
            'can_attach' => $task->canGetAttachmentsFrom($viewer),
        ];
    }
}
