<?php

namespace App\Http\Controllers;

use App\Models\Organization;
use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use App\Services\AccountEmail;
use App\Services\AccountUpdatedEmail;
use Closure;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class UserController extends Controller
{
    private const ACCESS = ['roles:id,name,slug', 'directPermissions:id,name,slug'];

    public function index(): JsonResponse
    {
        $users = User::query()->with([...self::ACCESS, 'organization:id,name'])->orderBy('id')->get();

        return response()->json($users);
    }

    public function me(Request $request): JsonResponse
    {
        return response()->json($this->profile($request->user()));
    }

    public function session(Request $request): JsonResponse
    {
        $user = $request->user('sanctum');

        return response()->json(['user' => $user ? $this->profile($user) : null]);
    }

    private function profile(User $user): array
    {
        return $user->toProfileArray();
    }

    public function roleOptions(Request $request): JsonResponse
    {
        $allPagePermissionIds = Permission::query()->inApp()->pluck('id')->all();

        $actor = $request->user();

        // Shared roles plus company roles (a super admin: every company's; anyone else: their own company's).
        // The form shows a company's roles only for that company's users (roleCompanyRule checks the same).
        return response()->json(
            Role::query()
                ->when(! $actor->isSuperAdmin(), fn ($q) => $q
                    ->where('slug', '!=', Role::SUPER_ADMIN)
                    ->where(fn ($q) => $q->whereNull('organization_id')->orWhere('organization_id', $actor->organization_id)))
                ->with(['permissions' => fn ($q) => $q->inApp()->select('permissions.id'), 'organization:id,name'])
                ->orderBy('name')
                ->get(['id', 'name', 'slug', 'organization_id'])
                ->map(fn (Role $role) => [
                    'id' => $role->id,
                    'name' => $role->name,
                    'slug' => $role->slug,
                    'organization_id' => $role->organization_id,
                    'organization' => $role->organization?->name,
                    'permission_ids' => $role->slug === Role::SUPER_ADMIN
                        ? $allPagePermissionIds
                        : $role->permissions->pluck('id')->all(),
                ])
        );
    }

    /** Company picker: every company for a super admin, only their own for anyone else. */
    public function organizationOptions(Request $request): JsonResponse
    {
        $actor = $request->user();

        return response()->json(
            Organization::query()
                ->when(! $actor->isSuperAdmin(), fn ($q) => $q->whereKey($actor->organization_id))
                ->orderBy('name')
                ->get(['id', 'name'])
        );
    }

    /** Creates a user; they're emailed their login details (login_details_emailed says if that worked) */
    public function store(Request $request, AccountEmail $accountEmail): JsonResponse
    {
        $validated = $request->validate([
            'role_ids'        => ['nullable', 'array'],
            'role_ids.*'      => [
                'integer', 'exists:roles,id', $this->superAdminRoleRule($request->user()),
                $this->roleCompanyRule($request->filled('organization_id') ? (int) $request->input('organization_id') : null),
            ],
            ...$this->permissionIdRules(),
            'organization_id' => ['nullable', 'integer', ...$this->organizationRules($request->user())],
            'name'            => ['required', 'string', 'max:100'],
            'email'           => ['required', 'string', 'email', 'max:255', 'unique:users,email'],
            'password'        => ['required', 'string', 'min:6', 'same:c_password'],
            'c_password'      => ['required', 'string', 'min:6'],
        ]);

        $roleIds = $validated['role_ids'] ?? [];
        $permissionIds = $validated['permission_ids'] ?? [];
        $organizationId = $validated['organization_id'] ?? null;

        unset($validated['role_ids'], $validated['permission_ids'], $validated['organization_id'], $validated['c_password']);

        $user = (new User($validated))->forceFill([
            'profile_completed_at' => now(),
            'organization_id' => $organizationId,
        ]);
        $user->save();

        if (! empty($roleIds)) {
            $user->roles()->sync($roleIds);
        }
        if (! empty($permissionIds)) {
            $user->directPermissions()->sync($permissionIds);
        }

        $emailed = $accountEmail->send($user, $validated['password'], $request->user());

        return response()->json([
            ...$user->load([...self::ACCESS, 'organization:id,name'])->toArray(),
            'login_details_emailed' => $emailed,
        ], 201);
    }

    public function show(User $user): JsonResponse
    {
        return response()->json($user->load([...self::ACCESS, 'organization:id,name']));
    }

    /** The user is emailed their updated access; password_emailed says if a new password from someone else was sent (null: none) */
    public function update(Request $request, User $user, AccountUpdatedEmail $updatedEmail): JsonResponse
    {
        $actor = $request->user()->loadMissing('roles:id,slug');
        $isSelfUpdate = (int) $actor->id === (int) $user->id;

        if (! $isSelfUpdate && $user->isSuperAdmin() && ! $actor->isSuperAdmin()) {
            return response()->json(['message' => "Only a super admin can edit a super admin's account."], 403);
        }

        $validated = $request->validate([
            'role_ids'        => ['nullable', 'array'],
            'role_ids.*'      => [
                'integer', 'exists:roles,id', $this->superAdminRoleRule($actor),
                // the company the user ends up in: the one picked, else the one they're in
                $this->roleCompanyRule($request->has('organization_id')
                    ? ($request->filled('organization_id') ? (int) $request->input('organization_id') : null)
                    : $user->organization_id),
            ],
            ...$this->permissionIdRules(),
            'organization_id' => ['nullable', 'integer', ...$this->organizationRules($actor)],
            'name'            => ['required', 'string', 'max:100'],
            'email'           => [
                'required', 'string', 'email', 'max:255',
                Rule::unique('users', 'email')->ignore($user->id),
            ],
            'password'        => ['nullable', 'string', 'min:6', 'same:c_password'],
            'c_password'      => ['nullable', 'string', 'min:6'],
        ]);

        if ($isSelfUpdate) {
            unset($validated['role_ids'], $validated['permission_ids'], $validated['organization_id']);
        }

        $roleIds = array_key_exists('role_ids', $validated) ? $validated['role_ids'] : null;
        $permissionIds = array_key_exists('permission_ids', $validated) ? ($validated['permission_ids'] ?? []) : null;
        $hasOrganization = array_key_exists('organization_id', $validated);
        $organizationId = $validated['organization_id'] ?? null;

        // An owner can't be moved out of their company; change the owner on the organization page first
        if ($hasOrganization && $user->ownsOrganization() && (int) $organizationId !== (int) $user->organization_id) {
            return response()->json(['message' => 'This user owns their company. Change the company owner first.'], 422);
        }

        unset($validated['role_ids'], $validated['permission_ids'], $validated['organization_id'], $validated['c_password']);

        if (empty($validated['password'])) {
            unset($validated['password']);
        }

        $before = $updatedEmail->snapshots([$user->id]);
        $user->update($validated);

        if ($hasOrganization) {
            $user->forceFill(['organization_id' => $organizationId])->save();
        }
        if ($roleIds !== null) {
            $user->roles()->sync($roleIds);
        }
        if ($permissionIds !== null) {
            $user->directPermissions()->sync($permissionIds);
        }

        $newPassword = $validated['password'] ?? null;
        $emailed = null;
        if ($newPassword !== null && ! $isSelfUpdate) {
            $emailed = $updatedEmail->sendPassword($user, $before, $newPassword, $actor);
        } else {
            $updatedEmail->queueChanges($before, $actor, $newPassword !== null);
        }

        return response()->json([
            ...$user->fresh()->load([...self::ACCESS, 'organization:id,name'])->toArray(),
            'password_emailed' => $emailed,
        ]);
    }

    public function destroy(Request $request, User $user): JsonResponse
    {
        if ((int) $request->user()->id === (int) $user->id) {
            return response()->json(['message' => 'You cannot delete your own account.'], 422);
        }

        if ($user->isSuperAdmin() && ! $request->user()->isSuperAdmin()) {
            return response()->json(['message' => "Only a super admin can delete a super admin's account."], 403);
        }

        $user->delete();

        return response()->json(['message' => 'User deleted']);
    }

    private function permissionIdRules(): array
    {
        return [
            'permission_ids'   => ['nullable', 'array'],
            'permission_ids.*' => [
                'integer',
                Rule::exists('permissions', 'id')->whereIn('slug', array_keys(Permission::pageSlugs()))->whereNull('deleted_at'),
            ],
        ];
    }

    /** Super admin: any company. Everyone else: only their own. */
    private function organizationRules(User $actor): array
    {
        return $actor->isSuperAdmin()
            ? ['exists:organizations,id']
            : [Rule::in([$actor->organization_id])];
    }

    /** A company's role only for that company's people (shared roles for anyone) */
    private function roleCompanyRule(?int $organizationId): Closure
    {
        return function (string $attribute, mixed $value, Closure $fail) use ($organizationId): void {
            $role = Role::query()->whereKey($value)->first(['id', 'name', 'organization_id']);
            if ($role && $role->organization_id !== null && (int) $role->organization_id !== (int) $organizationId) {
                $fail("The {$role->name} role belongs to another company.");
            }
        };
    }

    private function superAdminRoleRule(User $actor): Closure
    {
        return function (string $attribute, mixed $value, Closure $fail) use ($actor): void {
            if (! $actor->isSuperAdmin() && Role::query()->whereKey($value)->where('slug', Role::SUPER_ADMIN)->exists()) {
                $fail('Only a super admin can give the Super Admin role.');
            }
        };
    }

    public function syncRoles(Request $request, User $user, AccountUpdatedEmail $updatedEmail): JsonResponse
    {
        $validated = $request->validate([
            'role_ids'   => ['array'],
            'role_ids.*' => ['integer', 'exists:roles,id'],
        ]);

        $before = $updatedEmail->snapshots([$user->id]);
        $user->roles()->sync($validated['role_ids'] ?? []);
        $updatedEmail->queueChanges($before, $request->user());

        return response()->json($user->fresh()->load('roles:id,name,slug'));
    }
}