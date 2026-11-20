<?php

namespace Database\Factories;

use App\Enums\ImportRunStatus;
use App\Models\ImportRun;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<ImportRun> */
class ImportRunFactory extends Factory
{
    /** @return array<string, mixed> */
    public function definition(): array
    {
        return [
            'status' => ImportRunStatus::Running,
            'started_by' => null,
            'files' => [['name' => 'main.xlsx', 'size' => 1024]],
            'started_at' => now(),
            'finished_at' => null,
        ];
    }
}
