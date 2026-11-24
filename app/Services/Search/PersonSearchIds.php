<?php

namespace App\Services\Search;

/** The ids of one result page and the total match count: the only thing the search cache may hold. */
final readonly class PersonSearchIds
{
    /**
     * @param  list<int>  $ids
     */
    public function __construct(public array $ids, public int $total) {}
}
