<?php

namespace Database\Factories;

use App\Models\LookupAlias;
use App\Models\OrgTask;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<LookupAlias> */
class LookupAliasFactory extends Factory
{
    /** @return array<string, mixed> */
    public function definition(): array
    {
        $alias = fake()->unique()->numerify('بديل ######');

        return [
            'type' => 'org_task',
            'scope_id' => 0,
            'alias' => $alias,
            'alias_normalized' => $alias,
            'target_id' => OrgTask::factory(),
            'created_by' => null,
        ];
    }
}
