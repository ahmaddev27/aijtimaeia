<?php

namespace App\Services\GovernorateAccounts;

use App\Models\User;

/** Shapes one row of the governorate accounts screen. The status is a key the screen turns into an Arabic badge. */
final class GovernorateAccountPresenter
{
    /**
     * @param  array{id: int, name: string}  $governorate
     * @return array<string, mixed>
     */
    public function row(array $governorate, ?User $account): array
    {
        return [
            'governorate_id' => $governorate['id'],
            'governorate' => $governorate['name'],
            'status' => $account === null ? 'none' : ($account->is_active ? 'active' : 'inactive'),
            'account' => $account === null ? null : [
                'id' => $account->id,
                'name' => $account->name,
                'username' => $account->username,
                'must_change_password' => $account->must_change_password,
                'two_factor_enabled' => $account->two_factor_confirmed_at !== null,
                'last_login_at' => $account->last_login_at?->toIso8601String(),
            ],
        ];
    }
}
