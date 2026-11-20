<?php

namespace App\Services;

use App\Models\User;

class PasswordService
{
    public function change(User $user, string $newPassword): void
    {
        $user->forceFill([
            'password' => $newPassword,
            'must_change_password' => false,
        ])->save();
    }
}
