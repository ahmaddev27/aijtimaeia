<?php

namespace Database\Factories;

use App\Enums\Currency;
use App\Enums\ExternalCaseStatus;
use App\Enums\HousingType;
use App\Models\ExternalCase;
use App\Models\ExternalPerson;
use App\Models\Governorate;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * Builds a request without reserving a number from the sequence: tests that need real sequencing use
 * OutgoingNumberService, the others get unique fake numbers from here. Pass the same governorate_id to the person
 * and the request when a test cares about the scope; by default each gets its own.
 *
 * @extends Factory<ExternalCase>
 */
class ExternalCaseFactory extends Factory
{
    private static int $sequence = 0;

    /** @return array<string, mixed> */
    public function definition(): array
    {
        $date = now(config('app.business_timezone'))->startOfDay();

        return [
            'external_person_id' => ExternalPerson::factory(),
            'governorate_id' => Governorate::factory(),
            'outgoing_number' => ++self::$sequence,
            'outgoing_year' => $date->year,
            'letter_date' => $date->toDateString(),
            'person_snapshot' => ['full_name' => 'اسم تجريبي', 'gender' => 'male', 'marital_status' => 'single'],
            'signatory_name' => null,
            'family_size' => 5,
            'housing_type' => HousingType::Owned,
            'housing_condition' => null,
            'rent_amount' => null,
            'rent_currency' => null,
            'case_description' => 'وصف الحالة',
            'amount' => null,
            'currency' => null,
            'status' => ExternalCaseStatus::PendingGovernorate,
        ];
    }

    public function status(ExternalCaseStatus $status): static
    {
        return $this->state(fn () => ['status' => $status]);
    }

    public function governorateApproved(?int $by = null): static
    {
        return $this->state(fn () => [
            'status' => ExternalCaseStatus::GovernorateApproved, 'reviewed_at' => now(), 'reviewed_by' => $by,
        ]);
    }

    public function governorateDeclined(?int $by = null): static
    {
        return $this->state(fn () => [
            'status' => ExternalCaseStatus::GovernorateDeclined, 'reviewed_at' => now(), 'reviewed_by' => $by, 'review_note' => 'سبب عدم الاعتماد',
        ]);
    }

    public function disbursed(?int $by = null): static
    {
        return $this->state(fn () => [
            'status' => ExternalCaseStatus::Disbursed, 'amount' => 100, 'currency' => Currency::Usd, 'disbursed_at' => now(), 'disbursed_by' => $by,
        ]);
    }

    public function rejected(?int $by = null): static
    {
        return $this->state(fn () => [
            'status' => ExternalCaseStatus::Rejected, 'rejected_at' => now(), 'rejected_by' => $by, 'rejection_reason' => 'سبب الرفض',
        ]);
    }
}
