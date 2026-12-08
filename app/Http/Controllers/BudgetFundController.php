<?php

namespace App\Http\Controllers;

use App\Http\Requests\Budgets\StoreBudgetFundRequest;
use App\Http\Requests\Budgets\UpdateBudgetFundRequest;
use App\Services\Budgets\BudgetFundService;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;
use Inertia\Response;

/** The funds of the budget: the list, a new fund, and switching one on or off. There is no delete. */
class BudgetFundController extends Controller
{
    public function __construct(private readonly BudgetFundService $funds) {}

    public function index(): Response
    {
        return Inertia::render('budgets/funds', [
            'funds' => $this->funds->listing(),
        ]);
    }

    public function store(StoreBudgetFundRequest $request): RedirectResponse
    {
        $this->funds->create($request->user(), $request->name());

        return back()->with('status', __('budgets.status.fund_added'));
    }

    public function update(UpdateBudgetFundRequest $request, int $fund): RedirectResponse
    {
        $this->funds->setActive($request->user(), $fund, $request->active());

        return back()->with('status', __('budgets.status.fund_updated'));
    }
}
