<?php

namespace Database\Seeders;

use App\Models\Role;
use App\Models\User;
use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;
use RuntimeException;

class SuperAdminSeeder extends Seeder
{
    use WithoutModelEvents;

    /**
     * Make sure the super admin can sign in: (re)sets the password, restores the account if it was
     * deleted and gives it the super-admin role again.
     *
     * Run: php artisan db:seed --class=SuperAdminSeeder
     * Email/password come from SUPER_ADMIN_EMAIL / SUPER_ADMIN_PASSWORD in .env; without a password
     * there, a local install falls back to Password123! and any other environment refuses to run.
     */
    public function run(): void
    {
        $email = env('SUPER_ADMIN_EMAIL', 'superadmin@gmail.com');
        $password = env('SUPER_ADMIN_PASSWORD');

        if (blank($password)) {
            if (! app()->isLocal()) {
                throw new RuntimeException('Set SUPER_ADMIN_PASSWORD in .env before running SuperAdminSeeder outside local.');
            }

            $password = 'Password123!';
        }

        $user = User::withTrashed()->firstOrNew(['email' => $email]);

        if (! $user->exists) {
            $user->name = 'Super Admin';
        }

        $user->password = $password; // hashed by the User model's 'password' => 'hashed' cast
        $user->deleted_at = null;
        $user->save();

        $role = Role::withTrashed()->firstOrCreate(
            ['slug' => Role::SUPER_ADMIN],
            ['name' => 'Super Admin', 'organization_id' => null]
        );

        if ($role->trashed()) {
            $role->restore();
        }

        if (! $user->roles()->whereKey($role->id)->exists()) {
            $user->roles()->attach($role->id, ['created_at' => now(), 'updated_at' => now()]);
        }

        $this->command?->info("Super admin ready: {$email}");
    }
}
