<?php

namespace App\Repositories\Contracts;

use App\Enums\LookupType;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;

interface LookupRepository
{
    /** @return LengthAwarePaginator<int, Model> */
    public function paginate(LookupType $type, ?string $search, int $perPage): LengthAwarePaginator;

    /**
     * Every row as id and name (plus the parent column), for dropdowns.
     *
     * @return Collection<int, Model>
     */
    public function options(LookupType $type): Collection;

    public function find(LookupType $type, int $id): ?Model;

    public function findForUpdate(LookupType $type, int $id): ?Model;

    /** @param array<string, mixed> $attributes */
    public function create(LookupType $type, array $attributes): Model;

    /** @param array<string, mixed> $attributes */
    public function update(Model $row, array $attributes): Model;

    public function delete(LookupType $type, Model $row): void;

    public function nameTaken(LookupType $type, string $normalizedName, ?int $parentId, ?int $exceptId): bool;

    public function usedByPersons(LookupType $type, int $id): bool;

    public function usedByRoles(LookupType $type, int $id): bool;

    public function hasChildren(LookupType $type, int $id): bool;

    /** A governorate that has a portal account which is still active. */
    public function hasActiveAccount(LookupType $type, int $id): bool;

    /** A governorate that any record (study, budget, quota, ticket, request, letter, humanitarian case) points at. */
    public function usedByRecords(LookupType $type, int $id): bool;

    /** A governorate still holding a user (its governorate account or a staff member) cannot be deleted. */
    public function usedByAccounts(LookupType $type, int $id): bool;
}
