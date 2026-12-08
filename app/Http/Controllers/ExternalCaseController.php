<?php

namespace App\Http\Controllers;

use App\Enums\Permission;
use App\Http\Requests\ExternalCases\DestroyExternalCaseRequest;
use App\Http\Requests\ExternalCases\EditExternalCaseRequest;
use App\Http\Requests\ExternalCases\ExternalCaseIndexRequest;
use App\Http\Requests\ExternalCases\ShowExternalCaseRequest;
use App\Http\Requests\ExternalCases\UpdateExternalCaseRequest;
use App\Services\ExternalCases\ExternalCaseListService;
use App\Services\ExternalCases\ExternalCasePageService;
use App\Services\ExternalCases\ExternalCasePresenter;
use App\Services\ExternalCases\ExternalCaseService;
use App\Support\GovernorateAccess;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;
use Inertia\Response;

class ExternalCaseController extends Controller
{
    public function index(ExternalCaseIndexRequest $request, ExternalCaseListService $list): Response
    {
        $user = $request->user();

        return Inertia::render('external-cases/index', [
            'cases' => $list->page($request->filters(), $user, $request->perPage()),
            'filters' => $request->filters()->used(),
            'options' => $list->options($user),
            'can' => [
                'create' => $request->canCreate(),
                'export' => $request->canExport(),
                'all_governorates' => GovernorateAccess::seesAll($user, Permission::ExternalCasesAllGovernorates),
            ],
        ]);
    }

    public function show(ShowExternalCaseRequest $request, ExternalCasePageService $pages): Response
    {
        return Inertia::render('external-cases/show', [
            ...$pages->show($request->externalCase(), $request->user()),
            'can' => [
                'update' => $request->canUpdate(),
                'delete' => $request->canDelete(),
                'print' => $request->canPrint(),
                'review' => $request->canReview(),
            ],
            'status' => $request->session()->get('status'),
        ]);
    }

    /** Only a pending request opens for editing; the policy refuses everyone but the super admin, who is sent back with the reason. */
    public function edit(EditExternalCaseRequest $request, ExternalCasePresenter $presenter): Response|RedirectResponse
    {
        $case = $request->externalCase();

        if (! $request->isPending()) {
            return to_route('external-cases.show', $case->getKey())->with('status', __('external_cases.errors.not_pending_update'));
        }

        return Inertia::render('external-cases/edit', $presenter->editForm($case));
    }

    public function update(UpdateExternalCaseRequest $request, ExternalCaseService $service): RedirectResponse
    {
        $case = $request->externalCase();
        $service->update($case->id, $request->fields(), $request->user());

        return to_route('external-cases.show', $case->id)->with('status', __('external_cases.updated'));
    }

    public function destroy(DestroyExternalCaseRequest $request, ExternalCaseService $service): RedirectResponse
    {
        $service->delete($request->externalCase()->id);

        return to_route('external-cases.index')->with('status', __('external_cases.deleted'));
    }
}
