<?php

use App\Enums\RoleName;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;

uses(RefreshDatabase::class);

const STRONG_PASSWORD = 'Tr0ub4dor&Fake-Pass';

function runCreateSuperAdmin(string $username, string $password, ?string $confirmation = null)
{
    return test()->artisan('users:create-super-admin')
        ->expectsQuestion('الاسم الكامل', 'مستخدم تجريبي')
        ->expectsQuestion('اسم المستخدم', $username)
        ->expectsQuestion('كلمة المرور', $password)
        ->expectsQuestion('تأكيد كلمة المرور', $confirmation ?? $password);
}

it('creates a super admin with the role, hashed password, and mandatory 2FA', function () {
    runCreateSuperAdmin('Root.Admin', STRONG_PASSWORD)->assertSuccessful();

    $user = User::where('username', 'root.admin')->firstOrFail();

    expect($user->hasRole(RoleName::SuperAdmin->value))->toBeTrue()
        ->and($user->getDirectPermissions())->toHaveCount(0)
        ->and($user->is_active)->toBeTrue()
        ->and($user->two_factor_exempt)->toBeFalse()
        ->and($user->must_change_password)->toBeFalse()
        ->and(Hash::check(STRONG_PASSWORD, $user->password))->toBeTrue();
});

it('never prints the password', function () {
    runCreateSuperAdmin('root.admin', STRONG_PASSWORD)
        ->doesntExpectOutputToContain(STRONG_PASSWORD)
        ->assertSuccessful();
});

it('refuses a username that already exists', function () {
    User::factory()->create(['username' => 'root.admin']);

    runCreateSuperAdmin('root.admin', STRONG_PASSWORD)
        ->expectsOutputToContain('اسم المستخدم مستخدم من قبل.')
        ->assertFailed();

    expect(User::count())->toBe(1);
});

it('refuses a weak password', function (string $password) {
    runCreateSuperAdmin('root.admin', $password)->assertFailed();

    expect(User::count())->toBe(0);
})->with(['short' => 'Ab1!', 'no symbol' => 'Abcdefghijkl1', 'no digit' => 'Abcdefghijk!', 'one case' => 'abcdefghij1!']);

it('refuses a mismatching confirmation', function () {
    runCreateSuperAdmin('root.admin', STRONG_PASSWORD, 'Different-Pass-1!')
        ->expectsOutputToContain('تأكيد كلمة المرور غير مطابق.')
        ->assertFailed();
});

it('refuses an invalid username', function (string $username) {
    runCreateSuperAdmin($username, STRONG_PASSWORD)->assertFailed();

    expect(User::count())->toBe(0);
})->with(['space' => 'root admin', 'arabic' => 'مدير', 'short' => 'ab']);
