<?php

namespace App\Repositories\Contracts;

use App\Enums\RoleName;
use App\Models\User;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;

interface UserRepository
{
    public function findByUsername(string $username): ?User;

    public function usernameExists(string $username): bool;

    /**
     * @param  array<string, mixed>  $attributes
     */
    public function create(array $attributes): User;

    public function assignRole(User $user, RoleName $role): void;

    public function removeRole(User $user, RoleName $role): void;

    /**
     * Ids of the active, non-deleted users holding the role, row-locked so two concurrent
     * demotions cannot both see "another one is left".
     *
     * @return list<int>
     */
    public function lockActiveIdsWithRole(RoleName $role): array;

    /**
     * One page of users, newest first, without secret columns. Roles are eager loaded.
     * `exclude_role` leaves out every user who holds that role.
     *
     * @param  array{search?: ?string, role?: ?string, status?: ?string, exclude_role?: ?string}  $filters
     * @return LengthAwarePaginator<int, User>
     */
    public function paginate(array $filters, int $perPage): LengthAwarePaginator;

    /**
     * @param  array<string, mixed>  $attributes
     */
    public function update(User $user, array $attributes): User;

    /**
     * Sets a new password, flags it for a forced change and invalidates remember-me cookies.
     */
    public function resetCredentials(User $user, string $password): void;

    /**
     * Loads the roles (with their permissions) and the direct permissions in 3 queries.
     */
    public function loadAccess(User $user): User;

    /**
     * @param  list<string>  $roleNames
     */
    public function syncRoles(User $user, array $roleNames): void;

    /**
     * @param  list<string>  $permissionNames
     */
    public function syncDirectPermissions(User $user, array $permissionNames): void;

    /**
     * Wipes the TOTP secret, the recovery codes and the confirmation date.
     */
    public function clearTwoFactor(User $user): void;

    /**
     * Names of every role, in creation order.
     *
     * @return Collection<int, string>
     */
    public function roleNames(): Collection;

    /**
     * Sets one key of the user's UI preferences, keeping the others. Quiet: no model events.
     */
    public function saveUiPreference(User $user, string $key, mixed $value): void;
}
