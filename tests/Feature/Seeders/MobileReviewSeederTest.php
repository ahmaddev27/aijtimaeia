<?php

use App\Enums\RoleName;
use App\Models\User;
use Database\Seeders\MobileReviewSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;

uses(RefreshDatabase::class);

function runMobileReviewSeeder(string $password = 'fake-review-password-1'): void
{
    putenv('MOBILE_REVIEW_PASSWORD='.$password);
    $_ENV['MOBILE_REVIEW_PASSWORD'] = $password;

    (new MobileReviewSeeder)->run();
}

afterEach(function () {
    putenv('MOBILE_REVIEW_PASSWORD');
    unset($_ENV['MOBILE_REVIEW_PASSWORD']);
});

it('creates fake data and one super admin', function () {
    runMobileReviewSeeder();

    $admin = User::query()->where('username', MobileReviewSeeder::USERNAME)->firstOrFail();

    expect(DB::table('persons')->count())->toBeGreaterThan(0)
        ->and(User::query()->where('username', $admin->username)->count())->toBe(1)
        ->and($admin->hasRole(RoleName::SuperAdmin->value))->toBeTrue();
});

it('refuses to run outside a local or testing environment', function () {
    app()->detectEnvironment(fn () => 'production');

    expect(fn () => runMobileReviewSeeder())->toThrow(RuntimeException::class);
    expect(User::query()->count())->toBe(0);
});

it('refuses a missing or short password', function () {
    expect(fn () => runMobileReviewSeeder('short'))->toThrow(RuntimeException::class);
    expect(User::query()->count())->toBe(0);
});
