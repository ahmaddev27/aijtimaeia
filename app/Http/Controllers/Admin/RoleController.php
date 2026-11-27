<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\Roles\RenameRoleRequest;
use App\Http\Requests\Admin\Roles\StoreRoleRequest;
use App\Http\Requests\Admin\Roles\UpdateMatrixRequest;
use App\Services\RoleService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class RoleController extends Controller
{
    public function __construct(private readonly RoleService $roles) {}

    public function index(Request $request): Response
    {
        return Inertia::render('admin/roles/index', $this->roles->matrix($request->user()));
    }

    public function store(StoreRoleRequest $request): RedirectResponse
    {
        $this->roles->create($request->validated('name'));

        return back();
    }

    public function update(RenameRoleRequest $request, int $role): RedirectResponse
    {
        $this->roles->rename($role, $request->validated('name'));

        return back();
    }

    public function destroy(int $role): RedirectResponse
    {
        $this->roles->delete($role);

        return back();
    }

    public function updateMatrix(UpdateMatrixRequest $request): RedirectResponse
    {
        $this->roles->syncMatrix($request->desiredByRole(), $request->user());

        return back();
    }
}
