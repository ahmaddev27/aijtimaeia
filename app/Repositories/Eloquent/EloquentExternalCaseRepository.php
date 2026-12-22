<?php

namespace App\Repositories\Eloquent;

use App\Enums\ExternalCaseStatus;
use App\Enums\Permission;
use App\Models\ExternalCase;
use App\Models\User;
use App\Repositories\Contracts\ExternalCaseRepository;
use App\Support\GovernorateAccess;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;

class EloquentExternalCaseRepository implements ExternalCaseRepository
{
    private const COLUMNS = [
        'id', 'external_person_id', 'governorate_id', 'outgoing_number', 'outgoing_year', 'letter_date',
        'person_snapshot', 'signatory_name', 'family_size', 'housing_type', 'housing_condition', 'rent_amount',
        'rent_currency', 'case_description', 'amount', 'currency', 'status', 'reviewed_at', 'reviewed_by',
        'review_note', 'batch_id', 'disbursed_at', 'disbursed_by', 'budget_fund_id', 'budget_governorate_id', 'rejected_at', 'rejected_by', 'rejection_reason',
        'created_by', 'updated_by', 'created_at', 'updated_at', 'deleted_at',
    ];

    public function visibleTo(User $user): Builder
    {
        $query = ExternalCase::query();

        if (GovernorateAccess::seesAll($user, Permission::ExternalCasesAllGovernorates)) {
            return $query;
        }

        // No governorate means no rows, never every row.
        return $user->governorate_id === null
            ? $query->whereRaw('1 = 0')
            : $query->where('governorate_id', $user->governorate_id);
    }

    public function find(int $id): ?ExternalCase
    {
        return ExternalCase::query()->select(self::COLUMNS)->find($id);
    }

    public function findForDisbursement(int $id): ?ExternalCase
    {
        return $this->withCardRelations(ExternalCase::query())->select(self::COLUMNS)->find($id);
    }

    public function findVisibleByOutgoingNumber(User $user, int $number, int $year): ?ExternalCase
    {
        return $this->withCardRelations($this->visibleTo($user))
            ->select(self::COLUMNS)
            ->where('outgoing_number', $number)
            ->where('outgoing_year', $year)
            ->first();
    }

    public function lockById(int $id): ?ExternalCase
    {
        return ExternalCase::query()->select(self::COLUMNS)->lockForUpdate()->find($id);
    }

    public function ofPerson(int $personId, ?int $exceptId, int $limit, ?User $visibleTo = null): Collection
    {
        $query = $visibleTo === null ? ExternalCase::query() : $this->visibleTo($visibleTo);

        return $query
            ->select(['id', 'external_person_id', 'outgoing_number', 'outgoing_year', 'letter_date', 'person_snapshot', 'amount', 'currency', 'status'])
            ->where('external_person_id', $personId)
            ->when($exceptId !== null, fn (Builder $q) => $q->where('id', '!=', $exceptId))
            ->orderByDesc('letter_date')
            ->orderByDesc('id')
            ->limit($limit)
            ->get();
    }

    public function approvedUnbatched(int $governorateId, int $perPage): LengthAwarePaginator
    {
        return ExternalCase::query()
            ->select(['id', 'external_person_id', 'governorate_id', 'outgoing_number', 'outgoing_year', 'letter_date', 'family_size', 'amount', 'currency', 'created_at'])
            ->where('governorate_id', $governorateId)
            ->where('status', ExternalCaseStatus::GovernorateApproved->value)
            ->whereNull('batch_id')
            ->orderBy('created_at')
            ->orderBy('id')
            ->paginate($perPage)
            ->withQueryString();
    }

    public function lockApprovedUnbatched(array $ids, int $governorateId): Collection
    {
        return ExternalCase::query()
            ->select(['id', 'external_person_id', 'governorate_id', 'status', 'batch_id'])
            ->whereIn('id', $ids)
            ->where('governorate_id', $governorateId)
            ->where('status', ExternalCaseStatus::GovernorateApproved->value)
            ->whereNull('batch_id')
            ->orderBy('id')
            ->lockForUpdate()
            ->get();
    }

    public function assignToBatch(array $ids, int $batchId, int $userId): int
    {
        return ExternalCase::query()->whereIn('id', $ids)->update([
            'status' => ExternalCaseStatus::InBatch->value,
            'batch_id' => $batchId,
            'updated_by' => $userId,
            'updated_at' => now(),
        ]);
    }

    public function ofBatch(int $batchId): Collection
    {
        return ExternalCase::query()
            ->select(['id', 'external_person_id', 'governorate_id', 'outgoing_number', 'outgoing_year', 'person_snapshot', 'family_size', 'amount', 'currency', 'status', 'batch_id'])
            ->where('batch_id', $batchId)
            ->orderBy('id')
            ->get();
    }

    public function totalsForBatches(array $batchIds): array
    {
        if ($batchIds === []) {
            return [];
        }

        return ExternalCase::query()
            ->selectRaw('batch_id, currency, COUNT(*) AS cases, SUM(amount) AS total')
            ->whereIn('batch_id', $batchIds)
            ->groupBy('batch_id', 'currency')
            ->orderBy('batch_id')
            ->orderBy('currency')
            ->get()
            ->map(fn (ExternalCase $row): array => [
                'batch_id' => (int) $row->getAttribute('batch_id'),
                'currency' => $row->getRawOriginal('currency'),
                'cases' => (int) $row->getAttribute('cases'),
                'total' => $row->getAttribute('total') === null ? null : (string) $row->getAttribute('total'),
            ])
            ->all();
    }

    public function existsForPerson(int $personId): bool
    {
        return ExternalCase::query()->where('external_person_id', $personId)->exists();
    }

    public function batchHasCases(int $batchId): bool
    {
        return ExternalCase::query()->where('batch_id', $batchId)->exists();
    }

    public function delete(ExternalCase $case): void
    {
        $case->delete();
    }

    public function create(array $attributes): ExternalCase
    {
        return ExternalCase::query()->create($attributes);
    }

    public function update(ExternalCase $case, array $attributes): ExternalCase
    {
        $case->fill($attributes)->save();

        return $case;
    }

    /**
     * @param  Builder<ExternalCase>  $query
     * @return Builder<ExternalCase>
     */
    private function withCardRelations(Builder $query): Builder
    {
        return $query->with(['batch:id,batch_number,batch_year', 'creator:id,name', 'disburser:id,name', 'rejecter:id,name']);
    }
}
