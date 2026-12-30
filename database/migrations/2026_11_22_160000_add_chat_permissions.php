<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Chat becomes a page permission (Permission::PAGES['chat']), given on Roles:
 *  read-chat: open Chat, read and reply in one's chats; create-chat: start a chat with one person;
 *  group-chat: make groups, rename them and add people.
 * Chat was open to everyone until now, so every existing role keeps it (untick it on Roles to take it away).
 */
return new class extends Migration
{
    /** slug => name */
    private const PERMISSIONS = [
        'read-chat' => 'Chat: Use Chat',
        'create-chat' => 'Chat: Start Chats',
        'group-chat' => 'Chat: Create Groups',
    ];

    public function up(): void
    {
        DB::transaction(function (): void {
            $now = now();

            foreach (self::PERMISSIONS as $slug => $name) {
                $values = ['name' => $name, 'category' => 'chat', 'deleted_at' => null, 'updated_at' => $now];

                if (DB::table('permissions')->where('slug', $slug)->exists()) {
                    DB::table('permissions')->where('slug', $slug)->update($values);
                } else {
                    DB::table('permissions')->insert(['slug' => $slug, ...$values, 'created_at' => $now]);
                }
            }

            $permissionIds = DB::table('permissions')->whereIn('slug', array_keys(self::PERMISSIONS))->pluck('id');
            $roleIds = DB::table('roles')->whereNull('deleted_at')->pluck('id');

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
