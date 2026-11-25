<?php

namespace App\Http\Controllers;

use App\Enums\Permission;
use App\Http\Requests\Reports\CaseStudyReportRequest;
use App\Services\Reports\CaseStudyReportOptions;
use App\Services\Reports\CaseStudyReportService;
use App\Services\Reports\DisbursementReportService;
use Inertia\Inertia;
use Inertia\Response;

/** FR-RPT-05 and FR-RPT-06. Every route needs reports.view; the export buttons need reports.export. */
class CaseStudyReportController extends Controller
{
    public function __construct(private readonly CaseStudyReportOptions $options) {}

    public function caseStudies(CaseStudyReportRequest $request, CaseStudyReportService $reports): Response
    {
        $filters = $request->filters();

        return Inertia::render('reports/case-studies/index', [
            'report' => $reports->report($filters),
            'filters' => $filters->toArray(),
            'options' => $this->options->all(withStatus: true),
            'canExport' => $request->user()?->can(Permission::ReportsExport->value) ?? false,
            // The numbers link to the case-study list, which has its own permission.
            'canViewList' => $request->user()?->can(Permission::CaseStudiesView->value) ?? false,
            // The numbers link to the case-study list, which has its own permission.
            'canViewList' => $request->user()?->can(Permission::CaseStudiesView->value) ?? false,
            // The numbers link to the case-study list, which has its own permission.
            'canViewList' => $request->user()?->can(Permission::CaseStudiesView->value) ?? false,
        ]);
    }

    public function disbursements(CaseStudyReportRequest $request, DisbursementReportService $reports): Response
    {
        $filters = $request->filters();

        return Inertia::render('reports/case-studies/disbursements', [
            'report' => $reports->report($filters),
            'filters' => $filters->toArray(),
            'options' => $this->options->all(withStatus: false),
            'canExport' => $request->user()?->can(Permission::ReportsExport->value) ?? false,
        ]);
    }
}
