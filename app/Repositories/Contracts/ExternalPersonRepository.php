<?php

namespace App\Repositories\Contracts;

use App\Models\ExternalPerson;

interface ExternalPersonRepository
{
    public function find(int $id): ?ExternalPerson;

    /** Includes soft-deleted persons: the unique index covers them, so the caller restores a trashed one instead of creating a duplicate. */
    public function findByNationalId(string $nationalId): ?ExternalPerson;

    /** @param array<string, mixed> $attributes */
    public function create(array $attributes): ExternalPerson;

    /** @param array<string, mixed> $attributes */
    public function update(ExternalPerson $person, array $attributes): ExternalPerson;
}
