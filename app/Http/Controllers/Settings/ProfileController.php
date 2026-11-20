<?php

namespace App\Http\Controllers\Settings;

use App\Http\Controllers\Controller;
use App\Http\Requests\Settings\PasswordUpdateRequest;
use App\Services\PasswordService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class ProfileController extends Controller
{
    public function __construct(private readonly PasswordService $passwords) {}

    public function edit(Request $request): Response
    {
        return Inertia::render('settings/profile', [
            'mustChangePassword' => $request->user()->must_change_password,
            'status' => $request->session()->get('status'),
        ]);
    }

    public function updatePassword(PasswordUpdateRequest $request): RedirectResponse
    {
        $this->passwords->change($request->user(), $request->validated('password'));

        return to_route('profile.edit')->with('status', 'password-updated');
    }
}
