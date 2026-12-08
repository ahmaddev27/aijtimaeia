<?php

namespace App\Http\Controllers;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/** The root URL shows no page: it sends the visitor straight to where they belong, in one hop. */
class HomeRedirectController extends Controller
{
    public function __invoke(Request $request): RedirectResponse
    {
        $user = $request->user();

        return redirect()->route(match (true) {
            $user === null => 'login',
            $user->isGovernorateAccount() => 'governorate.member-requests.index',
            default => 'dashboard',
        });
    }
}
