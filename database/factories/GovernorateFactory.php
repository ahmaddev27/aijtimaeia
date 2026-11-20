<?php

namespace Database\Factories;

use App\Models\Governorate;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<Governorate> */
class GovernorateFactory extends Factory
{
    /** @return array<string, mixed> */
    public function definition(): array
    {
        $name = fake()->unique()->numerify('محافظة ######');

        return [
            'name' => $name,
            'name_normalized' => $name,
            'is_active' => true,
        ];
    }
}
