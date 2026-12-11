<?php

namespace App\Services\Search;

/**
 * The ids of one result page and the total match count: the only thing the search cache may hold. `truncated` says the
 * name matched more people than the search keeps (`search.name_match_cap`), so `total` is the cap.
 */
final readonly class PersonSearchIds
{
    /**
     * @param  list<int>  $ids
     */
    public function __construct(public array $ids, public int $total, public bool $truncated = false) {}
}
