<?php

namespace App\Services\Search;

use App\Enums\SearchType;

/** The classified search box input: its type and the cleaned value to search for. */
final readonly class SearchQuery
{
    public function __construct(public SearchType $type, public string $value = '') {}

    public static function none(): self
    {
        return new self(SearchType::None);
    }
}
