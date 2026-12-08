<?php

namespace App\Repositories\Eloquent;

use App\Enums\IntakeTicketDisplayStatus;
use App\Enums\IntakeTicketStatus;
use App\Models\IntakeTicket;
use App\Repositories\Contracts\IntakeTicketRepository;
use App\Services\Intake\IntakeTicketFilters;
use Carbon\CarbonInterface;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

class EloquentIntakeTicketRepository implements IntakeTicketRepository
{
    private const LIST_COLUMNS = [
        'id', 'governorate_id', 'period', 'expires_at', 'failed_attempts', 'note', 'status', 'used_at', 'revoked_at', 'created_at',
    ];

    private const INSERT_CHUNK = 1000;

    public function countGenerated(int $governorateId, string $period): int
    {
        return IntakeTicket::query()->where('governorate_id', $governorateId)->where('period', $period)->count();
    }

    public function takenActiveHashes(array $hashes): array
    {
        return IntakeTicket::query()->whereIn('active_code_hmac', $hashes)->pluck('active_code_hmac')->all();
    }

    public function insertMany(array $rows): void
    {
        foreach (array_chunk($rows, self::INSERT_CHUNK) as $chunk) {
            IntakeTicket::query()->insert($chunk);
        }
    }

    public function statsFor(string $period, CarbonInterface $now): array
    {
        return $this->countsBy(IntakeTicket::query()->where('period', $period), 'governorate_id', $now);
    }

    public function statsByBatch(array $batchIds, CarbonInterface $now): array
    {
        if ($batchIds === []) {
            return [];
        }

        return $this->countsBy(IntakeTicket::query()->whereIn('batch_id', $batchIds), 'batch_id', $now);
    }

    public function paginate(IntakeTicketFilters $filters, CarbonInterface $now, ?string $codeHash): LengthAwarePaginator
    {
        $query = IntakeTicket::query()->where('period', $filters->period->format('Y-m-d'));

        if ($filters->governorateId !== null) {
            $query->where('governorate_id', $filters->governorateId);
        }

        if ($filters->batchId !== null) {
            $query->where('batch_id', $filters->batchId);
        }

        if ($codeHash !== null) {
            $query->where('code_hmac', $codeHash);
        }

        $this->applyStatus($query, $filters->status, $now);

        return $query->orderByDesc('id')->paginate(IntakeTicketFilters::PER_PAGE, self::LIST_COLUMNS);
    }

    public function findById(int $id): ?IntakeTicket
    {
        return IntakeTicket::query()->find($id, ['id', 'status', 'expires_at', 'verified_person_id']);
    }

    public function lockById(int $id): IntakeTicket
    {
        return IntakeTicket::query()->whereKey($id)->lockForUpdate()->firstOrFail();
    }

    public function lockNothing(): void
    {
        IntakeTicket::query()->whereKey(0)->lockForUpdate()->first();
    }

    public function findByHash(string $hash): ?IntakeTicket
    {
        return IntakeTicket::query()->where('code_hmac', $hash)->first();
    }

    public function findActiveByHash(string $hash): ?IntakeTicket
    {
        return IntakeTicket::query()->where('active_code_hmac', $hash)->first();
    }

    public function releaseExpiredCodes(CarbonInterface $now, int $chunk): int
    {
        $released = 0;

        do {
            $count = DB::transaction(function () use ($now, $chunk): int {
                $ids = $this->expiredHeldIds($now, $chunk);

                return $ids === [] ? 0 : IntakeTicket::query()->whereKey($ids)->update(['active_code_hmac' => null]);
            });
            $released += $count;
        } while ($count > 0);

        return $released;
    }

    /** @return list<int> */
    private function expiredHeldIds(CarbonInterface $now, int $chunk): array
    {
        return IntakeTicket::query()
            ->where('expires_at', '<=', $now)
            ->whereNotNull('active_code_hmac')
            ->limit($chunk)
            ->pluck('id')
            ->map(fn (mixed $id): int => (int) $id)
            ->all();
    }

    public function save(IntakeTicket $ticket): void
    {
        $ticket->save();
    }

    public function revokeActive(int $governorateId, string $period, int $revokedBy, CarbonInterface $now): int
    {
        return IntakeTicket::query()
            ->where('governorate_id', $governorateId)
            ->where('period', $period)
            ->where('status', IntakeTicketStatus::Active->value)
            ->update(['status' => IntakeTicketStatus::Revoked->value, 'active_code_hmac' => null, 'revoked_at' => $now, 'revoked_by' => $revokedBy, 'updated_at' => $now]);
    }

    public function activeForExport(int $governorateId, string $period, CarbonInterface $now): iterable
    {
        return IntakeTicket::query()
            ->where('governorate_id', $governorateId)
            ->where('period', $period)
            ->where('status', IntakeTicketStatus::Active->value)
            ->where('expires_at', '>', $now)
            ->orderBy('id')
            ->select(['id', 'governorate_id', 'period', 'code_encrypted', 'expires_at', 'note'])
            ->lazyById(500);
    }

    /** @param  Builder<IntakeTicket>  $query */
    /**
     * One grouped query: the counts of the tickets of the query, by the given column.
     *
     * @param  Builder<IntakeTicket>  $query
     * @return array<int, array{generated: int, used: int, active: int, expired: int, revoked: int}>
     */
    private function countsBy(Builder $query, string $column, CarbonInterface $now): array
    {
        $rows = $query
            ->groupBy($column)
            ->selectRaw(
                $column.', count(*) as `generated`, '
                .'sum(status = ?) as used, sum(status = ? and expires_at > ?) as active, '
                .'sum(status = ? and expires_at <= ?) as expired, sum(status = ?) as revoked',
                [
                    IntakeTicketStatus::Used->value,
                    IntakeTicketStatus::Active->value, $now, IntakeTicketStatus::Active->value, $now,
                    IntakeTicketStatus::Revoked->value,
                ],
            )
            ->get();

        return $rows->mapWithKeys(fn (IntakeTicket $row): array => [(int) $row->getAttribute($column) => [
            'generated' => (int) $row->getAttribute('generated'),
            'used' => (int) $row->getAttribute('used'),
            'active' => (int) $row->getAttribute('active'),
            'expired' => (int) $row->getAttribute('expired'),
            'revoked' => (int) $row->getAttribute('revoked'),
        ]])->all();
    }

    /** @param  Builder<IntakeTicket>  $query */
    private function applyStatus(Builder $query, ?IntakeTicketDisplayStatus $status, CarbonInterface $now): void
    {
        match ($status) {
            null => null,
            IntakeTicketDisplayStatus::Active => $query->where('status', IntakeTicketStatus::Active->value)->where('expires_at', '>', $now),
            IntakeTicketDisplayStatus::Expired => $query->where('status', IntakeTicketStatus::Active->value)->where('expires_at', '<=', $now),
            IntakeTicketDisplayStatus::Used => $query->where('status', IntakeTicketStatus::Used->value),
            IntakeTicketDisplayStatus::Revoked => $query->where('status', IntakeTicketStatus::Revoked->value),
        };
    }
}
