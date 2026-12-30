<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** Website order menus that move from role permissions to warehouses (WareHouse::WEBSITE_ORDERS). */
    private array $categories = [
        '1971co-orders' => '1971co Orders',
        'viveren-orders' => 'Viveren Orders',
        'joor-orders' => 'Joor Orders',
        'amazon-orders' => 'Amazon Orders',
        '1971co-return-requests' => '1971co Return Requests',
        'viveren-return-requests' => 'Viveren Return Requests',
    ];

    public function up(): void
    {
        Schema::table('warehouses', function (Blueprint $table) {
            if (! Schema::hasColumn('warehouses', 'website_orders')) {
                // Keys of WareHouse::WEBSITE_ORDERS; users of the warehouse get full access to each
                $table->json('website_orders')->nullable()->after('fulladress');
            }
        });

        // Roles no longer grant website order access, so drop these permissions from role management.
        $permissionIds = DB::table('permissions')->whereIn('category', array_keys($this->categories))->pluck('id')->all();

        if ($permissionIds !== []) {
            DB::table('permission_role')->whereIn('permission_id', $permissionIds)->delete();
            DB::table('permissions')->whereIn('id', $permissionIds)->delete();
        }
    }

    public function down(): void
    {
        Schema::table('warehouses', function (Blueprint $table) {
            if (Schema::hasColumn('warehouses', 'website_orders')) {
                $table->dropColumn('website_orders');
            }
        });

        // Recreate the permissions for Super Admin only; other roles' grants can't be restored.
        $superAdminId = DB::table('roles')->where('slug', 'super-admin')->value('id');

        foreach ($this->categories as $category => $label) {
            foreach (['create', 'read', 'update', 'delete'] as $action) {
                DB::table('permissions')->updateOrInsert(
                    ['slug' => "{$action}-{$category}"],
                    ['name' => ucfirst($action) . ' ' . $label, 'category' => $category, 'updated_at' => now(), 'created_at' => now()]
                );

                if ($superAdminId) {
                    DB::table('permission_role')->updateOrInsert(
                        ['permission_id' => DB::table('permissions')->where('slug', "{$action}-{$category}")->value('id'), 'role_id' => $superAdminId],
                        ['updated_at' => now(), 'created_at' => now()]
                    );
                }
            }
        }
    }
};
