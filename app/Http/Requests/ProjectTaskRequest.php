<?php

namespace App\Http\Requests;

use App\Models\ProjectTask;
use App\Models\RecurringTask;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Task fields, shared by the Planning page (project from the URL) and the Task module's
 * Create / Edit Task pages (project picked in the form, or none). Permissions are checked by the
 * routes, except the Task module's Edit Task (ProjectTask::canBeEditedBy).
 */
class ProjectTaskRequest extends FormRequest
{
    public function authorize(): bool
    {
        $task = $this->route('task');

        // Task module → Edit Task (PUT /tasks/{task}): the task's creator, its company's admins, or a super admin
        if ($task instanceof ProjectTask && ! $this->route('project')) {
            return $task->canBeEditedBy($this->user());
        }

        return true;
    }

    protected function failedAuthorization(): void
    {
        throw new AuthorizationException('Only the person who created this task or a company admin can edit it.');
    }

    public function rules(): array
    {
        /** @var ProjectTask|null $task */
        $task = $this->route('task');
        $fromPlanning = (bool) $this->route('project');

        // New picks must be an active department of the user's own company or a shared one (Department::visibleTo)
        // / a current user. A task may keep the department or assignee it already has, even if that department was
        // switched off, belongs elsewhere, or the user was deleted since.
        $user = $this->user();
        $department = Rule::exists('departments', 'id')->where('status', 'Active');
        if (! $user->isSuperAdmin()) {
            $department->where(fn ($q) => $q->whereNull('organization_id')->when($user->organization_id, fn ($q) => $q->orWhere('organization_id', $user->organization_id)));
        }
        if ($task && (int) $this->input('department_id') === (int) $task->department_id) {
            $department = Rule::exists('departments', 'id');
        }

        // A new assignee must also be in the user's own organization, or the user themselves (User::sameOrganizationAs)
        $assignee = Rule::exists('users', 'id')->whereNull('deleted_at');
        if (! $user->isSuperAdmin()) {
            $assignee->where(fn ($q) => $q->whereIn('organization_id', array_filter([$user->organization_id]))->orWhere('id', $user->id));
        }
        if ($task && $task->assigned_to && (int) $this->input('assigned_to') === (int) $task->assigned_to) {
            $assignee = Rule::exists('users', 'id');
        }

        // Reporting persons: the same people, plus the ones the task already has
        $reporter = Rule::exists('users', 'id')->where(function ($q) use ($user, $task): void {
            $q->where(function ($q) use ($user): void {
                $q->whereNull('deleted_at');
                if (! $user->isSuperAdmin()) {
                    $q->where(fn ($q) => $q->whereIn('organization_id', array_filter([$user->organization_id]))->orWhere('id', $user->id));
                }
            })->orWhereIn('id', $task ? $task->reporters->modelKeys() : []);
        });

        $rules = [
            'name' => ['required', 'string', 'max:150'],
            'description' => ['nullable', 'string', 'max:5000'],
            'department_id' => ['required', 'integer', $department],
            // On the Task module a task needs someone to do it: with no project it would show nowhere else
            'assigned_to' => [$fromPlanning ? 'nullable' : 'required', 'integer', $assignee],
            'reporter_ids' => ['sometimes', 'array', 'list', 'max:'.ProjectTask::MAX_REPORTERS],
            'reporter_ids.*' => ['integer', 'distinct', Rule::notIn(array_filter([$this->input('assigned_to')], 'is_scalar')), $reporter],
            'status' => ['required', 'string', Rule::in(ProjectTask::STATUSES)],
            'start_date' => ['required', 'date'],
            'due_date' => ['required', 'date', 'after_or_equal:start_date'],
            'due_time' => ['nullable', 'date_format:H:i'],
        ];

        if (! $fromPlanning) {
            // Only a project the user can see (Project::visibleTo): their own organization's, unless a super admin
            $project = Rule::exists('projects', 'id')->whereNull('deleted_at');
            if (! $user->isSuperAdmin()) {
                $project->whereIn('organization_id', array_filter([$user->organization_id]));
            }
            // Edit Task: a task may keep the project it is on
            if ($task && $task->project_id && (int) $this->input('project_id') === (int) $task->project_id) {
                $project = Rule::exists('projects', 'id')->whereNull('deleted_at');
            }
            $rules['project_id'] = ['nullable', 'integer', $project];

            // "Repeat this task" on Create Task: this task becomes the first copy of a recurring task
            $rules['repeat'] = ['sometimes', 'boolean'];
            if ($this->boolean('repeat')) {
                $rules['repeat_frequency'] = ['required', 'string', Rule::in(RecurringTask::FREQUENCIES)];
                $rules['repeat_weekdays'] = [Rule::requiredIf($this->input('repeat_frequency') === 'weekly'), 'nullable', 'array'];
                $rules['repeat_weekdays.*'] = ['integer', 'between:0,6', 'distinct'];
                $rules['repeat_until'] = ['nullable', 'date', 'after:start_date'];
            }
        }

        return $rules;
    }

    public function messages(): array
    {
        return [
            'assigned_to.required' => 'Please choose who this task is for.',
            'reporter_ids.max' => 'A task can have at most '.ProjectTask::MAX_REPORTERS.' reporting persons.',
            'reporter_ids.*.distinct' => 'This person is already on the list.',
            'reporter_ids.*.not_in' => 'This person is doing the task. Pick someone else to report to.',
            'reporter_ids.*.exists' => 'Pick someone from the list.',
            'repeat_frequency.required' => 'Choose how often the task repeats.',
            'repeat_weekdays.required' => 'Pick at least one day of the week.',
            'repeat_until.after' => 'The repeat end date must be after the start date.',
        ];
    }
}
