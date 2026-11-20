<?php

namespace Database\Factories;

use App\Enums\DataReviewStatus;
use App\Enums\DataReviewType;
use App\Enums\RoleSource;
use App\Models\DataReview;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<DataReview> */
class DataReviewFactory extends Factory
{
    /** @return array<string, mixed> */
    public function definition(): array
    {
        return [
            'type' => DataReviewType::NameConflict,
            'status' => DataReviewStatus::Open,
            'person_id' => null,
            'field' => 'full_name',
            'existing_value' => 'أ',
            'incoming_value' => 'ب',
            'existing_source' => RoleSource::Main,
            'incoming_source' => RoleSource::Allowance,
            'import_run_id' => null,
            'source_record_id' => null,
            'review_key' => sha1(fake()->unique()->uuid()),
        ];
    }
}
