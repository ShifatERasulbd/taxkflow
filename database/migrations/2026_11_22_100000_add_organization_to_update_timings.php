<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Update Timing belongs to a company, so every company can have its own (organization_id; null = the
 * default, set by the super admin, for companies without their own). Deleting a company deletes its timings.
 *
 * It also becomes a page permission (Permission::PAGES['update-timings']) that can be given to a role,
 * e.g. a company's Admin, instead of being super-admin only. No role gets it automatically: tick it on Roles.
 */
return new class extends Migration
{
    /** slug => name */
    private const PERMISSIONS = [
        'create-update-timings' => 'Update Timing: Create',
        'read-update-timings' => 'Update Timing: Read',
        'update-update-timings' => 'Update Timing: Update',
        'delete-update-timings' => 'Update Timing: Delete',
    ];

    public function up(): void
    {
        Schema::table('update_timings', function (Blueprint $table) {
            $table->foreignId('organization_id')->nullable()->after('id')->constrained()->cascadeOnDelete();
        });

        DB::transaction(function (): void {
            $now = now();

            foreach (self::PERMISSIONS as $slug => $name) {
                $values = ['name' => $name, 'category' => 'update-timings', 'deleted_at' => null, 'updated_at' => $now];

                if (DB::table('permissions')->where('slug', $slug)->exists()) {
                    DB::table('permissions')->where('slug', $slug)->update($values);
                } else {
                    DB::table('permissions')->insert(['slug' => $slug, ...$values, 'created_at' => $now]);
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

        Schema::table('update_timings', function (Blueprint $table) {
            $table->dropConstrainedForeignId('organization_id');
        });
    }
};
