<?php

namespace App\Services\Intake;

use App\Enums\Permission;
use App\Models\IntakeTicket;
use App\Models\User;
use App\Repositories\Contracts\IntakeTicketBatchRepository;
use App\Repositories\Contracts\PersonRepository;

/** Reads the names behind a page of tickets with one query for the staff and one for the persons, never one per row. */
class IntakeTicketPeopleLoader
{
    public function __construct(
        private readonly IntakeTicketBatchRepository $batches,
        private readonly PersonRepository $persons,
    ) {}

    /**
     * @param  iterable<IntakeTicket>  $tickets
     * @param  list<int|null>  $moreUserIds  staff named by other records of the same view (a batch, an audit entry)
     */
    public function load(User $actor, iterable $tickets, array $moreUserIds = []): IntakeTicketPeople
    {
        $userIds = $moreUserIds;
        $personIds = [];

        foreach ($tickets as $ticket) {
            $userIds[] = $ticket->created_by;
            $userIds[] = $ticket->revoked_by;
            $personIds[] = $ticket->used_person_id;
        }

        return new IntakeTicketPeople(
            $this->batches->creatorNames($this->ids($userIds)),
            $actor->can(Permission::PersonsView->value) ? $this->persons->labelsByIds($this->ids($personIds)) : [],
        );
    }

    /**
     * @param  list<int|null>  $ids
     * @return list<int>
     */
    private function ids(array $ids): array
    {
        return array_values(array_unique(array_filter($ids, fn (?int $id): bool => $id !== null)));
    }
}
