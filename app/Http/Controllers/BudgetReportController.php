<?php

namespace App\Http\Controllers;

use App\Enums\Permission;
use App\Http\Requests\Budgets\BudgetReportRequest;
use App\Services\Budgets\BudgetReportService;
use Inertia\Inertia;
use Inertia\Response;

/** The budget report of every governorate. It needs budgets.view; the export buttons also need reports.export. */
class BudgetReportController extends Controller
{
    public function index(BudgetReportRequest $request, BudgetReportService $reports): Response
    {
        $filters = $request->filters();

        return Inertia::render('budgets/index', [
            'report' => $reports->report($filters),
            'governorates' => $reports->governorates(),
            // An object, so an empty period serializes as {} and not [].
            'filters' => (object) $filters->toArray(),
            'canExport' => $request->user()?->can(Permission::ReportsExport->value) ?? false,
        ]);
    }
}
