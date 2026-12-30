<?php

namespace App\Services;

use App\Models\Organization;
use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * Registering a company that isn't in the app yet (AuthController::register, or the profile step for
 * accounts made before companies were named on sign-up). Whoever registers it becomes its owner and its
 * admin: they get the shared Admin role, whose pages the super admin manages on Roles. Callers check
 * first that the name is free (App\Rules\CompanyNotRegistered).
 */
class CompanySignup
{
    /** Pages a newly made Admin role leaves out: Users manages every company's accounts (see RoleController) */
    private const NOT_FOR_COMPANIES = ['users'];

    public function register(User $owner, string $name, ?string $size = null): Organization
    {
        return DB::transaction(function () use ($owner, $name, $size): Organization {
            $organization = new Organization(['name' => $name, 'size' => $size]);
            $organization->owner()->associate($owner);
            $organization->save();

            $owner->organization()->associate($organization);
            $owner->save();

            $owner->roles()->syncWithoutDetaching([$this->adminRole()->id]);
            $owner->unsetRelation('roles');

            return $organization;
        });
    }

    /**
     * The shared (company-less) Admin role. If it has been deleted on Roles it is made again with every
     * page a company can have, so a new owner never ends up with no access.
     */
    public function adminRole(): Role
    {
        $role = Role::query()->whereNull('organization_id')->where('slug', Role::ADMIN)->first();

        if ($role) {
            return $role;
        }

        $role = Role::query()->create(['name' => 'Admin', 'slug' => Role::ADMIN]);
        $role->permissions()->sync(
            Permission::query()->inApp()->whereNotIn('category', self::NOT_FOR_COMPANIES)->pluck('id')
        );

        return $role;
    }
}
