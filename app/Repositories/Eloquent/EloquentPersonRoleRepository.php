<?php

namespace App\Repositories\Eloquent;

use App\Enums\RoleSource;
use App\Models\PersonRole;
use App\Repositories\Contracts\PersonRoleRepository;
use Illuminate\Database\Eloquent\Builder;

class EloquentPersonRoleRepository implements PersonRoleRepository
{
    public function create(array $attributes): PersonRole
    {
        return PersonRole::query()->create($attributes);
    }

    public function exists(int $personId, RoleSource $source, string $titleNormalized, ?int $committeeId): bool
    {
        return $this->matching($personId, $source, $titleNormalized, $committeeId)->exists();
    }

    /**
     * The duplicate check as a builder, so the EXPLAIN test reads the very query the service runs.
     *
     * @return Builder<PersonRole>
     */
    public function matching(int $personId, RoleSource $source, string $titleNormalized, ?int $committeeId): Builder
    {
        return PersonRole::query()
            ->select(['id'])
            ->where('person_id', $personId)
            ->where('source', $source->value)
            ->where('title_normalized', $titleNormalized)
            // The generated column the unique index holds: no committee is 0, so it is a value like any other.
            ->where('committee_key', $committeeId ?? 0);
    }

    public function findOfPerson(int $personId, int $roleId): ?PersonRole
    {
        return $this->ofPerson($personId, $roleId)->first();
    }

    /**
     * @return Builder<PersonRole>
     */
    public function ofPerson(int $personId, int $roleId): Builder
    {
        return PersonRole::query()
            ->select(['id', 'person_id', 'source', 'title', 'title_normalized', 'org_task_id', 'committee_id'])
            ->where('person_id', $personId)
            ->whereKey($roleId);
    }

    public function delete(PersonRole $role): void
    {
        $role->delete();
    }
}
