<?php

namespace App\Services;

use App\Enums\AuditEvent;
use App\Enums\AuditLogName;
use App\Enums\Permission;
use App\Enums\RoleName;
use App\Exceptions\LastSuperAdminException;
use App\Models\User;
use App\Repositories\Contracts\UserRepository;
use App\Services\Audit\AuditLogger;
use App\Services\Lookups\LookupMapCache;
use App\Support\RoleLabel;
use App\Support\TemporaryPassword;
use Closure;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class UserService
{
    public const PER_PAGE = 20;

    public function __construct(
        private readonly UserRepository $users,
        private readonly SuperAdminService $superAdmins,
        private readonly AuditLogger $audit,
        private readonly PermissionService $permissions,
        private readonly LookupMapCache $lookups,
    ) {}

    /**
     * @param  array{search?: ?string, role?: ?string, status?: ?string, governorate_id?: int|string|null}  $filters
     * @return LengthAwarePaginator<int, User>
     */
    public function list(array $filters): LengthAwarePaginator
    {
        // Product-owner decision (2026-11-25): super admins are not listed; UserPolicy already guards their pages.
        return $this->users->paginate([...$filters, 'exclude_role' => RoleName::SuperAdmin->value], self::PER_PAGE);
    }

    /**
     * The account starts with a one-time password the user must change at the first login.
     *
     * @param  array{name: string, username: string, governorate_id?: int|string|null}  $data
     * @return array{user: User, password: string}
     */
    public function create(array $data): array
    {
        $password = TemporaryPassword::generate();

        $user = DB::transaction(function () use ($data, $password): User {
            $user = $this->users->create([
                'name' => $data['name'],
                'username' => $data['username'],
                'governorate_id' => $this->governorateId($data),
                'password' => $password,
                'is_active' => true,
                'two_factor_exempt' => false,
                'must_change_password' => true,
            ]);
            $this->audit->event(AuditLogName::User, AuditEvent::Created, $user);

            return $user;
        });

        return ['user' => $user, 'password' => $password];
    }

    /**
     * The governorate changes only when the request carries it, so a client that does not know the field keeps it.
     *
     * @param  array{name: string, username: string, governorate_id?: int|string|null}  $data
     */
    public function update(User $user, array $data): User
    {
        return DB::transaction(function () use ($user, $data): User {
            $attributes = ['name' => $data['name'], 'username' => $data['username']];
            if (array_key_exists('governorate_id', $data)) {
                $attributes['governorate_id'] = $this->governorateId($data);
                $this->guardGovernorateKept($this->users->lockById($user->id), $attributes['governorate_id']);
            }

            $changed = array_keys(array_filter(
                $attributes,
                fn (mixed $value, string $field): bool => $user->{$field} !== $value,
                ARRAY_FILTER_USE_BOTH,
            ));
            $updated = $this->users->update($user, $attributes);

            // Field names only: staff names and usernames stay out of the trail.
            if ($changed !== []) {
                $this->audit->event(AuditLogName::User, AuditEvent::Updated, $updated, ['fields' => $changed]);
            }

            return $updated;
        });
    }

    /**
     * Governorates for the user form, as id and name.
     *
     * @return list<array{id: int, name: string}>
     */
    public function governorateOptions(): array
    {
        return collect($this->lookups->governorates())
            ->map(fn (string $name, int $id): array => ['id' => $id, 'name' => $name])
            ->values()
            ->all();
    }

    public function activate(User $user): void
    {
        DB::transaction(function () use ($user): void {
            $this->users->update($user, ['is_active' => true]);
            $this->audit->event(AuditLogName::User, AuditEvent::Activated, $user);
        });
    }

    public function deactivate(User $user, User $actor): void
    {
        if ($user->is($actor)) {
            throw ValidationException::withMessages(['user' => trans('users.cannot_deactivate_self')]);
        }

        $this->refusingLastSuperAdmin(function () use ($user): void {
            DB::transaction(function () use ($user): void {
                $this->superAdmins->deactivate($user);
                $this->audit->event(AuditLogName::User, AuditEvent::Deactivated, $user);
            });
        });
    }

    /**
     * @return string the new one-time password, shown to the admin once
     */
    public function resetPassword(User $user): string
    {
        $password = TemporaryPassword::generate();
        DB::transaction(function () use ($user, $password): void {
            $this->users->resetCredentials($user, $password);
            $this->audit->event(AuditLogName::User, AuditEvent::PasswordReset, $user);
        });

        return $password;
    }

    public function resetTwoFactor(User $user): void
    {
        DB::transaction(function () use ($user): void {
            $this->users->clearTwoFactor($user);
            $this->audit->event(AuditLogName::User, AuditEvent::TwoFactorReset, $user);
        });
    }

    public function setTwoFactorExempt(User $user, bool $exempt): void
    {
        DB::transaction(function () use ($user, $exempt): void {
            $this->users->update($user, ['two_factor_exempt' => $exempt]);
            $this->audit->event(AuditLogName::User, AuditEvent::TwoFactorExempted, $user, ['exempt' => $exempt]);
        });
    }

    /**
     * @param  list<string>  $roles
     *
     * @throws AuthorizationException when a non super admin changes their own access or the super admin role
     */
    public function syncAccess(User $user, User $actor, array $roles): void
    {
        $this->guardSelfEscalation($user, $actor);
        $this->guardSuperAdminRole($user, $actor, $roles);
        $this->guardGrantable($actor, $roles);

        $this->refusingLastSuperAdmin(function () use ($user, $roles): void {
            DB::transaction(function () use ($user, $roles): void {
                $this->guardGovernorate($this->users->lockById($user->id), $roles);
                $this->ensureSuperAdminRemainsIfDropped($user, $roles);
                $this->users->syncRoles($user, $roles);
                $this->audit->event(AuditLogName::User, AuditEvent::RolesChanged, $user, ['roles' => $roles]);
            });
        });
    }

    /**
     * Roles shown to the actor. `grantable` is false for a role holding a permission the actor lacks;
     * the screen disables those, and syncAccess refuses them. Only a super admin sees the super admin role.
     *
     * @return list<array{name: string, label: string, grantable: bool}>
     */
    public function roleOptions(User $actor): array
    {
        $granted = $this->grantedByRole();
        $held = $this->permissions->namesFor($actor);

        return $this->visibleRoleNames($actor)
            ->map(fn (string $name): array => [
                'name' => $name,
                'label' => RoleLabel::for($name),
                'grantable' => array_diff($granted[$name] ?? [], $held) === [],
            ])
            ->values()
            ->all();
    }

    /**
     * Roles offered by the list filter. Super admins are never listed, so their role is never offered there.
     *
     * @return list<array{name: string, label: string}>
     */
    public function filterRoleOptions(User $actor): array
    {
        return $this->visibleRoleNames($actor)
            ->reject(fn (string $name): bool => $name === RoleName::SuperAdmin->value)
            ->map(fn (string $name): array => ['name' => $name, 'label' => RoleLabel::for($name)])
            ->values()
            ->all();
    }

    /**
     * Permissions each offered role grants, for the read-only summary. The super admin role grants everything.
     *
     * @return array<string, list<string>>
     */
    public function rolePermissions(User $actor): array
    {
        $granted = $this->grantedByRole();

        return $this->visibleRoleNames($actor)
            ->mapWithKeys(fn (string $name): array => [$name => $granted[$name] ?? []])
            ->all();
    }

    /**
     * Roles among `$roles` that hold a permission the actor lacks.
     *
     * @param  list<string>  $roles
     * @return list<string>
     */
    public function ungrantableRoles(User $actor, array $roles): array
    {
        $held = $this->permissions->namesFor($actor);
        $granted = $this->grantedByRole();

        // The super admin role is refused with a 403 by guardSuperAdminRole, not as a missing permission.
        return array_values(array_filter(
            $roles,
            fn (string $name): bool => $name !== RoleName::SuperAdmin->value && array_diff($granted[$name] ?? [], $held) !== [],
        ));
    }

    public function isSuperAdmin(User $user): bool
    {
        return $user->hasRole(RoleName::SuperAdmin->value);
    }

    /**
     * @return Collection<int, string>
     */
    private function visibleRoleNames(User $actor): Collection
    {
        return $this->users->roleNames()
            ->reject(fn (string $name): bool => $name === RoleName::SuperAdmin->value && ! $this->isSuperAdmin($actor));
    }

    /**
     * @return array<string, list<string>>
     */
    private function grantedByRole(): array
    {
        $granted = $this->users->rolePermissionNames();
        $granted[RoleName::SuperAdmin->value] = Permission::values();

        return $granted;
    }

    /**
     * @param  list<string>  $roles
     */
    private function guardGrantable(User $actor, array $roles): void
    {
        if ($this->ungrantableRoles($actor, $roles) !== []) {
            throw ValidationException::withMessages(['roles' => trans('users.access_exceeds_own')]);
        }
    }

    /**
     * Whether `$roles` would leave `$user` holding a governorate-scoped role with no governorate of their own.
     *
     * @param  list<string>  $roles
     */
    public function lacksRequiredGovernorate(User $user, array $roles): bool
    {
        return $user->governorate_id === null && RoleName::anyRequiresGovernorate($roles);
    }

    /** The twin of the request rule: a holder of a governorate-scoped role cannot lose their governorate. */
    private function guardGovernorateKept(User $locked, ?int $governorateId): void
    {
        if ($governorateId === null && RoleName::anyRequiresGovernorate($locked->getRoleNames()->all())) {
            throw ValidationException::withMessages(['governorate_id' => trans('users.validation.governorate_required')]);
        }
    }

    /**
     * @param  list<string>  $roles
     */
    private function guardGovernorate(User $user, array $roles): void
    {
        if ($this->lacksRequiredGovernorate($user, $roles)) {
            throw ValidationException::withMessages(['roles' => trans('users.validation.governorate_required')]);
        }
    }

    private function guardSelfEscalation(User $user, User $actor): void
    {
        if ($user->is($actor) && ! $this->isSuperAdmin($actor)) {
            throw new AuthorizationException(trans('users.cannot_change_own_access'));
        }
    }

    /**
     * @param  list<string>  $roles
     */
    private function guardSuperAdminRole(User $user, User $actor, array $roles): void
    {
        $changes = $this->isSuperAdmin($user) !== in_array(RoleName::SuperAdmin->value, $roles, true);

        if ($changes && ! $this->isSuperAdmin($actor)) {
            throw new AuthorizationException(trans('users.super_admin_only'));
        }
    }

    /**
     * @param  list<string>  $roles
     */
    private function ensureSuperAdminRemainsIfDropped(User $user, array $roles): void
    {
        if ($this->isSuperAdmin($user) && ! in_array(RoleName::SuperAdmin->value, $roles, true)) {
            $this->superAdmins->ensureNotLast($user);
        }
    }

    private function refusingLastSuperAdmin(Closure $action): void
    {
        try {
            $action();
        } catch (LastSuperAdminException $e) {
            throw ValidationException::withMessages(['user' => $e->getMessage()]);
        }
    }

    /** @param  array{governorate_id?: int|string|null}  $data */
    private function governorateId(array $data): ?int
    {
        $id = $data['governorate_id'] ?? null;

        return $id === null ? null : (int) $id;
    }
}
