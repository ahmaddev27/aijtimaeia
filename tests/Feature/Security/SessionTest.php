<?php

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Session\TokenMismatchException;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Route;
use Tests\Support\FakeViteManifest;

uses(RefreshDatabase::class);

beforeEach(fn () => FakeViteManifest::install());
afterEach(fn () => FakeViteManifest::remove());

function setEnv(string $key, ?string $value): void
{
    if ($value === null) {
        unset($_ENV[$key], $_SERVER[$key]);
        putenv($key);

        return;
    }

    $_ENV[$key] = $_SERVER[$key] = $value;
    putenv("{$key}={$value}");
}

function sessionConfigWith(array $env): array
{
    $keys = ['SESSION_DRIVER', 'SESSION_CONNECTION', 'SESSION_LIFETIME', 'SESSION_SECURE_COOKIE', 'APP_ENV'];
    $saved = array_map(fn ($key) => $_ENV[$key] ?? null, array_combine($keys, $keys));

    foreach ($keys as $key) {
        setEnv($key, $env[$key] ?? null);
    }

    try {
        return require config_path('session.php');
    } finally {
        foreach ($saved as $key => $value) {
            setEnv($key, $value);
        }
    }
}

it('defaults to the Redis sessions connection with a 30 minute lifetime', function () {
    $config = sessionConfigWith(['APP_ENV' => 'production']);

    expect($config['driver'])->toBe('redis')
        ->and($config['connection'])->toBe('sessions')
        ->and($config['lifetime'])->toBe(30)
        ->and($config['secure'])->toBeTrue()
        ->and($config['http_only'])->toBeTrue()
        ->and($config['same_site'])->toBe('lax');
});

it('never points the database driver at the Redis connection name', function () {
    $config = sessionConfigWith(['SESSION_DRIVER' => 'database']);

    expect($config['connection'])->toBeNull();
});

it('marks the session cookie Secure, HttpOnly and SameSite', function () {
    config(['session.secure' => true]);

    $cookie = collect($this->get(route('login'))->headers->getCookies())
        ->first(fn ($cookie) => $cookie->getName() === config('session.cookie'));

    expect($cookie->isSecure())->toBeTrue()
        ->and($cookie->isHttpOnly())->toBeTrue()
        ->and($cookie->getSameSite())->toBe('lax');
});

it('sends no-store on every response after login', function () {
    User::factory()->create(['username' => 'amal.test']);

    $this->post(route('login.store'), ['username' => 'amal.test', 'password' => 'password'])
        ->assertHeader('Cache-Control', 'no-store, private');
    $this->get(route('dashboard'))->assertHeader('Cache-Control', 'no-store, private');
});

it('does not force no-store on guest pages', function () {
    expect($this->get(route('login'))->headers->get('Cache-Control'))->not->toContain('no-store');
});

/** The test app is reused between requests; drop the cached session store and guard user. */
function startNewRequestState(): void
{
    app('session')->forgetDrivers();
    app()->forgetInstance('session.store');
    Auth::forgetGuards();
}

/** Logs in on the file driver and returns the session cookie, so each request starts a fresh session store. */
function loginWithFileSessions(): array
{
    $path = storage_path('framework/testing-sessions-'.getmypid());
    File::ensureDirectoryExists($path);
    config(['session.driver' => 'file', 'session.files' => $path]);
    startNewRequestState();

    User::factory()->create(['username' => 'amal.test']);
    $response = test()->post(route('login.store'), ['username' => 'amal.test', 'password' => 'password']);
    $cookie = collect($response->headers->getCookies())->first(fn ($c) => $c->getName() === config('session.cookie'));
    startNewRequestState();

    return [config('session.cookie') => $cookie->getValue()];
}

afterEach(fn () => File::deleteDirectory(storage_path('framework/testing-sessions-'.getmypid())));

it('sends the user back to login after 31 idle minutes', function () {
    $cookies = loginWithFileSessions();
    $this->withUnencryptedCookies($cookies)->get(route('dashboard'))->assertOk();
    startNewRequestState();

    $this->travel(31)->minutes();

    startNewRequestState();
    $this->withUnencryptedCookies($cookies)->get(route('dashboard'))->assertRedirect(route('login'));
});

it('keeps the session alive at 29 idle minutes', function () {
    $cookies = loginWithFileSessions();

    $this->travel(29)->minutes();
    startNewRequestState();

    $this->withUnencryptedCookies($cookies)->get(route('dashboard'))->assertOk();
});

it('redirects an expired CSRF token to login with an Arabic message', function () {
    Route::middleware('web')->post('/_csrf-probe', fn () => throw new TokenMismatchException);

    $this->post('/_csrf-probe')
        ->assertRedirect(route('login'))
        ->assertSessionHas('status', trans('auth.session_expired'));
});
