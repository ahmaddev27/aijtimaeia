<?php

namespace Database\Factories;

use App\Enums\IdStatus;
use App\Models\ExternalPerson;
use App\Models\Governorate;
use App\Support\ArabicNormalizer;
use Illuminate\Database\Eloquent\Factories\Factory;
use Tests\Support\FakeNationalId;
use Tests\Support\FakePhone;

/** @extends Factory<ExternalPerson> */
class ExternalPersonFactory extends Factory
{
    /** @return array<string, mixed> */
    public function definition(): array
    {
        $name = fake('ar_SA')->name();

        return [
            'national_id' => FakeNationalId::withChecksum(),
            'id_status' => IdStatus::Valid,
            'full_name' => $name,
            'search_name' => ArabicNormalizer::forSearch($name),
            'gender' => null,
            'birth_date' => null,
            'marital_status' => null,
            'phone' => FakePhone::local(),
            'governorate_id' => Governorate::factory(),
            'address' => null,
            'created_by' => null,
            'updated_by' => null,
        ];
    }
}
