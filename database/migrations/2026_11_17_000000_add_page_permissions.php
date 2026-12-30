<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Page-based access: every sidebar page gets its own permissions (see Permission::PAGES), instead
 * of the old two modules (Task, Projects).
 *
 *  1. The old "task" permissions keep their ids (so roles keep them) and are renamed to what they
 *     already did:  create-task -> assign-task (give tasks to other people / put them on a project),
 *     read-task -> read-all-recurring-tasks, update-task -> update-recurring-tasks,
 *     delete-task -> delete-recurring-tasks.
 *  2. Every page permission is added (or restored) with a "Page: Action" name.
 *  3. Overview, My Tasks, Create Task, Calendar and Recurring Tasks used to be open to every
 *     signed-in user; each existing role is given them, so nobody with a role loses a page.
 *  4. Users and Roles used to be super-admin only, whatever a role held. Roles that still carry
 *     the old inventory app's users/roles permissions lose them, so nobody gains those pages.
 *  5. Super Admin gets everything (it has all access anyway, see User::isSuperAdmin).
 */
return new class extends Migration
{
    private const RENAMED = [
        // old slug => [new slug, category, name]
        'create-task' => ['assign-task', 'task', 'Create Task: Assign to Others'],
        'read-task' => ['read-all-recurring-tasks', 'recurring-tasks', 'Recurring Tasks: View All'],
        'update-task' => ['update-recurring-tasks', 'recurring-tasks', 'Recurring Tasks: Pause / Resume'],
        'delete-task' => ['delete-recurring-tasks', 'recurring-tasks', 'Recurring Tasks: Delete'],
    ];

    /** slug => [category, name], in sidebar order (mirrors Permission::PAGES at the time of writing) */
    private const PAGE_PERMISSIONS = [
        'read-overview' => ['overview', 'Overview: View'],

        'read-my-tasks' => ['my-tasks', 'My Tasks: View'],
        'update-my-tasks' => ['my-tasks', 'My Tasks: Update Status'],

        'create-task' => ['task', 'Create Task: Create'],
        'assign-task' => ['task', 'Create Task: Assign to Others'],

        'read-calendar' => ['calendar', 'Calendar: View'],

        'create-projects' => ['projects', 'Projects: Create'],
        'read-projects' => ['projects', 'Projects: Read'],
        'update-projects' => ['projects', 'Projects: Update'],
        'delete-projects' => ['projects', 'Projects: Delete'],

        'read-recurring-tasks' => ['recurring-tasks', 'Recurring Tasks: View Own'],
        'read-all-recurring-tasks' => ['recurring-tasks', 'Recurring Tasks: View All'],
        'update-recurring-tasks' => ['recurring-tasks', 'Recurring Tasks: Pause / Resume'],
        'delete-recurring-tasks' => ['recurring-tasks', 'Recurring Tasks: Delete'],

        'create-organization' => ['organization', 'Organization: Create'],
        'read-organization' => ['organization', 'Organization: Read'],
        'update-organization' => ['organization', 'Organization: Update'],
        'delete-organization' => ['organization', 'Organization: Delete'],

        'create-departments' => ['departments', 'Departments: Create'],
        'read-departments' => ['departments', 'Departments: Read'],
        'update-departments' => ['departments', 'Departments: Update'],
        'delete-departments' => ['departments', 'Departments: Delete'],

        'create-users' => ['users', 'Users: Create'],
        'read-users' => ['users', 'Users: Read'],
        'update-users' => ['users', 'Users: Update'],
        'delete-users' => ['users', 'Users: Delete'],

        'create-roles' => ['roles', 'Roles: Create'],
        'read-roles' => ['roles', 'Roles: Read'],
        'update-roles' => ['roles', 'Roles: Update'],
        'delete-roles' => ['roles', 'Roles: Delete'],
    ];

    /** Pages every signed-in user could open before this migration */
    private const FORMERLY_OPEN = [
        'read-overview',
        'read-my-tasks',
        'update-my-tasks',
        'create-task',
        'read-calendar',
        'read-recurring-tasks',
    ];

    /** Super-admin only before this migration, whatever a role held */
    private const FORMERLY_SUPER_ADMIN_ONLY = [
        'create-users', 'read-users', 'update-users', 'delete-users',
        'create-roles', 'read-roles', 'update-roles', 'delete-roles',
    ];

    public function up(): void
    {
        DB::transaction(function (): void {
            $now = now();

            // 1. Rename (the ids, and so every role's grants, stay the same)
            foreach (self::RENAMED as $old => [$new, $category, $name]) {
                $exists = DB::table('permissions')->where('slug', $old)->exists();
                $taken = DB::table('permissions')->where('slug', $new)->exists();

                if ($exists && ! $taken) {
                    DB::table('permissions')->where('slug', $old)->update([
                        'slug' => $new,
                        'category' => $category,
                        'name' => $name,
                        'updated_at' => $now,
                    ]);
                }
            }

            // 2. Add / restore every page permission
            foreach (self::PAGE_PERMISSIONS as $slug => [$category, $name]) {
                $values = ['name' => $name, 'category' => $category, 'deleted_at' => null, 'updated_at' => $now];

                if (DB::table('permissions')->where('slug', $slug)->exists()) {
                    DB::table('permissions')->where('slug', $slug)->update($values);
                } else {
                    DB::table('permissions')->insert(['slug' => $slug, ...$values, 'created_at' => $now]);
                }
            }

            $ids = DB::table('permissions')->whereIn('slug', array_keys(self::PAGE_PERMISSIONS))->pluck('id', 'slug');
            $superAdminId = DB::table('roles')->where('slug', 'super-admin')->value('id');
            $otherRoleIds = DB::table('roles')
                ->when($superAdminId, fn ($q) => $q->where('id', '!=', $superAdminId))
                ->pluck('id');

            // 3. Keep the formerly open pages for every existing role
            foreach ($otherRoleIds as $roleId) {
                foreach (self::FORMERLY_OPEN as $slug) {
                    $this->grant($ids[$slug], $roleId, $now);
                }
            }

            // 4. Users / Roles stay closed to the roles that couldn't open them before
            if ($otherRoleIds->isNotEmpty()) {
                DB::table('permission_role')
                    ->whereIn('role_id', $otherRoleIds)
                    ->whereIn('permission_id', collect(self::FORMERLY_SUPER_ADMIN_ONLY)->map(fn ($slug) => $ids[$slug]))
                    ->delete();
            }

            // 5. Super Admin: everything
            if ($superAdminId) {
                foreach ($ids as $permissionId) {
                    $this->grant($permissionId, $superAdminId, $now);
                }
            }
        });
    }

    public function down(): void
    {
        DB::transaction(function (): void {
            $now = now();
            $renamedTo = array_column(self::RENAMED, 0);

            // Drop what this migration added (not the renamed rows, nor the ones that existed before)
            $added = array_diff(array_keys(self::PAGE_PERMISSIONS), $renamedTo, [
                'create-projects', 'read-projects', 'update-projects', 'delete-projects',
                'create-departments', 'read-departments', 'update-departments', 'delete-departments',
                'create-users', 'read-users', 'update-users', 'delete-users',
                'create-roles', 'read-roles', 'update-roles', 'delete-roles',
            ]);
            $addedIds = DB::table('permissions')->whereIn('slug', $added)->pluck('id');
            DB::table('permission_role')->whereIn('permission_id', $addedIds)->delete();
            DB::table('permissions')->whereIn('id', $addedIds)->delete();

            // Rename back
            foreach (self::RENAMED as $old => [$new]) {
                if (! DB::table('permissions')->where('slug', $old)->exists()) {
                    DB::table('permissions')->where('slug', $new)->update([
                        'slug' => $old,
                        'category' => 'task',
                        'name' => ucfirst(strtok($old, '-')).' Tasks',
                        'updated_at' => $now,
                    ]);
                }
            }

            // Old names for the CRUD pages that existed before
            foreach (['projects', 'departments', 'users', 'roles'] as $category) {
                foreach (['create', 'read', 'update', 'delete'] as $action) {
                    DB::table('permissions')->where('slug', "{$action}-{$category}")->update([
                        'name' => ucfirst($action).' '.ucfirst($category),
                        'updated_at' => $now,
                    ]);
                }
            }
            // Note: users/roles grants removed from roles in up() are not given back.
        });
    }

    private function grant(int $permissionId, int $roleId, $now): void
    {
        // unique (permission_id, role_id): an existing grant is left as it is
        DB::table('permission_role')->insertOrIgnore([
            'permission_id' => $permissionId,
            'role_id' => $roleId,
            'created_at' => $now,
            'updated_at' => $now,
        ]);
    }
};
