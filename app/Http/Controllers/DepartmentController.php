<?php
// app/Http/Controllers/DepartmentController.php
namespace App\Http\Controllers;

use App\Http\Requests\DepartmentRequest;
use App\Models\Department;
use App\Models\User;
use App\Services\AccountUpdatedEmail;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * Departments belong to a company, and a department made by a company member is their company's. A
 * super admin sees every company's, and the ones they make are shared with every company (no company).
 * A company's people see their own and the shared ones (Department::visibleTo), but change or delete only
 * their own (manageableBy); in a shared one they only pick which of their own people work there.
 * Member counts and lists hold only the people the viewer handles, so no company sees another's people.
 * Each department carries `manageable`: whether the viewer may change its details.
 */
class DepartmentController extends Controller
{
    public function index(Request $request)
    {
        $actor = $request->user();

        return Department::query()
            ->visibleTo($actor)
            ->with('organization:id,name')
            ->withCount(['users' => fn (Builder $q) => $this->onlyPeopleOf($q, $actor)])
            ->orderBy('id')
            ->get()
            ->each(fn (Department $department) => $department->setAttribute('manageable', $department->isManageableBy($actor)));
    }

    public function show(Request $request, Department $department)
    {
        $this->ensureVisible($request->user(), $department);

        return $this->withMembers($department, $request->user());
    }

    /**
     * Users that can be picked as department members, with the department each one is in now: the
     * company's own people (a super admin: everyone). Lives under read-departments so managing
     * departments doesn't need the Users permission.
     */
    public function assignableUsers(Request $request)
    {
        $actor = $request->user();

        return DepartmentRequest::assignableUsers($actor, $actor->isSuperAdmin() ? null : $actor->organization_id)
            ->leftJoin('departments', 'departments.id', '=', 'users.department_id')
            ->orderBy('users.name')
            ->toBase()
            ->get(['users.id', 'users.name', 'users.email', 'users.department_id', 'departments.name as department']);
    }

    public function store(DepartmentRequest $request, AccountUpdatedEmail $updatedEmail)
    {
        $data = $request->validated();
        $userIds = $data['user_ids'] ?? null;
        unset($data['user_ids']);
        $data['icon'] = $data['icon'] ?? 'users';
        $data['tone'] = $data['tone'] ?? 'violet';
        $data['organization_id'] = $request->organizationId();

        $actor = $request->user();
        $before = $updatedEmail->snapshots($userIds ?? []);
        $department = DB::transaction(function () use ($data, $userIds, $actor) {
            $department = Department::create($data);
            $this->syncMembers($department, $userIds, $actor);
            return $department;
        });

        $updatedEmail->queueChanges($before, $actor);

        return response()->json($this->withMembers($department, $actor), 201);
    }

    public function update(DepartmentRequest $request, Department $department, AccountUpdatedEmail $updatedEmail)
    {
        $actor = $request->user();
        $data = $request->validated();
        $userIds = array_key_exists('user_ids', $data) ? ($data['user_ids'] ?? []) : null;
        unset($data['user_ids']);

        $before = $userIds === null ? [] : $updatedEmail->snapshots([...$department->users()->pluck('id'), ...$userIds]);
        DB::transaction(function () use ($department, $data, $userIds, $actor) {
            // A shared department's details are the super admin's (DepartmentRequest only lets its members through)
            if ($department->isManageableBy($actor)) {
                $department->update($data);
            }
            $this->syncMembers($department, $userIds, $actor);
        });

        $updatedEmail->queueChanges($before, $actor);

        return $this->withMembers($department->fresh(), $actor);
    }

    public function updateStatus(Request $request, Department $department)
    {
        $this->ensureManageable($request->user(), $department);

        $data = $request->validate(['status' => 'required|in:Active,Inactive']);
        $department->update($data);

        return $department->fresh()->loadCount(['users' => fn (Builder $q) => $this->onlyPeopleOf($q, $request->user())])
            ->load('organization:id,name')
            ->setAttribute('manageable', true);
    }

    public function destroy(Request $request, Department $department, AccountUpdatedEmail $updatedEmail)
    {
        $this->ensureManageable($request->user(), $department);

        // users.department_id is nullOnDelete, so members simply become unassigned
        $before = $updatedEmail->snapshots($department->users()->pluck('id'));
        $department->delete();
        $updatedEmail->queueChanges($before, $request->user());

        return response()->json(['message' => 'Deleted']);
    }

    /** Another company's department is a 404, so ids can't be probed */
    private function ensureVisible(User $actor, Department $department): void
    {
        abort_unless(Department::query()->visibleTo($actor)->whereKey($department->id)->exists(), 404);
    }

    private function ensureManageable(User $actor, Department $department): void
    {
        $this->ensureVisible($actor, $department);
        abort_unless($department->isManageableBy($actor), 403, 'Shared departments are managed by the super admin.');
    }

    /** People the actor handles: their own company's (a super admin: everyone) */
    private function onlyPeopleOf(Builder $users, User $actor): Builder
    {
        if ($actor->isSuperAdmin()) {
            return $users;
        }

        return $actor->organization_id
            ? $users->where('users.organization_id', $actor->organization_id)
            : $users->whereNull('users.organization_id');
    }

    /** The department's members the actor sees and handles (never another company's people) */
    private function membersOf(Department $department, User $actor): Builder
    {
        return DepartmentRequest::assignableUsers($actor, $department->memberOrganizationFor($actor))
            ->where('users.department_id', $department->id);
    }

    /**
     * Make $userIds exactly the department's members among the people the actor handles: those left out
     * are unassigned (other companies' members of a shared department stay), and picked users in another
     * department are moved here. null = leave members as they are.
     */
    private function syncMembers(Department $department, ?array $userIds, User $actor): void
    {
        if ($userIds === null) {
            return;
        }

        $this->membersOf($department, $actor)->whereNotIn('users.id', $userIds)->update(['department_id' => null]);

        if ($userIds !== []) {
            User::query()->whereIn('id', $userIds)->update(['department_id' => $department->id]);
        }
    }

    private function withMembers(Department $department, User $actor): array
    {
        $userIds = $this->membersOf($department, $actor)->orderBy('users.name')->pluck('users.id');
        $department->load('organization:id,name');
        $department->users_count = $userIds->count();

        return [
            ...$department->toArray(),
            'manageable' => $department->isManageableBy($actor),
            'user_ids' => $userIds,
        ];
    }
}
