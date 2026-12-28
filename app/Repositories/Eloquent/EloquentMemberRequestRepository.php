<?php

namespace App\Repositories\Eloquent;

use App\Enums\MemberRequestSource;
use App\Enums\MemberRequestStatus;
use App\Models\MemberRequest;
use App\Repositories\Contracts\MemberRequestRepository;
use App\Services\Governorate\MemberRequestFilters;
use App\Services\Search\NameSearchTerms;
use App\Support\ArabicNormalizer;
use App\Support\BusinessTime;
use Carbon\CarbonInterface;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Query\Expression;

class EloquentMemberRequestRepository implements MemberRequestRepository
{
    public function existsForPerson(int $personId): bool
    {
        return MemberRequest::query()
            ->where('person_id', $personId)
            ->where('source', MemberRequestSource::Link->value)
            ->exists();
    }

    public function personIdsWithOpenRequest(array $personIds): array
    {
        return MemberRequest::query()
            ->whereIn('person_id', $personIds)
            ->where(fn (Builder $query) => $query
                ->where('status', MemberRequestStatus::Pending->value)
                ->orWhere(fn (Builder $approved) => $approved->where('status', MemberRequestStatus::Approved->value)->whereNull('letter_id')))
            ->pluck('person_id')
            ->map(fn (mixed $id): int => (int) $id)
            ->unique()
            ->values()
            ->all();
    }

    public function insertAdded(array $rows): void
    {
        $now = now();

        foreach (array_chunk($rows, 1000) as $chunk) {
            MemberRequest::query()->insert(array_map(fn (array $row): array => [
                ...$row,
                'search_name' => ArabicNormalizer::forSearch((string) $row['full_name']),
                'created_at' => $now,
                'updated_at' => $now,
            ], $chunk));
        }
    }

    public function create(array $attributes): MemberRequest
    {
        return MemberRequest::query()->create($attributes);
    }

    public function paginateForGovernorate(int $governorateId, MemberRequestFilters $filters, int $perPage): LengthAwarePaginator
    {
        return MemberRequest::query()
            ->select(['id', 'governorate_id', 'full_name', 'phone_primary', 'family_size', 'status', 'source', 'letter_id', 'created_at'])
            ->where('governorate_id', $governorateId)
            ->when($filters->status !== null, fn (Builder $query) => $query->where('status', $filters->status?->value))
            ->when($filters->source !== null, fn (Builder $query) => $query->where('source', $filters->source?->value))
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
            ->with('person:id,national_id,national_id_raw,region_id')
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

        return $locked->load('person:id,national_id,national_id_raw,region_id');
    }

    public function assignToLetter(array $ids, int $letterId): int
    {
        return MemberRequest::query()->whereKey($ids)->update(['letter_id' => $letterId]);
    }

    public function linkStudies(array $studyByRequest, CarbonInterface $processedAt): int
    {
        $cases = '';
        foreach ($studyByRequest as $requestId => $studyId) {
            $cases .= ' WHEN '.(int) $requestId.' THEN '.(int) $studyId;
        }

        // Only integers built from our own ids are written into the statement, never request input.
        return MemberRequest::query()
            ->whereKey(array_keys($studyByRequest))
            ->whereNull('case_study_id')
            ->toBase()
            ->update([
                'case_study_id' => new Expression('CASE id'.$cases.' END'),
                'processed_at' => $processedAt,
                'updated_at' => $processedAt,
            ]);
    }

    public function update(MemberRequest $request, array $attributes): MemberRequest
    {
        $request->fill($attributes)->save();

        return $request;
    }

    public function progressOfLetter(int $letterId): Collection
    {
        return MemberRequest::query()->select(['id', 'letter_id', 'processed_at', 'case_study_id'])->where('letter_id', $letterId)->get();
    }

    public function findInLetter(int $id, int $letterId): ?MemberRequest
    {
        return MemberRequest::query()->with('person:id,national_id,national_id_raw,region_id')->where('letter_id', $letterId)->find($id);
    }
}
