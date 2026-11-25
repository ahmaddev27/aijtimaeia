<?php

namespace App\Repositories\Eloquent;

use App\Enums\CaseStudyStatus;
use App\Models\CaseStudy;
use App\Models\User;
use App\Repositories\Contracts\PendingCaseStudyRepository;
use App\Services\CaseStudies\PendingQueueFilters;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Collection;

class EloquentPendingCaseStudyRepository implements PendingCaseStudyRepository
{
    /** Without this hint MySQL may pick a filter's index (governorate, creator) and sort the queue in memory. */
    public const ORDER_INDEX = 'idx_case_studies_status_created';

    private const COLUMNS = [
        'id', 'outgoing_number', 'outgoing_year', 'person_snapshot', 'governorate_id',
        'amount', 'currency', 'created_by', 'created_at',
    ];

    public function count(PendingQueueFilters $filters): int
    {
        return $this->filtered($filters)->count();
    }

    public function pageIds(PendingQueueFilters $filters, int $offset, int $limit): array
    {
        return $this->idsQuery($filters, $offset, $limit)
            ->pluck('id')
            ->map(fn (mixed $id): int => (int) $id)
            ->all();
    }

    /**
     * The ids statement itself, public so the EXPLAIN test reads the plan of the real query.
     *
     * @return Builder<CaseStudy>
     */
    public function idsQuery(PendingQueueFilters $filters, int $offset, int $limit): Builder
    {
        return $this->ordered($this->filtered($filters)->select('id'))->offset($offset)->limit($limit);
    }

    public function findInOrder(array $ids): Collection
    {
        if ($ids === []) {
            return new Collection;
        }

        $byId = $this->withCreator(CaseStudy::query()->select(self::COLUMNS))->whereIn('id', $ids)->get()->keyBy('id');

        return (new Collection($ids))->map(fn (int $id): ?CaseStudy => $byId->get($id))->filter()->values();
    }

    public function batchAfter(PendingQueueFilters $filters, ?array $after, int $limit): Collection
    {
        return $this->batchQuery($filters, $after, $limit)->get();
    }

    /**
     * The batch statement, public for the EXPLAIN test.
     *
     * @param  array{0: string, 1: int}|null  $after
     * @return Builder<CaseStudy>
     */
    public function batchQuery(PendingQueueFilters $filters, ?array $after, int $limit): Builder
    {
        $query = $this->withCreator($this->filtered($filters)->select(self::COLUMNS));

        $after === null || $query->where(fn (Builder $position) => $position
            ->where('created_at', '>', $after[0])
            ->orWhere(fn (Builder $tie) => $tie->where('created_at', $after[0])->where('id', '>', $after[1])));

        return $this->ordered($query)->limit($limit);
    }

    public function creatorOptions(): array
    {
        return User::query()->select(['id', 'name'])->orderBy('name')->get()
            ->map(fn (User $user): array => ['id' => (int) $user->id, 'name' => (string) $user->name])
            ->all();
    }

    /**
     * Live pending studies matching the filters; every condition is on an indexed column or the soft-delete mark.
     *
     * @return Builder<CaseStudy>
     */
    private function filtered(PendingQueueFilters $filters): Builder
    {
        $from = $filters->createdFrom();
        $before = $filters->createdBefore();

        return CaseStudy::query()
            ->where('status', CaseStudyStatus::Pending->value)
            ->when($filters->governorateId, fn (Builder $query, int $id) => $query->where('governorate_id', $id))
            ->when($filters->currency, fn (Builder $query, $currency) => $query->where('currency', $currency->value))
            ->when($filters->createdBy, fn (Builder $query, int $id) => $query->where('created_by', $id))
            ->when($from, fn (Builder $query, $at) => $query->where('created_at', '>=', $at->format('Y-m-d H:i:s')))
            ->when($before, fn (Builder $query, $at) => $query->where('created_at', '<', $at->format('Y-m-d H:i:s')));
    }

    /**
     * @param  Builder<CaseStudy>  $query
     * @return Builder<CaseStudy>
     */
    private function ordered(Builder $query): Builder
    {
        $query->getQuery()->forceIndex(self::ORDER_INDEX);

        return $query->orderBy('created_at')->orderBy('id');
    }

    /**
     * @param  Builder<CaseStudy>  $query
     * @return Builder<CaseStudy>
     */
    private function withCreator(Builder $query): Builder
    {
        return $query->with(['creator' => fn (BelongsTo $creator) => $creator->select(['id', 'name'])->withTrashed()]);
    }
}
