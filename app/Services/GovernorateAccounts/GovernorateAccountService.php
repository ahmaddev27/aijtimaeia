<?php

namespace App\Services\GovernorateAccounts;

use App\Enums\RoleName;
use App\Models\User;
use App\Repositories\Contracts\GovernorateIntakeRepository;
use App\Repositories\Contracts\UserRepository;
use App\Services\UserService;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Validation\ValidationException;

/**
 * The one account of each governorate (#254). It reuses the user mechanics of UserService (one-time password, reset,
 * 2FA reset, activation, audit) and adds what is specific: one account per governorate, only for an active governorate,
 * and the actor must hold everything the portal role grants (the access-grant subset rule).
 */
class GovernorateAccountService
{
    public function __construct(
        private readonly UserRepository $users,
        private readonly GovernorateIntakeRepository $governorates,
        private readonly UserService $userService,
        private readonly GovernorateAccountPresenter $presenter,
    ) {}

    /**
     * A row for every active governorate: no account yet, an active one, or a deactivated one (2 queries).
     *
     * @return list<array<string, mixed>>
     */
    public function overview(): array
    {
        $accounts = $this->users->governorateAccounts();

        return array_map(
            fn (array $governorate): array => $this->presenter->row($governorate, $accounts->get($governorate['id'])),
            $this->governorates->active(),
        );
    }

    /**
     * @param  array{name: string, username: string, governorate_id: int|string}  $data
     * @return array{user: User, password: string}
     *
     * @throws ValidationException the governorate is unknown, closed down, already has an account, or the actor may not grant the role
     */
    public function create(User $actor, array $data): array
    {
        $governorateId = (int) $data['governorate_id'];
        $this->assertGovernorateAvailable($governorateId);
        $this->assertGrantable($actor);

        try {
            return $this->userService->create($data, $governorateId);
        } catch (UniqueConstraintViolationException) {
            // Two admins creating the same governorate's account at once: the database key lets one through.
            throw $this->users->usernameExists($data['username'])
                ? ValidationException::withMessages(['username' => trans('users.validation.username_unique')])
                : ValidationException::withMessages(['governorate_id' => trans('governorate_accounts.validation.governorate_taken')]);
        }
    }

    public function resetPassword(User $account): string
    {
        return $this->userService->resetPassword($account);
    }

    public function resetTwoFactor(User $account): void
    {
        $this->userService->resetTwoFactor($account);
    }

    public function activate(User $account): void
    {
        $this->userService->activate($account);
    }

    public function deactivate(User $account, User $actor): void
    {
        $this->userService->deactivate($account, $actor);
    }

    private function assertGovernorateAvailable(int $governorateId): void
    {
        $active = array_column($this->governorates->active(), 'id');

        in_array($governorateId, $active, true)
            || throw ValidationException::withMessages(['governorate_id' => trans('governorate_accounts.validation.governorate_unknown')]);

        $this->users->governorateAccounts()->has($governorateId)
            && throw ValidationException::withMessages(['governorate_id' => trans('governorate_accounts.validation.governorate_taken')]);
    }

    private function assertGrantable(User $actor): void
    {
        if ($this->userService->ungrantableRoles($actor, [RoleName::GovernorateStaff->value]) !== []) {
            throw ValidationException::withMessages(['governorate_id' => trans('users.access_exceeds_own')]);
        }
    }
}
