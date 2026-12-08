<?php

namespace App\Repositories\Eloquent;

use App\Models\User;
use App\Repositories\Contracts\AuditLogRepository;
use App\Services\Audit\AuditFilters;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Pagination\Paginator;
use Illuminate\Support\LazyCollection;
use Spatie\Activitylog\Models\Activity;

class EloquentAuditLogRepository implements AuditLogRepository
{
    public function paginate(AuditFilters $filters, int $perPage): Paginator
    {
        return $this->filtered($filters)
            ->with('causer:id,name,username')
            ->orderByDesc('id')
            ->simplePaginate($perPage)
            ->withQueryString();
    }

    public function stream(AuditFilters $filters, int $chunk = 1000): LazyCollection
    {
        return $this->filtered($filters)
            ->with('causer:id,name,username')
            ->lazyByIdDesc($chunk);
    }

    public function causerOptions(): array
    {
        return User::query()
            ->select(['id', 'name'])
            ->orderBy('name')
            ->get()
            ->map(fn (User $user): array => ['id' => $user->id, 'name' => $user->name])
            ->all();
    }

    public function count(): int
    {
        return Activity::query()->count();
    }

    public function lastId(): int
    {
        return (int) Activity::query()->max('id');
    }

    public function deleteChunk(int $upToId, int $limit): int
    {
        return Activity::query()->where('id', '<=', $upToId)->orderBy('id')->limit($limit)->delete();
    }

    /**
     * @return Builder<Activity>
     */
    private function filtered(AuditFilters $filters): Builder
    {
        return Activity::query()
            ->whereBetween('created_at', [$filters->from, $filters->to])
            ->when($filters->logName, fn (Builder $q) => $q->where('log_name', $filters->logName->value))
            ->when($filters->event, fn (Builder $q) => $q->where('event', $filters->event->value))
            ->when($filters->causerId, fn (Builder $q) => $q->where('causer_id', $filters->causerId))
            ->when($filters->subjectType, fn (Builder $q) => $q->where('subject_type', $filters->subjectType->modelClass()));
    }
}
