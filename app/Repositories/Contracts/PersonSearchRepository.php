<?php

namespace App\Repositories\Contracts;

use App\Services\Search\PersonSearchCriteria;
use App\Services\Search\PersonSearchPage;

interface PersonSearchRepository
{
    /** One page of matches (ids first, then rows by primary key) and the total count. */
    public function search(PersonSearchCriteria $criteria): PersonSearchPage;
}
