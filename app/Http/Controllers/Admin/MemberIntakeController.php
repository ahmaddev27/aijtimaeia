<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\Intake\ToggleGovernorateIntakeRequest;
use App\Services\Intake\GovernorateIntakeService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/** The «استقبال الطلبات» page: one open/closed switch per governorate the user may control. */
class MemberIntakeController extends Controller
{
    public function __construct(private readonly GovernorateIntakeService $intake) {}

    public function index(Request $request): Response
    {
        return Inertia::render('admin/member-intake/index', [
            'governorates' => $this->intake->controllableBy($request->user()),
        ]);
    }

    public function update(ToggleGovernorateIntakeRequest $request, int $governorate): RedirectResponse
    {
        $this->intake->setOpen($request->user(), $governorate, $request->open());

        return back()->with('status', __($request->open() ? 'intake.status.intake_opened' : 'intake.status.intake_closed'));
    }
}
