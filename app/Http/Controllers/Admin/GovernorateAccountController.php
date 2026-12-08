<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\GovernorateAccounts\StoreGovernorateAccountRequest;
use App\Models\User;
use App\Services\GovernorateAccounts\GovernorateAccountService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

class GovernorateAccountController extends Controller
{
    public function __construct(private readonly GovernorateAccountService $accounts) {}

    public function index(Request $request): Response
    {
        return Inertia::render('admin/governorate-accounts/index', [
            'rows' => $this->accounts->overview(),
            'can_create' => $request->user()->can('createGovernorateAccount', User::class),
            'status' => $request->session()->get('status'),
            'generatedPassword' => $request->session()->get('generated_password'),
            'generatedUsername' => $request->session()->get('generated_username'),
        ]);
    }

    public function store(StoreGovernorateAccountRequest $request): RedirectResponse
    {
        $created = $this->accounts->create($request->user(), $request->validated());

        return to_route('admin.governorate-accounts.index')
            ->with('status', trans('governorate_accounts.created'))
            ->with('generated_password', $created['password'])
            ->with('generated_username', $created['user']->username);
    }

    public function resetPassword(User $user): RedirectResponse
    {
        Gate::authorize('manageGovernorateAccount', $user);

        return to_route('admin.governorate-accounts.index')
            ->with('status', trans('users.password_reset'))
            ->with('generated_password', $this->accounts->resetPassword($user))
            ->with('generated_username', $user->username);
    }

    public function resetTwoFactor(User $user): RedirectResponse
    {
        Gate::authorize('manageGovernorateAccount', $user);
        $this->accounts->resetTwoFactor($user);

        return back()->with('status', trans('users.two_factor_reset'));
    }

    public function activate(User $user): RedirectResponse
    {
        Gate::authorize('manageGovernorateAccount', $user);
        $this->accounts->activate($user);

        return back()->with('status', trans('users.activated'));
    }

    public function deactivate(Request $request, User $user): RedirectResponse
    {
        Gate::authorize('manageGovernorateAccount', $user);
        $this->accounts->deactivate($user, $request->user());

        return back()->with('status', trans('users.deactivated'));
    }
}
