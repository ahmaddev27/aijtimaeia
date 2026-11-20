<?php

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Str;
use RuntimeException;

class DatabaseSeeder extends Seeder
{
    /**
     * Seeds the permission catalog and roles everywhere, then the local development user. Registration is disabled, so this is the only way in locally.
     */
    public function run(): void
    {
        $this->call(RolesAndPermissionsSeeder::class);

        if (! app()->environment('local')) {
            return;
        }

        $password = (string) config('auth.dev_seed.password', '');

        if ($password === '') {
            throw new RuntimeException('عيّن DEV_SEED_PASSWORD في ملف .env قبل تشغيل البذر.');
        }

        User::query()->updateOrCreate(
            ['username' => Str::lower((string) (config('auth.dev_seed.username') ?: 'dev'))],
            [
                'name' => 'مستخدم التطوير',
                'password' => $password,
                'is_active' => true,
                'two_factor_exempt' => true,
                'must_change_password' => false,
            ],
        );
    }
}
