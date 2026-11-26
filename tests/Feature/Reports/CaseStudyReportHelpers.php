<?php

// Shared by the case-study report tests; required once from each file because Pest defines these as globals.

use App\Models\CaseStudy;
use App\Models\User;
use Spatie\Permission\Models\Permission;

if (! function_exists('reporter')) {
    function reporter(string ...$permissions): User
    {
        foreach ($permissions as $permission) {
            Permission::findOrCreate($permission, 'web');
        }

        return User::factory()->create()->givePermissionTo($permissions);
    }

    /** @param  array<string, mixed>  $attributes */
    function studyOn(string $letterDate, array $attributes = []): CaseStudy
    {
        return CaseStudy::factory()->create(['letter_date' => $letterDate, ...$attributes]);
    }

    /** A disbursed study (the only kind with an amount and a currency), dated by its letter date. @param  array<string, mixed>  $attributes */
    function disbursedStudyOn(string $letterDate, array $attributes = []): CaseStudy
    {
        return CaseStudy::factory()->disbursed()->create(['letter_date' => $letterDate, ...$attributes]);
    }

    /** @param  array<string, mixed>  $attributes */
    function disbursedAt(string $utc, array $attributes = []): CaseStudy
    {
        return CaseStudy::factory()->disbursed()->create(['disbursed_at' => $utc, ...$attributes]);
    }

    /** @return array<string, array{count: int, total: string}> the per-currency totals of a report payload */
    function currencyTotals(array $currencies): array
    {
        return collect($currencies)->mapWithKeys(fn (array $row): array => [$row['currency'] => ['count' => $row['count'], 'total' => $row['total']]])->all();
    }
}
