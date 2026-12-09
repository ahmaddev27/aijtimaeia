<?php

namespace Database\Factories;

use App\Enums\Gender;
use App\Enums\HousingType;
use App\Enums\MaritalStatus;
use App\Enums\MemberRequestSource;
use App\Enums\MemberRequestStatus;
use App\Models\Governorate;
use App\Models\IntakeTicket;
use App\Models\MemberRequest;
use App\Models\Person;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<MemberRequest> */
class MemberRequestFactory extends Factory
{
    /** @return array<string, mixed> */
    public function definition(): array
    {
        return [
            'governorate_id' => Governorate::factory(),
            'person_id' => Person::factory(),
            'ticket_id' => IntakeTicket::factory(),
            'status' => MemberRequestStatus::Pending,
            'full_name' => fake('ar_SA')->name(),
            'gender' => Gender::Male,
            'marital_status' => MaritalStatus::Single,
            'family_size' => 4,
            'housing_type' => HousingType::Owned,
            'case_description' => 'وصف حالة تجريبي',
        ];
    }

    /** The request counts toward the one request per member rule, as every new one does. */
    public function configure(): static
    {
        return $this->afterMaking(function (MemberRequest $request): void {
            $request->active_person_id ??= $request->person_id;
        });
    }

    /** A case the governorate added itself (#263): accepted at once, no ticket, and no hold on the unique person key. */
    public function added(MemberRequestSource $source = MemberRequestSource::Manual): static
    {
        return $this->state(fn (): array => [
            'ticket_id' => null,
            'active_person_id' => null,
            'status' => MemberRequestStatus::Approved,
            'source' => $source,
        ])->afterMaking(function (MemberRequest $request): void {
            $request->active_person_id = null;
        });
    }
}
