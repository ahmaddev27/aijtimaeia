<?php

namespace App\Repositories\Contracts;

use App\Models\ExternalCase;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;

interface ExternalCaseRepository
{
    /**
     * A query over the requests the user may reach: every governorate with `external_cases.all_governorates`,
     * otherwise only the user's own governorate, and nothing at all for a user with no governorate. Every list,
     * count and lookup of the section starts from this query. The caller chooses the columns.
     *
     * @return Builder<ExternalCase>
     */
    public function visibleTo(User $user): Builder;

    public function find(int $id): ?ExternalCase;

    /** @param array<string, mixed> $attributes */
    public function create(array $attributes): ExternalCase;

    /** @param array<string, mixed> $attributes */
    public function update(ExternalCase $case, array $attributes): ExternalCase;
}
