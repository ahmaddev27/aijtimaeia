<?php

namespace Database\Factories;

use App\Enums\MartyrRelativeKind;
use App\Models\Martyr;
use App\Models\MartyrRelative;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<MartyrRelative> */
class MartyrRelativeFactory extends Factory
{
    /** @return array<string, mixed> */
    public function definition(): array
    {
        return [
            'martyr_id' => Martyr::factory(),
            'kind' => MartyrRelativeKind::Child,
            'position' => 1,
            'full_name' => fake('ar_SA')->name(),
        ];
    }
}
