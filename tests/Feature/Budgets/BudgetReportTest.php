<?php

use App\Enums\Currency;
use App\Http\Middleware\HandleInertiaRequests;
use App\Models\CaseStudy;
use App\Models\Governorate;
use App\Services\Budgets\BudgetFilters;
use App\Services\Budgets\BudgetReportService;
use App\Services\DisbursementService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Support\AuthorizationHelpers;
use Tests\Support\BudgetTestKit as Kit;
use Tests\Support\FakeViteManifest;

uses(RefreshDatabase::class);

beforeEach(function () {
    Cache::flush();
    FakeViteManifest::install();
    $this->gaza = Governorate::factory()->create();
    $this->north = Governorate::factory()->create();
});

afterEach(fn () => FakeViteManifest::remove());

/** @return array<string, array<string, mixed>> the report rows keyed by «governorate id|currency» */
function budgetRows(?BudgetFilters $filters = null): array
{
    $rows = app(BudgetReportService::class)->report($filters ?? new BudgetFilters)['rows'];

    return collect($rows)->keyBy(fn (array $row): string => $row['governorate_id'].'|'.$row['currency'])->all();
}

it('adds the ledger and both kinds of disbursed letters on one line per governorate and currency', function () {
    Kit::entry($this->gaza->id, Currency::Usd, '1000.00');
    Kit::entry($this->gaza->id, Currency::Usd, '-100.00', '2026-01-11', 'تصحيح');
    Kit::study($this->gaza->id, Currency::Usd, '250.10');
    Kit::external($this->gaza->id, Currency::Usd, '49.90');

    $row = budgetRows()[$this->gaza->id.'|USD'];

    expect($row)->toMatchArray([
        'allocated' => '900.00', 'studies' => '250.10', 'external' => '49.90', 'spent' => '300.00', 'remaining' => '600.00',
    ]);
});

it('never adds two currencies together, in a row or in a total', function () {
    Kit::entry($this->gaza->id, Currency::Usd, '100.00');
    Kit::entry($this->gaza->id, Currency::Ils, '400.00');
    Kit::entry($this->north->id, Currency::Usd, '50.00');
    Kit::study($this->gaza->id, Currency::Ils, '30.00');

    $report = app(BudgetReportService::class)->report(new BudgetFilters);
    $totals = collect($report['totals'])->keyBy('currency');

    expect($report['rows'])->toHaveCount(3)
        ->and($totals->keys()->all())->toBe(['USD', 'ILS'])
        ->and($totals['USD'])->toMatchArray(['name' => 'الإجمالي', 'allocated' => '150.00', 'spent' => '0.00', 'remaining' => '150.00'])
        ->and($totals['ILS'])->toMatchArray(['allocated' => '400.00', 'spent' => '30.00', 'remaining' => '370.00']);
});

it('follows a disbursement through reject and revert to the cent', function () {
    $admin = AuthorizationHelpers::superAdmin();
    $service = app(DisbursementService::class);
    Kit::entry($this->gaza->id, Currency::Usd, '1000.00');
    $first = Kit::pendingStudy($this->gaza->id);
    $second = Kit::pendingStudy($this->gaza->id);
    $rejected = Kit::pendingStudy($this->gaza->id);
    $remaining = fn (): string => budgetRows()[$this->gaza->id.'|USD']['remaining'];

    $service->approve($first->id, $admin, '100.50', 'USD');
    $service->approve($second->id, $admin, '0.10', 'USD');
    expect($remaining())->toBe('899.40');

    $service->reject($rejected->id, $admin, 'سبب تجريبي');
    expect($remaining())->toBe('899.40');

    $service->revert($first->id, $admin, 'تصحيح خطأ');
    expect($remaining())->toBe('999.90');

    $service->approve($first->id, $admin, '40.00', 'USD');
    expect($remaining())->toBe('959.90')
        ->and(budgetRows()[$this->gaza->id.'|USD']['studies'])->toBe('40.10');
});

it('drops a reverted humanitarian disbursement out of the spent figure', function () {
    $committee = AuthorizationHelpers::superAdmin();
    $case = Kit::batched($this->gaza->id, Currency::Ils, '75.25');
    Kit::entry($this->gaza->id, Currency::Ils, '100.00');

    $this->actingAs($committee)->post(route('external-disbursements.approve', $case))->assertRedirect();
    expect(budgetRows()[$this->gaza->id.'|ILS']['external'])->toBe('75.25');

    $this->post(route('external-disbursements.revert', $case), ['reason' => 'تصحيح خطأ'])->assertRedirect();
    expect(budgetRows()[$this->gaza->id.'|ILS']['external'])->toBe('0.00')
        ->and(budgetRows()[$this->gaza->id.'|ILS']['remaining'])->toBe('100.00');
});

it('counts entries by their date and spending by the Gaza day of the disbursement inside a period', function () {
    Kit::entry($this->gaza->id, Currency::Usd, '1000.00', '2026-01-10');
    Kit::entry($this->gaza->id, Currency::Usd, '500.00', '2026-02-10');
    Kit::study($this->gaza->id, Currency::Usd, '200.00', '2026-01-20 09:00:00');
    Kit::external($this->gaza->id, Currency::Usd, '50.00', '2026-02-20 09:00:00');
    // 21:30 UTC is 23:30 in Gaza on the 28th, so it is in February; 22:30 UTC is already March 1st there.
    Kit::study($this->gaza->id, Currency::Usd, '7.00', '2026-02-28 21:30:00');
    Kit::study($this->gaza->id, Currency::Usd, '900.00', '2026-02-28 22:30:00');
    $key = $this->gaza->id.'|USD';

    $february = budgetRows(new BudgetFilters('2026-02-01', '2026-02-28'))[$key];
    $cumulative = budgetRows()[$key];

    expect($february)->toMatchArray(['allocated' => '500.00', 'studies' => '7.00', 'external' => '50.00', 'spent' => '57.00', 'remaining' => '443.00'])
        ->and($cumulative)->toMatchArray(['allocated' => '1500.00', 'studies' => '1107.00', 'external' => '50.00', 'remaining' => '343.00']);
});

it('lists a governorate that spent with no allocation and shows its remaining as negative', function () {
    Kit::study($this->north->id, Currency::Ils, '120.00');

    $row = budgetRows()[$this->north->id.'|ILS'];

    expect($row)->toMatchArray(['allocated' => '0.00', 'spent' => '120.00', 'remaining' => '-120.00']);
});

it('leaves out letters that are not disbursed and governorates with nothing at all', function () {
    Kit::pendingStudy($this->gaza->id);
    Kit::rejectedStudy($this->gaza->id);

    expect(budgetRows())->toBe([]);
});

it('serves the report page with the rows, the totals and the period', function () {
    Kit::entry($this->gaza->id, Currency::Usd, '100.00', '2026-02-10');
    $viewer = Kit::user('budgets.view', 'reports.export');

    $this->actingAs($viewer)->get(route('budgets.index', ['from' => '2026-02-01', 'to' => '2026-02-28']))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('budgets/index')
            ->where('filters', ['from' => '2026-02-01', 'to' => '2026-02-28'])
            ->where('report.rows.0.name', $this->gaza->name)
            ->where('report.rows.0.allocated', '100.00')
            ->where('report.totals.0.currency', 'USD')
            ->where('canExport', true)
            ->has('governorates', 2));
});

it('refuses a period that ends before it starts', function () {
    $this->actingAs(Kit::user('budgets.view'))->get(route('budgets.index', ['from' => '2026-03-01', 'to' => '2026-02-01']))
        ->assertSessionHasErrors('to');
});

it('answers 403 on the report page without budgets.view', function () {
    $this->actingAs(Kit::user('reports.view'))->get(route('budgets.index'))->assertForbidden();
});

it('keeps spending of a letter with no governorate on an unassigned line, last, and in the total', function () {
    Kit::entry($this->gaza->id, Currency::Usd, '100.00');
    CaseStudy::factory()->disbursed()->create(['governorate_id' => null, 'currency' => Currency::Usd, 'amount' => '30.00', 'disbursed_at' => '2026-01-20 09:00:00']);

    $report = app(BudgetReportService::class)->report(new BudgetFilters);

    expect(array_column($report['rows'], 'name'))->toBe([$this->gaza->name, __('budgets.unknown_governorate')])
        ->and($report['rows'][1]['governorate_id'])->toBe(0)
        ->and($report['rows'][1]['spent'])->toBe('30.00')
        ->and($report['rows'][1]['remaining'])->toBe('-30.00')
        ->and($report['totals'][0]['allocated'])->toBe('100.00')
        ->and($report['totals'][0]['spent'])->toBe('30.00')
        ->and($report['totals'][0]['remaining'])->toBe('70.00');
});

it('leaves the unassigned spending out of the figures of one governorate', function () {
    CaseStudy::factory()->disbursed()->create(['governorate_id' => null, 'currency' => Currency::Usd, 'amount' => '30.00']);

    $lines = app(BudgetReportService::class)->lines(new BudgetFilters(governorateId: $this->gaza->id));

    expect($lines)->toBe([]);
});

it('does not count a soft-deleted disbursed letter', function () {
    $study = Kit::study($this->gaza->id, Currency::Usd, '40.00');
    $case = Kit::external($this->gaza->id, Currency::Usd, '60.00');
    expect(budgetRows()[$this->gaza->id.'|USD']['spent'])->toBe('100.00');

    $study->delete();
    $case->delete();

    expect(budgetRows())->toBe([]);
});

it('serves an empty period as an object, not a list', function () {
    $response = $this->actingAs(Kit::user('budgets.view'))
        ->get(route('budgets.index'), ['X-Inertia' => 'true', 'X-Inertia-Version' => (string) app(HandleInertiaRequests::class)->version(request())]);

    expect($response->getContent())->toContain('"filters":{}');
});
