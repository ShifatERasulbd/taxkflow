<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * My Team becomes a page permission (Permission::PAGES['team']): besides a company's owner, anyone
 * whose roles hold these may manage the users of their own company (TeamController).
 * Super Admin and the Admin role (a company's administrator) are given all four.
 */
return new class extends Migration
{
    /** slug => name */
    private const PERMISSIONS = [
        'create-team' => 'My Team: Add Users',
        'read-team' => 'My Team: View',
        'update-team' => 'My Team: Edit Users',
        'delete-team' => 'My Team: Remove Users',
    ];

    private const GRANTED_TO_ROLES = ['super-admin', 'admin'];

    public function up(): void
    {
        DB::transaction(function (): void {
            $now = now();

            foreach (self::PERMISSIONS as $slug => $name) {
                $values = ['name' => $name, 'category' => 'team', 'deleted_at' => null, 'updated_at' => $now];

                if (DB::table('permissions')->where('slug', $slug)->exists()) {
                    DB::table('permissions')->where('slug', $slug)->update($values);
                } else {
                    DB::table('permissions')->insert(['slug' => $slug, ...$values, 'created_at' => $now]);
                }
            }

            $permissionIds = DB::table('permissions')->whereIn('slug', array_keys(self::PERMISSIONS))->pluck('id');
            $roleIds = DB::table('roles')->whereIn('slug', self::GRANTED_TO_ROLES)->pluck('id');

            foreach ($roleIds as $roleId) {
                foreach ($permissionIds as $permissionId) {
                    // unique (permission_id, role_id): an existing grant is left as it is
                    DB::table('permission_role')->insertOrIgnore([
                        'permission_id' => $permissionId,
                        'role_id' => $roleId,
                        'created_at' => $now,
                        'updated_at' => $now,
                    ]);
                }
            }
        });
    }

    public function down(): void
    {
        DB::transaction(function (): void {
            $ids = DB::table('permissions')->whereIn('slug', array_keys(self::PERMISSIONS))->pluck('id');

            DB::table('permission_role')->whereIn('permission_id', $ids)->delete();
            DB::table('permission_user')->whereIn('permission_id', $ids)->delete();
            DB::table('permissions')->whereIn('id', $ids)->delete();
        });
    }
};
