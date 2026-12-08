<?php

namespace App\Repositories\Eloquent;

use App\Enums\LetterStatus;
use App\Models\GovernorateLetter;
use App\Repositories\Contracts\GovernorateLetterRepository;
use App\Services\Governorate\IncomingLetterFilters;
use App\Support\BusinessTime;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;

class EloquentGovernorateLetterRepository implements GovernorateLetterRepository
{
    /** Everything but the snapshot: lists never need the names. */
    private const LIST_COLUMNS = [
        'id', 'governorate_id', 'letter_number', 'letter_year', 'letter_date', 'governorate_name', 'account_name',
        'requests_count', 'opened_at', 'created_at',
    ];

    public function create(array $attributes): GovernorateLetter
    {
        return GovernorateLetter::query()->create($attributes);
    }

    public function paginateForGovernorate(int $governorateId, int $perPage): LengthAwarePaginator
    {
        return GovernorateLetter::query()
            ->select(self::LIST_COLUMNS)
            ->where('governorate_id', $governorateId)
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->paginate($perPage)
            ->withQueryString();
    }

    public function paginateAll(IncomingLetterFilters $filters, int $perPage): LengthAwarePaginator
    {
        return GovernorateLetter::query()
            ->select(self::LIST_COLUMNS)
            ->withCount(['requests as open_requests_count' => fn (Builder $query) => $query->whereNull('processed_at')])
            ->when($filters->governorateId !== null, fn (Builder $query) => $query->where('governorate_id', $filters->governorateId))
            ->when($filters->dateFrom !== null, fn (Builder $query) => $query->where('created_at', '>=', BusinessTime::startOfDayUtc((string) $filters->dateFrom)->format('Y-m-d H:i:s')))
            ->when($filters->dateTo !== null, fn (Builder $query) => $query->where('created_at', '<', BusinessTime::startOfNextDayUtc((string) $filters->dateTo)->format('Y-m-d H:i:s')))
            ->when($filters->status !== null, fn (Builder $query) => $this->whereStatus($query, $filters->status))
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->paginate($perPage)
            ->withQueryString();
    }

    public function findForGovernorate(int $id, int $governorateId): ?GovernorateLetter
    {
        return GovernorateLetter::query()->where('governorate_id', $governorateId)->find($id);
    }

    public function find(int $id): ?GovernorateLetter
    {
        return GovernorateLetter::query()->find($id);
    }

    public function findWithProgress(int $id): ?GovernorateLetter
    {
        return GovernorateLetter::query()
            ->withCount(['requests as open_requests_count' => fn (Builder $query) => $query->whereNull('processed_at')])
            ->find($id);
    }

    public function markOpened(int $id, int $userId): bool
    {
        return GovernorateLetter::query()->whereKey($id)->whereNull('opened_at')
            ->update(['opened_at' => now(), 'opened_by' => $userId]) === 1;
    }

    public function unopenedCount(): int
    {
        return GovernorateLetter::query()->whereNull('opened_at')->count();
    }

    /**
     * New: never opened. Otherwise processing while a request is still open, finished when none is.
     *
     * @param  Builder<GovernorateLetter>  $query
     */
    private function whereStatus(Builder $query, LetterStatus $status): void
    {
        match ($status) {
            LetterStatus::New => $query->whereNull('opened_at'),
            LetterStatus::Processing => $query->whereNotNull('opened_at')->whereHas('requests', fn (Builder $requests) => $requests->whereNull('processed_at')),
            LetterStatus::Finished => $query->whereNotNull('opened_at')->whereDoesntHave('requests', fn (Builder $requests) => $requests->whereNull('processed_at')),
        };
    }
}
