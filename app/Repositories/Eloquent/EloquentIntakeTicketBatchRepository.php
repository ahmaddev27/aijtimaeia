<?php

namespace App\Repositories\Eloquent;

use App\Models\IntakeTicketBatch;
use App\Models\User;
use App\Repositories\Contracts\IntakeTicketBatchRepository;

class EloquentIntakeTicketBatchRepository implements IntakeTicketBatchRepository
{
    public function create(int $governorateId, string $period, int $count, int $createdBy): IntakeTicketBatch
    {
        return IntakeTicketBatch::query()->create([
            'governorate_id' => $governorateId, 'period' => $period, 'ticket_count' => $count, 'created_by' => $createdBy,
        ]);
    }

    public function recent(string $period, array $governorateIds, int $limit): array
    {
        if ($governorateIds === []) {
            return [];
        }

        $batches = IntakeTicketBatch::query()
            ->select(['id', 'governorate_id', 'ticket_count', 'created_by', 'created_at'])
            ->where('period', $period)
            ->whereIn('governorate_id', $governorateIds)
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->limit($limit)
            ->get();

        return array_values($batches->map(fn (IntakeTicketBatch $batch): array => [
            'id' => $batch->id,
            'governorate_id' => $batch->governorate_id,
            'ticket_count' => $batch->ticket_count,
            'created_by' => $batch->created_by,
            'created_at' => $batch->created_at,
        ])->all());
    }

    public function find(int $id): ?IntakeTicketBatch
    {
        return IntakeTicketBatch::query()->find($id, ['id', 'ticket_count', 'created_by', 'created_at']);
    }

    public function creatorNames(array $userIds): array
    {
        if ($userIds === []) {
            return [];
        }

        return User::query()->whereIn('id', $userIds)->pluck('name', 'id')->map(fn (mixed $name): string => (string) $name)->all();
    }
}
