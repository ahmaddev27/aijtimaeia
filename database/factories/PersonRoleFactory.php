<?php

namespace Database\Factories;

use App\Enums\RoleSource;
use App\Models\Person;
use App\Models\PersonRole;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<PersonRole> */
class PersonRoleFactory extends Factory
{
    /** @return array<string, mixed> */
    public function definition(): array
    {
        $title = fake()->unique()->numerify('مسمى ######');

        return [
            'person_id' => Person::factory(),
            'source' => RoleSource::Main,
            'title' => $title,
            'title_normalized' => $title,
            'org_task_id' => null,
            'committee_id' => null,
        ];
    }
}
