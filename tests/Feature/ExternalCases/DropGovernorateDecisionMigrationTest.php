<?php

use App\Models\ExternalCase;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\Models\Permission as PermissionModel;
use Spatie\Permission\Models\Role;
use Tests\Support\AuthorizationHelpers;

uses(RefreshDatabase::class);

function dropDecisionMigration(): object
{
    return require database_path('migrations/2026_12_24_100002_drop_governorate_decision_from_external_cases.php');
}

/** The schema change inside up() commits implicitly, so the two data steps are run on their own. */
function runDecisionStep(string $method): void
{
    $migration = dropDecisionMigration();
    (new ReflectionMethod($migration, $method))->invoke($migration);
}

it('makes the approved status the column default and keeps the review columns', function () {
    $default = collect(Schema::getColumns('external_cases'))->firstWhere('name', 'status')['default'];

    expect(trim((string) $default, "'\""))->toBe('governorate_approved')
        ->and(Schema::hasColumns('external_cases', ['reviewed_at', 'reviewed_by', 'review_note']))->toBeTrue();
});

it('turns the old stages into approved with one update and leaves updated_at alone', function () {
    $stamp = '2026-01-05 10:00:00';
    $ids = [];
    foreach (['pending_governorate', 'governorate_declined', 'in_batch', 'disbursed'] as $status) {
        $ids[$status] = ExternalCase::factory()->create()->id;
        DB::table('external_cases')->where('id', $ids[$status])->update(['status' => $status, 'updated_at' => $stamp]);
    }

    runDecisionStep('approveLegacyRows');

    $rows = DB::table('external_cases')->pluck('status', 'id');
    expect($rows[$ids['pending_governorate']])->toBe('governorate_approved')
        ->and($rows[$ids['governorate_declined']])->toBe('governorate_approved')
        ->and($rows[$ids['in_batch']])->toBe('in_batch')
        ->and($rows[$ids['disbursed']])->toBe('disbursed')
        ->and(DB::table('external_cases')->where('updated_at', '!=', $stamp)->count())->toBe(0);
});

it('deletes the review permission with its role and user links, and nothing else', function () {
    $review = PermissionModel::findOrCreate('external_cases.review', 'web');
    $view = PermissionModel::findOrCreate('external_cases.view', 'web');
    $role = Role::findOrCreate('legacy_reviewers', 'web')->givePermissionTo([$review, $view]);
    $user = User::factory()->create()->givePermissionTo($review);

    runDecisionStep('deletePermission');

    expect(PermissionModel::query()->where('name', 'external_cases.review')->exists())->toBeFalse()
        ->and(DB::table('role_has_permissions')->where('permission_id', $review->id)->count())->toBe(0)
        ->and(DB::table('model_has_permissions')->where('permission_id', $review->id)->count())->toBe(0)
        ->and($role->fresh()->permissions->pluck('name')->all())->toBe(['external_cases.view'])
        ->and($user->fresh()->getDirectPermissions())->toHaveCount(0);
});

it('shows no screen error for a role that still holds the removed permission name', function () {
    $role = Role::findOrCreate('legacy_holder', 'web')->givePermissionTo(PermissionModel::findOrCreate('external_cases.review', 'web'));

    $this->actingAs(AuthorizationHelpers::superAdmin())->get(route('roles.index'))->assertOk();

    expect($role->permissions->pluck('name')->all())->toBe(['external_cases.review']);
});
