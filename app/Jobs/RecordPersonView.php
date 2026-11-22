<?php

namespace App\Jobs;

use App\Services\Audit\AuditLogger;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

/**
 * Records that a user opened a person's details (FR-AUD-01). The payload holds internal ids and the time
 * only; it is queued on `low` because a view must never slow the screen down. Dispatched by M4-04.
 */
class RecordPersonView implements ShouldQueue
{
    use Queueable;

    public function __construct(
        public readonly int $personId,
        public readonly ?int $userId,
        public readonly CarbonImmutable $viewedAt,
    ) {
        $this->onQueue('low');
    }

    public function handle(AuditLogger $logger): void
    {
        $logger->personViewed($this->personId, $this->userId, $this->viewedAt);
    }
}
