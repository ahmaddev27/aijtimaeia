<?php

namespace Database\Factories;

use App\Models\Committee;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<Committee> */
class CommitteeFactory extends Factory
{
    /** @return array<string, mixed> */
    public function definition(): array
    {
        $name = fake()->unique()->numerify('لجنة ######');

        return [
            'name' => $name,
            'name_normalized' => $name,
            'is_active' => true,
        ];
    }
}
