<?php

namespace App\Repositories\Contracts;

use App\Models\Person;
use App\Services\Search\PersonSearchCriteria;
use App\Services\Search\PersonSearchIds;
use App\Services\Search\SearchQuery;
use Illuminate\Database\Eloquent\Builder;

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

    /**
     * The next batch of matches for an export, by keyset: ids above $afterId in `id` order, never an OFFSET.
     *
     * @return list<Person>
     */
    public function exportBatch(PersonSearchCriteria $criteria, int $afterId, int $limit): array;

    /**
     * A query selecting only `persons.id` for a national ID or a name, matched exactly as the persons search does.
     * Other screens use it as a sub-select, so the name rules live in one place.
     *
     * @param  bool  $withTrashed  also match soft-deleted people; only for a screen that still shows their name
     * @return Builder<Person>
     */
    public function personIdsQuery(SearchQuery $search, bool $withTrashed = false): Builder;

    /**
     * The living people whose names match a boolean FULLTEXT expression, with the columns the close names need. The
     * typed name itself comes first, then the names it starts, then by match score and id, so a limit cuts the weakest.
     *
     * @param  string  $typed  already through ArabicNormalizer::forSearch
     * @return list<Person>
     */
    public function closeNameCandidates(string $expression, string $typed, int $limit): array;
}
