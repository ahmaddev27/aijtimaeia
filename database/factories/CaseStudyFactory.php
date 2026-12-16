<?php

namespace Database\Factories;

use App\Enums\CaseStudyStatus;
use App\Enums\Currency;
use App\Enums\HousingType;
use App\Models\CaseStudy;
use App\Models\Person;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * Builds a study without reserving a number from the sequence: tests that need real sequencing use
 * OutgoingNumberService, the others get unique fake numbers from here.
 *
 * @extends Factory<CaseStudy>
 */
class CaseStudyFactory extends Factory
{
    private static int $sequence = 0;

    /** @return array<string, mixed> */
    public function definition(): array
    {
        $date = now(config('app.business_timezone'))->startOfDay();

        return [
            'person_id' => Person::factory(),
            'outgoing_number' => ++self::$sequence,
            'outgoing_year' => $date->year,
            'letter_date' => $date->toDateString(),
            'person_snapshot' => ['full_name' => 'اسم تجريبي', 'gender' => 'male', 'marital_status' => 'single'],
            'governorate_id' => null,
            'task_title' => null,
            'family_size' => 5,
            'housing_type' => HousingType::Owned,
            'housing_condition' => null,
            'rent_amount' => null,
            'rent_currency' => null,
            'case_description' => 'وصف الحالة',
            'amount' => null,
            'currency' => null,
            'status' => CaseStudyStatus::Pending,
        ];
    }

    /** The amount a governorate proposed in its letter (#373); the study stays pending and unpaid. */
    public function proposing(string $amount = '150.00', Currency $currency = Currency::Ils): static
    {
        return $this->state(fn () => ['proposed_amount' => $amount, 'proposed_currency' => $currency]);
    }

    public function disbursed(?int $by = null): static
    {
        return $this->state(fn () => [
            'status' => CaseStudyStatus::Disbursed, 'amount' => 100, 'currency' => Currency::Usd, 'disbursed_at' => now(), 'disbursed_by' => $by,
        ]);
    }

    public function rejected(?int $by = null): static
    {
        return $this->state(fn () => [
            'status' => CaseStudyStatus::Rejected, 'rejected_at' => now(), 'rejected_by' => $by, 'rejection_reason' => 'سبب الرفض',
        ]);
    }
}
