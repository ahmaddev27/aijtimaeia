<?php

namespace App\Http\Controllers;

use App\Enums\Currency;
use App\Enums\Permission;
use App\Http\Requests\Budgets\BudgetReportRequest;
use App\Services\Budgets\BudgetMonth;
use App\Services\Budgets\BudgetReportService;
use Inertia\Inertia;
use Inertia\Response;

/** The monthly budget report of one currency. It needs budgets.view; the export buttons also need reports.export. */
class BudgetReportController extends Controller
{
    public function index(BudgetReportRequest $request, BudgetReportService $reports): Response
    {
        $period = $request->period();

        return Inertia::render('budgets/index', [
            'report' => $reports->report($period),
            'period' => [...$period->toArray(), 'month_name' => $period->month->name(), 'currency_label' => $period->currency->label()],
            'options' => self::options(),
            'canExport' => $request->user()?->can(Permission::ReportsExport->value) ?? false,
            'canManage' => $request->user()?->can(Permission::BudgetsManage->value) ?? false,
        ]);
    }

    /** @return array{months: list<array{value: int, label: string}>, years: list<int>, currencies: list<array{value: string, label: string}>} */
    public static function options(): array
    {
        $year = BudgetMonth::current()->year;

        return [
            'months' => array_map(fn (int $number, string $name): array => ['value' => $number, 'label' => $name], array_keys(BudgetMonth::NAMES), BudgetMonth::NAMES),
            'years' => range($year - 3, $year + 1),
            'currencies' => array_map(fn (Currency $currency): array => ['value' => $currency->value, 'label' => $currency->label()], Currency::cases()),
        ];
    }
}
