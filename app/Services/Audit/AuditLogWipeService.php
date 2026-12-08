<?php

namespace App\Services\Audit;

use App\Repositories\Contracts\AuditLogRepository;

/**
 * Empties the audit trail on the owner's decision (FR-AUD-05). The authorization, the password confirmation and the
 * rate limit live on the route; this class only does the wipe and then leaves the one entry that says it happened.
 *
 * It deletes in chunks, not with TRUNCATE: TRUNCATE commits implicitly and would also drop entries written while it
 * runs. Entries newer than the wipe's start are kept.
 */
class AuditLogWipeService
{
    private const CHUNK = 1000;

    public function __construct(
        private readonly AuditLogRepository $entries,
        private readonly AuditLogger $logger,
    ) {}

    /** @return int the number of entries removed */
    public function wipe(): int
    {
        $upTo = $this->entries->lastId();
        $removed = 0;

        do {
            $deleted = $this->entries->deleteChunk($upTo, self::CHUNK);
            $removed += $deleted;
        } while ($deleted === self::CHUNK);

        $this->logger->auditLogWiped($removed);

        return $removed;
    }
}
