<?php

use App\Enums\Permission;
use App\Enums\RoleName;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Permission as PermissionModel;
use Spatie\Permission\Models\Role;

uses(RefreshDatabase::class);

// An existing database holds both roles from before the letters: the migration must keep the subset rule intact,
// otherwise a non-super-admin system manager could no longer manage the governorate accounts.
it('gives an existing system manager every permission a governorate account holds', function () {
    $letters = [Permission::MemberRequestsSendLetter->value, Permission::GovernorateLettersView->value, Permission::GovernorateLettersPrint->value];
    $old = collect(Permission::cases())->map->value->reject(fn (string $name): bool => in_array($name, $letters, true))->all();
    foreach ($old as $name) {
        PermissionModel::findOrCreate($name, 'web');
    }
    $manager = Role::findOrCreate(RoleName::SystemManager->value, 'web')->syncPermissions($old);
    $governorate = Role::findOrCreate(RoleName::GovernorateStaff->value, 'web')->syncPermissions([Permission::MemberRequestsView->value, Permission::MemberRequestsReview->value]);

    (require database_path('migrations/2026_12_13_100002_add_governorate_letter_permissions.php'))->up();

    $held = $manager->fresh()->permissions->pluck('name')->all();
    expect(array_diff($governorate->fresh()->permissions->pluck('name')->all(), $held))->toBe([])
        ->and($held)->toContain(...$letters);
});
