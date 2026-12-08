<?php

namespace Tests\Support;

use App\Enums\RoleName;
use App\Models\Governorate;
use App\Models\User;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

/** Fixtures of the governorate accounts and their portal (#254). */
final class GovernorateTestKit
{
    /** The portal role with exactly its default permissions, as the seeder and the migration leave it. */
    public static function portalRole(): Role
    {
        $names = RoleName::GovernorateStaff->defaultPermissions();

        foreach ($names as $name) {
            Permission::findOrCreate($name, 'web');
        }

        return Role::findOrCreate(RoleName::GovernorateStaff->value, 'web')->syncPermissions($names);
    }

    /**
     * The one account of a governorate, holding the portal role.
     *
     * @param  array<string, mixed>  $attributes
     */
    public static function account(?Governorate $governorate = null, array $attributes = []): User
    {
        self::portalRole();

        return User::factory()->governorateAccount($governorate)->create($attributes)->assignRole(RoleName::GovernorateStaff->value);
    }

    /**
     * A user of the main panel holding the permissions: the manager of accounts by default, who also holds everything
     * the portal role grants (the subset rule), so creating an account is allowed.
     *
     * @param  list<string>|null  $permissions
     */
    public static function manager(?array $permissions = null): User
    {
        $permissions ??= ['users.manage', ...RoleName::GovernorateStaff->defaultPermissions()];

        foreach ($permissions as $name) {
            Permission::findOrCreate($name, 'web');
        }
        $role = Role::findOrCreate('gov_accounts_'.md5(implode(',', $permissions)), 'web')->syncPermissions($permissions);

        return User::factory()->create()->assignRole($role);
    }
}
