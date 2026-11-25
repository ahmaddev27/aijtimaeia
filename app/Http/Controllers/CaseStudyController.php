<?php

namespace App\Http\Controllers;

use App\Http\Requests\CaseStudies\CaseStudyIndexRequest;
use App\Services\CaseStudyEditService;
use App\Services\CaseStudyListService;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;
use Inertia\Response;

class CaseStudyController extends Controller
{
    public function index(CaseStudyIndexRequest $request, CaseStudyListService $list): Response
    {
        $filters = $request->filters();
        $sort = $request->sortColumn();
        $direction = $request->sortDirection();

        return Inertia::render('case-studies/index', [
            'studies' => $list->page($filters, $sort, $direction, $request->perPage()),
            'filters' => $filters->used(),
            'sort' => $sort,
            'dir' => $direction,
            'options' => $list->options(),
            'can' => [
                'export' => (bool) $request->user()?->can('case_studies.export'),
            ],
        ]);
    }

    public function destroy(CaseStudyEditService $editor, int $caseStudy): RedirectResponse
    {
        $editor->delete($caseStudy);

        return redirect()->route('case-studies.index')->with('status', __('case_studies.deleted'));
    }
}
