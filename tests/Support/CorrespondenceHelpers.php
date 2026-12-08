<?php

namespace Tests\Support;

use App\Enums\Currency;
use App\Models\CaseStudy;
use App\Models\Governorate;
use App\Models\User;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

/** Users and studies for the correspondence feature tests. */
final class CorrespondenceHelpers
{
    /** @param  list<string>  $permissions */
    public static function user(array $permissions = ['correspondences.view', 'correspondences.create']): User
    {
        foreach ($permissions as $name) {
            Permission::findOrCreate($name, 'web');
        }
        $role = Role::findOrCreate('corr_'.md5(implode(',', $permissions)), 'web')->syncPermissions($permissions);

        return User::factory()->create()->assignRole($role);
    }

    /** A study with an amount, as a correspondence needs. */
    public static function study(?Governorate $governorate = null, string $amount = '300.00', Currency $currency = Currency::Ils, array $state = []): CaseStudy
    {
        return CaseStudy::factory()->create([
            'governorate_id' => $governorate?->id,
            'amount' => $amount,
            'currency' => $currency,
            'person_snapshot' => [
                'full_name' => 'اسم تجريبي للدراسة',
                'national_id' => FakeNationalId::withChecksum(),
                'phone_primary' => FakePhone::local(),
                'gender' => 'male',
                'marital_status' => 'married',
            ],
            ...$state,
        ]);
    }
}
