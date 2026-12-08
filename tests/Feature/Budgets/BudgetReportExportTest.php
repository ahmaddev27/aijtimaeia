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
    $fund = BudgetFund::query()->orderBy('sort_order')->firstOrFail();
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
    return ['type' => 'budget_report', 'year' => 2026, 'month' => 2, 'currency' => 'ILS'] + $override;
}

beforeEach(function () {
    Cache::flush();
    RateLimiter::clear('export');
});

it('exports the month to Excel: header row, governorates, funds, then the total row', function () {
    exportBudgetSeed();
    [$a, $b] = $this->governorates;
    $funds = BudgetFund::query()->orderBy('sort_order')->get();
    $user = exportBudgetUser('budgets.view', 'reports.export');

    $response = $this->actingAs($user)->get(route('exports.download', exportBudgetQuery()));
    $rows = exportBudgetSheetRows($response->streamedContent());

    $response->assertOk();
    expect($rows[0])->toBe(['الرقم', 'المحافظة', 'المبلغ المصروف', 'المبلغ الشهري', 'مبلغ مرحّل', 'المبلغ المتوفر', 'رصيد إضافي', 'المبلغ المتبقي'])
        ->and(array_slice($rows, 1))->toBe([
            ['1', $a->name, '150.00', '500.00', '600.00', '1100.00', '100.00', '1050.00'],
            ['2', $b->name, '50.25', '0.00', '0.00', '0.00', '0.00', '-50.25'],
            ['3', $funds[0]->name, '70.00', '300.00', '0.00', '300.00', '0.00', '230.00'],
            ['4', $funds[1]->name, '0.00', '0.00', '0.00', '0.00', '0.00', '0.00'],
            ['', 'المجموع الكلي', '270.25', '800.00', '600.00', '1400.00', '100.00', '1229.75'],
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
    expect($january[1])->toBe(['1', $this->governorates[0]->name, '400.00', '1000.00', '0.00', '1000.00', '0.00', '600.00'])
        ->and(end($january))->toBe(['', 'المجموع الكلي', '400.00', '1000.00', '0.00', '1000.00', '0.00', '600.00'])
        // February in dollars: only the 999.00 letter, no ledger line.
        ->and($dollars[1])->toBe(['1', $this->governorates[0]->name, '999.00', '0.00', '0.00', '0.00', '0.00', '-999.00']);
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
        ->and($row->properties['rows'])->toBe(4)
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
