<?php

namespace App\Actions\Fortify;

use App\Enums\AuditEvent;
use App\Models\User;
use App\Repositories\Contracts\UserRepository;
use App\Services\Audit\AuditLogger;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;

class AuthenticateUser
{
    public function __construct(
        private readonly UserRepository $users,
        private readonly AuditLogger $audit,
    ) {}

    /** @throws ValidationException the password is correct but it is a temporary one that outlived its hours */
    public function __invoke(Request $request): ?User
    {
        $user = $this->users->findByUsername((string) $request->input('username'));

        $password = (string) $request->input('password');

        if ($user === null) {
            // One hash of equal cost keeps response time similar for unknown usernames.
            Hash::make($password);

            return null;
        }

        if (! Hash::check($password, $user->password)) {
            return null;
        }

        if ($user->is_active && $this->temporaryPasswordExpired($user)) {
            $this->refuseExpired($user, $request);
        }

        return $user->is_active ? $user : null;
    }

    private function temporaryPasswordExpired(User $user): bool
    {
        $setAt = $user->temporary_password_set_at;

        return $user->must_change_password
            && $setAt !== null
            && $setAt->addHours((int) config('auth.temporary_password_hours'))->isPast();
    }

    /** Only the internal id and the address are audited; the refusal comes only after the password proved correct, so it reveals nothing to a guesser. */
    private function refuseExpired(User $user, Request $request): never
    {
        $this->audit->auth(AuditEvent::LoginFailed, (int) $user->getKey(), $request->ip(), 'temporary_password_expired');

        throw ValidationException::withMessages(['username' => trans('auth.temporary_password_expired')]);
    }
}
