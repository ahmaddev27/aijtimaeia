<?php

namespace App\Services\CaseStudies;

use App\Models\Person;
use App\Repositories\Contracts\PersonSearchRepository;
use App\Services\Search\CloseNameQuery;
use App\Support\ArabicNormalizer;

/**
 * The registry names close to a name typed by hand on the create form, so a person who is already stored under one
 * letter of difference is not added twice. It only informs; nothing here blocks a save, and nothing is logged.
 */
class CloseNameService
{
    private const CANDIDATE_LIMIT = 200;

    public function __construct(
        private readonly PersonSearchRepository $persons,
        private readonly CloseNameQuery $query,
        private readonly CloseNameRankingRules $ranking,
    ) {}

    /** @return list<array<string, mixed>> */
    public function find(string $name): array
    {
        $typed = ArabicNormalizer::forSearch($name);

        if (! $this->ranking->searchable($typed)) {
            return [];
        }

        return array_map(
            fn (array $match): array => $this->row($match['person'], $match['same']),
            $this->ranking->closest($typed, $this->candidates($typed)),
        );
    }

    /** @return list<Person> at most CANDIDATE_LIMIT, those of the stricter expressions first */
    private function candidates(string $typed): array
    {
        $found = [];
        foreach ($this->query->tiers($typed) as $expression) {
            foreach ($this->persons->closeNameCandidates($expression, $typed, self::CANDIDATE_LIMIT) as $person) {
                $found[$person->getKey()] ??= $person;
            }

            if (count($found) >= self::CANDIDATE_LIMIT) {
                break;
            }
        }

        return array_slice(array_values($found), 0, self::CANDIDATE_LIMIT);
    }

    /** @return array<string, mixed> the ID and phone as the lookup by ID shows them to the same user */
    private function row(Person $person, bool $same): array
    {
        return [
            'id' => $person->getKey(),
            'full_name' => $person->full_name,
            'national_id' => $person->national_id ?? $person->national_id_raw,
            'phone_primary' => $person->phone_primary,
            'governorate_id' => $person->governorate_id,
            'relation' => $same ? 'same' : 'close',
            'relation_label' => __('case_study_create.close_names.'.($same ? 'same' : 'close')),
        ];
    }
}
