<?php

use App\Http\Middleware\ConfineGovernorateAccounts;
use App\Models\MemberRequest;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Routing\Route as LaravelRoute;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;
use Symfony\Component\HttpKernel\Exception\MethodNotAllowedHttpException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Tests\Support\AuthorizationHelpers;
use Tests\Support\FakeViteManifest;
use Tests\Support\GovernorateTestKit as Kit;
use Tests\Support\IntakeTestKit;

uses(RefreshDatabase::class);

beforeEach(function () {
    FakeViteManifest::install();
    IntakeTestKit::useKey();
});
afterEach(fn () => FakeViteManifest::remove());

/** Every route of the application that runs the web middleware group, with its URL filled in. */
function webRoutes(): array
{
    return collect(Route::getRoutes()->getRoutes())
        ->filter(fn (LaravelRoute $route): bool => in_array('web', $route->gatherMiddleware(), true))
        ->map(fn (LaravelRoute $route): array => [
            'name' => $route->getName() ?? $route->uri(),
            'method' => collect($route->methods())->first(fn (string $method): bool => $method !== 'HEAD'),
            'url' => '/'.ltrim((string) preg_replace('/\{[^}]+\}/', '1', $route->uri()), '/'),
            'allowed' => $route->getName() !== null && Str::is(ConfineGovernorateAccounts::ALLOWED_ROUTES, $route->getName()),
        ])
        ->values()->all();
}

function routeAcceptsUrl(string $method, string $url): bool
{
    try {
        Route::getRoutes()->match(Request::create($url, $method));

        return true;
    } catch (NotFoundHttpException|MethodNotAllowedHttpException) {
        return false;
    }
}

it('sends a governorate account back to its portal from every route outside the allowed list', function () {
    $this->actingAs(Kit::account());
    $portal = route('governorate.member-requests.index');
    $routes = webRoutes();
    $leaks = [];
    $bounced = 0;

    foreach ($routes as $route) {
        if ($route['allowed']) {
            continue;
        }

        // A URL the route's own constraint rejects (an unknown lookup type, an export token) never reaches a controller.
        if (! routeAcceptsUrl($route['method'], $route['url'])) {
            continue;
        }

        $response = $this->call($route['method'], $route['url']);
        $bounced++;

        if (! $response->isRedirect($portal)) {
            $leaks[] = $route['method'].' '.$route['name'].' -> '.$response->getStatusCode();
        }
    }

    expect($leaks)->toBe([])->and($bounced)->toBeGreaterThan(60);
});

it('keeps the allowed routes to the portal, sign-out, password, two-factor and appearance routes', function () {
    $allowed = collect(webRoutes())->where('allowed', true)->pluck('name')->all();

    $outside = array_filter($allowed, fn (string $name): bool => ! Str::is(
        ['governorate.*', 'home', 'logout', 'password.confirm*', 'two-factor.*', 'profile.*', 'user-password.*', 'security.*', 'appearance.*'],
        $name,
    ));

    expect($outside)->toBe([])->and($allowed)->toContain('governorate.member-requests.index', 'profile.edit', 'logout');
});

it('lets a governorate account use its portal and its account settings', function () {
    $this->actingAs(Kit::account());

    $this->get(route('governorate.member-requests.index'))->assertOk();
    $this->get(route('profile.edit'))->assertOk();
    $this->withSession(['auth.password_confirmed_at' => time()])->get(route('security.edit'))->assertOk();
    $this->get(route('governorate.home'))->assertRedirect('/governorate/member-requests');
});

it('sends a governorate account to its portal from the dashboard and the home address', function () {
    $this->actingAs(Kit::account());

    $this->get(route('dashboard'))->assertRedirect(route('governorate.member-requests.index'));
    $this->get(route('home'))->assertRedirect(route('governorate.member-requests.index'));
});

it('answers a governorate account that expects JSON with 403 instead of a redirect', function () {
    $this->actingAs(Kit::account());

    $this->getJson(route('persons.index'))->assertForbidden();
});

it('answers 403 to staff and to the super admin on every portal route', function () {
    $portal = collect(webRoutes())->filter(fn (array $route): bool => str_starts_with($route['name'], 'governorate.'))->all();
    expect($portal)->not->toBeEmpty();
    // Binding runs before the portal check, so the request in the URL must exist for the 403 to be the answer.
    $id = MemberRequest::factory()->create()->id;
    $portal = array_map(fn (array $route): array => [...$route, 'url' => preg_replace('#/1$#', "/{$id}", $route['url'])], $portal);

    foreach ([Kit::manager(), AuthorizationHelpers::superAdmin()] as $user) {
        $this->flushSession();
        $this->actingAs($user);

        foreach ($portal as $route) {
            $this->call($route['method'], $route['url'])->assertForbidden();
        }
    }
});

it('answers staff normally on the main panel', function () {
    $this->actingAs(Kit::manager());

    $this->get(route('dashboard'))->assertOk();
});

it('ends the session of a deactivated governorate account like any other', function () {
    $account = Kit::account(null, ['is_active' => false]);

    $this->actingAs($account)->get(route('governorate.member-requests.index'))->assertRedirect(route('login'));
    $this->assertGuest();
});

it('makes a governorate account with a one-time password change it first, in the shared settings', function () {
    $account = Kit::account(null, ['must_change_password' => true]);

    $this->actingAs($account)->get(route('governorate.member-requests.index'))->assertRedirect(route('profile.edit'));
    $this->get(route('profile.edit'))->assertOk();
});
