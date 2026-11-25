<?php

namespace App\Repositories\Eloquent;

use App\Models\CaseStudy;
use App\Repositories\Contracts\DisbursementRepository;
use Illuminate\Database\Eloquent\Builder;

class EloquentDisbursementRepository implements DisbursementRepository
{
    private const CARD_COLUMNS = [
        'id', 'person_id', 'outgoing_number', 'outgoing_year', 'letter_date', 'person_snapshot', 'governorate_id',
        'task_title', 'family_size', 'case_description', 'amount', 'currency', 'status', 'disbursed_at', 'disbursed_by',
        'rejected_at', 'rejected_by', 'rejection_reason', 'created_by', 'created_at',
    ];

    private const TRANSITION_COLUMNS = [
        'id', 'outgoing_number', 'outgoing_year', 'status', 'disbursed_at', 'disbursed_by',
        'rejected_at', 'rejected_by', 'rejection_reason',
    ];

    public function findByOutgoingNumber(int $number, int $year): ?CaseStudy
    {
        return $this->cardQuery()->where('outgoing_number', $number)->where('outgoing_year', $year)->first();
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
