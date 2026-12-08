<?php

namespace App\Repositories\Eloquent;

use App\Enums\MemberRequestStatus;
use App\Models\MemberRequest;
use App\Repositories\Contracts\MemberRequestRepository;
use App\Services\Governorate\MemberRequestFilters;
use App\Services\Search\NameSearchTerms;
use App\Support\BusinessTime;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;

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
            ->select(['id', 'governorate_id', 'full_name', 'phone_primary', 'family_size', 'status', 'letter_id', 'created_at'])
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

    public function lockForGovernorate(int $id, int $governorateId): ?MemberRequest
    {
        return MemberRequest::query()->where('governorate_id', $governorateId)->whereKey($id)->lockForUpdate()->first();
    }

    public function approvedUnsent(int $governorateId, ?string $search, int $perPage): LengthAwarePaginator
    {
        return MemberRequest::query()
            ->select(['id', 'governorate_id', 'full_name', 'phone_primary', 'family_size', 'created_at'])
            ->where('governorate_id', $governorateId)
            ->where('status', MemberRequestStatus::Approved->value)
            ->whereNull('letter_id')
            ->when($search !== null, fn (Builder $query) => NameSearchTerms::narrow($query, (string) $search))
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->paginate($perPage)
            ->withQueryString();
    }

    public function lockApprovedUnsent(array $ids, int $governorateId): Collection
    {
        $locked = MemberRequest::query()
            ->whereKey($ids)
            ->where('governorate_id', $governorateId)
            ->where('status', MemberRequestStatus::Approved->value)
            ->whereNull('letter_id')
            ->orderBy('created_at')
            ->orderBy('id')
            ->lockForUpdate()
            ->get();

        return $locked->load('person:id,national_id,region_id');
    }

    public function assignToLetter(array $ids, int $letterId): int
    {
        return MemberRequest::query()->whereKey($ids)->update(['letter_id' => $letterId]);
    }

    public function update(MemberRequest $request, array $attributes): MemberRequest
    {
        $request->fill($attributes)->save();

        return $request;
    }

    public function progressOfLetter(int $letterId): Collection
    {
        return MemberRequest::query()->select(['id', 'letter_id', 'processed_at'])->where('letter_id', $letterId)->get();
    }

    public function findInLetter(int $id, int $letterId): ?MemberRequest
    {
        return MemberRequest::query()->with('person:id,national_id,region_id')->where('letter_id', $letterId)->find($id);
    }
}
