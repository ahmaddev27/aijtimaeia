<?php

namespace App\Http\Controllers;

use App\Enums\Currency;
use App\Enums\Permission;
use App\Http\Requests\Budgets\ShowGovernorateBudgetRequest;
use App\Http\Requests\Budgets\StoreBudgetEntryRequest;
use App\Http\Resources\BudgetEntryResource;
use App\Services\Budgets\GovernorateBudgetService;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;
use Inertia\Response;

/** The ledger of one governorate: its figures, its lines, and the form that adds an allocation or a correction. */
class GovernorateBudgetController extends Controller
{
    public function __construct(private readonly GovernorateBudgetService $budgets) {}

    public function show(ShowGovernorateBudgetRequest $request, int $governorate): Response
    {
        return Inertia::render('budgets/governorate', [
            'governorate' => ['id' => $governorate, 'name' => $this->budgets->name($governorate)],
            'figures' => $this->budgets->figures($governorate),
            'entries' => BudgetEntryResource::collection($this->budgets->entries($governorate)),
            'currencies' => array_map(fn (Currency $currency): array => ['value' => $currency->value, 'label' => $currency->label()], Currency::cases()),
            'canManage' => $request->user()?->can(Permission::BudgetsManage->value) ?? false,
        ]);
    }

    public function store(StoreBudgetEntryRequest $request, int $governorate): RedirectResponse
    {
        $this->budgets->name($governorate);
        $this->budgets->record($request->user(), $governorate, $request->currency(), $request->amount(), $request->entryDate(), $request->note());

        return to_route('budgets.governorates.show', $governorate)->with('status', __('budgets.status.saved'));
    }
}
