<?php

namespace App\Http\Controllers\Martyrs;

use App\Enums\Permission;
use App\Http\Controllers\Controller;
use App\Http\Requests\Martyrs\IndexMartyrsRequest;
use App\Http\Requests\Martyrs\SaveMartyrRequest;
use App\Services\Martyrs\MartyrPageService;
use App\Services\Martyrs\MartyrRecordService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use Inertia\Inertia;
use Inertia\Response;

class MartyrController extends Controller
{
    public function index(IndexMartyrsRequest $request, MartyrPageService $pages): Response
    {
        $user = $request->user();

        return Inertia::render('martyrs/index', [
            ...$pages->index($request->filters(), $request->perPage()),
            'can' => [
                'manage' => $user->can(Permission::MartyrsManage->value),
                'export' => $user->can(Permission::MartyrsExport->value),
            ],
            // The public routes are not registered while no public host is set.
            'public_url' => Route::has('intake.public.martyrs.start') ? route('intake.public.martyrs.start') : null,
            'status' => $request->session()->get('status'),
        ]);
    }

    public function create(MartyrPageService $pages): Response
    {
        return Inertia::render('martyrs/form', [
            ...$pages->createForm(),
            'submit_url' => route('martyrs.store', [], false),
            'method' => 'post',
            'cancel_url' => route('martyrs.index', [], false),
        ]);
    }

    public function store(SaveMartyrRequest $request, MartyrRecordService $records): RedirectResponse
    {
        $martyr = $records->create($request->toData(), $request->nationalId(), (int) $request->user()->getKey());

        return to_route('martyrs.show', $martyr->id)->with('status', __('martyrs_admin.flash.created'));
    }

    public function show(Request $request, MartyrPageService $pages, int $martyr): Response
    {
        return Inertia::render('martyrs/show', [
            ...$pages->show($martyr, (int) $request->user()->getKey()),
            'can' => ['manage' => $request->user()->can(Permission::MartyrsManage->value)],
            'status' => $request->session()->get('status'),
        ]);
    }

    public function edit(Request $request, MartyrPageService $pages, int $martyr): Response
    {
        return Inertia::render('martyrs/form', [
            ...$pages->editForm($martyr, (int) $request->user()->getKey()),
            'submit_url' => route('martyrs.update', $martyr, false),
            'method' => 'put',
            'cancel_url' => route('martyrs.show', $martyr, false),
        ]);
    }

    public function update(SaveMartyrRequest $request, MartyrRecordService $records, int $martyr): RedirectResponse
    {
        $records->update($martyr, $request->toData(), $request->nationalId(), (int) $request->user()->getKey());

        return to_route('martyrs.show', $martyr)->with('status', __('martyrs_admin.flash.updated'));
    }
}
