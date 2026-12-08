<?php

use App\Enums\AuditEvent;
use App\Models\Governorate;
use App\Models\Person;
use App\Models\User;
use App\Services\PasswordService;
use App\Services\UserService;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Testing\TestResponse;
use Spatie\Activitylog\Models\Activity;
use Symfony\Component\HttpFoundation\Cookie;
use Tests\Support\FakeViteManifest;

uses(RefreshDatabase::class);

beforeEach(fn () => FakeViteManifest::install());
afterEach(fn () => FakeViteManifest::remove());

function rememberCookieOf(TestResponse $response): ?Cookie
{
    return collect($response->headers->getCookies())
        ->first(fn (Cookie $cookie): bool => str_starts_with($cookie->getName(), 'remember_web_'));
}

/** The test app is reused between requests: drop the session store, the guard user and the cached cookie jar. */
function startNewRequest(): void
{
    app('session')->forgetDrivers();
    app()->forgetInstance('session.store');
    app()->forgetInstance('cookie');
    Auth::forgetGuards();
}

/** A new browser session that only holds the remember cookie of the user, as it is stored right now. */
function withRememberCookieOf(User $user, ?string $token = null): void
{
    startNewRequest();
    $fresh = $user->fresh();
    $value = $fresh->getAuthIdentifier().'|'.($token ?? $fresh->getRememberToken()).'|'.$fresh->getAuthPassword();
    test()->withCookie(Auth::guard()->getRecallerName(), $value);
}

function loginRemembered(string $username = 'amal.test', ?string $permission = null): User
{
    $user = User::factory()->create(['username' => $username]);
    if ($permission !== null) {
        test()->seed(RolesAndPermissionsSeeder::class);
        $user->givePermissionTo($permission);
    }
    test()->post(route('login.store'), ['username' => $username, 'password' => 'password', 'remember' => '1']);

    return $user->fresh();
}

it('sets a week-long remember cookie, Secure, HttpOnly and SameSite, when asked', function () {
    config(['session.secure' => true]);
    startNewRequest();
    User::factory()->create(['username' => 'amal.test']);

    $response = $this->post(route('login.store'), ['username' => 'amal.test', 'password' => 'password', 'remember' => '1']);
    $cookie = rememberCookieOf($response);

    expect($cookie)->not->toBeNull()
        ->and($cookie->isSecure())->toBeTrue()
        ->and($cookie->isHttpOnly())->toBeTrue()
        ->and($cookie->getSameSite())->toBe('lax')
        ->and($cookie->getExpiresTime())->toBeBetween(now()->addMinutes(10080)->unix() - 120, now()->addMinutes(10080)->unix() + 120);
});

it('reads the duration from AUTH_REMEMBER_MINUTES through the guard config', function () {
    expect(config('auth.guards.web.remember'))->toBe(10080);
});

it('sets no remember cookie when the box is not ticked', function () {
    User::factory()->create(['username' => 'amal.test']);

    $response = $this->post(route('login.store'), ['username' => 'amal.test', 'password' => 'password']);

    $this->assertAuthenticated();
    expect(rememberCookieOf($response))->toBeNull();
});

it('carries the remember choice through the 2FA challenge', function () {
    $user = User::factory()->requiresTwoFactor()->withTwoFactor()->create([
        'username' => 'amal.test',
        'two_factor_recovery_codes' => encrypt(json_encode(['aaaaaaaaaa-bbbbbbbbbb'])),
    ]);

    $first = $this->post(route('login.store'), ['username' => 'amal.test', 'password' => 'password', 'remember' => '1']);
    $first->assertRedirect(route('two-factor.login'));
    expect(session('login.remember'))->toBeTrue();

    $second = $this->post(route('two-factor.login.store'), ['recovery_code' => 'aaaaaaaaaa-bbbbbbbbbb']);

    $this->assertAuthenticatedAs($user);
    expect(rememberCookieOf($second))->not->toBeNull();
});

it('renders the remember checkbox on the login page', function () {
    expect(file_get_contents(resource_path('js/pages/auth/login.tsx')))
        ->toContain('name="remember"')->toContain('تذكرني');
});

it('restores a user from the cookie after the session is gone, and audits it as a remember login', function () {
    $user = loginRemembered();
    withRememberCookieOf($user);

    $this->get(route('dashboard'))->assertOk();

    $this->assertAuthenticatedAs($user);
    $entry = Activity::query()->where('event', AuditEvent::Login->value)->latest('id')->first();
    expect($entry->causer_id)->toBe($user->id)
        ->and($entry->properties['method'])->toBe('remember')
        ->and($entry->properties->keys()->sort()->values()->all())->toBe(['ip', 'method']);
});

it('audits a password login without a method label', function () {
    loginRemembered();

    $entry = Activity::query()->where('event', AuditEvent::Login->value)->latest('id')->first();
    expect($entry->properties->has('method'))->toBeFalse();
});

it('sends a remembered session to confirm the password before an export, then lets it through', function () {
    $user = loginRemembered('amal.test', 'persons.export');
    $filter = ['governorate_id' => Person::factory()->create(['governorate_id' => Governorate::factory()->create()->id])->governorate_id];
    withRememberCookieOf($user);
    $this->get(route('dashboard'))->assertOk();

    $this->get(route('exports.download', ['type' => 'persons', ...$filter]))->assertRedirect(route('password.confirm'));

    $this->post(route('password.confirm.store'), ['password' => 'password'])->assertSessionHasNoErrors();

    $response = $this->get(route('exports.download', ['type' => 'persons', ...$filter]));
    $response->assertOk();
    $response->streamedContent();
    expect($response->headers->get('Content-Type'))->toContain('spreadsheetml')
        ->and(session()->has('auth.remembered_unconfirmed'))->toBeFalse();
});

it('answers 403, not the confirm page, to a remembered user without the permission', function () {
    $user = loginRemembered();
    withRememberCookieOf($user);

    $this->get(route('admin.users.index'))->assertForbidden();
});

it('sends a restored session to the 2FA setup page when 2FA became required and is not set up', function () {
    $user = loginRemembered();
    config(['auth.two_factor_required' => true]);
    $user->forceFill(['two_factor_exempt' => false])->save();
    withRememberCookieOf($user);

    $this->get(route('dashboard'))->assertRedirect(route('security.edit'));
});

it('answers 423 to a JSON call from a remembered session', function () {
    $this->actingAs(User::factory()->create())->withSession(['auth.remembered_unconfirmed' => true]);

    $this->getJson(route('exports.download', 'persons'))->assertStatus(423);
});

it('needs no extra confirmation after a normal password login', function () {
    User::factory()->create(['username' => 'amal.test']);
    $this->post(route('login.store'), ['username' => 'amal.test', 'password' => 'password']);

    $response = $this->get(route('exports.download', 'persons'));

    expect((string) $response->headers->get('Location'))->not->toContain('confirm-password');
});

it('gives no session to a deactivated account that holds a valid cookie', function () {
    $user = loginRemembered();
    User::query()->whereKey($user->id)->update(['is_active' => false]);
    $logins = Activity::query()->where('event', AuditEvent::Login->value)->count();
    withRememberCookieOf($user);

    $this->get(route('dashboard'))->assertRedirect(route('login'));

    $this->assertGuest();
    expect(Activity::query()->where('event', AuditEvent::Login->value)->count())->toBe($logins);
});

it('cycles the token when a deactivation goes through save(), so a re-enabled account does not honour the old cookie', function () {
    $user = loginRemembered();
    $oldToken = $user->remember_token;

    $user->is_active = false;
    $user->save();

    expect($user->fresh()->remember_token)->not->toBe($oldToken);

    // Re-enabled behind the observer's back: only the token mismatch can keep the old cookie out now.
    User::query()->whereKey($user->id)->toBase()->update(['is_active' => true]);
    withRememberCookieOf($user, $oldToken);
    $this->get(route('dashboard'))->assertRedirect(route('login'));
    $this->assertGuest();
});

it('drops every remembered device when access is reset', function (Closure $reset) {
    $user = loginRemembered();
    $oldToken = $user->remember_token;
    expect($oldToken)->not->toBeEmpty();

    $reset($user->fresh());

    expect($user->fresh()->remember_token)->not->toBe($oldToken);
    withRememberCookieOf($user, $oldToken);
    $this->get(route('dashboard'))->assertRedirect(route('login'));
    $this->assertGuest();
})->with([
    'password changed by the user' => [fn (User $user) => app(PasswordService::class)->change($user, 'brand-new-pass1')],
    'password reset by an admin' => [fn (User $user) => app(UserService::class)->resetPassword($user)],
    'two-factor reset by an admin' => [function (User $user) {
        $user->forceFill(['two_factor_secret' => encrypt('fake-secret')])->save();
        app(UserService::class)->resetTwoFactor($user->fresh());
    }],
    'account disabled' => [fn (User $user) => app(UserService::class)->deactivate($user, User::factory()->create())],
]);

it('forgets the device on logout', function () {
    $user = loginRemembered();
    $oldToken = $user->remember_token;

    $this->post(route('logout'));

    expect($user->fresh()->remember_token)->not->toBe($oldToken);
});
