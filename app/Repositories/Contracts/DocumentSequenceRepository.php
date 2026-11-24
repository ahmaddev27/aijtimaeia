<?php

namespace App\Repositories\Contracts;

interface DocumentSequenceRepository
{
    /** Creates the (name, year) row with last_number 0 when it does not exist yet; never fails on a duplicate. */
    public function ensureExists(string $name, int $year): void;

    /** Locks the (name, year) row (FOR UPDATE) until the surrounding transaction ends and returns its last_number. */
    public function lockLastNumber(string $name, int $year): int;

    public function setLastNumber(string $name, int $year, int $lastNumber): void;
}
