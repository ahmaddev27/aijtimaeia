<?php

namespace App\Services\Intake;

use App\Enums\IntakeTicketDisplayStatus;
use App\Models\IntakeTicket;
use App\Models\User;
use App\Support\BusinessTime;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Pagination\LengthAwarePaginator;

/**
 * One page of the ticket list as the screen shows it. It never carries the number: the number is fetched on demand
 * by the audited reveal route. Staff names cost one query for the page; a person's name and national id are read
 * only for a user who may see persons, and are null for everyone else.
 */
class IntakeTicketPageService
{
    public function __construct(
        private readonly IntakeTicketService $tickets,
        private readonly IntakeTicketPeopleLoader $loader,
    ) {}

    /** @return array{data: list<array<string, mixed>>, meta: array{links: list<array<string, mixed>>}} */
    public function page(User $actor, IntakeTicketFilters $filters): array
    {
        $page = $this->tickets->list($actor, $filters);
        $items = $page->items();
        $people = $this->loader->load($actor, $items);
        $now = CarbonImmutable::now();

        return [
            'data' => array_map(fn (IntakeTicket $ticket): array => $this->row($ticket, $people, $now), $items),
            'meta' => ['links' => $page instanceof LengthAwarePaginator ? $page->linkCollection()->all() : []],
        ];
    }

    /** @return array<string, mixed> */
    public function row(IntakeTicket $ticket, IntakeTicketPeople $people, CarbonInterface $now): array
    {
        $status = IntakeTicketDisplayStatus::of($ticket->status, $ticket->expires_at, $now);

        return [
            'id' => $ticket->id,
            'governorate_id' => $ticket->governorate_id,
            'batch_id' => $ticket->batch_id,
            'status' => ['value' => $status->value, 'label' => $status->label()],
            'expires_at' => $this->display($ticket->expires_at),
            'generated' => ['by' => $people->user($ticket->created_by), 'at' => $this->display($ticket->created_at)],
            'used' => $ticket->used_at === null ? null : [
                'at' => $this->display($ticket->used_at),
                'request_id' => $ticket->used_request_id,
                'person' => $people->person($ticket->used_person_id),
            ],
            'revoked' => $ticket->revoked_at === null ? null : [
                'by' => $people->user($ticket->revoked_by),
                'at' => $this->display($ticket->revoked_at),
            ],
            'failed_attempts' => $ticket->failed_attempts,
            'last_failed_at' => $this->display($ticket->last_failed_at),
            'note' => $ticket->note,
        ];
    }

    private function display(?CarbonInterface $moment): ?string
    {
        return $moment === null ? null : BusinessTime::fromUtc($moment)->format('d-m-Y H:i');
    }
}
