<?php

namespace App\Repositories\Eloquent;

use App\Enums\CaseStudyStatus;
use App\Models\CaseStudy;
use App\Repositories\Contracts\DisbursementRepository;
use App\Repositories\Contracts\PersonSearchRepository;
use App\Services\Search\SearchQuery;
use Carbon\CarbonInterface;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

class EloquentDisbursementRepository implements DisbursementRepository
{
    private const CARD_COLUMNS = [
        'id', 'person_id', 'outgoing_number', 'outgoing_year', 'letter_date', 'person_snapshot', 'governorate_id',
        'task_title', 'family_size', 'case_description', 'amount', 'currency', 'status', 'disbursed_at', 'disbursed_by',
        'rejected_at', 'rejected_by', 'rejection_reason', 'created_by', 'created_at', 'proposed_amount', 'proposed_currency',
    ];

    private const TRANSITION_COLUMNS = [
        'id', 'outgoing_number', 'outgoing_year', 'status', 'amount', 'currency', 'disbursed_at', 'disbursed_by',
        'budget_fund_id', 'budget_governorate_id', 'rejected_at', 'rejected_by', 'rejection_reason',
        // What a letter made before a revert takes from the study when a new payment makes it current again.
        'person_id', 'person_snapshot', 'governorate_id', 'task_title', 'sender_name', 'case_description',
    ];

    private const RESULT_COLUMNS = [
        'id', 'person_id', 'outgoing_number', 'outgoing_year', 'letter_date', 'person_snapshot', 'amount', 'currency',
        'status', 'created_at',
    ];

    public function __construct(private readonly PersonSearchRepository $persons) {}

    public function findByOutgoingNumber(int $number, int $year): ?CaseStudy
    {
        return $this->cardQuery()->where('outgoing_number', $number)->where('outgoing_year', $year)->first();
    }

    public function searchByPerson(SearchQuery $person, int $page, int $perPage): LengthAwarePaginator
    {
        return CaseStudy::query()
            ->select(self::RESULT_COLUMNS)
            ->whereIn('person_id', $this->persons->personIdsQuery($person))
            ->orderByRaw("status = 'pending' desc")
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->paginate($perPage, page: $page);
    }

    public function pendingCount(): int
    {
        return CaseStudy::query()->where('status', CaseStudyStatus::Pending)->count();
    }

    public function disbursedBetween(CarbonInterface $from, CarbonInterface $to, int $limit): Collection
    {
        return CaseStudy::query()
            ->select(self::RESULT_COLUMNS)
            ->where('disbursed_at', '>=', $from)
            ->where('disbursed_at', '<', $to)
            ->orderByDesc('disbursed_at')
            ->limit($limit)
            ->get();
    }

    public function findForCard(int $id): ?CaseStudy
    {
        return $this->cardQuery()->whereKey($id)->first();
    }

    public function lockForTransition(int $id): ?CaseStudy
    {
        return CaseStudy::query()->select(self::TRANSITION_COLUMNS)->whereKey($id)->lockForUpdate()->first();
    }

    public function applyTransition(CaseStudy $study, array $attributes): void
    {
        $study->fill($attributes)->save();
    }

    /** @return Builder<CaseStudy> */
    private function cardQuery(): Builder
    {
        return CaseStudy::query()
            ->select(self::CARD_COLUMNS)
            ->with(['creator:id,name', 'disburser:id,name', 'rejecter:id,name']);
    }
}
