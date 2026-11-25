<?php

namespace App\Http\Controllers;

use App\Enums\Permission;
use App\Http\Requests\Reports\PersonReportRequest;
use App\Services\Reports\DataQualityReportService;
use App\Services\Reports\ListReportService;
use App\Services\Reports\PersonReportOptions;
use App\Services\Reports\StructureReportService;
use App\Services\Reports\TaskReportService;
use Inertia\Inertia;
use Inertia\Response;

/** FR-RPT-03, FR-RPT-04 and FR-RPT-07. Every route needs reports.view; the quality report also data_review.manage. */
class PersonReportController extends Controller
{
    public function __construct(private readonly PersonReportOptions $options) {}

    public function structure(PersonReportRequest $request, StructureReportService $reports): Response
    {
        return $this->page($request, 'structure', $reports->report($request->filters()));
    }

    public function tasks(PersonReportRequest $request, TaskReportService $reports): Response
    {
        return $this->page($request, 'tasks', $reports->report($request->filters()));
    }

    public function lists(PersonReportRequest $request, ListReportService $reports): Response
    {
        return $this->page($request, 'lists', $reports->report($request->filters()));
    }

    public function quality(PersonReportRequest $request, DataQualityReportService $reports): Response
    {
        return $this->page($request, 'quality', $reports->report($request->filters()));
    }

    /** @param  array<string, mixed>  $report */
    private function page(PersonReportRequest $request, string $name, array $report): Response
    {
        return Inertia::render("reports/persons/{$name}", [
            'report' => $report,
            'filters' => $request->filters()->toArray(),
            'options' => $this->options->all(),
            'canExport' => $request->user()?->can(Permission::ReportsExport->value) ?? false,
        ]);
    }
}
