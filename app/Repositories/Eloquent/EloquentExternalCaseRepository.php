<?php

namespace App\Repositories\Eloquent;

use App\Enums\Permission;
use App\Models\ExternalCase;
use App\Models\User;
use App\Repositories\Contracts\ExternalCaseRepository;
use App\Support\GovernorateAccess;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;

class EloquentExternalCaseRepository implements ExternalCaseRepository
{
    private const COLUMNS = [
        'id', 'external_person_id', 'governorate_id', 'outgoing_number', 'outgoing_year', 'letter_date',
        'person_snapshot', 'signatory_name', 'family_size', 'housing_type', 'housing_condition', 'rent_amount',
        'rent_currency', 'case_description', 'amount', 'currency', 'status', 'reviewed_at', 'reviewed_by',
        'review_note', 'batch_id', 'disbursed_at', 'disbursed_by', 'rejected_at', 'rejected_by', 'rejection_reason',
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
}
