<?php

namespace Database\Seeders;

use App\Enums\RoleName;
use App\Models\User;
use Illuminate\Database\Seeder;
use Laravel\Fortify\Contracts\TwoFactorAuthenticationProvider;
use RuntimeException;
use Spatie\Permission\Models\Role;

/**
 * Fake data and fake accounts for the mobile review job (.github/workflows/mobile.yml) only.
 * Run explicitly: php artisan db:seed --class=MobileReviewSeeder. It is not part of DatabaseSeeder
 * and refuses to run anywhere but a local or testing environment, so it can never create accounts in production.
 */
class MobileReviewSeeder extends Seeder
{
    public const USERNAME = 'mobile.review';

    public const TWO_FACTOR_USERNAME = 'mobile.review.2fa';

    private const PERSONS = 300;

    private const CASE_STUDIES = 60;

    public function run(): void
    {
        $this->guardEnvironment();

        $password = (string) env('MOBILE_REVIEW_PASSWORD', '');

        if (strlen($password) < 16) {
            throw new RuntimeException('عيّن MOBILE_REVIEW_PASSWORD (16 حرفاً على الأقل) قبل تشغيل البذر.');
        }

        $this->call(RolesAndPermissionsSeeder::class);
        (new PerformanceSeeder)->withCount(self::PERSONS)->withCaseStudyCount(self::CASE_STUDIES)->run();

        $this->createSuperAdmin(self::USERNAME, $password, twoFactor: false);
        $this->createSuperAdmin(self::TWO_FACTOR_USERNAME, $password, twoFactor: true);
    }

    private function guardEnvironment(): void
    {
        if (! app()->environment(['local', 'testing'])) {
            throw new RuntimeException('بذر المراجعة على الموبايل يعمل في بيئة محلية أو بيئة اختبار فقط.');
        }
    }

    private function createSuperAdmin(string $username, string $password, bool $twoFactor): void
    {
        $user = User::query()->create([
            'name' => 'مراجع الموبايل',
            'username' => $username,
            'password' => $password,
            'is_active' => true,
            'two_factor_exempt' => ! $twoFactor,
            'must_change_password' => false,
        ]);
        $user->assignRole(Role::findOrCreate(RoleName::SuperAdmin->value, 'web'));

        if ($twoFactor) {
            $this->enableTwoFactor($user);
        }
    }

    /** A random secret nobody knows: the script only needs to reach the challenge screen, never to pass it. */
    private function enableTwoFactor(User $user): void
    {
        $secret = app(TwoFactorAuthenticationProvider::class)->generateSecretKey();

        $user->forceFill([
            'two_factor_secret' => encrypt($secret),
            'two_factor_recovery_codes' => encrypt(json_encode([])),
            'two_factor_confirmed_at' => now(),
        ])->save();
    }
}
