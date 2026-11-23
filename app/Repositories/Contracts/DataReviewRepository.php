<?php

namespace App\Repositories\Contracts;

use App\Models\DataReview;
use App\Services\DataReview\DataReviewFilters;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;

interface DataReviewRepository
{
    /** One page of the list, ordered by id, with each item's person (id and name only). */
    /** @return LengthAwarePaginator<int, DataReview> */
    public function paginate(DataReviewFilters $filters): LengthAwarePaginator;

    /**
     * Every item matching the filters, in id order, read in chunks so memory stays flat.
     *
     * @return iterable<DataReview>
     */
    public function cursor(DataReviewFilters $filters): iterable;

    /** Reads the item with a row lock; call inside a transaction. Fails with a 404 when it does not exist. */
    public function lockById(int $id): DataReview;

    /** @param  array<string, mixed>  $attributes */
    public function update(DataReview $review, array $attributes): DataReview;
}
