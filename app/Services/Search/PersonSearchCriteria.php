<?php

namespace App\Services\Search;

use App\Enums\SearchType;

/** Everything one person search needs, already validated. */
final readonly class PersonSearchCriteria
{
    public const SORTS = ['full_name', 'national_id', 'id'];

    public const PER_PAGE_OPTIONS = [25, 50, 100, 200];

    public const DEFAULT_SORT = 'full_name';

    public function __construct(
        public SearchQuery $query,
        public PersonSearchFilters $filters,
        public string $sort = self::DEFAULT_SORT,
        public string $direction = 'asc',
        public int $page = 1,
        public int $perPage = 25,
    ) {}

    /** No search text and no filter: nothing to look for. */
    public function isEmpty(): bool
    {
        return $this->query->type === SearchType::None && $this->filters->isEmpty();
    }

    public function offset(): int
    {
        return ($this->page - 1) * $this->perPage;
    }
}
