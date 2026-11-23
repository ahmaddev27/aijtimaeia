<?php

namespace App\Services\Search;

/** What the person search hands to the page: presentable rows plus paging figures. */
final readonly class PersonSearchResult
{
    /**
     * @param  list<array<string, mixed>>  $items
     */
    public function __construct(
        public array $items,
        public int $total,
        public int $page,
        public int $perPage,
        public ?string $hint = null,
    ) {}

    public static function empty(PersonSearchCriteria $criteria): self
    {
        return new self([], 0, $criteria->page, $criteria->perPage);
    }

    public function lastPage(): int
    {
        return max(1, (int) ceil($this->total / $this->perPage));
    }

    /** @return array<string, mixed> */
    public function toArray(): array
    {
        return [
            'data' => $this->items,
            'total' => $this->total,
            'current_page' => $this->page,
            'per_page' => $this->perPage,
            'last_page' => $this->lastPage(),
            'hint' => $this->hint,
        ];
    }
}
