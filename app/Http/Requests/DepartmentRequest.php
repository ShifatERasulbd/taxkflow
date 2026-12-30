<?php
// app/Http/Requests/DepartmentRequest.php
namespace App\Http\Requests;

use App\Models\Department;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class DepartmentRequest extends FormRequest
{
    /** Editing: only a department the user can see (their own company's or a shared one; a super admin: any) */
    public function authorize(): bool
    {
        $department = $this->route('department');

        return ! $department instanceof Department
            || Department::query()->visibleTo($this->user())->whereKey($department->id)->exists();
    }

    /** The department's company: the one it has, or for a new one the user's own (a super admin's are shared) */
    public function organizationId(): ?int
    {
        $department = $this->route('department');
        if ($department instanceof Department) {
            return $department->organization_id;
        }

        return $this->user()->isSuperAdmin() ? null : $this->user()->organization_id;
    }

    /**
     * The people who may be a company's department members: its own (a shared department: anyone for a
     * super admin, else the people without a company).
     */
    public static function assignableUsers(User $actor, ?int $organizationId): Builder
    {
        return User::query()->where(fn (Builder $q) => self::scopeAssignable($q->getQuery(), $actor, $organizationId));
    }

    private static function scopeAssignable(QueryBuilder $q, User $actor, ?int $organizationId): QueryBuilder
    {
        if ($organizationId) {
            return $q->where('users.organization_id', $organizationId);
        }

        return $actor->isSuperAdmin() ? $q : $q->whereNull('users.organization_id');
    }

    public function rules(): array
    {
        $department = $this->route('department');
        $organizationId = $this->organizationId();
        $actor = $this->user();
        // The company whose people may be picked as members (a shared department: the actor's own)
        $memberOrganizationId = $department instanceof Department ? $department->memberOrganizationFor($actor) : $organizationId;

        $members = [
            // Department members. Left out = keep the current members; [] = remove everyone (of the actor's people).
            'user_ids' => 'sometimes|nullable|array',
            'user_ids.*' => [
                'integer', 'distinct',
                Rule::exists('users', 'id')->whereNull('deleted_at')
                    ->where(fn (QueryBuilder $q) => $memberOrganizationId ? $q->where('organization_id', $memberOrganizationId) : ($actor->isSuperAdmin() ? $q : $q->whereNull('organization_id'))),
            ],
        ];

        // A shared department's details are the super admin's: a company only picks which of its people work in it
        if ($department instanceof Department && ! $department->isManageableBy($actor)) {
            return $members;
        }

        return [
            // Unique within the company: every company may have its own "Sales"
            'name' => [
                'required', 'string', 'max:255',
                Rule::unique('departments', 'name')->ignore($department)
                    ->where(fn (QueryBuilder $q) => $organizationId ? $q->where('organization_id', $organizationId) : $q->whereNull('organization_id')),
            ],
            'description' => 'nullable|string|max:255',
            'status' => ['required', Rule::in(['Active', 'Inactive'])],
            'icon' => ['nullable', Rule::in(['laptop', 'settings', 'tag', 'megaphone', 'chart', 'users'])],
            'tone' => ['nullable', Rule::in(['violet', 'blue', 'orange', 'pink', 'teal'])],
            ...$members,
        ];
    }

    public function messages(): array
    {
        return [
            'name.unique' => 'Your company already has a department with this name.',
            'user_ids.*.exists' => "Only the people of this department's company (a shared one: your own company's) can be picked.",
        ];
    }
}
