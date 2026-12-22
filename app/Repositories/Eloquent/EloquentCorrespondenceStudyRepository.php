<?php

namespace App\Repositories\Eloquent;

use App\Enums\CaseStudyStatus;
use App\Enums\Currency;
use App\Enums\SearchType;
use App\Models\CaseStudy;
use App\Repositories\Contracts\CorrespondenceStudyRepository;
use App\Repositories\Contracts\PersonSearchRepository;
use App\Services\Search\SearchQuery;
use App\Support\CurrentLetter;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class EloquentCorrespondenceStudyRepository implements CorrespondenceStudyRepository
{
    private const COLUMNS = [
        'id', 'person_id', 'outgoing_number', 'outgoing_year', 'letter_date', 'person_snapshot', 'governorate_id', 'amount', 'currency', 'status',
    ];

    /** The letter reads the description for its reason; the page of candidates does not need that long text. */
    private const LOCKED_COLUMNS = [...self::COLUMNS, 'case_description'];

    /** The searches that point at persons; any other input (too short, a bad number) matches nothing. */
    private const PERSON_SEARCHES = [SearchType::Name, SearchType::NationalId, SearchType::IdPrefix, SearchType::PhoneFull, SearchType::PhonePrefix];

    public function __construct(private readonly PersonSearchRepository $persons) {}

    public function eligiblePage(?int $governorateId, Currency $currency, SearchQuery $person, int $perPage): LengthAwarePaginator
    {
        return $this->pageQuery($governorateId, $currency, $person)->paginate($perPage)->withQueryString();
    }

    /**
     * The page statement, public so the EXPLAIN test reads the plan of the real query.
     *
     * @return Builder<CaseStudy>
     */
    public function pageQuery(?int $governorateId, Currency $currency, SearchQuery $person): Builder
    {
        $query = $this->eligible(CaseStudy::query()->select(self::COLUMNS))
            ->when($governorateId !== null, fn (Builder $studies) => $studies->where('governorate_id', $governorateId))
            ->where('currency', $currency->value)
            ->whereNotExists(fn (QueryBuilder $letters) => $this->currentLetterOf($letters));

        $this->narrowToPersons($query, $person);

        return $query->orderByDesc('letter_date')->orderByDesc('id');
    }

    public function lockEligible(array $ids): Collection
    {
        return $this->eligible(CaseStudy::query()->select(self::LOCKED_COLUMNS))
            ->whereIn('id', $ids)
            ->orderBy('id')
            ->lockForUpdate()
            ->get();
    }

    /** A study that already has its current letter is not offered again: one letter per study. */
    private function currentLetterOf(QueryBuilder $letters): void
    {
        $letters->select(DB::raw('1'))
            ->from('correspondence_case_studies as pivot')
            ->join('correspondences as letter', 'letter.id', '=', 'pivot.correspondence_id')
            ->whereColumn('pivot.case_study_id', 'case_studies.id');

        CurrentLetter::constrain($letters, 'case_studies');
    }

    /**
     * @param  Builder<CaseStudy>  $query
     * @return Builder<CaseStudy>
     */
    private function eligible(Builder $query): Builder
    {
        return $query->whereNotNull('amount')->where('status', CaseStudyStatus::Disbursed->value);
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
