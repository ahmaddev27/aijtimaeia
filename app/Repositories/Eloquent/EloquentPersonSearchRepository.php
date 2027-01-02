<?php

namespace App\Repositories\Eloquent;

use App\Enums\DataReviewStatus;
use App\Enums\RoleSource;
use App\Enums\SearchType;
use App\Models\Person;
use App\Repositories\Contracts\PersonSearchRepository;
use App\Services\Import\RoleBuilder;
use App\Services\Lookups\LookupMapCache;
use App\Services\Search\NameSearchTerms;
use App\Services\Search\PersonSearchCriteria;
use App\Services\Search\PersonSearchFilters;
use App\Services\Search\PersonSearchIds;
use App\Services\Search\SearchQuery;
use App\Support\CouncilMembership;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

class EloquentPersonSearchRepository implements PersonSearchRepository
{
    private const COLUMNS = [
        'persons.id', 'persons.national_id', 'persons.id_status', 'persons.full_name',
        'persons.gender', 'persons.phone_primary', 'persons.phone_secondary',
        'persons.governorate_id', 'persons.sector_id', 'persons.region_id', 'persons.org_task_id',
        'persons.is_verified', 'persons.is_leadership', 'persons.in_allowance_list', 'persons.source',
    ];

    /** The extra column the results page reads: the other spellings of the name, never part of an export. */
    private const OTHER_NAMES_COLUMN = 'persons.other_names';

    /** Allow-listed sort keys mapped to their indexed column. */
    private const SORT_COLUMNS = [
        'full_name' => 'persons.full_name',
        'national_id' => 'persons.national_id',
        'id' => 'persons.id',
    ];

    public function __construct(private readonly LookupMapCache $lookups) {}

    public function matchingIds(PersonSearchCriteria $criteria): PersonSearchIds
    {
        if ($this->isBounded($criteria)) {
            return $this->boundedIds($criteria);
        }

        $total = $this->matching($criteria)->count();

        if ($total === 0 || $criteria->offset() >= $total) {
            return new PersonSearchIds([], $total);
        }

        $ids = $this->ordered($this->matching($criteria)->select('persons.id'), $criteria)
            ->limit($criteria->perPage)
            ->offset($criteria->offset())
            ->pluck('id')
            ->map(fn (mixed $id): int => (int) $id)
            ->all();

        return new PersonSearchIds($ids, $total);
    }

    /**
     * An ID prefix is bounded too: a short one matches thousands of people. A name is bounded only with a FULLTEXT word;
     * an all-short-words name is the documented LIKE-only exception.
     */
    private function isBounded(PersonSearchCriteria $criteria): bool
    {
        return match ($criteria->query->type) {
            SearchType::IdPrefix => true,
            SearchType::Name => NameSearchTerms::fromNormalized($criteria->query->value)->fulltext !== null,
            default => false,
        };
    }

    /**
     * The matches come from the FULLTEXT index (or the national id range), cut at the cap; the page is then ordered
     * among those ids by primary key. Counting and ordering never see more than the cap.
     */
    private function boundedIds(PersonSearchCriteria $criteria): PersonSearchIds
    {
        $cap = max(1, (int) config('search.name_match_cap'));
        $matched = $this->matching($criteria)->select('persons.id')->limit($cap + 1)
            ->pluck('id')->map(fn (mixed $id): int => (int) $id)->all();
        $truncated = count($matched) > $cap;
        $matched = array_slice($matched, 0, $cap);

        if ($matched === [] || $criteria->offset() >= count($matched)) {
            return new PersonSearchIds([], count($matched), $truncated);
        }

        $ids = $this->ordered(Person::query()->select('persons.id')->whereIn('persons.id', $matched), $criteria)
            ->limit($criteria->perPage)
            ->offset($criteria->offset())
            ->pluck('id')
            ->map(fn (mixed $id): int => (int) $id)
            ->all();

        return new PersonSearchIds($ids, count($matched), $truncated);
    }

    public function findByIds(array $ids): array
    {
        if ($ids === []) {
            return [];
        }

        $byId = Person::query()->select([...self::COLUMNS, self::OTHER_NAMES_COLUMN])->whereIn('persons.id', $ids)->get()->keyBy('id');

        return array_values(array_filter(array_map(fn (int $id): ?Person => $byId->get($id), $ids)));
    }

    public function closeNameCandidates(string $expression, string $typed, int $limit): array
    {
        $match = 'MATCH(persons.search_name, persons.other_search_names) AGAINST (? IN BOOLEAN MODE)';

        return array_values(Person::query()
            ->select(['id', 'national_id', 'national_id_raw', 'full_name', 'search_name', 'other_names', 'phone_primary', 'governorate_id'])
            ->whereRaw($match, [$expression])
            ->orderByRaw('persons.search_name = ? DESC', [$typed])
            ->orderByRaw('persons.search_name LIKE ? DESC', [addcslashes($typed, '%_\\').'%'])
            ->orderByRaw($match.' DESC', [$expression])
            ->orderBy('persons.id')
            ->limit($limit)
            ->get()
            ->all());
    }

    public function exportBatch(PersonSearchCriteria $criteria, int $afterId, int $limit): array
    {
        return $this->matching($criteria)
            ->select(self::COLUMNS)
            ->where('persons.id', '>', $afterId)
            ->orderBy('persons.id')
            ->limit($limit)
            ->get()
            ->all();
    }

    public function personIdsQuery(SearchQuery $search, bool $withTrashed = false): Builder
    {
        $query = Person::query()->select('persons.id');
        $withTrashed && $query->withTrashed();
        $this->applyQuery($query, $search);

        return $query;
    }

    /**
     * @param  Builder<Person>  $query
     * @return Builder<Person>
     */
    private function ordered(Builder $query, PersonSearchCriteria $criteria): Builder
    {
        $direction = $criteria->direction === 'desc' ? 'desc' : 'asc';
        $column = self::SORT_COLUMNS[$criteria->sort] ?? self::SORT_COLUMNS[PersonSearchCriteria::DEFAULT_SORT];

        $query->orderBy($column, $direction);

        return $column === 'persons.id' ? $query : $query->orderBy('persons.id', $direction);
    }

    /** @return Builder<Person> */
    private function matching(PersonSearchCriteria $criteria): Builder
    {
        $query = Person::query();
        $this->applyQuery($query, $criteria->query);
        $this->applyFilters($query, $criteria->filters);

        return $query;
    }

    /** @param  Builder<Person>  $query */
    private function applyQuery(Builder $query, SearchQuery $search): void
    {
        match ($search->type) {
            SearchType::NationalId => $query->where('persons.national_id', $search->value),
            SearchType::PhoneFull => $this->wherePhone($query, $search->value, '='),
            SearchType::PhonePrefix => $this->wherePhone($query, $search->value.'%', 'like'),
            SearchType::IdPrefix => $query->where('persons.national_id', 'like', $search->value.'%'),
            SearchType::Name => $this->whereName($query, $search->value),
            default => null,
        };
    }

    /** @param  Builder<Person>  $query */
    private function wherePhone(Builder $query, string $value, string $operator): void
    {
        $query->where(fn (Builder $phones) => $phones
            ->where('persons.phone_primary', $operator, $value)
            ->orWhere('persons.phone_secondary', $operator, $value));
    }

    /**
     * One MATCH over both name columns (the approved name and the other spellings) so the search stays on the single
     * FULLTEXT index; a short word is a word-start LIKE on either column.
     *
     * @param  Builder<Person>  $query
     */
    private function whereName(Builder $query, string $normalized): void
    {
        $terms = NameSearchTerms::fromNormalized($normalized);

        if ($terms->fulltext !== null) {
            $query->whereRaw('MATCH(persons.search_name, persons.other_search_names) AGAINST (? IN BOOLEAN MODE)', [$terms->fulltext]);
        }

        foreach ($terms->likeWords as $word) {
            NameSearchTerms::whereLikeWord($query, $word, ['persons.search_name', 'persons.other_search_names']);
        }
    }

    /** @param  Builder<Person>  $query */
    private function applyFilters(Builder $query, PersonSearchFilters $filters): void
    {
        $this->whereColumns($query, [
            'persons.governorate_id' => $filters->governorateId,
            'persons.sector_id' => $filters->sectorId,
            'persons.region_id' => $filters->regionId,
            'persons.id_status' => $filters->idStatus?->value,
            'persons.is_verified' => $filters->isVerified,
            'persons.gender' => $filters->gender?->value,
            'persons.source' => $filters->source?->value,
            'persons.is_leadership' => $filters->isLeadership ?: null,
            'persons.in_allowance_list' => $filters->inAllowanceList ?: null,
        ]);

        if ($filters->orgTaskId !== null) {
            $this->whereTask($query, $filters->orgTaskId);
        }

        if ($filters->committeeId !== null) {
            $this->whereInCommittee($query, $filters->committeeId);
        }

        if ($filters->hasOpenReview) {
            $this->whereHasOpenReview($query);
        }

        if ($filters->caseStudyStatus !== null) {
            // Q5e: served by idx_case_studies_status_created; soft-deleted studies do not count.
            $query->whereIn('persons.id', fn ($studies) => $studies
                ->select('person_id')
                ->from('case_studies')
                ->where('status', $filters->caseStudyStatus->value)
                ->whereNull('deleted_at'));
        }
    }

    /**
     * The council task also matches the council members who keep another task. The two sets are read as one derived
     * table that drives the read of persons by primary key: an OR over both would scan the registry.
     *
     * @param  Builder<Person>  $query
     */
    private function whereTask(Builder $query, int $taskId): void
    {
        if ($taskId !== CouncilMembership::taskIdIn($this->lookups->orgTasks())) {
            $query->where('persons.org_task_id', $taskId);

            return;
        }

        $members = DB::table('person_roles')->select('person_id as id')
            ->where('source', RoleSource::Councils->value)
            ->where('title_normalized', RoleBuilder::normalizeTitle(CouncilMembership::TITLE));
        $holders = DB::table('persons')->select('id')->where('org_task_id', $taskId)->union($members);

        $query->joinSub($holders, 'council_task', 'council_task.id', '=', 'persons.id');
    }

    /**
     * People with at least one open data review: the same rows the dashboard's «بحاجة مراجعة» count adds up.
     * Served by idx_data_reviews_status_type.
     *
     * @param  Builder<Person>  $query
     */
    private function whereHasOpenReview(Builder $query): void
    {
        $query->whereIn('persons.id', fn ($reviews) => $reviews
            ->select('person_id')
            ->from('data_reviews')
            ->where('status', DataReviewStatus::Open->value)
            ->whereNotNull('person_id'));
    }

    /**
     * @param  Builder<Person>  $query
     * @param  array<string, int|string|bool|null>  $values
     */
    private function whereColumns(Builder $query, array $values): void
    {
        foreach ($values as $column => $value) {
            if ($value !== null) {
                $query->where($column, $value);
            }
        }
    }

    /** @param  Builder<Person>  $query */
    private function whereInCommittee(Builder $query, int $committeeId): void
    {
        $query->whereExists(fn ($roles) => $roles
            ->selectRaw('1')
            ->from('person_roles')
            ->whereColumn('person_roles.person_id', 'persons.id')
            ->where('person_roles.committee_id', $committeeId));
    }
}
