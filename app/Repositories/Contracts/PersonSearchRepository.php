<?php

namespace App\Repositories\Contracts;

use App\Models\Person;
use App\Services\Search\PersonSearchCriteria;
use App\Services\Search\PersonSearchIds;

interface PersonSearchRepository
{
    /** The ids of one page of matches, in sort order, and the total count: the only part worth caching. */
    public function matchingIds(PersonSearchCriteria $criteria): PersonSearchIds;

    /**
     * Rows read fresh by primary key, in the order of the given ids. Ids that no longer exist are skipped.
     *
     * @param  list<int>  $ids
     * @return list<Person>
     */
    public function findByIds(array $ids): array;
}
