<?php

use App\Enums\Currency;
use App\Http\Middleware\HandleInertiaRequests;
use App\Models\CaseStudy;
use App\Models\Governorate;
use App\Services\Budgets\BudgetMonth;
use App\Services\Budgets\BudgetPeriod;
use App\Services\Budgets\BudgetReportService;
use App\Services\DisbursementService;
use App\Support\BusinessTime;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Tests\Support\AuthorizationHelpers;
use Tests\Support\BudgetTestKit as Kit;
use Tests\Support\EditStudyKit as Edit;
use Tests\Support\FakeViteManifest;

uses(RefreshDatabase::class);

beforeEach(function () {
    Cache::flush();
    FakeViteManifest::install();
    Kit::seedFunds();
    $this->alpha = Governorate::factory()->create();
    $this->north = Governorate::factory()->create();
    $this->alphaLine = Kit::governorateLine($this->alpha->id);
    $this->northLine = Kit::governorateLine($this->north->id);
});

afterEach(fn () => FakeViteManifest::remove());

/** @return array{rows: list<array<string, mixed>>, total: array<string, mixed>} */
function budgetReport(string $month = '2026-03', Currency $currency = Currency::Ils): array
{
    [$year, $number] = array_map('intval', explode('-', $month));

    return app(BudgetReportService::class)->report(new BudgetPeriod(new BudgetMonth($year, $number), $currency));
}

/** @return array<string, mixed> the row of a line key such as «g3» */
function budgetRow(string $key, string $month = '2026-03', Currency $currency = Currency::Ils): array
{
    return collect(budgetReport($month, $currency)['rows'])->firstWhere('key', $key) ?? [];
}

/** @return array<string, string> only the six money columns of a row */
function budgetFigures(array $row): array
{
    return array_intersect_key($row, array_flip(['spent', 'monthly', 'carried', 'available', 'extra', 'remaining']));
}

it('has no carry-over in the first month and adds both kinds of disbursed letters', function () {
    Kit::monthly($this->alphaLine, Currency::Ils, '1000.00', '2026-03');
    Kit::study($this->alpha->id, Currency::Ils, '250.10', '2026-03-10 09:00:00');
    Kit::external($this->alpha->id, Currency::Ils, '49.90', '2026-03-11 09:00:00');

    expect(budgetFigures(budgetRow($this->alphaLine->key())))->toBe([
        'spent' => '300.00', 'monthly' => '1000.00', 'carried' => '0.00', 'available' => '1000.00', 'extra' => '0.00', 'remaining' => '700.00',
    ]);
});

it('carries a positive balance of earlier months, extra balances included', function () {
    // Carried: 500 + 400 + 200 extra - 120 spent in February = 980.
    Kit::monthly($this->alphaLine, Currency::Ils, '500.00', '2026-01');
    Kit::monthly($this->alphaLine, Currency::Ils, '400.00', '2026-02');
    Kit::extra($this->alphaLine, Currency::Ils, '200.00', '2026-02');
    Kit::study($this->alpha->id, Currency::Ils, '120.00', '2026-02-10 09:00:00');
    Kit::monthly($this->alphaLine, Currency::Ils, '1000.00', '2026-03');
    Kit::study($this->alpha->id, Currency::Ils, '300.00', '2026-03-10 09:00:00');

    expect(budgetFigures(budgetRow($this->alphaLine->key())))->toBe([
        'spent' => '300.00', 'monthly' => '1000.00', 'carried' => '980.00', 'available' => '1980.00', 'extra' => '0.00', 'remaining' => '1680.00',
    ]);
});

it('carries a negative balance when more was spent than was available', function () {
    Kit::monthly($this->alphaLine, Currency::Ils, '100.00', '2026-01');
    Kit::study($this->alpha->id, Currency::Ils, '200.00', '2026-01-10 09:00:00');
    Kit::external($this->alpha->id, Currency::Ils, '50.00', '2026-01-12 09:00:00');
    Kit::monthly($this->alphaLine, Currency::Ils, '1000.00', '2026-02');

    expect(budgetFigures(budgetRow($this->alphaLine->key(), '2026-02')))->toBe([
        'spent' => '0.00', 'monthly' => '1000.00', 'carried' => '-150.00', 'available' => '850.00', 'extra' => '0.00', 'remaining' => '850.00',
    ])->and(budgetRow($this->alphaLine->key(), '2026-01')['remaining'])->toBe('-150.00');
});

it('adds the extra balance of the month on top of what is available', function () {
    Kit::monthly($this->alphaLine, Currency::Ils, '1000.00', '2026-03');
    Kit::extra($this->alphaLine, Currency::Ils, '200.00', '2026-03');
    Kit::study($this->alpha->id, Currency::Ils, '300.00', '2026-03-10 09:00:00');

    expect(budgetFigures(budgetRow($this->alphaLine->key())))->toBe([
        'spent' => '300.00', 'monthly' => '1000.00', 'carried' => '0.00', 'available' => '1000.00', 'extra' => '200.00', 'remaining' => '900.00',
    ]);
});

it('applies a monthly difference line and an extra correction', function () {
    Kit::monthly($this->alphaLine, Currency::Ils, '1000.00', '2026-03');
    Kit::monthly($this->alphaLine, Currency::Ils, '-100.00', '2026-03');
    Kit::extra($this->alphaLine, Currency::Ils, '200.00', '2026-03');
    Kit::extra($this->alphaLine, Currency::Ils, '-80.00', '2026-03', 'تصحيح');

    expect(budgetFigures(budgetRow($this->alphaLine->key())))->toBe([
        'spent' => '0.00', 'monthly' => '900.00', 'carried' => '0.00', 'available' => '900.00', 'extra' => '120.00', 'remaining' => '1020.00',
    ]);
});

it('charges a disbursement to its fund and leaves its governorate untouched', function () {
    $central = Kit::fund(Kit::CENTRAL);
    Kit::monthly($this->alphaLine, Currency::Ils, '100.00', '2026-03');
    Kit::monthly(Kit::fundLine(Kit::CENTRAL), Currency::Ils, '300.00', '2026-03');
    Kit::study($this->alpha->id, Currency::Ils, '40.00', '2026-03-10 09:00:00', $central->id);
    Kit::external($this->alpha->id, Currency::Ils, '10.00', '2026-03-11 09:00:00', $central->id);

    expect(budgetFigures(budgetRow('f'.$central->id)))->toMatchArray(['spent' => '50.00', 'remaining' => '250.00'])
        ->and(budgetFigures(budgetRow($this->alphaLine->key())))->toMatchArray(['spent' => '0.00', 'remaining' => '100.00']);
});

it('follows a disbursement through reject and revert to the cent', function () {
    $admin = AuthorizationHelpers::superAdmin();
    $service = app(DisbursementService::class);
    $now = BusinessTime::now();
    $month = $now->format('Y-m');
    Kit::monthly($this->alphaLine, Currency::Usd, '1000.00', $month);
    $first = Kit::pendingStudy($this->alpha->id);
    $second = Kit::pendingStudy($this->alpha->id);
    $rejected = Kit::pendingStudy($this->alpha->id);
    $remaining = fn (): string => budgetRow($this->alphaLine->key(), $month, Currency::Usd)['remaining'];

    $service->approve($first->id, $admin, '100.50', 'USD');
    $service->approve($second->id, $admin, '0.10', 'USD');
    expect($remaining())->toBe('899.40');

    $service->reject($rejected->id, $admin, 'سبب تجريبي');
    expect($remaining())->toBe('899.40');

    $service->revert($first->id, $admin, 'تصحيح خطأ');
    expect($remaining())->toBe('999.90');
});

it('drops a reverted humanitarian disbursement out of the spent figure', function () {
    $month = BusinessTime::now()->format('Y-m');
    $case = Kit::batched($this->alpha->id, Currency::Ils, '75.25');
    Kit::monthly($this->alphaLine, Currency::Ils, '100.00', $month);

    $this->actingAs(AuthorizationHelpers::superAdmin())->post(route('external-disbursements.approve', $case))->assertRedirect();
    expect(budgetRow($this->alphaLine->key(), $month)['spent'])->toBe('75.25');

    $this->post(route('external-disbursements.revert', $case), ['reason' => 'تصحيح خطأ'])->assertRedirect();
    expect(budgetRow($this->alphaLine->key(), $month))->toMatchArray(['spent' => '0.00', 'remaining' => '100.00']);
});

it('never adds two currencies together, in a row or in the total', function () {
    Kit::monthly($this->alphaLine, Currency::Usd, '100.00', '2026-03');
    Kit::monthly($this->alphaLine, Currency::Ils, '400.00', '2026-03');
    Kit::monthly($this->northLine, Currency::Usd, '50.00', '2026-03');
    Kit::study($this->alpha->id, Currency::Ils, '30.00', '2026-03-10 09:00:00');

    expect(budgetReport('2026-03', Currency::Usd)['total'])->toMatchArray(['monthly' => '150.00', 'spent' => '0.00', 'remaining' => '150.00'])
        ->and(budgetReport('2026-03', Currency::Ils)['total'])->toMatchArray(['monthly' => '400.00', 'spent' => '30.00', 'remaining' => '370.00']);
});

it('puts a disbursement of 21:59 UTC in the last business day of January and 22:00 UTC in February', function () {
    expect(config('app.business_timezone'))->toBe('Europe/Bucharest');
    Kit::monthly($this->alphaLine, Currency::Ils, '1000.00', '2026-01');
    Kit::study($this->alpha->id, Currency::Ils, '7.00', '2026-01-31 21:59:59');
    Kit::study($this->alpha->id, Currency::Ils, '900.00', '2026-01-31 22:00:00');

    expect(budgetFigures(budgetRow($this->alphaLine->key(), '2026-01')))->toMatchArray(['spent' => '7.00', 'remaining' => '993.00'])
        ->and(budgetFigures(budgetRow($this->alphaLine->key(), '2026-02')))->toMatchArray(['spent' => '900.00', 'carried' => '993.00', 'remaining' => '93.00']);
});

it('reads the carry-over in a constant number of queries however many months the ledger spans', function () {
    $countQueries = function (): int {
        DB::flushQueryLog();
        DB::enableQueryLog();
        budgetReport('2026-12');
        DB::disableQueryLog();

        return count(DB::getQueryLog());
    };
    Kit::monthly($this->alphaLine, Currency::Ils, '10.00', '2026-12');
    budgetReport('2026-12');
    $few = $countQueries();

    foreach (range(1, 11) as $month) {
        $key = sprintf('2026-%02d', $month);
        Kit::monthly($this->alphaLine, Currency::Ils, '10.00', $key);
        Kit::monthly($this->northLine, Currency::Ils, '20.00', $key);
        Kit::study($this->alpha->id, Currency::Ils, '3.00', $key.'-10 09:00:00');
        Kit::external($this->north->id, Currency::Ils, '4.00', $key.'-11 09:00:00');
    }
    $many = $countQueries();

    expect($many)->toBe($few)->and($many)->toBeLessThanOrEqual(6)
        ->and(budgetRow($this->alphaLine->key(), '2026-12')['carried'])->toBe('77.00');
});

it('lists the active governorates by id, then the funds, then the total', function () {
    Kit::monthly($this->alphaLine, Currency::Ils, '100.00', '2026-03');
    Kit::monthly($this->northLine, Currency::Ils, '50.00', '2026-03');
    Kit::monthly(Kit::fundLine(Kit::CENTRAL), Currency::Ils, '25.00', '2026-03');

    $report = budgetReport();

    expect(array_column($report['rows'], 'name'))->toBe([$this->alpha->name, $this->north->name, Kit::CENTRAL, Kit::EMERGENCY])
        ->and(array_column($report['rows'], 'number'))->toBe([1, 2, 3, 4])
        ->and($report['total'])->toMatchArray(['number' => null, 'key' => null, 'name' => 'المجموع الكلي', 'monthly' => '175.00', 'remaining' => '175.00']);
});

it('hides an inactive governorate or fund unless it has figures', function () {
    $off = Governorate::factory()->create(['is_active' => false]);
    $offWithFigures = Governorate::factory()->create(['is_active' => false]);
    Kit::fund(Kit::EMERGENCY)->update(['is_active' => false]);
    Kit::study($offWithFigures->id, Currency::Ils, '20.00', '2026-03-10 09:00:00');

    $names = array_column(budgetReport()['rows'], 'name');

    expect($names)->not->toContain($off->name)->and($names)->not->toContain(Kit::EMERGENCY)
        ->and($names)->toBe([$this->alpha->name, $this->north->name, Kit::CENTRAL, $offWithFigures->name]);

    Kit::monthly(Kit::fundLine(Kit::EMERGENCY), Currency::Ils, '5.00', '2026-03');
    expect(array_column(budgetReport()['rows'], 'name'))->toContain(Kit::EMERGENCY);
});

it('shows a governorate that spent with no budget as a negative remaining and counts it in the total', function () {
    Kit::study($this->north->id, Currency::Ils, '120.00', '2026-03-10 09:00:00');

    expect(budgetRow($this->northLine->key()))->toMatchArray(['monthly' => '0.00', 'spent' => '120.00', 'remaining' => '-120.00'])
        ->and(budgetReport()['total']['remaining'])->toBe('-120.00');
});

it('leaves out letters that are not disbursed and soft-deleted ones', function () {
    Kit::pendingStudy($this->alpha->id);
    Kit::rejectedStudy($this->alpha->id);
    $study = Kit::study($this->alpha->id, Currency::Ils, '40.00', '2026-03-10 09:00:00');
    $case = Kit::external($this->alpha->id, Currency::Ils, '60.00', '2026-03-11 09:00:00');
    expect(budgetRow($this->alphaLine->key())['spent'])->toBe('100.00');

    $study->delete();
    $case->delete();

    expect(budgetRow($this->alphaLine->key())['spent'])->toBe('0.00')
        ->and(CaseStudy::query()->count())->toBe(2);
});

/** @return array<string, mixed> the Inertia props of the report page as JSON */
function budgetPageProps(object $test, array $query = []): array
{
    return $test->get(route('budgets.index', $query), ['X-Inertia' => 'true', 'X-Inertia-Version' => (string) app(HandleInertiaRequests::class)->version(request())])
        ->assertOk()->json('props');
}

it('serves the report page with the rows, the total, the period and the options', function () {
    Kit::monthly($this->alphaLine, Currency::Usd, '100.00', '2026-02');

    $props = budgetPageProps($this->actingAs(Kit::user('budgets.view', 'reports.export')), ['year' => 2026, 'month' => 2, 'currency' => 'USD']);

    expect($props['period'])->toMatchArray(['year' => 2026, 'month' => 2, 'currency' => 'USD', 'month_name' => 'فبراير', 'currency_label' => 'دولار'])
        ->and($props['report']['rows'][0])->toMatchArray(['key' => $this->alphaLine->key(), 'name' => $this->alpha->name, 'monthly' => '100.00'])
        ->and($props['report']['total']['monthly'])->toBe('100.00')
        ->and($props['options']['months'])->toHaveCount(12)
        ->and(array_column($props['options']['currencies'], 'value'))->toBe(['USD', 'ILS'])
        ->and($props['canExport'])->toBeTrue()
        ->and($props['canManage'])->toBeFalse();
});

it('defaults to the current month in shekels', function () {
    $this->travelTo('2026-05-10 10:00:00');

    $props = budgetPageProps($this->actingAs(Kit::user('budgets.view')));

    expect($props['period'])->toMatchArray(['year' => 2026, 'month' => 5, 'currency' => 'ILS'])->and($props['canExport'])->toBeFalse();
});

it('refuses a bad month or currency', function (array $query, string $field) {
    $this->actingAs(Kit::user('budgets.view'))->get(route('budgets.index', $query))->assertSessionHasErrors($field);
})->with([
    'month 13' => [['month' => 13], 'month'],
    'unknown currency' => [['currency' => 'EUR'], 'currency'],
    'year out of range' => [['year' => 1990], 'year'],
]);

it('answers 403 on the report page without budgets.view', function () {
    $this->actingAs(Kit::user('reports.view'))->get(route('budgets.index'))->assertForbidden();
});

it('follows a corrected amount into the month and into the carry-over of the next', function () {
    $this->travelTo(Edit::local('2026-03-20 12:00:00'));
    Kit::monthly($this->alphaLine, Currency::Ils, '1000.00', '2026-03');
    $study = Kit::study($this->alpha->id, Currency::Ils, '100.00', '2026-03-10 09:00:00');
    $admin = AuthorizationHelpers::superAdmin();

    Edit::save($admin, $study, Edit::money($admin, $study, ['amount' => '150']))->assertSessionHasNoErrors();
    Cache::flush();

    expect(budgetFigures(budgetRow($this->alphaLine->key())))->toMatchArray(['spent' => '150.00', 'remaining' => '850.00'])
        ->and(budgetRow($this->alphaLine->key(), '2026-04')['carried'])->toBe('850.00');
});

it('moves a payment out of its month when its day is corrected into the next', function (bool $onFund) {
    $this->travelTo(Edit::local('2026-12-20 12:00:00'));
    $line = $onFund ? Kit::fundLine(Kit::CENTRAL) : $this->alphaLine;
    Kit::monthly($line, Currency::Ils, '1000.00', '2026-11');
    $study = Kit::study($this->alpha->id, Currency::Ils, '400.00', Edit::stored('2026-11-30 10:00:00'), $line->fundId);
    $admin = AuthorizationHelpers::superAdmin();
    Cache::flush();
    expect(budgetRow($line->key(), '2026-11')['spent'])->toBe('400.00');

    Edit::save($admin, $study, Edit::money($admin, $study, ['disbursed_on' => '2026-12-01']))->assertSessionHasNoErrors();
    Cache::flush();

    expect(budgetRow($line->key(), '2026-11')['spent'])->toBe('0.00')
        ->and(budgetRow($line->key(), '2026-12'))->toMatchArray(['carried' => '1000.00', 'spent' => '400.00']);
})->with(['a governorate line' => [false], 'a fund' => [true]]);

it('keeps a study paid late in UTC in the next business month when it is saved unchanged', function () {
    $this->travelTo(Edit::local('2026-12-20 12:00:00'));
    $study = Kit::study($this->alpha->id, Currency::Ils, '250.00', '2026-11-30 22:30:00');
    $admin = AuthorizationHelpers::superAdmin();

    Edit::save($admin, $study, Edit::money($admin, $study))->assertSessionHasNoErrors();
    Cache::flush();

    expect(budgetRow($this->alphaLine->key(), '2026-12')['spent'])->toBe('250.00')
        ->and(budgetRow($this->alphaLine->key(), '2026-11')['spent'] ?? '0.00')->toBe('0.00');
});
