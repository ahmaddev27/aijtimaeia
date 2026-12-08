<?php

namespace Tests\Support;

use App\Models\Governorate;
use App\Models\User;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

/** Users and form input for the external-cases feature tests. */
final class ExternalCaseHelpers
{
    /** @param  list<string>  $permissions */
    public static function user(array $permissions, ?Governorate $governorate = null): User
    {
        foreach ($permissions as $name) {
            Permission::findOrCreate($name, 'web');
        }
        $role = Role::findOrCreate('ext_'.md5(implode(',', $permissions)), 'web')->syncPermissions($permissions);

        return User::factory()->create(['governorate_id' => $governorate?->id])->assignRole($role);
    }

    /** Everything the section grants a governorate clerk. */
    public static function clerk(?Governorate $governorate): User
    {
        return self::user(['external_cases.view', 'external_cases.create', 'external_cases.update', 'external_cases.delete', 'external_cases.print'], $governorate);
    }

    /**
     * A valid body of the entry form.
     *
     * @param  array<string, mixed>  $override  top-level keys replace; use `person` to replace the whole person
     * @return array<string, mixed>
     */
    public static function payload(Governorate $governorate, array $override = []): array
    {
        return [
            'national_id' => FakeNationalId::withChecksum(),
            'person' => [
                'full_name' => 'اسم تجريبي للشخص',
                'gender' => 'male',
                'birth_date' => '1990-05-20',
                'marital_status' => 'married',
                'phone' => FakePhone::local(),
                'governorate_id' => $governorate->id,
                'address' => 'عنوان تجريبي',
            ],
            'family_size' => 5,
            'housing_type' => 'owned',
            'housing_condition' => 'وصف السكن',
            'case_description' => 'وصف الحالة للاختبار',
            'amount' => '150.50',
            'currency' => 'USD',
            ...$override,
        ];
    }
}
