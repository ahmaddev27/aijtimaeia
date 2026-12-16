<?php

namespace Database\Seeders;

use App\Enums\RoleName;
use App\Models\User;
use Illuminate\Database\Seeder;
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

    private const PERSONS = 300;

    private const CASE_STUDIES = 60;

    public function run(): void
    {
        $this->guardEnvironment();

        $password = (string) getenv('MOBILE_REVIEW_PASSWORD');

        if (strlen($password) < 16) {
            throw new RuntimeException('عيّن MOBILE_REVIEW_PASSWORD (16 حرفاً على الأقل) قبل تشغيل البذر.');
        }

        $this->call(RolesAndPermissionsSeeder::class);
        (new PerformanceSeeder)->withCount(self::PERSONS)->withCaseStudyCount(self::CASE_STUDIES)->run();

        $this->createSuperAdmin($password);
    }

    private function guardEnvironment(): void
    {
        if (! app()->environment(['local', 'testing'])) {
            throw new RuntimeException('بذر المراجعة على الموبايل يعمل في بيئة محلية أو بيئة اختبار فقط.');
        }
    }

    private function createSuperAdmin(string $password): void
    {
        $user = User::query()->create([
            'name' => 'مراجع الموبايل',
            'username' => self::USERNAME,
            'password' => $password,
            'is_active' => true,
            'must_change_password' => false,
        ]);
        $user->assignRole(Role::findOrCreate(RoleName::SuperAdmin->value, 'web'));
    }
}
