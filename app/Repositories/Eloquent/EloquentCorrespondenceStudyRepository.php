<?php

namespace App\Repositories\Eloquent;

use App\Enums\CaseStudyStatus;
use App\Enums\Currency;
use App\Enums\SearchType;
use App\Models\CaseStudy;
use App\Repositories\Contracts\CorrespondenceStudyRepository;
use App\Repositories\Contracts\PersonSearchRepository;
use App\Services\Search\SearchQuery;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

class EloquentCorrespondenceStudyRepository implements CorrespondenceStudyRepository
{
    private const COLUMNS = [
        'id', 'person_id', 'outgoing_number', 'outgoing_year', 'letter_date', 'person_snapshot', 'governorate_id', 'amount', 'currency', 'status',
    ];

    /** The searches that point at persons; any other input (too short, a bad number) matches nothing. */
    private const PERSON_SEARCHES = [SearchType::Name, SearchType::NationalId, SearchType::PhoneFull, SearchType::PhonePrefix];

    public function __construct(private readonly PersonSearchRepository $persons) {}

    public function eligiblePage(int $governorateId, Currency $currency, SearchQuery $person, int $perPage): LengthAwarePaginator
    {
        return $this->pageQuery($governorateId, $currency, $person)->paginate($perPage)->withQueryString();
    }

    /**
     * The page statement, public so the EXPLAIN test reads the plan of the real query.
     *
     * @return Builder<CaseStudy>
     */
    public function pageQuery(int $governorateId, Currency $currency, SearchQuery $person): Builder
    {
        $query = $this->eligible(CaseStudy::query()->select(self::COLUMNS))
            ->where('governorate_id', $governorateId)
            ->where('currency', $currency->value);

        $this->narrowToPersons($query, $person);

        return $query->orderByDesc('letter_date')->orderByDesc('id');
    }

    public function lockEligible(array $ids): Collection
    {
        return $this->eligible(CaseStudy::query()->select(self::COLUMNS))
            ->whereIn('id', $ids)
            ->orderBy('id')
            ->lockForUpdate()
            ->get();
    }

    /**
     * @param  Builder<CaseStudy>  $query
     * @return Builder<CaseStudy>
     */
    private function eligible(Builder $query): Builder
    {
        return $query->whereNotNull('amount')->whereIn('status', [CaseStudyStatus::Pending->value, CaseStudyStatus::Disbursed->value]);
    }

    /** @param  Builder<CaseStudy>  $query */
    private function narrowToPersons(Builder $query, SearchQuery $person): void
    {
        if ($person->type === SearchType::None) {
            return;
        }

        in_array($person->type, self::PERSON_SEARCHES, true)
            ? $query->whereIn('person_id', $this->persons->personIdsQuery($person))
            : $query->whereRaw('1 = 0');
    }
}
