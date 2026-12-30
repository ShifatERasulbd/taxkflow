<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/** create / read / update / delete-departments, granted to super-admin (other roles get them from Roles) */
return new class extends Migration
{
    private const ACTIONS = ['create', 'read', 'update', 'delete'];

    private const CATEGORY = 'departments';

    private function slugs(): array
    {
        return array_map(fn ($action) => $action . '-' . self::CATEGORY, self::ACTIONS);
    }

    public function up(): void
    {
        foreach (self::ACTIONS as $action) {
            DB::table('permissions')->updateOrInsert(
                ['slug' => $action . '-' . self::CATEGORY],
                ['name' => ucfirst($action) . ' Departments', 'category' => self::CATEGORY, 'deleted_at' => null, 'updated_at' => now(), 'created_at' => now()]
            );
        }

        $superAdminId = DB::table('roles')->where('slug', 'super-admin')->value('id');
        if (! $superAdminId) {
            return;
        }

        foreach (DB::table('permissions')->whereIn('slug', $this->slugs())->pluck('id') as $permissionId) {
            DB::table('permission_role')->updateOrInsert(
                ['permission_id' => $permissionId, 'role_id' => $superAdminId],
                ['updated_at' => now(), 'created_at' => now()]
            );
        }
    }

    public function down(): void
    {
        $ids = DB::table('permissions')->whereIn('slug', $this->slugs())->pluck('id')->all();

        if ($ids) {
            DB::table('permission_role')->whereIn('permission_id', $ids)->delete();
        }

        DB::table('permissions')->whereIn('slug', $this->slugs())->delete();
    }
};
