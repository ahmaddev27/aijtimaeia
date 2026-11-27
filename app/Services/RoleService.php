<?php

namespace App\Services;

use App\Enums\AuditEvent;
use App\Enums\AuditLogName;
use App\Enums\Permission;
use App\Enums\PermissionGroup;
use App\Enums\RoleName;
use App\Exceptions\RoleOperationException;
use App\Models\User;
use App\Repositories\Contracts\RoleRepository;
use App\Services\Audit\AuditLogger;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\Models\Role;

class RoleService
{
    public function __construct(
        private readonly RoleRepository $roles,
        private readonly AuditLogger $audit,
        private readonly PermissionService $permissions,
    ) {}

    /**
     * Everything the matrix screen needs, from 2 queries (plus the actor's own permissions unless a super admin).
     * A role is `editable` only when everything it holds is held by the actor; `grantable` lists what the actor may tick.
     *
     * @return array{roles: list<array<string, mixed>>, groups: list<array<string, mixed>>, grantable: list<string>}
     */
    public function matrix(User $actor): array
    {
        $held = $this->permissions->namesFor($actor);
        $roles = $this->roles->allWithPermissions()
            ->sortBy(fn (Role $role): array => $this->sortKey($role))
            ->values();

        return [
            'roles' => $roles->map(fn (Role $role): array => $this->describe($role, $held))->all(),
            'groups' => $this->groups(),
            'grantable' => $held,
        ];
    }

    public function create(string $name): void
    {
        DB::transaction(function () use ($name): void {
            $role = $this->roles->create($name);
            $this->audit->created(AuditLogName::Settings, $role, ['name' => $name]);
        });
    }

    public function rename(int $id, string $name): void
    {
        DB::transaction(function () use ($id, $name): void {
            $role = $this->lockedRole($id);
            $this->ensureNotBuiltIn($role);
            $old = $role->name;
            $this->roles->rename($role, $name);
            $this->audit->updated(AuditLogName::Settings, $role, ['name' => $old], ['name' => $name]);
        });
    }

    public function delete(int $id): void
    {
        DB::transaction(function () use ($id): void {
            $role = $this->lockedRole($id);
            $this->ensureNotBuiltIn($role);
            $this->ensureUnassigned($role);
            $this->audit->deleted(AuditLogName::Settings, $role);
            $this->roles->delete($role);
            $this->flushAfterCommit();
        });
    }

    /**
     * Saves only what changed. Each entry is the full desired permission list of one role;
     * the stored difference is computed here, so a stale or replayed request cannot
     * rewrite untouched rows.
     *
     * Anyone but a super admin may change a role only when its current and its new permissions are all
     * ones they hold; the whole save is refused otherwise.
     *
     * @param  array<int|string, list<string>>  $desiredByRole
     */
    public function syncMatrix(array $desiredByRole, User $actor): void
    {
        $held = $this->permissions->namesFor($actor);

        DB::transaction(function () use ($desiredByRole, $held): void {
            foreach ($desiredByRole as $id => $desired) {
                $this->syncRole((int) $id, $desired, $held);
            }
            $this->flushAfterCommit();
        });
    }

    public function nameTaken(string $name, ?int $exceptId = null): bool
    {
        return $this->roles->nameExists($name, $exceptId);
    }

    /**
     * @param  list<string>  $desired
     * @param  list<string>  $held  the actor's permissions
     */
    private function syncRole(int $id, array $desired, array $held): void
    {
        $role = $this->lockedRole($id);
        $this->ensureNotSuperAdmin($role);

        $current = $this->roles->permissionNames($role);
        $grant = array_values(array_diff($desired, $current));
        $revoke = array_values(array_diff($current, $desired));

        if (($grant !== [] || $revoke !== []) && array_diff([...$current, ...$desired], $held) !== []) {
            throw RoleOperationException::exceedsOwnAccess();
        }

        if ($grant !== []) {
            $this->roles->grant($role, $grant);
        }
        if ($revoke !== []) {
            $this->roles->revoke($role, $revoke);
        }
        if ($grant !== [] || $revoke !== []) {
            $this->audit->event(AuditLogName::Settings, AuditEvent::PermissionsChanged, $role, ['granted' => $grant, 'revoked' => $revoke]);
        }
    }

    // The registrar also flushes inside the transaction, but a concurrent request could
    // re-cache the old rows before the commit; this second flush closes that window.
    private function flushAfterCommit(): void
    {
        DB::afterCommit(fn () => $this->roles->flushPermissionCache());
    }

    private function lockedRole(int $id): Role
    {
        return $this->roles->findForUpdate($id)
            ?? throw (new ModelNotFoundException)->setModel(Role::class, [$id]);
    }

    private function ensureNotSuperAdmin(Role $role): void
    {
        if ($role->name === RoleName::SuperAdmin->value) {
            throw RoleOperationException::superAdminLocked();
        }
    }

    // Built-in names are keys the code looks up, so they are neither renamed nor deleted.
    private function ensureNotBuiltIn(Role $role): void
    {
        $this->ensureNotSuperAdmin($role);

        if (RoleName::tryFrom($role->name) !== null) {
            throw RoleOperationException::builtInLocked();
        }
    }

    private function ensureUnassigned(Role $role): void
    {
        $count = $this->roles->assignedUsersCount($role);

        if ($count > 0) {
            throw RoleOperationException::assigned($count);
        }
    }

    /**
     * @return array{0: int, 1: int, 2: string}
     */
    private function sortKey(Role $role): array
    {
        $builtIn = RoleName::tryFrom($role->name);
        $position = $builtIn === null ? 0 : (int) array_search($builtIn, RoleName::cases(), true);

        return [$builtIn === null ? 1 : 0, $position, $role->name];
    }

    /**
     * @param  list<string>  $held  the actor's permissions
     * @return array<string, mixed>
     */
    private function describe(Role $role, array $held): array
    {
        $builtIn = RoleName::tryFrom($role->name);
        $isSuperAdmin = $builtIn === RoleName::SuperAdmin;
        $permissions = $isSuperAdmin ? Permission::values() : $role->permissions->pluck('name')->values()->all();

        return [
            'id' => $role->id,
            'label' => $builtIn?->label() ?? $role->name,
            'built_in' => $builtIn !== null,
            'locked' => $isSuperAdmin,
            'users_count' => (int) $role->users_count,
            'editable' => ! $isSuperAdmin && array_diff($permissions, $held) === [],
            // The super admin holds no rows: Gate::before grants everything, so show it as all-granted.
            'permissions' => $permissions,
        ];
    }

    /**
     * @return list<array{key: string, label: string, permissions: list<array{name: string, label: string}>}>
     */
    private function groups(): array
    {
        return array_map(fn (PermissionGroup $group): array => [
            'key' => $group->value,
            'label' => $group->label(),
            'permissions' => array_map(
                fn (Permission $permission): array => ['name' => $permission->value, 'label' => $permission->label()],
                Permission::inGroup($group),
            ),
        ], PermissionGroup::cases());
    }
}
