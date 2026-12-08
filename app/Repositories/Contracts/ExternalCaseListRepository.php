<?php

namespace App\Repositories\Contracts;

use App\Models\ExternalCase;
use App\Models\User;
use App\Services\ExternalCases\ExternalCaseListFilters;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\LazyCollection;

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

    /**
     * The same filtered, scoped and column-limited query without the page order: the export reads it in id order.
     *
     * @return Builder<ExternalCase>
     */
    public function exportQuery(ExternalCaseListFilters $filters, User $user): Builder;

    /**
     * Every matching request the user may reach, newest id first, read in chunks so memory stays flat (the export).
     *
     * @return LazyCollection<int, ExternalCase>
     */
    public function stream(ExternalCaseListFilters $filters, User $user, int $chunk = 1000): LazyCollection;
}
