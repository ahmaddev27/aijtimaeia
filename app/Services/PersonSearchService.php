<?php

namespace App\Services;

use App\Enums\SearchType;
use App\Models\Person;
use App\Repositories\Contracts\PersonSearchRepository;
use App\Services\Lookups\LookupMapCache;
use App\Services\Search\PersonSearchCriteria;
use App\Services\Search\PersonSearchIds;
use App\Services\Search\PersonSearchResult;
use App\Services\Search\SearchQueryClassifier;
use App\Services\Search\SearchResultCache;

class PersonSearchService
{
    public function __construct(
        private readonly PersonSearchRepository $people,
        private readonly LookupMapCache $lookups,
        private readonly SearchResultCache $cache,
    ) {}

    public function search(PersonSearchCriteria $criteria): PersonSearchResult
    {
        if ($criteria->isEmpty()) {
            return PersonSearchResult::empty($criteria);
        }

        if ($criteria->query->type === SearchType::NumberTooShort) {
            return $this->tooFewDigits($criteria);
        }

        $matches = $this->cache->remember($criteria, fn () => $this->people->matchingIds($criteria));

        return new PersonSearchResult(
            $this->present($this->people->findByIds($matches->ids), $criteria->query->type === SearchType::Name),
            $matches->total,
            $criteria->page,
            $criteria->perPage,
            $this->hint($criteria, $matches),
        );
    }

    /** One or two digits search nothing: a quiet hint says how many are needed. */
    private function tooFewDigits(PersonSearchCriteria $criteria): PersonSearchResult
    {
        return new PersonSearchResult([], 0, $criteria->page, $criteria->perPage, __('persons.hints.number_too_short', ['min' => SearchQueryClassifier::ID_PREFIX_MIN_LENGTH]));
    }

    /** A nine-digit search never falls back to phones, so tell the user how to search by phone; a very common name asks to be narrowed. */
    private function hint(PersonSearchCriteria $criteria, PersonSearchIds $matches): ?string
    {
        return match (true) {
            $matches->truncated => __($criteria->query->type === SearchType::IdPrefix ? 'persons.hints.too_many_ids' : 'persons.hints.too_many', ['max' => number_format($matches->total)]),
            $matches->total === 0 && $criteria->query->type === SearchType::NationalId => __('persons.hints.phone_full'),
            default => null,
        };
    }

    /**
     * @param  list<Person>  $people
     * @param  bool  $withOtherNames  only a name search shows the other spellings, so the other searches carry no extra data
     * @return list<array<string, mixed>>
     */
    private function present(array $people, bool $withOtherNames): array
    {
        if ($people === []) {
            return [];
        }

        $governorates = $this->lookups->governorates();
        $sectors = $this->lookups->sectors();
        $regions = $this->lookups->regions();
        $tasks = $this->lookups->orgTasks();

        return array_map(fn (Person $person): array => [
            'id' => $person->id,
            'full_name' => $person->full_name,
            'national_id' => $person->national_id,
            'id_status' => ['value' => $person->id_status->value, 'label' => $person->id_status->label()],
            'gender' => $person->gender?->label(),
            'phone_primary' => $person->phone_primary,
            'phone_secondary' => $person->phone_secondary,
            'governorate' => $governorates[$person->governorate_id] ?? null,
            'sector' => $sectors[$person->sector_id][0] ?? null,
            'region' => $regions[$person->region_id][0] ?? null,
            'org_task' => $tasks[$person->org_task_id] ?? null,
            'is_verified' => $person->is_verified,
            'is_leadership' => $person->is_leadership,
            'in_allowance_list' => $person->in_allowance_list,
            'source' => $person->source->label(),
            'other_names' => $withOtherNames ? ($person->other_names ?? []) : [],
        ], $people);
    }
}
