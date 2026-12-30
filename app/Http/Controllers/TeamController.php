<?php

namespace App\Http\Controllers;

use App\Models\Department;
use App\Models\Organization;
use App\Models\Role;
use App\Models\User;
use App\Services\AccountEmail;
use App\Services\AccountUpdatedEmail;
use Closure;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;

/**
 * My Team: the users of a customer company are added, edited and removed by its owner, or by a
 * member whose roles hold the team page permissions (create/read/update/delete-team), such as the
 * company's admin. Only users in their own company; anyone else's account is a 404, so this can't
 * be used to probe which emails exist. Added users skip the profile step, since their company is
 * already known. Clicking a user opens their tasks and online time (tasks / onlineTime).
 *
 * Each user can be put in one of the company's departments and given the company's roles (made on
 * Roles); a member who isn't the owner can only give roles with no access beyond their own. Shared
 * roles, given by the super admin, are shown but never changed here.
 *
 * Nobody here may change the owner or a super admin's account, nor remove themselves; a member who
 * isn't the owner may only change users whose access is no more than their own (otherwise resetting
 * someone's password would hand them that person's access).
 */
class TeamController extends Controller
{
    private const PLACEMENT_MESSAGES = [
        'department_id.exists' => "Pick one of your company's departments or a shared one.",
        'role_ids.*.exists' => "Only your company's own roles can be given here.",
    ];

    public function index(Request $request): JsonResponse
    {
        $actor = $request->user();
        $organization = $this->organizationFor($request, 'read');

        $members = $organization->members()
            ->with(['roles.permissions:id,slug', 'directPermissions:id,slug', 'department:id,name'])
            ->orderByRaw('id = ? desc', [$organization->owner_id])
            ->orderBy('name')
            ->get(['id', 'name', 'email', 'created_at', 'organization_id', 'department_id'])
            ->map(fn (User $member) => $this->present($member, $organization, $actor))
            ->all();

        return response()->json([
            'organization' => $organization->only(['id', 'name', 'size', 'owner_id']),
            'members' => $members,
            // The Add / Edit dialog's pickers: the company's own departments (plus the shared ones) and roles
            // (no member counts: a shared one's would include other companies' people)
            'departments' => Department::query()->availableTo($organization->id)->orderBy('name')->get(['id', 'name', 'status', 'organization_id'])
                ->map(fn (Department $d) => ['id' => $d->id, 'name' => $d->name, 'status' => $d->status, 'shared' => $d->organization_id === null]),
            'roles' => $this->companyRoles($organization)
                ->map(fn (Role $role) => [
                    'id' => $role->id,
                    'name' => $role->name,
                    'department' => $role->department?->name,
                    // false: it has access the actor doesn't, so they can't give it (assignableRoleRule)
                    'assignable' => $this->mayGiveRole($actor, $organization, $role),
                ])
                ->values(),
        ]);
    }

    /**
     * My Team → a member: every task assigned to them with its status, the same as All Tasks → a person.
     * Anyone who may open My Team may look at any user of their own company.
     */
    public function tasks(Request $request, User $member, TaskController $tasks): JsonResponse
    {
        $this->ensureViewable($request, $member);

        return $tasks->userTasks($member);
    }

    /** My Team → a member: their online time per day with each login session (?tz=&days=, as OnlineTimeController::forUser) */
    public function onlineTime(Request $request, User $member, OnlineTimeController $onlineTime): JsonResponse
    {
        $this->ensureViewable($request, $member);

        return $onlineTime->forUser($request, $member);
    }

    /** My Team → a member: the work updates they gave at the company's Update Timing (?days=&tz=, as WorkUpdateController::history) */
    public function updates(Request $request, User $member, WorkUpdateController $updates): JsonResponse
    {
        $this->ensureViewable($request, $member);

        return response()->json($updates->history($request, $member));
    }

    private function ensureViewable(Request $request, User $member): void
    {
        $organization = $this->organizationFor($request, 'read');
        abort_unless((int) $member->organization_id === (int) $organization->id, 404);
    }

    /** Adds a user to the company; they're emailed their login details (login_details_emailed says if that worked) */
    public function store(Request $request, AccountEmail $accountEmail): JsonResponse
    {
        $actor = $request->user();
        $organization = $this->organizationFor($request, 'create');

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:100'],
            'email' => ['required', 'string', 'email', 'max:255', 'unique:users,email'],
            'password' => ['required', 'string', 'confirmed', Password::defaults()],
            ...$this->placementRules($actor, $organization),
        ], self::PLACEMENT_MESSAGES);

        $member = DB::transaction(function () use ($validated, $organization) {
            $member = new User(Arr::only($validated, ['name', 'email', 'password']));
            $member->organization()->associate($organization);
            $member->department_id = $validated['department_id'] ?? null;
            $member->profile_completed_at = now();
            $member->save();

            $member->roles()->sync($validated['role_ids'] ?? []);

            return $member;
        });

        $emailed = $accountEmail->send($member, $validated['password'], $actor);

        return response()->json([
            ...$this->present($member->fresh(), $organization, $actor),
            'login_details_emailed' => $emailed,
        ], 201);
    }

    /** The member is emailed their updated access; password_emailed says if a new password from someone else was sent (null: none) */
    public function update(Request $request, User $member, AccountUpdatedEmail $updatedEmail): JsonResponse
    {
        $actor = $request->user();
        $organization = $this->organizationFor($request, 'update');
        $this->ensureManageable($actor, $organization, $member);

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:100'],
            'email' => ['required', 'string', 'email', 'max:255', Rule::unique('users', 'email')->ignore($member->id)],
            // Leave blank to keep the current password
            'password' => ['nullable', 'string', 'confirmed', Password::defaults()],
            ...$this->placementRules($actor, $organization),
        ], self::PLACEMENT_MESSAGES);

        $before = $updatedEmail->snapshots([$member->id]);
        DB::transaction(function () use ($member, $validated, $organization) {
            $details = Arr::only($validated, ['name', 'email', 'password']);
            if (empty($details['password'])) {
                unset($details['password']);
            }
            $member->fill($details);

            // Left out = keep as they are
            if (array_key_exists('department_id', $validated)) {
                $member->department_id = $validated['department_id'];
            }
            $member->save();

            // Only the company's own roles change here; shared roles (from the super admin) stay as they are
            if (array_key_exists('role_ids', $validated)) {
                $companyRoleIds = $this->companyRoles($organization)->pluck('id');
                $kept = $member->roles()->pluck('roles.id')->diff($companyRoleIds);
                $member->roles()->sync($kept->merge($validated['role_ids'] ?? [])->unique()->values()->all());
            }
        });

        $newPassword = ($validated['password'] ?? null) ?: null;
        $emailed = null;
        if ($newPassword !== null && ! $member->is($actor)) {
            $emailed = $updatedEmail->sendPassword($member, $before, $newPassword, $actor);
        } else {
            $updatedEmail->queueChanges($before, $actor, $newPassword !== null);
        }

        return response()->json([
            ...$this->present($member->fresh(), $organization, $actor),
            'password_emailed' => $emailed,
        ]);
    }

    /**
     * department_id: one of the company's departments or a shared one (null = none); role_ids: the company's roles the
     * member holds. Both may be left out to keep what the member has.
     */
    private function placementRules(User $actor, Organization $organization): array
    {
        return [
            'department_id' => [
                'sometimes', 'nullable', 'integer',
                Rule::exists('departments', 'id')->where(fn ($q) => $q->where('organization_id', $organization->id)->orWhereNull('organization_id')),
            ],
            'role_ids' => ['sometimes', 'nullable', 'array'],
            'role_ids.*' => [
                'integer', 'distinct',
                Rule::exists('roles', 'id')->where('organization_id', $organization->id)->whereNull('deleted_at'),
                $this->assignableRoleRule($actor, $organization),
            ],
        ];
    }

    /** No handing out access the actor doesn't have: the same rule as on Roles (RoleController) */
    private function assignableRoleRule(User $actor, Organization $organization): Closure
    {
        return function (string $attribute, mixed $value, Closure $fail) use ($actor, $organization): void {
            $role = Role::query()->whereKey($value)->where('organization_id', $organization->id)->first();
            if ($role && ! $this->mayGiveRole($actor, $organization, $role)) {
                $fail("You can't give the {$role->name} role: it has access you don't have.");
            }
        };
    }

    private function mayGiveRole(User $actor, Organization $organization, Role $role): bool
    {
        if ($actor->isSuperAdmin() || $organization->isOwnedBy($actor)) {
            return true;
        }

        return array_diff($role->permissions()->inApp()->pluck('permissions.slug')->all(), $actor->permission_slugs) === [];
    }

    /** @return Collection<int, Role> */
    private function companyRoles(Organization $organization): Collection
    {
        return Role::query()->where('organization_id', $organization->id)->with('department:id,name')->orderBy('name')->get();
    }

    public function destroy(Request $request, User $member): JsonResponse
    {
        $actor = $request->user();
        $organization = $this->organizationFor($request, 'delete');
        $this->ensureManageable($actor, $organization, $member);
        abort_if($member->is($actor), 403, "You can't remove your own account.");

        $member->delete();

        return response()->json(['message' => 'User removed.']);
    }

    /** The actor's own company, when they own it or their roles allow this action on My Team. */
    private function organizationFor(Request $request, string $action): Organization
    {
        $user = $request->user();
        $organization = $user->organization;

        abort_unless(
            $organization && ($organization->isOwnedBy($user) || $user->hasPermission("{$action}-team")),
            403,
            "You don't have access to manage your company's users."
        );

        return $organization;
    }

    private function ensureManageable(User $actor, Organization $organization, User $member): void
    {
        abort_unless((int) $member->organization_id === (int) $organization->id, 404);

        $reason = $this->blockedReason($actor, $organization, $member);
        abort_if($reason !== null, 403, (string) $reason);
    }

    /** Why the actor may not edit or remove this member of their company, or null when they may. */
    private function blockedReason(User $actor, Organization $organization, User $member): ?string
    {
        if ($organization->isOwnedBy($member)) {
            return "The account owner can't be edited or removed here.";
        }

        if ($actor->isSuperAdmin()) {
            return null;
        }

        if ($member->isSuperAdmin()) {
            return "Only a super admin can change a super admin's account.";
        }

        if (! $organization->isOwnedBy($actor) && array_diff($member->permission_slugs, $actor->permission_slugs)) {
            return "{$member->name} has access you don't have, so only the company owner can change their account.";
        }

        return null;
    }

    private function present(User $member, Organization $organization, User $actor): array
    {
        $member->loadMissing(['roles:id,name,slug,organization_id', 'department:id,name']);

        return [
            'id' => $member->id,
            'name' => $member->name,
            'email' => $member->email,
            'department' => $member->department ? ['id' => $member->department->id, 'name' => $member->department->name] : null,
            // company: false = a shared role from the super admin, which My Team can't change
            'roles' => $member->roles
                ->map(fn (Role $role) => ['id' => $role->id, 'name' => $role->name, 'company' => $role->organization_id !== null])
                ->values(),
            'is_owner' => $organization->isOwnedBy($member),
            // Edit / Remove still also need the update / delete permission (or being the owner)
            'can_manage' => $this->blockedReason($actor, $organization, $member) === null,
            'joined_at' => $member->created_at?->toIso8601String(),
        ];
    }
}
