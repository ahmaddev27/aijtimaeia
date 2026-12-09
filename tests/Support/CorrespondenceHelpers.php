<?php

namespace Tests\Support;

use App\Enums\CaseStudyStatus;
use App\Enums\Currency;
use App\Models\CaseStudy;
use App\Models\Governorate;
use App\Models\User;
use App\Services\SettingsService;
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

    /** A letter is refused while the recipient is unset, so every test that creates one sets it first. */
    public static function recipient(string $name = 'مستلم تجريبي', string $title = 'منصب تجريبي'): void
    {
        app(SettingsService::class)->update([
            SettingsService::RECIPIENT_NAME => $name,
            SettingsService::RECIPIENT_TITLE => $title,
        ], null);
    }

    /** A disbursed study, the only kind a correspondence takes (#280). */
    public static function study(?Governorate $governorate = null, string $amount = '300.00', Currency $currency = Currency::Ils, array $state = []): CaseStudy
    {
        return CaseStudy::factory()->create([
            'governorate_id' => $governorate?->id,
            'amount' => $amount,
            'currency' => $currency,
            'status' => CaseStudyStatus::Disbursed,
            'disbursed_at' => now(),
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
