<?php

namespace App\Exceptions;

use Illuminate\Http\RedirectResponse;
use RuntimeException;

/**
 * A refused role operation. The message is Arabic and safe to show; the screen gets it
 * back as a form error instead of an error page.
 */
class RoleOperationException extends RuntimeException
{
    public static function assigned(int $usersCount): self
    {
        return new self(__('roles.errors.assigned', ['count' => $usersCount]));
    }

    public static function superAdminLocked(): self
    {
        return new self(__('roles.errors.super_admin_locked'));
    }

    public static function exceedsOwnAccess(): self
    {
        return new self(__('roles.errors.exceeds_own_access'));
    }

    public static function builtInLocked(): self
    {
        return new self(__('roles.errors.built_in_locked'));
    }

    public function render(): RedirectResponse
    {
        return redirect()->back()->withErrors(['role' => $this->getMessage()]);
    }
}
