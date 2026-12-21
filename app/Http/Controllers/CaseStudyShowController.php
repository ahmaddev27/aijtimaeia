<?php

namespace App\Http\Controllers;

use App\Http\Requests\CaseStudies\ShowCaseStudyRequest;
use App\Services\CaseStudies\CaseStudyPageService;
use App\Services\CaseStudies\CaseStudyRepeatPanelService;
use App\Services\Correspondences\StudyCorrespondenceService;
use Inertia\Inertia;
use Inertia\Response;

class CaseStudyShowController extends Controller
{
    public function show(ShowCaseStudyRequest $request, CaseStudyPageService $pages, StudyCorrespondenceService $panel, CaseStudyRepeatPanelService $repeat, int $caseStudy): Response
    {
        $study = $pages->find($caseStudy) ?? abort(404);
        $user = $request->user() ?? abort(401);

        return Inertia::render('case-studies/show', [
            'study' => $study,
            'can_print' => $request->canPrint(),
            'correspondence' => $panel->build($study, $user, $request->boolean('send')),
            'repeat' => $repeat->build($caseStudy, $user),
            // Loaded when the «صرف جديد» dialog opens, never on a plain view of the page.
            'repeat_budget' => Inertia::optional(fn () => $repeat->budget($caseStudy, $user)),
            'can_update' => $request->canUpdate(),
            'can_delete' => $request->canDelete(),
            'can_delete_disbursed' => $request->canDeleteDisbursed(),
            'status' => $request->session()->get('status'),
            // The id of a letter that was just created from this page: the page downloads its PDF once.
            'print' => $request->session()->get('print'),
        ]);
    }
}
