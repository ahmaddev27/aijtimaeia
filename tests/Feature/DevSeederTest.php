<?php

use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

it('does nothing outside the local environment', function () {
    app()->detectEnvironment(fn () => 'production');

    (new DatabaseSeeder)->run();

    expect(User::count())->toBe(0);
});

it('stops with an Arabic message when the password is empty', function () {
    app()->detectEnvironment(fn () => 'local');
    config(['auth.dev_seed.password' => '']);

    expect(fn () => (new DatabaseSeeder)->run())->toThrow(RuntimeException::class, 'DEV_SEED_PASSWORD');
});

it('creates an active 2FA-exempt dev user locally', function () {
    app()->detectEnvironment(fn () => 'local');
    config(['auth.dev_seed.password' => 'seed-pass-12345']);

    (new DatabaseSeeder)->run();

    $user = User::where('username', 'dev')->firstOrFail();
    expect($user->is_active)->toBeTrue()->and($user->two_factor_exempt)->toBeTrue();
});

it('lowercases the dev username so it can log in', function () {
    app()->detectEnvironment(fn () => 'local');
    config(['auth.dev_seed.password' => 'seed-pass-12345']);
    config(['auth.dev_seed.username' => 'Dev.Mixed']);

    (new DatabaseSeeder)->run();

    expect(User::where('username', 'dev.mixed')->exists())->toBeTrue();
});
