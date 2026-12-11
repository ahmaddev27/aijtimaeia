<?php

namespace App\Services;

use App\Enums\AuditEvent;
use App\Enums\AuditLogName;
use App\Models\User;
use App\Services\Audit\AuditLogger;
use Illuminate\Support\Facades\DB;

class PasswordService
{
    public function __construct(private readonly AuditLogger $audit) {}

    /** A user's own change, including the forced one after an admin reset; the entry holds the internal id only. */
    public function change(User $user, string $newPassword): void
    {
        DB::transaction(function () use ($user, $newPassword): void {
            $user->forceFill([
                'password' => $newPassword,
                'must_change_password' => false,
                'temporary_password_set_at' => null,
            ])->save();

            $this->audit->event(AuditLogName::User, AuditEvent::PasswordChanged, $user);
        });
    }
}
