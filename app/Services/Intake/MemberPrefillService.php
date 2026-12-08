<?php

namespace App\Services\Intake;

use App\Enums\IntakeTicketStatus;
use App\Models\IntakeTicket;
use App\Models\Person;
use App\Repositories\Contracts\IntakeTicketRepository;
use App\Repositories\Contracts\PersonRepository;
use App\Services\Lookups\LookupMapCache;
use Carbon\CarbonImmutable;

/**
 * The values the public form opens with (FR-INT-11): the verified member's own record, read by primary key from the
 * person id held in the verified session state. Nothing here is cached, logged or audited, and the registry is never
 * written: the member edits the values and the request stores what was typed. `task_title` is the org task's name.
 */
class MemberPrefillService
{
    private const TASK_TITLE_LIMIT = 255;

    public function __construct(
        private readonly IntakeTicketRepository $tickets,
        private readonly PersonRepository $persons,
        private readonly LookupMapCache $lookups,
    ) {}

    /**
     * The values for a verified session, or null when the form must not open: the ticket is read again by primary
     * key and must still be active, unexpired and bound to this very person, and the person must still exist. This
     * keeps "one ticket shows one person" true at read time too (old sessions, a ticket revoked meanwhile).
     *
     * @return array{full_name: string, gender: string, birth_date: string, marital_status: string, address: string, phone_primary: string, task_title: string}|null
     */
    public function forVerified(int $ticketId, int $personId): ?array
    {
        $ticket = $this->tickets->findById($ticketId);

        if ($ticket === null || ! $this->stillOpenFor($ticket, $personId)) {
            return null;
        }

        $person = $this->persons->findForIntakePrefill($personId);

        return $person === null ? null : $this->fields($person);
    }

    private function stillOpenFor(IntakeTicket $ticket, int $personId): bool
    {
        return $ticket->status === IntakeTicketStatus::Active
            && $ticket->expires_at->greaterThan(CarbonImmutable::now())
            && $ticket->verified_person_id === $personId;
    }

    /**
     * @return array{full_name: string, gender: string, birth_date: string, marital_status: string, address: string, phone_primary: string, task_title: string}
     */
    private function fields(Person $person): array
    {
        $task = $person->org_task_id === null ? null : ($this->lookups->orgTasks()[$person->org_task_id] ?? null);

        return [
            'full_name' => (string) $person->full_name,
            'gender' => $person->gender->value ?? '',
            'birth_date' => $person->birth_date?->format('Y-m-d') ?? '',
            'marital_status' => $person->marital_status->value ?? '',
            'address' => (string) $person->address,
            'phone_primary' => (string) $person->phone_primary,
            'task_title' => mb_substr((string) $task, 0, self::TASK_TITLE_LIMIT),
        ];
    }
}
