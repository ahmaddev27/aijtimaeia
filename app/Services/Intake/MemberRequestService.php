<?php

namespace App\Services\Intake;

use App\Enums\AuditEvent;
use App\Enums\AuditLogName;
use App\Enums\IntakeTicketStatus;
use App\Enums\MemberRequestStatus;
use App\Exceptions\IntakeSubmissionRefused;
use App\Models\IntakeTicket;
use App\Models\MemberRequest;
use App\Repositories\Contracts\CaseStudyRepository;
use App\Repositories\Contracts\GovernorateIntakeRepository;
use App\Repositories\Contracts\IntakeTicketRepository;
use App\Repositories\Contracts\MemberRequestRepository;
use App\Repositories\Contracts\PersonRepository;
use App\Services\Audit\AuditLogger;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;

/**
 * Saves the request of a verified member and spends the ticket in the same transaction (FR-INT-11). The ticket row is
 * locked and judged again, so a ticket revoked, expired or used in the meantime cannot be spent, and the unique
 * `active_person_id` stops two simultaneous submits of one member. The audit entries hold internal ids only.
 *
 * One request per member, forever (#265): any earlier request of the person, in any status, refuses the submit
 * (`person_id` check). `active_person_id` is never cleared, so the unique key stays the guard against a race.
 * A person who already has a live case study cannot apply either: the staff entered the case before the link did.
 */
class MemberRequestService
{
    public function __construct(
        private readonly IntakeTicketRepository $tickets,
        private readonly MemberRequestRepository $requests,
        private readonly CaseStudyRepository $studies,
        private readonly PersonRepository $persons,
        private readonly GovernorateIntakeRepository $governorates,
        private readonly AuditLogger $audit,
    ) {}

    /** @throws IntakeSubmissionRefused */
    public function submit(int $ticketId, int $personId, MemberRequestData $data): MemberRequest
    {
        try {
            return DB::transaction(fn (): MemberRequest => $this->store($ticketId, $personId, $data));
        } catch (UniqueConstraintViolationException) {
            throw IntakeSubmissionRefused::invalid();
        }
    }

    private function store(int $ticketId, int $personId, MemberRequestData $data): MemberRequest
    {
        $ticket = $this->lockedTicket($ticketId);
        $this->assertSpendable($ticket, $personId);

        $request = $this->requests->create([
            ...$data->fields,
            'governorate_id' => $ticket->governorate_id,
            'person_id' => $personId,
            'active_person_id' => $personId,
            'ticket_id' => $ticket->getKey(),
            'status' => MemberRequestStatus::Pending,
        ]);

        $ticket->forceFill([
            'status' => IntakeTicketStatus::Used, 'used_at' => CarbonImmutable::now(), 'used_person_id' => $personId,
            'used_request_id' => $request->getKey(), 'active_code_hmac' => null,
        ]);
        $this->tickets->save($ticket);
        $this->record($request, $ticket);

        return $request;
    }

    private function lockedTicket(int $ticketId): IntakeTicket
    {
        try {
            return $this->tickets->lockById($ticketId);
        } catch (ModelNotFoundException) {
            throw IntakeSubmissionRefused::invalid();
        }
    }

    private function assertSpendable(IntakeTicket $ticket, int $personId): void
    {
        $spendable = $ticket->status === IntakeTicketStatus::Active
            && $ticket->active_code_hmac !== null
            && $ticket->expires_at->greaterThan(CarbonImmutable::now())
            && ($ticket->verified_person_id === null || $ticket->verified_person_id === $personId)
            && $this->persons->isActiveInGovernorate($personId, $ticket->governorate_id)
            && ! $this->requests->existsForPerson($personId)
            && ! $this->studies->existsForPerson($personId);

        $spendable || throw IntakeSubmissionRefused::invalid();
        $this->governorates->isOpen($ticket->governorate_id) || throw IntakeSubmissionRefused::closed();
    }

    private function record(MemberRequest $request, IntakeTicket $ticket): void
    {
        $this->audit->event(AuditLogName::Intake, AuditEvent::Created, $request, [
            'ticket_id' => $ticket->getKey(), 'person_id' => $request->person_id, 'governorate_id' => $request->governorate_id,
        ]);
        $this->audit->statusChanged(AuditLogName::Intake, $ticket, IntakeTicketStatus::Active->value, IntakeTicketStatus::Used->value);
    }
}
