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

        return Inertia::render('case-studies/show', [
            'study' => $study,
            'can_print' => $request->canPrint(),
            'correspondence' => $panel->build($study, $request->user() ?? abort(401)),
            'repeat' => $repeat->build($caseStudy, $request->user() ?? abort(401)),
            'can_update' => $request->canUpdate(),
            'can_delete' => $request->canDelete(),
            'status' => $request->session()->get('status'),
            // The id of a letter that was just created from this page: the page downloads its PDF once.
            'print' => $request->session()->get('print'),
        ]);
    }
}
