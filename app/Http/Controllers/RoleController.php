<?php

namespace App\Http\Controllers;

use App\Models\Department;
use App\Models\Organization;
use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use App\Services\AccountUpdatedEmail;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Roles, guarded by the roles page permissions (create/read/update/delete-roles, see routes/web.php).
 * Roles are shown and edited in terms of the app's page permissions (Permission::PAGES); anything else
 * a role holds is left alone.
 *
 * A role belongs to a company (organization_id) or is shared (null, the super admin's). Anyone but a
 * super admin sees and edits only their own company's roles, and the role form tags each role with one
 * of the company's departments and the company's people who hold it.
 *
 * Nobody hands out access they don't have: a company member may only give a role permissions they hold
 * themselves, and only edit roles (and the people on them) that have no access beyond their own; the
 * company's owner may give their people any page. Company roles never open Users, which manages every
 * company's accounts.
 *
 * People whose access a change here touches are emailed their updated access (AccountUpdatedEmail).
 *
 * The Super Admin role has all access automatically: it is always listed with every permission,
 * saving it can't take any away, only a super admin may rename it, and no company can make one.
 */
class RoleController extends Controller
{
    private const SUPER_ADMIN = Role::SUPER_ADMIN;

    /** Pages a company's roles can't open: Users manages the accounts of every company */
    private const NOT_FOR_COMPANIES = ['users'];

    public function index(Request $request): JsonResponse
    {
        return response()->json(
            Role::query()
                ->visibleTo($request->user())
                ->with([...self::permissionsRelation(), 'organization:id,name', 'department:id,name'])
                ->withCount('users')
                ->orderBy('name')
                ->get()
                ->each(fn (Role $role) => $this->showAllAccess($role))
        );
    }

    /**
     * The role form's pickers for one company: its departments and people. A super admin picks the company
     * (?organization_id=, empty = shared); anyone else always gets their own.
     * locked_user_ids: people whose roles the actor may not change (the owner, or anyone with more access).
     */
    public function formOptions(Request $request): JsonResponse
    {
        $actor = $request->user();
        $organizationId = $this->organizationIdFor($request, $actor);
        $organization = $organizationId ? Organization::query()->find($organizationId) : null;

        return response()->json([
            'can_pick_organization' => $actor->isSuperAdmin(),
            'organization' => $organization?->only(['id', 'name', 'owner_id']),
            'organizations' => $actor->isSuperAdmin() ? Organization::query()->orderBy('name')->get(['id', 'name']) : [],
            // The company's own departments plus the shared ones (no member counts: a shared one's spans companies)
            'departments' => Department::query()->availableTo($organizationId)->orderBy('name')->get(['id', 'name', 'status'])->makeHidden('employees'),
            'users' => $this->assignableUsers($actor, $organizationId)->orderBy('name')->get(['id', 'name', 'email']),
            'locked_user_ids' => $this->lockedUserIds($actor, $organization),
        ]);
    }

    public function store(Request $request, AccountUpdatedEmail $updatedEmail): JsonResponse
    {
        $actor = $request->user();
        $organizationId = $this->organizationIdFor($request, $actor);
        $validated = $this->validateRole($request, $actor, $organizationId);
        $this->ensureGrantable($actor, $organizationId, $validated['permission_ids'] ?? []);

        $before = $updatedEmail->snapshots($validated['user_ids'] ?? []);
        $role = DB::transaction(function () use ($actor, $validated, $organizationId) {
            $role = Role::query()->create([
                'name' => $validated['name'],
                'slug' => $validated['slug'],
                'organization_id' => $organizationId,
                'department_id' => $validated['department_id'] ?? null,
            ]);

            $role->permissions()->sync($validated['permission_ids'] ?? []);
            $this->syncUsers($actor, $role, $validated['user_ids'] ?? []);

            return $role;
        });

        $updatedEmail->queueChanges($before, $actor);

        return response()->json($this->present($role), 201);
    }

    public function show(Request $request, Role $role): JsonResponse
    {
        $this->ensureVisible($request->user(), $role);

        return response()->json($this->present($role));
    }

    public function update(Request $request, Role $role, AccountUpdatedEmail $updatedEmail): JsonResponse
    {
        $actor = $request->user();
        $this->ensureVisible($actor, $role);

        // Someone given the Roles page must not be able to touch the role above them
        if ($role->slug === self::SUPER_ADMIN && ! $actor->isSuperAdmin()) {
            return response()->json(['message' => 'Only a super admin can edit the Super Admin role.'], 403);
        }
        $this->ensureEditable($actor, $role);

        // The Super Admin role stays shared; only a super admin may move a role to another company
        $organizationId = $role->slug === self::SUPER_ADMIN
            ? null
            : ($actor->isSuperAdmin() && $request->has('organization_id') ? $this->organizationIdFor($request, $actor) : $role->organization_id);
        $movedCompany = (int) $organizationId !== (int) $role->organization_id;

        $validated = $this->validateRole($request, $actor, $organizationId, $role);

        if ($role->slug !== self::SUPER_ADMIN) {
            $this->ensureGrantable(
                $actor,
                $organizationId,
                array_key_exists('permission_ids', $validated) ? $validated['permission_ids'] : $role->permissions()->pluck('permissions.id')->all(),
            );
        }

        $before = $updatedEmail->snapshots([...$role->users()->pluck('users.id'), ...($validated['user_ids'] ?? [])]);
        DB::transaction(function () use ($actor, $role, $validated, $organizationId, $movedCompany) {
            $role->update([
                'name' => $validated['name'],
                // hasRole('super-admin') checks this slug, so renaming the role must never change it
                'slug' => $role->slug === self::SUPER_ADMIN ? $role->slug : $validated['slug'],
                'organization_id' => $organizationId,
                'department_id' => $role->slug === self::SUPER_ADMIN ? null : ($validated['department_id'] ?? null),
            ]);

            if ($role->slug === self::SUPER_ADMIN) {
                // Every permission, whatever was ticked (also tops up ones added since)
                $role->permissions()->syncWithoutDetaching(Permission::query()->pluck('id')->all());

                // Who is a super admin is set on Users, never here
                return;
            }

            if (array_key_exists('permission_ids', $validated)) {
                $kept = $role->permissions()->notInApp()->pluck('permissions.id');

                $role->permissions()->sync($kept->merge($validated['permission_ids'])->unique()->values()->all());
            }

            if (array_key_exists('user_ids', $validated) && $validated['user_ids'] !== null) {
                $this->syncUsers($actor, $role, $validated['user_ids']);
            } elseif ($movedCompany) {
                // People of the old company don't keep a role of another company
                $role->users()->sync($role->users()->whereIn('users.id', $this->assignableUsers($actor, $organizationId)->select('id'))->pluck('users.id')->all());
            }
        });

        $updatedEmail->queueChanges($before, $actor);

        return response()->json($this->present($role->fresh()));
    }

    public function destroy(Request $request, Role $role, AccountUpdatedEmail $updatedEmail): JsonResponse
    {
        $actor = $request->user();
        $this->ensureVisible($actor, $role);

        if ($role->slug === self::SUPER_ADMIN) {
            return response()->json(['message' => 'Super Admin role cannot be deleted.'], 422);
        }
        $this->ensureEditable($actor, $role);

        $before = $updatedEmail->snapshots($role->users()->pluck('users.id'));
        $role->delete();
        $updatedEmail->queueChanges($before, $actor);

        return response()->json(['message' => 'Role deleted']);
    }

    /**
     * The Roles form's checkboxes: one entry per sidebar page, in sidebar order, each with the actions
     * a role can be given on it. A company member only gets what they may give (see the class comment).
     *
     * [{section: "Task Management", category: "my-tasks", label: "My Tasks", hint: "..." | null,
     *   permissions: [{id, slug, name, action: "read", label: "View", default: true}, ...]}, ...]
     */
    public function getPermissionsByCategory(Request $request): JsonResponse
    {
        $actor = $request->user();
        $inCompany = ! $actor->isSuperAdmin() && $actor->organization_id !== null;
        $limitToOwn = $inCompany && ! $actor->ownsOrganization();
        $own = $limitToOwn ? $actor->permission_slugs : [];

        $rows = Permission::query()->inApp()->get(['id', 'name', 'slug'])->keyBy('slug');
        $pages = [];

        foreach (Permission::PAGES as $category => $page) {
            if ($inCompany && in_array($category, self::NOT_FOR_COMPANIES, true)) {
                continue;
            }

            $permissions = [];
            foreach ($page['actions'] as $action => $label) {
                $row = $rows->get("{$action}-{$category}");
                if ($row && (! $limitToOwn || in_array($row->slug, $own, true))) {
                    $permissions[] = [
                        'id' => $row->id,
                        'slug' => $row->slug,
                        'name' => $row->name,
                        'action' => $action,
                        'label' => $label,
                        // Every company member has it without a role: the forms show it ticked and locked
                        'default' => in_array($row->slug, Permission::COMPANY_DEFAULTS, true),
                    ];
                }
            }

            if ($permissions) {
                $pages[] = [
                    'section' => $page['section'],
                    'category' => $category,
                    'label' => $page['label'],
                    'hint' => $page['hint'] ?? null,
                    'permissions' => $permissions,
                ];
            }
        }

        return response()->json($pages);
    }

    /** A super admin's pick (?organization_id=, empty = shared); anyone else's own company */
    private function organizationIdFor(Request $request, User $actor): ?int
    {
        if (! $actor->isSuperAdmin()) {
            return $actor->organization_id;
        }

        $request->validate(['organization_id' => ['nullable', 'integer', Rule::exists('organizations', 'id')]]);

        return $request->filled('organization_id') ? (int) $request->input('organization_id') : null;
    }

    private function validateRole(Request $request, User $actor, ?int $organizationId, ?Role $role = null): array
    {
        $inCompany = fn (QueryBuilder $q) => $organizationId ? $q->where('organization_id', $organizationId) : $q->whereNull('organization_id');

        $slugRules = $role?->slug === self::SUPER_ADMIN
            ? ['nullable'] // kept as-is in update()
            : [
                'required', 'string', 'max:100',
                // Only the shared Super Admin role may carry this slug (see User::isSuperAdmin)
                Rule::notIn([self::SUPER_ADMIN]),
                Rule::unique('roles', 'slug')->ignore($role?->id)->where($inCompany),
            ];

        return $request->validate([
            'name' => ['required', 'string', 'max:100'],
            'slug' => $slugRules,
            // Optional tag: one of the role's company's departments, or a shared one
            'department_id' => [
                'nullable', 'integer',
                Rule::exists('departments', 'id')->where(fn (QueryBuilder $q) => $q->whereNull('organization_id')->when($organizationId, fn ($q) => $q->orWhere('organization_id', $organizationId))),
            ],
            'permission_ids' => ['array'],
            'permission_ids.*' => [
                'integer',
                Rule::exists('permissions', 'id')->whereIn('slug', array_keys(Permission::pageSlugs()))->whereNull('deleted_at'),
            ],
            // The people who hold the role: the company's own. Left out = keep them as they are.
            'user_ids' => ['sometimes', 'nullable', 'array'],
            'user_ids.*' => [
                'integer', 'distinct',
                Rule::exists('users', 'id')->whereNull('deleted_at')->where(fn (QueryBuilder $q) => $this->scopeAssignable($q, $actor, $organizationId)),
            ],
        ], [
            // the slug is derived from the name on the client, so word these for the name field
            'slug.required' => 'The role name must contain letters or numbers.',
            'slug.unique' => 'A role with this name already exists.',
            'slug.not_in' => 'This role name is reserved.',
            'department_id.exists' => "Pick one of this company's departments.",
            'user_ids.*.exists' => 'Only the people of this company can be given its roles.',
        ]);
    }

    /** No company role opens Users; a company member gives no access beyond their own (the owner may give any) */
    private function ensureGrantable(User $actor, ?int $organizationId, array $permissionIds): void
    {
        $pages = Permission::pageSlugs();
        $mayGiveAnything = $actor->isSuperAdmin() || ($organizationId && (int) $actor->organization_id === $organizationId && $actor->ownsOrganization());
        $own = $mayGiveAnything ? [] : $actor->permission_slugs;

        $slugs = Permission::query()->whereIn('id', $permissionIds)->pluck('slug')->filter(fn (string $slug) => isset($pages[$slug]));
        $label = fn (string $slug) => Permission::PAGES[$pages[$slug]['category']]['label'].' → '.$pages[$slug]['label'];

        $notForCompanies = $organizationId
            ? $slugs->filter(fn (string $slug) => in_array($pages[$slug]['category'], self::NOT_FOR_COMPANIES, true))->values()
            : collect();
        $notYours = $mayGiveAnything ? collect() : $slugs->diff($notForCompanies)->reject(fn (string $slug) => in_array($slug, $own, true))->values();

        $messages = array_values(array_filter([
            $notForCompanies->isNotEmpty() ? "A company's role can't open ".$notForCompanies->map($label)->implode(', ').' (it manages every company).' : null,
            $notYours->isNotEmpty() ? "You can't give access you don't have yourself: ".$notYours->map($label)->implode(', ').'.' : null,
        ]));

        if ($messages) {
            throw ValidationException::withMessages(['permission_ids' => [implode(' ', $messages)]]);
        }
    }

    private function ensureVisible(User $actor, Role $role): void
    {
        abort_unless(Role::query()->visibleTo($actor)->whereKey($role->id)->exists(), 404);
    }

    /** A company member (not the owner) may only change roles with no access beyond their own */
    private function ensureEditable(User $actor, Role $role): void
    {
        if ($actor->isSuperAdmin() || ($role->organization_id && (int) $role->organization_id === (int) $actor->organization_id && $actor->ownsOrganization())) {
            return;
        }

        $beyond = array_diff($role->permissions()->inApp()->pluck('permissions.slug')->all(), $actor->permission_slugs);
        abort_if($beyond !== [], 403, 'This role has access you don\'t have, so only the company owner or a super admin can change it.');
    }

    /** The people who may hold a role of the company: its members (a shared role: anyone for a super admin, else people without a company) */
    private function assignableUsers(User $actor, ?int $organizationId): Builder
    {
        return User::query()->where(fn (Builder $q) => $this->scopeAssignable($q->getQuery(), $actor, $organizationId));
    }

    private function scopeAssignable(QueryBuilder $q, User $actor, ?int $organizationId): QueryBuilder
    {
        if ($organizationId) {
            return $q->where('organization_id', $organizationId);
        }

        return $actor->isSuperAdmin() ? $q : $q->whereNull('organization_id');
    }

    /**
     * Whose roles a company member (not the owner) may not change: the owner, and anyone with access
     * beyond their own (taking a role away could lock out someone above them). Same rule as My Team.
     */
    private function lockedUserIds(User $actor, ?Organization $organization): array
    {
        if ($actor->isSuperAdmin() || ! $organization || $organization->isOwnedBy($actor)) {
            return [];
        }

        $own = $actor->permission_slugs;

        return $organization->members()
            ->with(['roles.permissions:id,slug', 'directPermissions:id,slug'])
            ->get()
            ->reject(fn (User $member) => $member->is($actor))
            ->filter(fn (User $member) => $organization->isOwnedBy($member) || array_diff($member->permission_slugs, $own) !== [])
            ->pluck('id')
            ->values()
            ->all();
    }

    /** Makes $userIds the role's holders, except locked people, who keep or lack it as before */
    private function syncUsers(User $actor, Role $role, array $userIds): void
    {
        $locked = $this->lockedUserIds($actor, $role->organization);
        $current = $role->users()->pluck('users.id')->all();

        $role->users()->sync(array_values(array_unique([
            ...array_diff(array_map('intval', $userIds), $locked),
            ...array_intersect($current, $locked),
        ])));
    }

    private function present(Role $role): array
    {
        $role = $this->showAllAccess(
            $role->load([...self::permissionsRelation(), 'organization:id,name', 'department:id,name'])->loadCount('users')
        );

        return [
            ...$role->toArray(),
            'user_ids' => $role->users()->orderBy('name')->pluck('users.id')->all(),
        ];
    }

    /** Lists the Super Admin role with every app permission, whatever its permission_role rows say. */
    private function showAllAccess(Role $role): Role
    {
        if ($role->slug === self::SUPER_ADMIN) {
            $role->setRelation('permissions', self::appPermissions(Permission::query())->get());
        }

        return $role;
    }

    private static function permissionsRelation(): array
    {
        return ['permissions' => fn ($query) => self::appPermissions($query)];
    }

    /** The app's page permissions, in sidebar order (Permission::PAGES). */
    private static function appPermissions($query)
    {
        $slugs = array_keys(Permission::pageSlugs());

        return $query
            ->inApp()
            ->select('permissions.id', 'permissions.name', 'permissions.slug', 'permissions.category')
            ->orderByRaw('FIELD(permissions.slug, '.implode(',', array_fill(0, count($slugs), '?')).')', $slugs);
    }
}
