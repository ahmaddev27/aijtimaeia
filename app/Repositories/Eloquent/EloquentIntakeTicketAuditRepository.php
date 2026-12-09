<?php

namespace App\Repositories\Eloquent;

use App\Enums\AuditEvent;
use App\Enums\AuditLogName;
use App\Models\IntakeTicket;
use App\Repositories\Contracts\IntakeTicketAuditRepository;
use Carbon\CarbonInterface;
use Spatie\Activitylog\Models\Activity;

class EloquentIntakeTicketAuditRepository implements IntakeTicketAuditRepository
{
    public function entriesOf(int $ticketId, int $limit): array
    {
        // Newest first so the limit keeps the newest entries; reversed after, so the caller reads them oldest first.
        return array_reverse($this->newest($ticketId, $limit));
    }

    /** @return list<array{event: string, causer_id: int|null, created_at: CarbonInterface}> */
    private function newest(int $ticketId, int $limit): array
    {
        return Activity::query()
            ->where('subject_type', (new IntakeTicket)->getMorphClass())
            ->where('subject_id', $ticketId)
            ->where('log_name', AuditLogName::Intake->value)
            ->whereIn('event', [AuditEvent::Viewed->value, AuditEvent::Updated->value])
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->limit($limit)
            ->get(['id', 'event', 'causer_id', 'created_at'])
            ->map(fn (Activity $entry): array => [
                'event' => (string) $entry->event,
                'causer_id' => $entry->causer_id === null ? null : (int) $entry->causer_id,
                'created_at' => $entry->created_at ?? now(),
            ])
            ->all();
    }
}
