<?php

namespace Database\Factories;

use App\Enums\IdStatus;
use App\Enums\PersonSource;
use App\Models\Person;
use App\Support\ArabicNormalizer;
use Illuminate\Database\Eloquent\Factories\Factory;
use Tests\Support\FakeNationalId;
use Tests\Support\FakePhone;

/** @extends Factory<Person> */
class PersonFactory extends Factory
{
    /** @return array<string, mixed> */
    public function definition(): array
    {
        $name = fake('ar_SA')->name();

        return [
            'national_id' => FakeNationalId::withChecksum(),
            'national_id_raw' => null,
            'id_status' => IdStatus::Valid,
            'full_name' => $name,
            'search_name' => ArabicNormalizer::forSearch($name),
            'gender' => null,
            'birth_date' => null,
            'marital_status' => null,
            'address' => null,
            'phone_primary' => FakePhone::local(),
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
