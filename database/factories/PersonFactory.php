<?php

namespace Database\Factories;

use App\Enums\IdStatus;
use App\Enums\PersonSource;
use App\Models\Person;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<Person> */
class PersonFactory extends Factory
{
    /** @return array<string, mixed> */
    public function definition(): array
    {
        $name = fake()->unique()->numerify('فلان الفلاني ######');

        return [
            'national_id' => FakeIdentifiers::nationalId(),
            'national_id_raw' => null,
            'id_status' => IdStatus::Valid,
            'full_name' => $name,
            'search_name' => $name,
            'gender' => null,
            'birth_date' => null,
            'marital_status' => null,
            'address' => null,
            'phone_primary' => FakeIdentifiers::phone(),
            'phone_secondary' => null,
            'governorate_id' => null,
            'sector_id' => null,
            'region_id' => null,
            'org_task_id' => null,
            'is_verified' => false,
            'is_leadership' => false,
            'in_allowance_list' => false,
            'source' => PersonSource::Import,
            'created_by' => null,
            'updated_by' => null,
        ];
    }
}
