<?php

namespace App\Services;

use App\Enums\RoleName;
use App\Exceptions\LastSuperAdminException;
use App\Models\User;
use App\Repositories\Contracts\UserRepository;
use Illuminate\Support\Facades\DB;

class SuperAdminService
{
    public function __construct(private readonly UserRepository $users) {}

    /**
     * The super admin holds no permissions of its own; Gate::before grants everything.
     * Created from the command line only, so two-factor stays mandatory (not exempt)
     * and the password is not flagged for a forced change.
     */
    public function create(string $name, string $username, string $password): User
    {
        return DB::transaction(function () use ($name, $username, $password): User {
            $user = $this->users->create([
                'name' => $name,
                'username' => $username,
                'password' => $password,
                'is_active' => true,
                'two_factor_exempt' => false,
                'must_change_password' => false,
            ]);
            $this->users->assignRole($user, RoleName::SuperAdmin);

            return $user;
        });
    }

    public function usernameTaken(string $username): bool
    {
        return $this->users->usernameExists($username);
    }

    public function deactivate(User $user): void
    {
        DB::transaction(function () use ($user): void {
            $this->ensureNotLast($user);
            $user->forceFill(['is_active' => false])->save();
        });
    }

    public function revokeSuperAdmin(User $user): void
    {
        DB::transaction(function () use ($user): void {
            $this->ensureNotLast($user);
            $this->users->removeRole($user, RoleName::SuperAdmin);
        });
    }

    /**
     * @throws LastSuperAdminException when $user is the only active super admin
     */
    public function ensureNotLast(User $user): void
    {
        $activeIds = $this->users->lockActiveIdsWithRole(RoleName::SuperAdmin);

        if ($activeIds === [(int) $user->getKey()]) {
            throw LastSuperAdminException::make();
        }
    }
}
