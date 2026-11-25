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
        return Inertia::render('case-studies/show', [
            'study' => $pages->find($caseStudy) ?? abort(404),
            'history' => Inertia::defer(fn (): array => $pages->history($caseStudy, $request->historyPage()), 'history'),
            'can_print' => $request->canPrint(),
            'can_update' => $request->canUpdate(),
            'can_delete' => $request->canDelete(),
            'status' => $request->session()->get('status'),
        ]);
    }
}
