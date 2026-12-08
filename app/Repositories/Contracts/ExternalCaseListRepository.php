<?php

namespace App\Repositories\Contracts;

use App\Models\ExternalCase;
use App\Models\User;
use App\Services\ExternalCases\ExternalCaseListFilters;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;

interface ExternalCaseListRepository
{
    /** @return LengthAwarePaginator<int, ExternalCase> */
    public function paginate(ExternalCaseListFilters $filters, User $user, int $perPage): LengthAwarePaginator;

    /**
     * The page query with its explicit columns, built on the user's visible requests.
     *
     * @return Builder<ExternalCase>
     */
    public function query(ExternalCaseListFilters $filters, User $user): Builder;
}
