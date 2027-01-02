<?php

namespace Database\Factories;

use App\Enums\MartyrLinkStatus;
use App\Enums\MartyrUpdateStatus;
use App\Models\Martyr;
use App\Models\MartyrUpdate;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<MartyrUpdate> */
class MartyrUpdateFactory extends Factory
{
    /** @return array<string, mixed> */
    public function definition(): array
    {
        return [
            'martyr_id' => Martyr::factory()->status(MartyrLinkStatus::Pending),
            'status' => MartyrUpdateStatus::Pending,
            'data' => ['full_name' => fake('ar_SA')->name(), 'spouses' => [], 'children' => []],
        ];
    }
}
