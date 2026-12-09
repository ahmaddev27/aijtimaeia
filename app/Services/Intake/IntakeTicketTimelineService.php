<?php

namespace App\Services\Intake;

use App\Enums\AuditEvent;
use App\Models\IntakeTicket;
use App\Models\User;
use App\Repositories\Contracts\IntakeTicketAuditRepository;
use App\Repositories\Contracts\IntakeTicketBatchRepository;
use App\Repositories\Contracts\IntakeTicketRepository;
use App\Support\BusinessTime;
use Carbon\CarbonInterface;
use Illuminate\Auth\Access\AuthorizationException;

/**
 * The history of one ticket, oldest first. The generation comes from the batch the ticket was made in (the audit log
 * keeps one entry for a whole batch, not one per ticket); reveals and note edits come from the audit entries of the
 * ticket; the failed attempts, the use and the revocation come from the ticket row, which is the record of them.
 * The ids that were typed wrongly are never stored, so only their count and the time of the last one appear.
 */
class IntakeTicketTimelineService
{
    /** A ticket is revealed a handful of times; only the newest entries are read, the older ones beyond this are not needed to read its story. */
    private const AUDIT_LIMIT = 100;

    public function __construct(
        private readonly IntakeTicketRepository $tickets,
        private readonly IntakeTicketBatchRepository $batches,
        private readonly IntakeTicketAuditRepository $audit,
        private readonly IntakeTicketPeopleLoader $loader,
    ) {}

    /**
     * @return list<array{kind: string, label: string, at: string|null, by: string|null, detail: string|null}>
     *
     * @throws AuthorizationException a ticket that does not exist or sits in a governorate the actor does not reach
     */
    public function for(User $actor, int $ticketId): array
    {
        $ticket = $this->tickets->findForTimeline($ticketId) ?? throw new AuthorizationException;
        IntakeAccess::authorize($actor, $ticket->governorate_id);

        $batch = $ticket->batch_id === null ? null : $this->batches->find($ticket->batch_id);
        $entries = $this->audit->entriesOf($ticketId, self::AUDIT_LIMIT);
        $people = $this->loader->load($actor, [$ticket], [$batch?->created_by, ...array_column($entries, 'causer_id')]);

        $items = [
            ...($batch === null ? [] : [$this->item('generated', $this->text('intake.timeline.generated', ['count' => $batch->ticket_count]), $batch->created_at, $people->user($batch->created_by))]),
            ...array_map(fn (array $entry): array => $this->auditItem($entry, $people), $entries),
            ...$this->rowItems($ticket, $people),
        ];

        usort($items, fn (array $a, array $b): int => $a['sort'] <=> $b['sort']);

        return array_map(fn (array $item): array => array_diff_key($item, ['sort' => true]), $items);
    }

    /**
     * @param  array{event: string, causer_id: int|null, created_at: CarbonInterface}  $entry
     * @return array<string, mixed>
     */
    private function auditItem(array $entry, IntakeTicketPeople $people): array
    {
        $viewed = $entry['event'] === AuditEvent::Viewed->value;

        return $this->item(
            $viewed ? 'viewed' : 'note_changed',
            $this->text($viewed ? 'intake.timeline.viewed' : 'intake.timeline.note_changed'),
            $entry['created_at'],
            $people->user($entry['causer_id']),
        );
    }

    /** @return list<array<string, mixed>> */
    private function rowItems(IntakeTicket $ticket, IntakeTicketPeople $people): array
    {
        $items = [];

        if ($ticket->failed_attempts > 0 && $ticket->last_failed_at !== null) {
            $items[] = $this->item('failed_attempts', $this->text('intake.timeline.failed_attempts', ['count' => $ticket->failed_attempts]), $ticket->last_failed_at);
        }

        if ($ticket->used_at !== null) {
            $person = $people->person($ticket->used_person_id);
            $items[] = $this->item('used', $this->text('intake.timeline.used'), $ticket->used_at, null, $this->usedDetail($ticket, $person));
        }

        if ($ticket->revoked_at !== null) {
            $automatic = $ticket->revoked_by === null;
            $items[] = $this->item('revoked', $this->text($automatic ? 'intake.timeline.revoked_automatically' : 'intake.timeline.revoked'), $ticket->revoked_at, $people->user($ticket->revoked_by));
        }

        return $items;
    }

    /** @param  array{name: string, national_id: string|null}|null  $person */
    private function usedDetail(IntakeTicket $ticket, ?array $person): ?string
    {
        $parts = array_filter([
            $person === null ? null : $person['name'].($person['national_id'] === null ? '' : ' - '.$person['national_id']),
            $ticket->used_request_id === null ? null : $this->text('intake.timeline.request', ['id' => $ticket->used_request_id]),
        ]);

        return $parts === [] ? null : implode(' - ', $parts);
    }

    /** @param  array<string, int|string>  $replace */
    private function text(string $key, array $replace = []): string
    {
        return (string) __($key, $replace);
    }

    /** @return array{kind: string, label: string, at: string|null, by: string|null, detail: string|null, sort: int} */
    private function item(string $kind, string $label, ?CarbonInterface $at, ?string $by = null, ?string $detail = null): array
    {
        return [
            'kind' => $kind, 'label' => $label, 'by' => $by, 'detail' => $detail, 'sort' => $at?->getTimestamp() ?? 0,
            'at' => $at === null ? null : BusinessTime::fromUtc($at)->format('d-m-Y H:i'),
        ];
    }
}
