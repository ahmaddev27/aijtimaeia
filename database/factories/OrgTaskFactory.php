<?php

namespace Database\Factories;

use App\Models\OrgTask;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<OrgTask> */
class OrgTaskFactory extends Factory
{
    /** @return array<string, mixed> */
    public function definition(): array
    {
        $name = fake()->unique()->numerify('مهمة ######');

        return [
            'name' => $name,
            'name_normalized' => $name,
            'is_active' => true,
        ];
    }
}
