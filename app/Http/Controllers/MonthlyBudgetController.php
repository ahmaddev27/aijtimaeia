<?php

namespace App\Http\Controllers;

use App\Http\Requests\Budgets\MonthlyBudgetRequest;
use App\Http\Requests\Budgets\SaveMonthlyBudgetRequest;
use App\Services\Budgets\BudgetLedgerService;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;
use Inertia\Response;

/** «موازنة شهر»: the monthly amount of every line of one month and one currency, filled in one grid. */
class MonthlyBudgetController extends Controller
{
    public function __construct(private readonly BudgetLedgerService $budgets) {}

    public function edit(MonthlyBudgetRequest $request): Response
    {
        $period = $request->period();

        return Inertia::render('budgets/monthly', [
            'period' => [...$period->toArray(), 'month_name' => $period->month->name(), 'currency_label' => $period->currency->label()],
            'options' => BudgetReportController::options(),
            'grid' => $this->budgets->grid($period),
        ]);
    }

    public function update(SaveMonthlyBudgetRequest $request): RedirectResponse
    {
        $period = $request->period();
        $this->budgets->saveMonth($request->user(), $period, $request->amounts(), $request->note());

        return to_route('budgets.monthly.edit', $period->toArray())->with('status', __('budgets.status.month_saved'));
    }
}
