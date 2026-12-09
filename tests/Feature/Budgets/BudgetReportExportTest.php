<?php

use App\Enums\BudgetEntryKind;
use App\Enums\Currency;
use App\Models\BudgetFund;
use App\Models\CaseStudy;
use App\Models\ExternalCase;
use App\Models\Governorate;
use App\Models\GovernorateBudgetEntry;
use App\Models\User;
use App\Services\Budgets\BudgetPeriod;
use App\Services\Export\Definitions\BudgetReportExport;
use App\Services\Pdf\ReportPdfRenderer;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\RateLimiter;
use OpenSpout\Reader\XLSX\Reader;
use Spatie\Activitylog\Models\Activity;
use Spatie\Permission\Models\Permission;
use Tests\Support\BudgetTestKit as Kit;

uses(RefreshDatabase::class);

/** @return list<list<string>> every row of the first sheet, the heading row first */
function exportBudgetSheetRows(string $xlsx): array
{
    $path = tempnam(sys_get_temp_dir(), 'bdg');
    file_put_contents($path, $xlsx);
    $reader = new Reader;
    $reader->open($path);
    $rows = [];
    foreach ($reader->getSheetIterator() as $sheet) {
        foreach ($sheet->getRowIterator() as $row) {
            $rows[] = array_map('strval', $row->toArray());
        }
        break;
    }
    $reader->close();
    unlink($path);

    return $rows;
}

function exportBudgetUser(string ...$permissions): User
{
    foreach ($permissions as $permission) {
        Permission::findOrCreate($permission, 'web');
    }

    return User::factory()->create()->givePermissionTo($permissions);
}

function exportBudgetEntry(BudgetEntryKind $kind, string $month, string $amount, ?int $governorateId, ?int $fundId = null): void
{
    GovernorateBudgetEntry::query()->create([
        'governorate_id' => $governorateId, 'budget_fund_id' => $fundId, 'currency' => Currency::Ils->value,
        'kind' => $kind, 'budget_month' => $month, 'amount' => $amount, 'entry_date' => $month,
    ]);
}

/**
 * Two governorates and the two seeded funds with a hand-computed February 2026 in shekels:
 * A: monthly 500, carried 1000 - 400 = 600, extra 100, spent 150 => available 1100, remaining 1050.
 * B: spent 50.25 => remaining -50.25. First fund: monthly 300, spent 70 => remaining 230. Second fund: all zero.
 */
function exportBudgetSeed(): void
{
    $a = Governorate::factory()->create();
    $b = Governorate::factory()->create();
    $fund = Kit::fund(Kit::CENTRAL);
    exportBudgetEntry(BudgetEntryKind::Monthly, '2026-01-01', '1000.00', $a->id);
    exportBudgetEntry(BudgetEntryKind::Monthly, '2026-02-01', '500.00', $a->id);
    exportBudgetEntry(BudgetEntryKind::Extra, '2026-02-01', '100.00', $a->id);
    exportBudgetEntry(BudgetEntryKind::Monthly, '2026-02-01', '300.00', null, $fund->id);
    $disbursed = fn (string $at, string $amount, Currency $currency = Currency::Ils): array => ['governorate_id' => $a->id, 'currency' => $currency, 'amount' => $amount, 'disbursed_at' => $at];
    CaseStudy::factory()->disbursed()->create($disbursed('2026-01-20 09:00:00', '400.00'));
    CaseStudy::factory()->disbursed()->create($disbursed('2026-02-12 09:00:00', '150.00'));
    CaseStudy::factory()->disbursed()->create($disbursed('2026-02-12 10:00:00', '999.00', Currency::Usd));
    CaseStudy::factory()->disbursed()->create($disbursed('2026-02-14 09:00:00', '70.00') + ['budget_fund_id' => $fund->id]);
    ExternalCase::factory()->disbursed()->create(['governorate_id' => $b->id, 'currency' => Currency::Ils, 'amount' => '50.25', 'disbursed_at' => '2026-02-13 09:00:00']);
    test()->governorates = [$a, $b];
}

/** @return array<string, int|string> */
function exportBudgetQuery(array $override = []): array
{
    return $override + ['type' => 'budget_report', 'year' => 2026, 'month' => 2, 'currency' => 'ILS'];
}

/**
 * The sheet rows of the named lines, without their running number. The report lists every governorate and active fund,
 * so rows left by other tests are not part of what a test checks.
 *
 * @param  list<list<string>>  $rows
 * @param  list<string>  $names
 * @return list<list<string>>
 */
function exportBudgetOwnRows(array $rows, array $names): array
{
    $own = array_filter($rows, fn (array $row): bool => in_array($row[1] ?? null, $names, true));

    return array_values(array_map(fn (array $row): array => array_slice($row, 1), $own));
}

beforeEach(function () {
    Cache::flush();
    RateLimiter::clear('export');
});

it('exports the month to Excel: header row, governorates, funds, then the total row', function () {
    exportBudgetSeed();
    [$a, $b] = $this->governorates;
    $user = exportBudgetUser('budgets.view', 'reports.export');

    $response = $this->actingAs($user)->get(route('exports.download', exportBudgetQuery()));
    $rows = exportBudgetSheetRows($response->streamedContent());

    $response->assertOk();
    expect($rows[0])->toBe(['الرقم', 'المحافظة', 'المبلغ المصروف', 'المبلغ الشهري', 'مبلغ مرحّل', 'المبلغ المتوفر', 'رصيد إضافي', 'المبلغ المتبقي'])
        ->and(exportBudgetOwnRows($rows, [$a->name, $b->name, Kit::CENTRAL, Kit::EMERGENCY, 'المجموع الكلي']))->toBe([
            [$a->name, '150.00', '500.00', '600.00', '1100.00', '100.00', '1050.00'],
            [$b->name, '50.25', '0.00', '0.00', '0.00', '0.00', '-50.25'],
            [Kit::CENTRAL, '70.00', '300.00', '0.00', '300.00', '0.00', '230.00'],
            [Kit::EMERGENCY, '0.00', '0.00', '0.00', '0.00', '0.00', '0.00'],
            ['المجموع الكلي', '270.25', '800.00', '600.00', '1400.00', '100.00', '1229.75'],
        ]);
});

it('has no title or date line in the Excel file, so row 1 is the header', function () {
    exportBudgetSeed();
    $user = exportBudgetUser('budgets.view', 'reports.export');

    $rows = exportBudgetSheetRows($this->actingAs($user)->get(route('exports.download', exportBudgetQuery()))->streamedContent());

    expect($rows[0][0])->toBe('الرقم')
        ->and(json_encode($rows, JSON_UNESCAPED_UNICODE))->not->toContain('التاريخ')->not->toContain('جميع البنود المالية');
});

it('filters by month and currency', function () {
    exportBudgetSeed();
    $user = exportBudgetUser('budgets.view', 'reports.export');

    $january = exportBudgetSheetRows($this->actingAs($user)->get(route('exports.download', exportBudgetQuery(['month' => 1])))->streamedContent());
    $dollars = exportBudgetSheetRows($this->actingAs($user)->get(route('exports.download', exportBudgetQuery(['currency' => 'USD'])))->streamedContent());

    // January: monthly 1000 on A, 400 spent, nothing carried in.
    $name = $this->governorates[0]->name;
    expect(exportBudgetOwnRows($january, [$name]))->toBe([[$name, '400.00', '1000.00', '0.00', '1000.00', '0.00', '600.00']])
        ->and(end($january))->toBe(['', 'المجموع الكلي', '400.00', '1000.00', '0.00', '1000.00', '0.00', '600.00'])
        // February in dollars: only the 999.00 letter, no ledger line.
        ->and(exportBudgetOwnRows($dollars, [$name]))->toBe([[$name, '999.00', '0.00', '0.00', '0.00', '0.00', '-999.00']]);
});

it('audits the export with the filter keys year, month and currency', function () {
    exportBudgetSeed();
    $user = exportBudgetUser('budgets.view', 'reports.export');

    // The export is audited once the stream has been sent, so the body is read first.
    $this->actingAs($user)->get(route('exports.download', exportBudgetQuery()))->assertOk()->streamedContent();

    $row = Activity::query()->where('log_name', 'export')->sole();
    expect($row->causer_id)->toBe($user->id)
        ->and($row->properties['type'])->toBe('budget_report')
        ->and($row->properties['format'])->toBe('xlsx')
        // Every governorate and every active fund is a row of the report, whoever created it.
        ->and($row->properties['rows'])->toBe(Governorate::query()->where('is_active', true)->count() + BudgetFund::query()->where('is_active', true)->count())
        ->and($row->properties['filter_keys'])->toBe(['year', 'month', 'currency']);
});

it('streams a PDF', function () {
    exportBudgetSeed();
    $user = exportBudgetUser('budgets.view', 'reports.export');

    $response = $this->actingAs($user)->get(route('exports.download', exportBudgetQuery(['format' => 'pdf'])));

    $response->assertOk();
    expect(str_starts_with($response->streamedContent(), '%PDF'))->toBeTrue();
});

/** The report HTML the way ExportManager feeds the renderer. */
function exportBudgetHtml(): string
{
    $definition = app(BudgetReportExport::class);
    $criteria = $definition->criteria(['year' => 2026, 'month' => 2, 'currency' => 'ILS'], User::factory()->create());

    return app(ReportPdfRenderer::class)->html(
        $definition->pdfTitle($criteria), $definition->columns($criteria), $definition->rows($criteria),
        $definition->totalRows($criteria), $definition->tableStyle($criteria), $definition->pdfDateLine(),
    );
}

it('titles the PDF with the currency, the month and the year', function () {
    exportBudgetSeed();

    expect(exportBudgetHtml())->toContain('<div class="report-title">جميع البنود المالية بعملة الشيكل لموازنة شهر فبراير لعام 2026</div>');
});

it('prints the date line with the Gaza time and a non-breaking space', function (string $utc, string $expected) {
    exportBudgetSeed();
    $this->travelTo($utc);

    expect(exportBudgetHtml())->toContain('<div class="report-date">التاريخ : '.$expected.'</div>');
})->with([
    'morning' => ['2026-03-15 08:05:00', "15-03-2026 \u{00A0}10:05 ص"],
    'afternoon' => ['2026-03-15 13:30:00', "15-03-2026 \u{00A0}3:30 م"],
]);

it('colours the PDF cells as the committee sheet does', function () {
    exportBudgetSeed();
    $border = 'border: 1px solid #BFBFBF';
    $html = exportBudgetHtml();

    expect($html)
        ->toContain('<th style="background-color: #FFD966; color: #3F3F3F; font-weight: bold; '.$border.'">المبلغ المصروف</th>')
        // The number, the name, the monthly column and an amount column.
        ->toContain('<td style="background-color: #F2F2F2; '.$border.'"><span dir="ltr">1</span></td>')
        ->toContain('<td style="background-color: #DAEEF3; '.$border.'"><span dir="ltr">500.00</span></td>')
        ->toContain('<td style="background-color: #FCE4D6; '.$border.'"><span dir="ltr">1100.00</span></td>')
        // A zero in the spent and remaining columns turns orange-red, a zero elsewhere does not.
        ->toContain('<td style="background-color: #FCE4D6; color: #C65911; '.$border.'"><span dir="ltr">0.00</span></td>')
        ->toContain('<td style="background-color: #DAEEF3; '.$border.'"><span dir="ltr">0.00</span></td>')
        // The total row is bold; its remaining cell is green.
        ->toContain('<td style="background-color: #FFFFFF; font-weight: bold; '.$border.'">المجموع الكلي</td>')
        ->toContain('<td style="background-color: #E2EFDA; color: #375623; font-weight: bold; '.$border.'"><span dir="ltr">1229.75</span></td>');
});

it('answers 403 without budgets.view or without reports.export', function (array $permissions) {
    $this->actingAs(exportBudgetUser(...$permissions))->get(route('exports.download', ['type' => 'budget_report']))->assertForbidden();
})->with([[['budgets.view']], [['reports.export']], [['reports.view', 'budgets.manage']]]);

it('refuses a month outside 1 to 12 and an unknown currency', function () {
    $user = exportBudgetUser('budgets.view', 'reports.export');

    $this->actingAs($user)->getJson(route('exports.download', exportBudgetQuery(['month' => 13])))
        ->assertStatus(422)->assertJsonValidationErrors('month');
    $this->actingAs($user)->getJson(route('exports.download', exportBudgetQuery(['currency' => 'EUR'])))
        ->assertStatus(422)->assertJsonValidationErrors('currency');
});

it('keeps the period of the page in the definition', function () {
    $period = BudgetPeriod::fromInput(['year' => 2026, 'month' => 2, 'currency' => 'ILS']);

    expect($period->toArray())->toBe(['year' => 2026, 'month' => 2, 'currency' => 'ILS']);
});
