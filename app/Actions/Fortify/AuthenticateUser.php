<?php

namespace App\Actions\Fortify;

use App\Models\User;
use App\Repositories\Contracts\UserRepository;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;

class AuthenticateUser
{
    public function __construct(private readonly UserRepository $users) {}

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

        return $user->is_active ? $user : null;
    }
}
