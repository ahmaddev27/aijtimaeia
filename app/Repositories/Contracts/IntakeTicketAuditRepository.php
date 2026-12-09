<?php

namespace App\Repositories\Contracts;

use Carbon\CarbonInterface;

interface IntakeTicketAuditRepository
{
    /**
     * What the audit log kept about one ticket as its subject: a reveal of the number and an edit of the note, oldest
     * first. Failed attempts, use and revocation are not here: the ticket row holds them.
     *
     * @return list<array{event: string, causer_id: int|null, created_at: CarbonInterface}>
     */
    public function entriesOf(int $ticketId, int $limit): array;
}
