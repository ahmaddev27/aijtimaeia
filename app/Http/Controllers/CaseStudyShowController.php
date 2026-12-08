<?php

namespace App\Http\Controllers;

use App\Http\Requests\CaseStudies\ShowCaseStudyRequest;
use App\Services\CaseStudies\CaseStudyPageService;
use Inertia\Inertia;
use Inertia\Response;

class CaseStudyShowController extends Controller
{
    public function show(ShowCaseStudyRequest $request, CaseStudyPageService $pages, int $caseStudy): Response
    {
        $study = $pages->find($caseStudy) ?? abort(404);

        return Inertia::render('case-studies/show', [
            'study' => $study,
            'can_print' => $request->canPrint(),
            'can_correspond' => $request->canCorrespond($study),
            'can_update' => $request->canUpdate(),
            'can_delete' => $request->canDelete(),
            'status' => $request->session()->get('status'),
        ]);
    }
}
