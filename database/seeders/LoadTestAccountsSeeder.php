<?php

namespace Database\Seeders;

use App\Enums\Permission;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;
use RuntimeException;
use Spatie\Permission\Models\Permission as PermissionModel;
use Spatie\Permission\PermissionRegistrar;

/**
 * Fake accounts for the k6 load test (issue #48). They skip two-factor setup, so this must never reach a real
 * system: it refuses everywhere except the local and testing environments, and it is not part of DatabaseSeeder.
 * Run by CI only (.github/workflows/load.yml): LOAD_TEST_PASSWORD=... php artisan db:seed --class=LoadTestAccountsSeeder
 */
class LoadTestAccountsSeeder extends Seeder
{
    public const ACCOUNT_COUNT = 20;

    public const USERNAME_PREFIX = 'loadtest';

    /** @var list<Permission> what the load script exercises: search, details, save, letter and outgoing-number lookup */
    private const PERMISSIONS = [
        Permission::PersonsView,
        Permission::CaseStudiesView,
        Permission::CaseStudiesCreate,
        Permission::CaseStudiesPrint,
        Permission::DisbursementsView,
    ];

    public static function username(int $number): string
    {
        return sprintf('%s%02d', self::USERNAME_PREFIX, $number);
    }

    public function run(): void
    {
        $this->guardEnvironment();
        $password = $this->password();
        $permissions = $this->ensurePermissions();

        for ($number = 1; $number <= self::ACCOUNT_COUNT; $number++) {
            $user = User::query()->updateOrCreate(
                ['username' => self::username($number)],
                [
                    'name' => 'حساب اختبار الحمل '.$number,
                    'password' => Hash::make($password),
                    'is_active' => true,
                    'two_factor_exempt' => true,
                    'must_change_password' => false,
                ],
            );
            $user->syncPermissions($permissions);
        }

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    private function guardEnvironment(): void
    {
        if (! app()->environment(['local', 'testing'])) {
            throw new RuntimeException('حسابات اختبار الحمل الوهمية تعمل في البيئة المحلية أو بيئة الاختبار فقط.');
        }
    }

    private function password(): string
    {
        $password = (string) getenv('LOAD_TEST_PASSWORD');

        return strlen($password) >= 16
            ? $password
            : throw new RuntimeException('LOAD_TEST_PASSWORD must hold at least 16 characters.');
    }

    /** @return list<string> */
    private function ensurePermissions(): array
    {
        foreach (self::PERMISSIONS as $permission) {
            PermissionModel::findOrCreate($permission->value, 'web');
        }

        return array_map(fn (Permission $permission): string => $permission->value, self::PERMISSIONS);
    }
}
