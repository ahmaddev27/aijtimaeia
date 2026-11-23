<?php

namespace App\Services\Search;

use App\Models\Person;

/** One page of matching people (explicit columns only) and the total match count. */
final readonly class PersonSearchPage
{
    /**
     * @param  list<Person>  $rows
     */
    public function __construct(public array $rows, public int $total) {}
}
