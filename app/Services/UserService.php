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
use App\Support\RoleLabel;
use App\Support\TemporaryPassword;
use Closure;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class UserService
{
    public const PER_PAGE = 20;

    public function __construct(
        private readonly UserRepository $users,
        private readonly SuperAdminService $superAdmins,
        private readonly AuditLogger $audit,
    ) {}

    /**
     * @param  array{search?: ?string, role?: ?string, status?: ?string}  $filters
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
     * @param  array{name: string, username: string}  $data
     * @return array{user: User, password: string}
     */
    public function create(array $data): array
    {
        $password = TemporaryPassword::generate();

        $user = DB::transaction(function () use ($data, $password): User {
            $user = $this->users->create([
                'name' => $data['name'],
                'username' => $data['username'],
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
     * @param  array{name: string, username: string}  $data
     */
    public function update(User $user, array $data): User
    {
        return DB::transaction(function () use ($user, $data): User {
            $changed = array_keys(array_filter(
                ['name' => $data['name'], 'username' => $data['username']],
                fn (string $value, string $field): bool => $user->{$field} !== $value,
                ARRAY_FILTER_USE_BOTH,
            ));
            $updated = $this->users->update($user, ['name' => $data['name'], 'username' => $data['username']]);

            // Field names only: staff names and usernames stay out of the trail.
            if ($changed !== []) {
                $this->audit->event(AuditLogName::User, AuditEvent::Updated, $updated, ['fields' => $changed]);
            }

            return $updated;
        });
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
     * @param  list<string>  $permissions
     *
     * @throws AuthorizationException when a non super admin changes their own access or the super admin role
     */
    public function syncAccess(User $user, User $actor, array $roles, array $permissions): void
    {
        $this->guardSelfEscalation($user, $actor);
        $this->guardSuperAdminRole($user, $actor, $roles);

        $this->refusingLastSuperAdmin(function () use ($user, $roles, $permissions): void {
            DB::transaction(function () use ($user, $roles, $permissions): void {
                $this->ensureSuperAdminRemainsIfDropped($user, $roles);
                $this->users->syncRoles($user, $roles);
                $this->users->syncDirectPermissions($user, $permissions);
                $this->audit->event(AuditLogName::User, AuditEvent::RolesChanged, $user, ['roles' => $roles, 'permissions' => $permissions]);
            });
        });
    }

    /**
     * Roles the actor may hand out: only a super admin may hand out the super admin role.
     *
     * @return list<array{name: string, label: string}>
     */
    public function roleOptions(User $actor): array
    {
        return $this->users->roleNames()
            ->reject(fn (string $name): bool => $name === RoleName::SuperAdmin->value && ! $this->isSuperAdmin($actor))
            ->map(fn (string $name): array => ['name' => $name, 'label' => RoleLabel::for($name)])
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
        return array_values(array_filter(
            $this->roleOptions($actor),
            fn (array $role): bool => $role['name'] !== RoleName::SuperAdmin->value,
        ));
    }

    /**
     * Every permission the user holds, each with where it comes from (a role or a direct grant).
     *
     * @return list<array{name: string, label: string, group: string, sources: list<array{type: string, label: string}>}>
     */
    public function effectivePermissions(User $user): array
    {
        $sources = $this->permissionSources($this->users->loadAccess($user));

        return collect(Permission::cases())
            ->filter(fn (Permission $permission): bool => isset($sources[$permission->value]))
            ->map(fn (Permission $permission): array => [
                'name' => $permission->value,
                'label' => $permission->label(),
                'group' => $permission->group()->label(),
                'sources' => $sources[$permission->value],
            ])
            ->values()
            ->all();
    }

    public function isSuperAdmin(User $user): bool
    {
        return $user->hasRole(RoleName::SuperAdmin->value);
    }

    /**
     * @return array<string, list<array{type: string, label: string}>>
     */
    private function permissionSources(User $user): array
    {
        $sources = [];

        foreach ($user->roles as $role) {
            $granted = $role->name === RoleName::SuperAdmin->value
                ? Permission::values()
                : $role->permissions->pluck('name')->all();

            foreach ($granted as $name) {
                $sources[$name][] = ['type' => 'role', 'label' => RoleLabel::for($role->name)];
            }
        }

        foreach ($user->permissions as $permission) {
            $sources[$permission->name][] = ['type' => 'direct', 'label' => trans('users.direct_source')];
        }

        return $sources;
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
}
