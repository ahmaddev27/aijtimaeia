<?php

namespace Database\Factories;

use App\Models\ExternalCaseBatch;
use App\Models\Governorate;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * Builds a batch without reserving a number from the sequence: tests that need real sequencing use
 * OutgoingNumberService, the others get unique fake numbers from here.
 *
 * @extends Factory<ExternalCaseBatch>
 */
class ExternalCaseBatchFactory extends Factory
{
    private static int $sequence = 0;

    /** @return array<string, mixed> */
    public function definition(): array
    {
        return [
            'batch_number' => ++self::$sequence,
            'batch_year' => now(config('app.business_timezone'))->year,
            'governorate_id' => Governorate::factory(),
            'created_by' => null,
        ];
    }
}
