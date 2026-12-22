<?php

namespace App\Repositories\Eloquent;

use App\Enums\Permission;
use App\Models\ExternalCaseBatch;
use App\Models\User;
use App\Repositories\Contracts\ExternalCaseBatchRepository;
use App\Services\ExternalCases\ExternalCaseBatchFilters;
use App\Support\GovernorateAccess;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;

class EloquentExternalCaseBatchRepository implements ExternalCaseBatchRepository
{
    private const COLUMNS = ['id', 'batch_number', 'batch_year', 'governorate_id', 'created_by', 'created_at', 'updated_at'];

    public function visibleTo(User $user): Builder
    {
        $query = ExternalCaseBatch::query();

        if (GovernorateAccess::seesAll($user, Permission::ExternalCasesAllGovernorates)) {
            return $query;
        }

        // No governorate means no rows, never every row.
        return $user->governorate_id === null
            ? $query->whereRaw('1 = 0')
            : $query->where('governorate_id', $user->governorate_id);
    }

    public function find(int $id): ?ExternalCaseBatch
    {
        return ExternalCaseBatch::query()->select(self::COLUMNS)->find($id);
    }

    public function lockById(int $id): ?ExternalCaseBatch
    {
        return ExternalCaseBatch::query()->select(self::COLUMNS)->lockForUpdate()->find($id);
    }

    public function delete(ExternalCaseBatch $batch): void
    {
        $batch->delete();
    }

    public function query(ExternalCaseBatchFilters $filters, User $user): Builder
    {
        return $this->visibleTo($user)
            ->select(self::COLUMNS)
            ->when($filters->governorateId, fn (Builder $q) => $q->where('governorate_id', $filters->governorateId))
            ->when($filters->batchNumber !== null, fn (Builder $q) => $q
                ->where('batch_number', $filters->batchNumber)
                ->where('batch_year', $filters->effectiveYear()))
            ->when($filters->batchNumber === null && $filters->batchYear !== null, fn (Builder $q) => $q->where('batch_year', $filters->batchYear))
            ->orderByDesc('id');
    }

    public function paginate(ExternalCaseBatchFilters $filters, User $user, int $perPage): LengthAwarePaginator
    {
        return $this->query($filters, $user)->paginate($perPage)->withQueryString();
    }

    public function create(array $attributes): ExternalCaseBatch
    {
        return ExternalCaseBatch::query()->create($attributes);
    }
}
