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

    /**
     * Opens review items in chunks of 1000. An item whose `review_key` exists already is skipped, so writing the same
     * difference twice leaves one item.
     *
     * @param  list<array<string, mixed>>  $rows  type, person_id, field, existing_value, incoming_value, incoming_source, review_key
     */
    public function insertOpen(array $rows): void;

    /** @param  array<string, mixed>  $attributes */
    public function update(DataReview $review, array $attributes): DataReview;
}
