<?php

namespace App\Http\Controllers;

use App\Enums\CaseStudyStatus;
use App\Enums\Permission;
use App\Http\Requests\CaseStudies\BulkDeleteCaseStudiesRequest;
use App\Http\Requests\CaseStudies\CaseStudyExportRequest;
use App\Http\Requests\CaseStudies\CaseStudyIndexRequest;
use App\Http\Requests\CaseStudies\DestroyCaseStudyRequest;
use App\Http\Requests\CaseStudies\UpdateCaseStudyRequest;
use App\Services\CaseStudies\BulkCaseStudyDeletionService;
use App\Services\CaseStudies\CaseStudyDeletionService;
use App\Services\CaseStudies\DisbursementCorrectionService;
use App\Services\CaseStudyEditService;
use App\Services\CaseStudyListService;
use App\Services\Correspondences\CorrespondenceService;
use App\Services\Export\Definitions\CaseStudiesExport;
use App\Services\Export\ExportActor;
use App\Services\Export\ExportFormat;
use App\Services\Export\ExportManager;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

class CaseStudyController extends Controller
{
    public function index(CaseStudyIndexRequest $request, CaseStudyListService $list, CorrespondenceService $correspondences): Response
    {
        $filters = $request->filters();
        $sort = $request->sortColumn();
        $direction = $request->sortDirection();

        $canCorrespond = (bool) $request->user()?->can(Permission::CorrespondencesCreate->value);

        return Inertia::render('case-studies/index', [
            'studies' => $list->page($filters, $sort, $direction, $request->perPage(), $canCorrespond),
            'filters' => $filters->used(),
            // Why the typed text cannot be searched yet (the list is then empty); null once it can.
            'searchError' => $request->searchError(),
            'sort' => $sort,
            'dir' => $direction,
            'options' => $list->options(),
            'can' => [
                'create' => (bool) $request->user()?->can('case_studies.create'),
                'import' => (bool) $request->user()?->can(Permission::CaseStudiesImport->value),
                'export' => (bool) $request->user()?->can('case_studies.export'),
                'correspond' => $canCorrespond,
                'view_letters' => (bool) $request->user()?->can(Permission::CorrespondencesView->value),
                'update' => (bool) $request->user()?->can(Permission::CaseStudiesUpdate->value),
                'delete' => (bool) $request->user()?->can(Permission::CaseStudiesDelete->value),
                // Deleting a disbursed study also needs the permission to revert a disbursement (CaseStudyPolicy::delete).
                'delete_disbursed' => $request->canDeleteDisbursed(),
                'print' => (bool) $request->user()?->can(Permission::CaseStudiesPrint->value),
                'disburse' => (bool) $request->user()?->can(Permission::DisbursementsApprove->value),
                'monthly_sheet' => $request->user()->can(Permission::CaseStudiesView->value) && $request->user()->can(Permission::CaseStudiesExport->value),
            ],
            'recipient_set' => $correspondences->isRecipientSet(),
            // The words of a disabled «إرسال مراسلة» icon, so the list never keeps its own copy of the rules' texts.
            'send_notes' => [
                'needs_approval' => __('correspondences.needs_approval'),
                'letter_not_viewable' => __('correspondences.letter_not_viewable'),
                'not_eligible' => __('correspondences.not_eligible'),
                'not_pending_update' => __('case_studies.errors.not_pending_update'),
                'delete_needs_revert' => __('case_studies.errors.delete_needs_revert'),
            ],
            'status' => $request->session()->get('status'),
            // The id of a letter that was just created from the list: the page downloads its PDF once.
            'print' => $request->session()->get('print'),
        ]);
    }

    /** A pending and a disbursed study open for editing; a rejected one goes back to its page with the reason. */
    public function edit(Request $request, CaseStudyEditService $editor, DisbursementCorrectionService $disbursements, int $caseStudy): Response|RedirectResponse
    {
        $data = $editor->formData($caseStudy) ?? abort(404);

        if (! CaseStudyStatus::from($data['status'])->isEditable()) {
            return $this->toStudyPage($request, $caseStudy)->with('error', __('case_studies.errors.not_pending_update'));
        }

        return Inertia::render('case-studies/edit', [
            'study' => $data,
            'options' => $editor->formOptions((int) $data['values']['sender_committee_id'] ?: null),
            // The payment that was made, with its own permission; null while the study is pending.
            'disbursement' => $disbursements->forForm($caseStudy, $request->user() ?? abort(401)),
        ]);
    }

    public function update(UpdateCaseStudyRequest $request, CaseStudyEditService $editor, int $caseStudy): RedirectResponse
    {
        $letter = $editor->update($caseStudy, $request->fields(), $request->user() ?? abort(401), $request->correction());

        return $this->toStudyPage($request, $caseStudy)
            ->with('status', $letter === null ? __('case_studies.updated') : __('case_studies.updated_letter', ['letter' => $letter]));
    }

    public function destroy(DestroyCaseStudyRequest $request, CaseStudyDeletionService $deletion, int $caseStudy): RedirectResponse
    {
        $deletion->delete($caseStudy, $request->user() ?? abort(401), $request->validated('reason'));

        return redirect($request->landingUrl())->with('status', __('case_studies.deleted'));
    }

    public function bulkDestroy(BulkDeleteCaseStudiesRequest $request, BulkCaseStudyDeletionService $deletion): RedirectResponse
    {
        $count = $deletion->delete($request->studyIds(), $request->user() ?? abort(401), $request->reason());

        return redirect($request->landingUrl())->with('status', __('case_studies.bulk_delete.done', ['count' => $count]));
    }

    public function export(CaseStudyExportRequest $request, ExportManager $exports, CaseStudiesExport $definition): StreamedResponse
    {
        $prepared = $exports->prepare(
            $definition,
            ExportFormat::Xlsx,
            $definition->forFilters($request->filters()),
            ExportActor::fromUser($request->user()),
        );

        return response()->streamDownload(
            $prepared->stream,
            $prepared->fileName,
            ['Content-Type' => $prepared->contentType, 'Cache-Control' => 'no-store'],
        );
    }

    /** The study's page, or (without case_studies.view, which would 403) the page the user came from. */
    private function toStudyPage(Request $request, int $caseStudy): RedirectResponse
    {
        return $request->user()?->can(Permission::CaseStudiesView->value)
            ? redirect()->route('case-studies.show', $caseStudy)
            : redirect()->back(fallback: route('dashboard'));
    }
}
