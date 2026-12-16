<?php

namespace App\Repositories\Eloquent;

use App\Enums\SearchType;
use App\Models\CaseStudy;
use App\Models\Person;
use App\Models\User;
use App\Repositories\Contracts\CaseStudyListRepository;
use App\Repositories\Contracts\PersonSearchRepository;
use App\Services\CaseStudies\CaseStudyListFilters;
use App\Services\Search\SearchQuery;
use App\Support\DateBasisFilter;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\LazyCollection;
use InvalidArgumentException;

class EloquentCaseStudyListRepository implements CaseStudyListRepository
{
    /** The columns of a list row: everything but the frozen snapshot and the free text. */
    private const COLUMNS = [
        'id', 'person_id', 'outgoing_number', 'outgoing_year', 'letter_date', 'governorate_id',
        'amount', 'currency', 'status', 'created_by', 'created_at', 'sender_name', 'task_title',
        'disbursed_at', 'rejected_at',
    ];

    /** The columns the sheets of studies read from a person: contacts and the organisational ids, nothing else. */
    public const CONTACT_COLUMNS = [
        'id', 'full_name', 'national_id', 'national_id_raw', 'phone_primary', 'phone_secondary',
        'governorate_id', 'sector_id', 'region_id', 'org_task_id',
    ];

    public function __construct(private readonly PersonSearchRepository $persons) {}

    public function paginate(CaseStudyListFilters $filters, string $sort, string $direction, int $perPage): LengthAwarePaginator
    {
        return $this->query($filters, $sort, $direction)->paginate($perPage)->withQueryString();
    }

    public function stream(CaseStudyListFilters $filters, int $chunk = 1000): LazyCollection
    {
        return $this->matching($filters)->select(self::COLUMNS)->lazyByIdDesc($chunk);
    }

    public function ofPerson(int $personId, int $limit): array
    {
        return CaseStudy::query()
            ->select(self::COLUMNS)
            ->where('person_id', $personId)
            ->orderByDesc('letter_date')
            ->orderByDesc('id')
            ->limit($limit)
            ->get()
            ->all();
    }

    public function creatorNames(array $ids): array
    {
        return $ids === [] ? [] : User::query()->whereIn('id', $ids)->pluck('name', 'id')->all();
    }

    public function personNames(array $ids): array
    {
        return $ids === [] ? [] : Person::withTrashed()->whereIn('id', $ids)->pluck('full_name', 'id')->all();
    }

    public function personContacts(array $ids): array
    {
        return $ids === [] ? [] : Person::withTrashed()
            ->select(self::CONTACT_COLUMNS)
            ->whereIn('id', $ids)
            ->get()
            ->keyBy('id')
            ->all();
    }

    public function creatorOptions(): array
    {
        return User::query()->select(['id', 'name'])->orderBy('name')->get()
            ->map(fn (User $user): array => ['id' => $user->id, 'name' => $user->name])
            ->all();
    }

    /**
     * The list query itself, public so the EXPLAIN tests run exactly what the screen runs.
     *
     * @return Builder<CaseStudy>
     */
    public function query(CaseStudyListFilters $filters, string $sort, string $direction): Builder
    {
        if (! in_array($sort, self::SORTS, true)) {
            throw new InvalidArgumentException('Sort column not allowed: '.$sort);
        }

        $direction = strtolower($direction) === 'asc' ? 'asc' : 'desc';
        $query = $this->matching($filters)->select(self::COLUMNS)->orderBy($sort, $direction);

        return $sort === 'id' ? $query : $query->orderBy('id', $direction);
    }

    /**
     * The filters alone, which is also what the page count runs: public so the EXPLAIN tests can check it.
     *
     * @return Builder<CaseStudy>
     */
    public function matching(CaseStudyListFilters $filters): Builder
    {
        $query = CaseStudy::query()
            ->when($filters->status, fn (Builder $q) => $q->where('status', $filters->status->value))
            ->when($filters->governorateId, fn (Builder $q) => $q->where('governorate_id', $filters->governorateId))
            ->when($filters->creatorId, fn (Builder $q) => $q->where('created_by', $filters->creatorId))
            ->when($filters->senderType, fn (Builder $q) => $q->where('sender_type', $filters->senderType->value))
            ->when($filters->senderCommitteeId, fn (Builder $q) => $q->where('sender_committee_id', $filters->senderCommitteeId))
            ->when($filters->currency, fn (Builder $q) => $q->where('currency', $filters->currency->value))
            ->when($filters->importId, fn (Builder $q) => $q->where('import_id', $filters->importId))
            ->when($filters->hasOutgoingNumber(), fn (Builder $q) => $q
                ->where('outgoing_number', $filters->outgoingNumber)
                ->where('outgoing_year', $filters->effectiveYear()))
            ->when($filters->person(), fn (Builder $q, SearchQuery $person) => $this->narrowToPerson($q, $person));

        return DateBasisFilter::apply($query, $filters->dateBasis, $filters->dateFrom?->toDateString(), $filters->dateTo?->toDateString());
    }

    /**
     * The persons search decides who matches, so the name rules live in one place; the study side is then read by
     * `idx_case_studies_person_status`. A person deleted later still shows by name in the list, so it is found too.
     *
     * @param  Builder<CaseStudy>  $query
     */
    private function narrowToPerson(Builder $query, SearchQuery $person): void
    {
        in_array($person->type, [SearchType::Name, SearchType::NationalId, SearchType::IdPrefix], true)
            ? $query->whereIn('person_id', $this->persons->personIdsQuery($person, withTrashed: true))
            : $query->whereRaw('1 = 0');
    }
}
