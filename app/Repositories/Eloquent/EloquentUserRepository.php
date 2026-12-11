<?php

namespace App\Repositories\Eloquent;

use App\Enums\AccountType;
use App\Enums\RoleName;
use App\Models\User;
use App\Repositories\Contracts\UserRepository;
use Carbon\CarbonInterface;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;
use Spatie\Permission\Models\Role;

class EloquentUserRepository implements UserRepository
{
    public function lockById(int $id): User
    {
        return User::query()->lockForUpdate()->findOrFail($id);
    }

    public function findByUsername(string $username): ?User
    {
        return User::query()->where('username', $username)->first();
    }

    public function usernameExists(string $username): bool
    {
        return User::withTrashed()->where('username', $username)->exists();
    }

    public function create(array $attributes): User
    {
        return User::query()->create($attributes);
    }

    public function assignRole(User $user, RoleName $role): void
    {
        Role::findOrCreate($role->value, 'web');
        $user->assignRole($role->value);
    }

    public function removeRole(User $user, RoleName $role): void
    {
        $user->removeRole($role->value);
    }

    public function lockActiveIdsWithRole(RoleName $role): array
    {
        return User::query()
            ->where('is_active', true)
            ->whereHas('roles', fn ($roles) => $roles->where('name', $role->value))
            ->lockForUpdate()
            ->pluck('id')
            ->map(fn ($id): int => (int) $id)
            ->all();
    }

    public function paginate(array $filters, int $perPage): LengthAwarePaginator
    {
        return User::query()
            ->select([
                'id', 'name', 'username', 'email', 'is_active', 'two_factor_exempt',
                'must_change_password', 'two_factor_confirmed_at', 'last_login_at', 'created_at',
            ])
            ->with('roles:id,name')
            ->when($filters['search'] ?? null, fn (Builder $query, string $term) => $this->matchingTerm($query, $term))
            ->when($filters['role'] ?? null, fn (Builder $query, string $role) => $query->whereHas(
                'roles',
                fn (Builder $roles) => $roles->where('name', $role),
            ))
            ->when($filters['status'] ?? null, fn (Builder $query, string $status) => $query->where('is_active', $status === 'active'))
            ->when($filters['account_type'] ?? null, fn (Builder $query, AccountType $type) => $query->where('account_type', $type->value))
            ->when($filters['exclude_role'] ?? null, fn (Builder $query, string $role) => $query->whereDoesntHave(
                'roles',
                fn (Builder $roles) => $roles->where('name', $role),
            ))
            ->orderByDesc('id')
            ->paginate($perPage)
            ->withQueryString();
    }

    public function governorateAccounts(): Collection
    {
        return User::query()
            ->select(['id', 'name', 'username', 'is_active', 'must_change_password', 'two_factor_confirmed_at', 'last_login_at', 'governorate_id'])
            // The generated key is set for governorate accounts only, so the unique index serves this read.
            ->whereNotNull('governorate_account_key')
            ->get()
            ->keyBy('governorate_id');
    }

    public function update(User $user, array $attributes): User
    {
        $user->fill($attributes)->save();

        return $user;
    }

    public function resetCredentials(User $user, string $password): void
    {
        $user->forceFill([
            'password' => $password,
            'must_change_password' => true,
            'temporary_password_set_at' => now(),
            'remember_token' => Str::random(60),
        ])->save();
    }

    public function syncRoles(User $user, array $roleNames): void
    {
        foreach ($roleNames as $name) {
            Role::findOrCreate($name, 'web');
        }

        $user->syncRoles($roleNames);
    }

    public function rolePermissionNames(): array
    {
        return Role::query()
            ->with('permissions:id,name')
            ->get(['id', 'name'])
            ->mapWithKeys(fn (Role $role): array => [$role->name => $role->permissions->pluck('name')->values()->all()])
            ->all();
    }

    public function clearTwoFactor(User $user): void
    {
        $user->forceFill([
            'two_factor_secret' => null,
            'two_factor_recovery_codes' => null,
            'two_factor_confirmed_at' => null,
        ])->save();
    }

    public function roleNames(): Collection
    {
        return Role::query()->whereNotIn('name', RoleName::portalRoleNames())->orderBy('id')->pluck('name');
    }

    /**
     * @param  Builder<User>  $query
     * @return Builder<User>
     */
    private function matchingTerm(Builder $query, string $term): Builder
    {
        $like = '%'.addcslashes($term, '%_\\').'%';

        return $query->where(
            fn (Builder $inner) => $inner->where('name', 'like', $like)->orWhere('username', 'like', $like),
        );
    }

    public function saveUiPreference(User $user, string $key, mixed $value): void
    {
        $user->forceFill(['ui_preferences' => [...($user->ui_preferences ?? []), $key => $value]])->saveQuietly();
    }

    public function recordLogin(User $user, CarbonInterface $at): void
    {
        User::withoutTimestamps(fn (): bool => $user->forceFill(['last_login_at' => $at])->saveQuietly());
    }
}
