<?php

namespace App\Repositories\Contracts;

use App\Models\DocumentSequence;

interface DocumentSequenceRepository
{
    /** Creates the (name, year) row with last_number 0 when it does not exist yet; never fails on a duplicate. */
    public function ensureExists(string $name, int $year): void;

    /** Locks the (name, year) row (FOR UPDATE) until the surrounding transaction ends and returns its last_number. */
    public function lockLastNumber(string $name, int $year): int;

    public function setLastNumber(string $name, int $year, int $lastNumber): void;

    /** The last_number of the (name, year) row without locking it; 0 when the row does not exist yet. */
    public function lastNumber(string $name, int $year): int;

    /** The (name, year) row, for the audit trail. */
    public function row(string $name, int $year): DocumentSequence;

    /** The largest outgoing number of the year among case studies, soft-deleted ones included; 0 when there is none. */
    public function maxOutgoingNumber(int $year): int;
}
