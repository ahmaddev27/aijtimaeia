<?php

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Route;
use Illuminate\Testing\TestResponse;
use Spatie\Permission\Models\Permission;
use Tests\Support\AuthorizationHelpers;
use Tests\Support\FakeViteManifest;

uses(RefreshDatabase::class);

beforeEach(fn () => FakeViteManifest::install());
afterEach(fn () => FakeViteManifest::remove());

/**
 * @param  array<string, mixed>  $params
 */
function requestRoute(string $name, array $params = []): TestResponse
{
    // A bound model must exist, or the 404 would hide the permission check: params may be closures.
    $params = array_map(fn ($value) => $value instanceof Closure ? $value() : $value, $params);

    $route = Route::getRoutes()->getByName($name);

    return test()->call($route->methods()[0], route($name, $params));
}

/**
 * An unknown intake ticket answers 403 like a ticket of another governorate, so ids cannot be probed (#215). These
 * rows use an id that does not exist, so a 403 here is the correct answer; IntakeScopingTest covers the real checks.
 */
const UNKNOWN_TICKET_IS_FORBIDDEN = ['admin.intake-tickets.note', 'admin.intake-tickets.revoke', 'admin.intake-tickets.reveal'];

it('answers 403 to a signed-in user without the route permission', function (string $name, ?string $permission, array $params) {
    test()->actingAs(User::factory()->create());

    requestRoute($name, $params)->assertForbidden();
})->with(fn () => AuthorizationHelpers::guardedRoutes());

it('gives the super admin access to every listed route with no direct permissions', function (string $name, ?string $permission, array $params) {
    $admin = AuthorizationHelpers::superAdmin();
    test()->actingAs($admin);

    $status = requestRoute($name, $params)->getStatusCode();
    $isRead = in_array(Route::getRoutes()->getByName($name)->methods()[0], ['GET', 'HEAD'], true);

    expect($admin->getDirectPermissions())->toHaveCount(0);

    // A write route called with no body ends in a validation redirect, a 422 or a 404 for its fake id.
    // A read route with a fake id (a details page) answers 404 once the permission check has passed.
    $isRead
        ? expect($status)->toBeIn($params === [] ? [200] : [200, 404])
        : expect($status)->toBeIn(in_array($name, UNKNOWN_TICKET_IS_FORBIDDEN, true) ? [403] : [200, 201, 204, 302, 404, 422]);
})->with(fn () => AuthorizationHelpers::guardedRoutes());

it('lets a user holding exactly the route permission through', function () {
    $withPermission = array_filter(AuthorizationHelpers::guardedRoutes(), fn (array $row) => $row[1] !== null);

    foreach ($withPermission as [$name, $permission, $params]) {
        Permission::findOrCreate($permission, 'web');
        test()->actingAs(User::factory()->create()->givePermissionTo($permission));

        in_array($name, UNKNOWN_TICKET_IS_FORBIDDEN, true)
            || expect(requestRoute($name, $params)->getStatusCode())->not->toBe(403);
    }

    expect(true)->toBeTrue();
});

it('lists only routes that exist', function () {
    $missing = array_filter(
        [...array_column(AuthorizationHelpers::guardedRoutes(), 0), ...AuthorizationHelpers::guardedRoutesTestedElsewhere()],
        fn (string $name) => ! Route::has($name),
    );

    expect($missing)->toBe([]);
});

it('has a dataset row for every route guarded by a permission middleware', function () {
    $listed = [...array_column(AuthorizationHelpers::guardedRoutes(), 0), ...AuthorizationHelpers::guardedRoutesTestedElsewhere()];

    expect(array_values(array_diff(AuthorizationHelpers::protectedRouteNames(), $listed)))->toBe([]);
});

it('fails the check when a guarded route is added without a dataset row', function () {
    Route::middleware(['web', 'auth', 'permission:persons.view'])
        ->get('/__probe', fn () => 'ok')
        ->name('probe.guarded');

    $listed = [...array_column(AuthorizationHelpers::guardedRoutes(), 0), ...AuthorizationHelpers::guardedRoutesTestedElsewhere()];

    expect(array_values(array_diff(AuthorizationHelpers::protectedRouteNames(), $listed)))->toBe(['probe.guarded']);
});
