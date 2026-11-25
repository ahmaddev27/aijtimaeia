<?php

namespace App\Http\Controllers;

use App\Enums\Permission;
use App\Http\Requests\Disbursements\PendingListRequest;
use App\Services\PendingCaseStudyService;
use Inertia\Inertia;
use Inertia\Response;

class PendingCaseStudyController extends Controller
{
    /** The queue is read only; its Excel and PDF files come from the unified `exports/pending_case_studies`. */
    public function index(PendingListRequest $request, PendingCaseStudyService $pending): Response
    {
        $filters = $request->filters();

        return Inertia::render('disbursements/pending', [
            'cases' => $pending->page($filters, $request->page(), $request->perPage()),
            'filters' => $filters->toQuery(),
            'options' => $pending->options(),
            'canExport' => $request->user()->can(Permission::CaseStudiesExport->value),
        ]);
    }
}
