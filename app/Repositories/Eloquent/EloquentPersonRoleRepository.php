<?php

namespace App\Repositories\Eloquent;

use App\Enums\RoleSource;
use App\Models\PersonRole;
use App\Repositories\Contracts\PersonRoleRepository;

class EloquentPersonRoleRepository implements PersonRoleRepository
{
    public function create(array $attributes): PersonRole
    {
        return PersonRole::query()->create($attributes);
    }

    public function exists(int $personId, RoleSource $source, string $titleNormalized, ?int $committeeId): bool
    {
        return PersonRole::query()
            ->where('person_id', $personId)
            ->where('source', $source->value)
            ->where('title_normalized', $titleNormalized)
            // The generated column the unique index holds: no committee is 0, so it is a value like any other.
            ->where('committee_key', $committeeId ?? 0)
            ->exists();
    }

    public function findOfPerson(int $personId, int $roleId): ?PersonRole
    {
        return PersonRole::query()
            ->select(['id', 'person_id', 'source', 'title', 'org_task_id', 'committee_id'])
            ->where('person_id', $personId)
            ->whereKey($roleId)
            ->first();
    }

    public function delete(PersonRole $role): void
    {
        $role->delete();
    }
}
