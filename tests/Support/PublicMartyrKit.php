<?php

namespace Tests\Support;

use App\Models\Governorate;
use App\Models\Martyr;

/** One stored martyr with an open link and a complete public form body (all fake). */
final class PublicMartyrKit
{
    /** @param array<string, mixed> $attributes */
    public static function martyr(array $attributes = []): Martyr
    {
        return Martyr::factory()->create($attributes);
    }

    /**
     * @param  array<string, mixed>  $override
     * @return array<string, mixed> a valid public form body
     */
    public static function form(Governorate $governorate, array $override = []): array
    {
        $place = (string) $governorate->id;

        return [
            'full_name' => 'اسم تجريبي للشهيد', 'birth_date' => '1990-02-01', 'martyrdom_date' => '2025-03-10', 'gender' => 'male',
            'marital_status' => 'married', 'is_employed' => '1', 'employer' => 'جهة تجريبية', 'job_title' => 'مسمى تجريبي',
            'salary' => '1500', 'salary_currency' => 'JOD', 'governorate_id' => $place, 'rank' => 'region_member', 'rank_other' => '',
            'org_area' => '', 'agent_name' => 'وكيل تجريبي', 'agent_relation' => 'أخ', 'agent_national_id' => '',
            'agent_phone' => FakePhone::local(), 'agent_phone_alt' => '', 'housing_status' => 'displaced', 'address' => 'عنوان تجريبي',
            'before_governorate_id' => $place, 'before_area' => 'منطقة أولى', 'family_governorate_id' => $place,
            'family_area' => 'منطقة ثانية', 'info_source' => 'family',
            'spouses' => [['full_name' => 'زوجة تجريبية', 'national_id' => '', 'is_alive' => '1']],
            'children' => [['full_name' => 'ابن تجريبي', 'gender' => 'male', 'birth_date' => '2015-05-05', 'health_status' => 'healthy']],
            ...$override,
        ];
    }

    /** @return array<string, mixed> the session the check leaves behind */
    public static function verified(Martyr $martyr): array
    {
        return ['martyr.verified' => ['martyr_id' => $martyr->id, 'expires_at' => now()->addMinutes(10)->getTimestamp()]];
    }
}
