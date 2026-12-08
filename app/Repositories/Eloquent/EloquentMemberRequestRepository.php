<?php

namespace App\Repositories\Eloquent;

use App\Models\MemberRequest;
use App\Repositories\Contracts\MemberRequestRepository;
use App\Services\Governorate\MemberRequestFilters;
use App\Services\Search\NameSearchTerms;
use App\Support\BusinessTime;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;

class EloquentMemberRequestRepository implements MemberRequestRepository
{
    public function existsActiveForPerson(int $personId): bool
    {
        return MemberRequest::query()->where('active_person_id', $personId)->exists();
    }

    public function create(array $attributes): MemberRequest
    {
        return MemberRequest::query()->create($attributes);
    }

    public function paginateForGovernorate(int $governorateId, MemberRequestFilters $filters, int $perPage): LengthAwarePaginator
    {
        return MemberRequest::query()
            ->select(['id', 'governorate_id', 'full_name', 'phone_primary', 'family_size', 'status', 'created_at'])
            ->where('governorate_id', $governorateId)
            ->when($filters->status !== null, fn (Builder $query) => $query->where('status', $filters->status?->value))
            ->when($filters->dateFrom !== null, fn (Builder $query) => $query->where('created_at', '>=', BusinessTime::startOfDayUtc((string) $filters->dateFrom)->format('Y-m-d H:i:s')))
            ->when($filters->dateTo !== null, fn (Builder $query) => $query->where('created_at', '<', BusinessTime::startOfNextDayUtc((string) $filters->dateTo)->format('Y-m-d H:i:s')))
            ->when($filters->search !== null, fn (Builder $query) => NameSearchTerms::narrow($query, (string) $filters->search))
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->paginate($perPage)
            ->withQueryString();
    }

    public function findForGovernorate(int $id, int $governorateId): ?MemberRequest
    {
        return MemberRequest::query()
            ->with('person:id,national_id,region_id')
            ->where('governorate_id', $governorateId)
            ->find($id);
    }
}
