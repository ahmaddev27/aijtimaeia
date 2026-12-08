<?php

namespace Database\Factories;

use App\Models\Governorate;
use App\Models\GovernorateLetter;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<GovernorateLetter> */
class GovernorateLetterFactory extends Factory
{
    /** @return array<string, mixed> */
    public function definition(): array
    {
        return [
            'governorate_id' => Governorate::factory(),
            'letter_number' => fake()->unique()->numberBetween(1, 900000),
            'letter_year' => 2030,
            'letter_date' => '2030-05-01',
            'governorate_name' => 'محافظة تجريبية',
            'account_name' => 'حساب تجريبي',
            'note' => null,
            'requests_count' => 0,
            'snapshot' => [],
        ];
    }
}
