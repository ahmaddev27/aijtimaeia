<?php

namespace App\Http\Controllers\Admin;

use App\Enums\Permission;
use App\Enums\PermissionGroup;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\Users\IndexUsersRequest;
use App\Http\Requests\Admin\Users\StoreUserRequest;
use App\Http\Requests\Admin\Users\UpdateTwoFactorExemptionRequest;
use App\Http\Requests\Admin\Users\UpdateUserAccessRequest;
use App\Http\Requests\Admin\Users\UpdateUserRequest;
use App\Http\Resources\Admin\UserResource;
use App\Models\User;
use App\Services\UserService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

class UserController extends Controller
{
    public function __construct(private readonly UserService $users) {}

    public function index(IndexUsersRequest $request): Response
    {
        return $this->listPage($request, openCreate: false);
    }

    /** The one create form is the dialog on the list; this address opens the list with it already open. */
    public function create(IndexUsersRequest $request): Response
    {
        return $this->listPage($request, openCreate: true);
    }

    private function listPage(IndexUsersRequest $request, bool $openCreate): Response
    {
        return Inertia::render('admin/users/index', [
            'users' => UserResource::collection($this->users->list($request->filters())),
            'filters' => (object) $request->filters(),
            'roles' => $this->users->filterRoleOptions($request->user()),
            'open_create' => $openCreate,
        ]);
    }

    public function store(StoreUserRequest $request): RedirectResponse
    {
        $created = $this->users->create($request->validated());

        return to_route('admin.users.show', $created['user'])
            ->with('status', trans('users.created'))
            ->with('generated_password', $created['password']);
    }

    public function show(Request $request, User $user): Response
    {
        Gate::authorize('manage', $user);
        $actor = $request->user();

        return Inertia::render('admin/users/show', [
            'user' => (new UserResource($user->loadMissing('roles:id,name')))->resolve(),
            'roleOptions' => $this->users->roleOptions($actor),
            'assignedRoles' => $user->roles->pluck('name')->values(),
            'directPermissions' => $user->permissions()->orderBy('name')->pluck('name')->values(),
            'permissionGroups' => $this->permissionGroups(),
            'effectivePermissions' => $this->users->effectivePermissions($user),
            'canToggleExemption' => $this->users->isSuperAdmin($actor),
            'twoFactorRequired' => (bool) config('auth.two_factor_required'),
            'isSelf' => $actor->is($user),
            'status' => $request->session()->get('status'),
            'generatedPassword' => $request->session()->get('generated_password'),
        ]);
    }

    public function update(UpdateUserRequest $request, User $user): RedirectResponse
    {
        $this->users->update($user, $request->validated());

        return back()->with('status', trans('users.updated'));
    }

    public function activate(User $user): RedirectResponse
    {
        Gate::authorize('manage', $user);
        $this->users->activate($user);

        return back()->with('status', trans('users.activated'));
    }

    public function deactivate(Request $request, User $user): RedirectResponse
    {
        Gate::authorize('manage', $user);
        $this->users->deactivate($user, $request->user());

        return back()->with('status', trans('users.deactivated'));
    }

    public function resetPassword(User $user): RedirectResponse
    {
        Gate::authorize('manage', $user);

        return back()
            ->with('status', trans('users.password_reset'))
            ->with('generated_password', $this->users->resetPassword($user));
    }

    public function resetTwoFactor(User $user): RedirectResponse
    {
        Gate::authorize('manage', $user);
        $this->users->resetTwoFactor($user);

        return back()->with('status', trans('users.two_factor_reset'));
    }

    public function updateTwoFactorExemption(UpdateTwoFactorExemptionRequest $request, User $user): RedirectResponse
    {
        $exempt = $request->boolean('exempt');
        $this->users->setTwoFactorExempt($user, $exempt);

        return back()->with('status', trans($exempt ? 'users.exemption_enabled' : 'users.exemption_disabled'));
    }

    public function updateAccess(UpdateUserAccessRequest $request, User $user): RedirectResponse
    {
        $this->users->syncAccess($user, $request->user(), $request->validated('roles'), $request->validated('permissions'));

        return back()->with('status', trans('users.access_updated'));
    }

    /**
     * The permission catalog grouped by its Arabic group label, for the checkbox matrix.
     *
     * @return list<array{label: string, permissions: list<array{name: string, label: string}>}>
     */
    private function permissionGroups(): array
    {
        return array_map(fn (PermissionGroup $group): array => [
            'label' => $group->label(),
            'permissions' => array_map(
                fn (Permission $permission): array => ['name' => $permission->value, 'label' => $permission->label()],
                Permission::inGroup($group),
            ),
        ], PermissionGroup::cases());
    }
}
