<?php

namespace App\Services\Intake;

use App\Models\User;
use App\Repositories\Contracts\GovernorateIntakeRepository;
use App\Repositories\Contracts\IntakeTicketBatchRepository;
use App\Repositories\Contracts\IntakeTicketRepository;
use App\Support\BusinessTime;
use App\Support\IntakePeriod;
use Carbon\CarbonImmutable;

/** The history of generations of a month: what each governorate was given and how much of it was used. */
class IntakeBatchService
{
    /** A month holds a handful of generations per governorate; the newest of them are enough to read. */
    public const LIMIT = 100;

    public function __construct(
        private readonly IntakeTicketBatchRepository $batches,
        private readonly IntakeTicketRepository $tickets,
        private readonly GovernorateIntakeRepository $governorates,
    ) {}

    /**
     * Newest first, for the governorates the actor reaches.
     *
     * @return list<array<string, int|string|null>>
     */
    public function history(User $actor, CarbonImmutable $period, ?int $governorateId): array
    {
        $names = $this->reachableNames($actor, $governorateId);
        $batches = $this->batches->recent(IntakePeriod::toDate($period), array_keys($names), self::LIMIT);
        $now = CarbonImmutable::now();
        $stats = $this->tickets->statsByBatch(array_column($batches, 'id'), $now);
        $creators = $this->batches->creatorNames(array_values(array_unique(array_filter(array_column($batches, 'created_by')))));
        $none = ['generated' => 0, 'used' => 0, 'active' => 0, 'expired' => 0, 'revoked' => 0];

        return array_map(function (array $batch) use ($names, $stats, $creators, $none): array {
            $counts = $stats[$batch['id']] ?? $none;

            return [
                'id' => $batch['id'],
                'governorate_id' => $batch['governorate_id'],
                'governorate' => $names[$batch['governorate_id']],
                'count' => $batch['ticket_count'],
                'used' => $counts['used'],
                'remaining' => $counts['active'],
                'created_by_id' => $batch['created_by'],
                'created_by' => $batch['created_by'] === null ? null : ($creators[$batch['created_by']] ?? null),
                'created_at' => BusinessTime::fromUtc($batch['created_at'])->format('d-m-Y H:i'),
            ];
        }, $batches);
    }

    /** @return array<int, string> name by id of the active governorates the actor reaches, narrowed to one when asked */
    private function reachableNames(User $actor, ?int $governorateId): array
    {
        $names = [];

        foreach ($this->governorates->active() as $governorate) {
            $wanted = $governorateId === null || $governorate['id'] === $governorateId;

            if ($wanted && IntakeAccess::permits($actor, $governorate['id'])) {
                $names[$governorate['id']] = $governorate['name'];
            }
        }

        return $names;
    }
}
