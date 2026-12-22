<?php

namespace App\Http\Controllers;

use App\Enums\Permission;
use App\Http\Requests\ExternalCases\DestroyExternalCaseRequest;
use App\Http\Requests\ExternalCases\EditExternalCaseRequest;
use App\Http\Requests\ExternalCases\ExternalCaseIndexRequest;
use App\Http\Requests\ExternalCases\ShowExternalCaseRequest;
use App\Http\Requests\ExternalCases\UpdateExternalCaseRequest;
use App\Models\ExternalCase;
use App\Services\Correspondences\CorrespondenceService;
use App\Services\Correspondences\ExternalCaseLetterStateService;
use App\Services\ExternalCases\ExternalCaseDeletionService;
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
    public function index(ExternalCaseIndexRequest $request, ExternalCaseListService $list, ExternalCaseLetterStateService $letters, CorrespondenceService $correspondences): Response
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
                'print' => $user->can(Permission::ExternalCasesPrint->value),
                'update' => $user->can(Permission::ExternalCasesUpdate->value),
                'delete' => $user->can(Permission::ExternalCasesDelete->value),
                // Deleting a disbursed case also needs the permission to revert a disbursement (ExternalCasePolicy::delete).
                'delete_disbursed' => $user->can('deleteDisbursed', ExternalCase::class),
                'correspond' => $user->can(Permission::CorrespondencesCreate->value),
                'view_letters' => $user->can(Permission::CorrespondencesView->value),
                'disburse' => $user->can(Permission::DisbursementsApprove->value),
            ],
            'recipient_set' => $correspondences->isRecipientSet(),
            'send_notes' => [...$letters->notes(), 'delete_needs_revert' => __('external_cases.errors.delete_needs_revert')],
            'status' => $request->session()->get('status'),
            // The id of a letter that was just created from the list: the page downloads its PDF once.
            'print' => $request->session()->get('print'),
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
            ],
            'status' => $request->session()->get('status'),
            // The id of a letter that was just created from this page: the page downloads its PDF once.
            'print' => $request->session()->get('print'),
        ]);
    }

    /** Only a case in no batch opens for editing; the policy refuses everyone but the super admin, who is sent back with the reason. */
    public function edit(EditExternalCaseRequest $request, ExternalCasePresenter $presenter): Response|RedirectResponse
    {
        $case = $request->externalCase();

        if (! $request->isEditable()) {
            return to_route('external-cases.show', $case->getKey())->with('status', __('external_cases.errors.in_batch_update'));
        }

        return Inertia::render('external-cases/edit', $presenter->editForm($case));
    }

    public function update(UpdateExternalCaseRequest $request, ExternalCaseService $service): RedirectResponse
    {
        $case = $request->externalCase();
        $service->update($case->id, $request->fields(), $request->user());

        return to_route('external-cases.show', $case->id)->with('status', __('external_cases.updated'));
    }

    public function destroy(DestroyExternalCaseRequest $request, ExternalCaseDeletionService $deletion): RedirectResponse
    {
        $deletion->delete($request->externalCase()->id, $request->user() ?? abort(401), $request->validated('reason'));

        return redirect($request->landingUrl())->with('status', __('external_cases.deleted'));
    }
}
