<?php

namespace App\Repositories\Contracts;

use App\Models\ExternalPerson;

interface ExternalPersonRepository
{
    public function find(int $id): ?ExternalPerson;

    /** Includes soft-deleted persons: the unique index covers them, so the caller restores a trashed one instead of creating a duplicate. */
    public function findByNationalId(string $nationalId): ?ExternalPerson;

    /** Re-reads the person under a row lock (a trashed one included) for the upsert that follows. */
    public function lockByNationalId(string $nationalId): ?ExternalPerson;

    /** True when the structure registry holds this id, a deleted member included. Only this fact leaves the structure. */
    public function existsInStructure(string $nationalId): bool;

    public function restore(ExternalPerson $person): void;

    /**
     * @param  list<int>  $ids
     * @return array<int, string> id => name
     */
    public function namesByIds(array $ids): array;

    /** @param array<string, mixed> $attributes */
    public function create(array $attributes): ExternalPerson;

    /** @param array<string, mixed> $attributes */
    public function update(ExternalPerson $person, array $attributes): ExternalPerson;
}
