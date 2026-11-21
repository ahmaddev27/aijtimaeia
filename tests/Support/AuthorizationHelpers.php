<?php

namespace Tests\Support;

use App\Enums\RoleName;
use App\Models\User;
use Illuminate\Routing\Route as LaravelRoute;
use Illuminate\Support\Facades\Route;
use Spatie\Permission\Models\Role;

final class AuthorizationHelpers
{
    public static function superAdmin(): User
    {
        Role::findOrCreate(RoleName::SuperAdmin->value, 'web');

        return tap(User::factory()->create())->assignRole(RoleName::SuperAdmin->value);
    }

    /**
     * Every route guarded by a permission or a gate, with the permission it needs.
     * A null permission means super admin only (a gate such as viewHorizon).
     * Add a row in the same commit that adds the route, or the route-permissions test fails.
     *
     * @return array<string, array{0: string, 1: ?string, 2: array<string, mixed>}>
     */
    public static function guardedRoutes(): array
    {
        return [
            'horizon dashboard' => ['horizon.index', null, []],
            'horizon stats api' => ['horizon.stats.index', null, []],
            'pulse dashboard' => ['pulse', null, []],
            'roles matrix' => ['roles.index', 'roles.manage', []],
            'roles create' => ['roles.store', 'roles.manage', []],
            'roles matrix save' => ['roles.matrix.update', 'roles.manage', []],
            'roles rename' => ['roles.update', 'roles.manage', ['role' => 999999]],
            'roles delete' => ['roles.destroy', 'roles.manage', ['role' => 999999]],
        ];
    }

    /**
     * Names of the application routes guarded by a `permission:` or `can:` middleware.
     *
     * @return list<string>
     */
    public static function protectedRouteNames(): array
    {
        $names = [];

        foreach (Route::getRoutes()->getRoutes() as $route) {
            if (self::isPermissionGuarded($route)) {
                $names[] = $route->getName() ?? $route->uri();
            }
        }

        return array_values(array_unique($names));
    }

    private static function isPermissionGuarded(LaravelRoute $route): bool
    {
        foreach ($route->gatherMiddleware() as $middleware) {
            if (is_string($middleware) && preg_match('/^(permission|can):/', $middleware)) {
                return true;
            }
        }

        return false;
    }
}
