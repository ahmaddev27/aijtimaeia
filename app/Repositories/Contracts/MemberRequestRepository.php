<?php

namespace App\Repositories\Contracts;

use App\Models\MemberRequest;

interface MemberRequestRepository
{
    /** Whether the person already has a request that counts toward the one request per member rule. */
    public function existsActiveForPerson(int $personId): bool;

    /**
     * @param  array<string, mixed>  $attributes
     *
     * @throws \Illuminate\Database\UniqueConstraintViolationException the person or the ticket already has a request
     */
    public function create(array $attributes): MemberRequest;
}
