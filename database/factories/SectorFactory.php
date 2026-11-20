<?php

namespace Database\Factories;

use App\Models\Governorate;
use App\Models\Sector;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<Sector> */
class SectorFactory extends Factory
{
    /** @return array<string, mixed> */
    public function definition(): array
    {
        $name = fake()->unique()->numerify('قاطع ######');

        return [
            'governorate_id' => Governorate::factory(),
            'name' => $name,
            'name_normalized' => $name,
            'is_active' => true,
        ];
    }
}
