<?php

namespace App\Repositories\Contracts;

use App\Enums\AccountType;
use App\Enums\RoleName;
use App\Models\User;
use Carbon\CarbonInterface;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;

interface UserRepository
{
    public function findByUsername(string $username): ?User;

    /** Re-reads the user with a row lock; call it inside a transaction. */
    public function lockById(int $id): User;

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
     * @param  array{search?: ?string, role?: ?string, status?: ?string, account_type?: ?AccountType, exclude_role?: ?string}  $filters
     * @return LengthAwarePaginator<int, User>
     */
    public function paginate(array $filters, int $perPage): LengthAwarePaginator;

    /**
     * Every governorate account keyed by its governorate id, without secret columns (one query).
     *
     * @return Collection<int, User>
     */
    public function governorateAccounts(): Collection;

    /**
     * @param  array<string, mixed>  $attributes
     */
    public function update(User $user, array $attributes): User;

    /**
     * Sets a new password, flags it for a forced change and invalidates remember-me cookies.
     */
    public function resetCredentials(User $user, string $password): void;

    /**
     * @param  list<string>  $roleNames
     */
    public function syncRoles(User $user, array $roleNames): void;

    /**
     * Permission names granted by each role, keyed by role name, in 2 queries.
     *
     * @return array<string, list<string>>
     */
    public function rolePermissionNames(): array;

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

    /**
     * Stamps the time of a successful sign-in. Quiet: one statement, no model events, no `updated_at` bump.
     */
    public function recordLogin(int $userId, CarbonInterface $at): void;
}
