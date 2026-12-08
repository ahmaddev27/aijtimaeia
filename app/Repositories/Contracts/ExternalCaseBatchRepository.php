<?php

namespace App\Repositories\Contracts;

use App\Models\ExternalCaseBatch;
use App\Models\User;
use App\Services\ExternalCases\ExternalCaseBatchFilters;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;

interface ExternalCaseBatchRepository
{
    /**
     * A query over the batches the user may reach: every governorate with `external_cases.all_governorates`,
     * otherwise only the user's own, and nothing for a user with no governorate. The caller chooses the columns.
     *
     * @return Builder<ExternalCaseBatch>
     */
    public function visibleTo(User $user): Builder;

    public function find(int $id): ?ExternalCaseBatch;

    /** @return Builder<ExternalCaseBatch> the list query, newest first, before paging */
    public function query(ExternalCaseBatchFilters $filters, User $user): Builder;

    /** @return LengthAwarePaginator<int, ExternalCaseBatch> */
    public function paginate(ExternalCaseBatchFilters $filters, User $user, int $perPage): LengthAwarePaginator;

    /** @param array<string, mixed> $attributes */
    public function create(array $attributes): ExternalCaseBatch;
}
