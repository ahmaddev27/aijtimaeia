<?php

namespace Database\Factories;

use App\Enums\RoleSource;
use App\Models\ImportRun;
use App\Models\SourceRecord;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<SourceRecord> */
class SourceRecordFactory extends Factory
{
    /** @return array<string, mixed> */
    public function definition(): array
    {
        return [
            'import_run_id' => ImportRun::factory(),
            'source' => RoleSource::Main,
            'source_file' => 'main.xlsx',
            'sheet_name' => 'Sheet1',
            'row_number' => fake()->unique()->numberBetween(1, 1000000),
            'row_hash' => hash('sha256', fake()->unique()->uuid()),
            'raw_data' => ['col_0' => 'x'],
            'outcome' => 'created',
            'person_id' => null,
        ];
    }
}
