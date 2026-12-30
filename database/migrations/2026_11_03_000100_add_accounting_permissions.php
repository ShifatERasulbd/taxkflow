<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    private array $actions = ['create', 'read', 'update', 'delete'];

    public function up(): void
    {
        foreach ($this->actions as $action) {
            DB::table('permissions')->updateOrInsert(
                ['slug' => "{$action}-accounting"],
                [
                    'name' => ucfirst($action) . ' Accounting',
                    'category' => 'accounting',
                    'updated_at' => now(),
                    'created_at' => now(),
                ]
            );
        }

        $superAdminId = DB::table('roles')->where('slug', 'super-admin')->value('id');
        if (! $superAdminId) {
            return;
        }

        $permissionIds = DB::table('permissions')->where('category', 'accounting')->pluck('id')->all();

        foreach ($permissionIds as $permissionId) {
            DB::table('permission_role')->updateOrInsert(
                ['permission_id' => $permissionId, 'role_id' => $superAdminId],
                ['updated_at' => now(), 'created_at' => now()]
            );
        }
    }

    public function down(): void
    {
        $permissionIds = DB::table('permissions')->where('category', 'accounting')->pluck('id')->all();

        if (! empty($permissionIds)) {
            DB::table('permission_role')->whereIn('permission_id', $permissionIds)->delete();
        }

        DB::table('permissions')->where('category', 'accounting')->delete();
    }
};
