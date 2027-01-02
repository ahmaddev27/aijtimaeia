<?php

namespace Database\Factories;

use App\Enums\MartyrLinkStatus;
use App\Models\Martyr;
use Illuminate\Database\Eloquent\Factories\Factory;
use Tests\Support\FakeNationalId;
use Tests\Support\FakePhone;

/** @extends Factory<Martyr> */
class MartyrFactory extends Factory
{
    /** @return array<string, mixed> */
    public function definition(): array
    {
        return [
            'national_id' => FakeNationalId::withChecksum(),
            'full_name' => fake('ar_SA')->name(),
            'martyrdom_date' => '2025-03-10',
            'agent_name' => fake('ar_SA')->name(),
            'agent_phone' => FakePhone::local(),
            'link_status' => MartyrLinkStatus::Open,
        ];
    }

    public function status(MartyrLinkStatus $status): static
    {
        return $this->state(['link_status' => $status]);
    }
}
