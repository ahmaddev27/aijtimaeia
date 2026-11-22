<?php

use App\Models\User;
use Illuminate\Auth\Events\Failed;
use Illuminate\Auth\Events\Lockout;
use Illuminate\Auth\Events\Login;
use Illuminate\Auth\Events\Logout;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Spatie\Activitylog\Models\Activity;

uses(RefreshDatabase::class);

it('logs login, failure, logout and lockout without the password or the typed username', function () {
    $user = User::factory()->create();

    event(new Login('web', $user, false));
    event(new Failed('web', $user, ['username' => 'typed_name', 'password' => 'secret-value']));
    event(new Failed('web', null, ['username' => 'typed_name', 'password' => 'secret-value']));
    event(new Logout('web', $user));
    event(new Lockout(Request::create('/login', 'POST')));

    expect(Activity::query()->orderBy('id')->pluck('event')->all())
        ->toBe(['login', 'login_failed', 'login_failed', 'logout', 'lockout']);

    $stored = json_encode(Activity::query()->get()->toArray());
    expect($stored)->not->toContain('secret-value')->not->toContain('typed_name');
    expect(Activity::query()->where('event', 'login')->sole()->causer_id)->toBe($user->id);
    expect(Activity::query()->where('log_name', 'auth')->count())->toBe(5);
});
