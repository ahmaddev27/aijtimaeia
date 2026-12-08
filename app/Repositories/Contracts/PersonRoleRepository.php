<?php

namespace App\Repositories\Contracts;

use App\Enums\RoleSource;
use App\Models\PersonRole;

interface PersonRoleRepository
{
    /** @param  array<string, mixed>  $attributes */
    public function create(array $attributes): PersonRole;

    /** Whether the person already holds this role (same source, normalised title and committee). */
    public function exists(int $personId, RoleSource $source, string $titleNormalized, ?int $committeeId): bool;

    /** A role of this person; null when the id belongs to someone else or does not exist. */
    public function findOfPerson(int $personId, int $roleId): ?PersonRole;

    public function delete(PersonRole $role): void;
}
