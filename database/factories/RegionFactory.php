<?php

namespace Database\Factories;

use App\Models\Region;
use App\Models\Sector;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<Region> */
class RegionFactory extends Factory
{
    /** @return array<string, mixed> */
    public function definition(): array
    {
        $name = fake()->unique()->numerify('منطقة ######');

        return [
            'sector_id' => Sector::factory(),
            'name' => $name,
            'name_normalized' => $name,
            'is_active' => true,
        ];
    }
}
