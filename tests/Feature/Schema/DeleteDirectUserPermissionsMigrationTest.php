<?php

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

uses(RefreshDatabase::class);

it('deletes the direct permissions of users and keeps what roles grant', function () {
    $permission = Permission::findOrCreate('reports.view', 'web');
    $role = Role::findOrCreate('reports_viewer', 'web')->givePermissionTo($permission);
    $user = User::factory()->create()->givePermissionTo($permission);
    $user->assignRole($role);
    expect($user->getDirectPermissions())->toHaveCount(1);

    (require database_path('migrations/2026_11_26_300001_delete_direct_permissions_from_users.php'))->up();

    $fresh = User::query()->findOrFail($user->id);
    expect($fresh->getDirectPermissions())->toHaveCount(0)
        ->and($fresh->hasPermissionTo('reports.view'))->toBeTrue()
        ->and(DB::table('model_has_permissions')->where('model_type', User::class)->count())->toBe(0);
});
