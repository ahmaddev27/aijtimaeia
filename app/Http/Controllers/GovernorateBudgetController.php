<?php

namespace App\Http\Controllers;

use App\Enums\Permission;
use App\Http\Requests\Budgets\ShowGovernorateBudgetRequest;
use App\Http\Requests\Budgets\StoreBudgetEntryRequest;
use App\Http\Resources\BudgetEntryResource;
use App\Services\Budgets\BudgetLedgerService;
use App\Services\Budgets\BudgetLineRef;
use App\Services\Budgets\BudgetMonth;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;
use Inertia\Response;

/** The ledger of one governorate or one fund: its figures of this month, its lines, and the form that adds an extra balance or a correction. */
class GovernorateBudgetController extends Controller
{
    public function __construct(private readonly BudgetLedgerService $budgets) {}

    public function show(ShowGovernorateBudgetRequest $request, int $governorate): Response
    {
        return $this->page($request, BudgetLineRef::governorate($governorate));
    }

    public function showFund(ShowGovernorateBudgetRequest $request, int $fund): Response
    {
        return $this->page($request, BudgetLineRef::fund($fund));
    }

    public function store(StoreBudgetEntryRequest $request): RedirectResponse
    {
        $line = $request->line();
        $this->budgets->name($line);
        $this->budgets->recordExtra($request->user(), $line, $request->currency(), $request->amount(), $request->entryDate(), $request->note());

        return back()->with('status', __('budgets.status.saved'));
    }

    private function page(ShowGovernorateBudgetRequest $request, BudgetLineRef $line): Response
    {
        $month = BudgetMonth::current();

        return Inertia::render('budgets/governorate', [
            'line' => ['kind' => $line->isFund() ? 'fund' : 'governorate', 'id' => $line->isFund() ? $line->fundId : $line->governorateId, 'name' => $this->budgets->name($line)],
            'month' => [...$month->toArray(), 'name' => $month->name()],
            'figures' => $this->budgets->figures($line, $month),
            'entries' => BudgetEntryResource::collection($this->budgets->entries($line)),
            'canManage' => $request->user()?->can(Permission::BudgetsManage->value) ?? false,
        ]);
    }
}
