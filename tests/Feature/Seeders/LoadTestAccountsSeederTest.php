<?php

use App\Models\User;
use Database\Seeders\LoadTestAccountsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;

uses(RefreshDatabase::class);

const FAKE_LOAD_PASSWORD = 'fake-load-password-abcdefghij'; // @fake-pii

beforeEach(fn () => putenv('LOAD_TEST_PASSWORD='.FAKE_LOAD_PASSWORD));
afterEach(fn () => putenv('LOAD_TEST_PASSWORD'));

it('creates twenty accounts that skip two-factor and hold only the permissions the load script needs', function () {
    (new LoadTestAccountsSeeder)->run();

    $users = User::query()->where('username', 'like', 'loadtest%')->get();
    expect($users)->toHaveCount(LoadTestAccountsSeeder::ACCOUNT_COUNT);

    $first = User::query()->where('username', LoadTestAccountsSeeder::username(1))->firstOrFail();
    expect($first->two_factor_exempt)->toBeTrue()
        ->and($first->must_change_password)->toBeFalse()
        ->and(Hash::check(FAKE_LOAD_PASSWORD, $first->password))->toBeTrue()
        ->and($first->getAllPermissions()->pluck('name')->sort()->values()->all())->toBe([
            'case_studies.create', 'case_studies.print', 'case_studies.view', 'disbursements.view', 'persons.view',
        ]);
});

it('is safe to run twice', function () {
    (new LoadTestAccountsSeeder)->run();
    (new LoadTestAccountsSeeder)->run();

    expect(User::query()->where('username', 'like', 'loadtest%')->count())->toBe(LoadTestAccountsSeeder::ACCOUNT_COUNT);
});

it('refuses to run in production', function () {
    app()->detectEnvironment(fn (): string => 'production');

    expect(fn () => (new LoadTestAccountsSeeder)->run())->toThrow(RuntimeException::class);
    expect(User::query()->where('username', 'like', 'loadtest%')->exists())->toBeFalse();
});

it('refuses a missing or short password', function () {
    putenv('LOAD_TEST_PASSWORD=short');

    expect(fn () => (new LoadTestAccountsSeeder)->run())->toThrow(RuntimeException::class);
});
