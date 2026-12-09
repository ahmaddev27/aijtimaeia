<?php

use App\Enums\Currency;
use App\Enums\ExternalCaseStatus;
use App\Models\BudgetFund;
use App\Models\CaseStudy;
use App\Models\ExternalCase;
use App\Models\ExternalCaseBatch;
use App\Models\ExternalPerson;
use App\Models\Governorate;
use App\Models\GovernorateBudgetEntry;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\RateLimiter;
use Inertia\Testing\AssertableInertia as Assert;
use OpenSpout\Reader\XLSX\Reader;
use Tests\Support\BudgetTestKit as Kit;
use Tests\Support\ExternalCaseHelpers as Ext;
use Tests\Support\FakeViteManifest;

uses(RefreshDatabase::class);

beforeEach(function () {
    Cache::flush();
    RateLimiter::clear('export');
    FakeViteManifest::install();
});

afterEach(fn () => FakeViteManifest::remove());

/** @return list<list<string>> */
function flowBudgetSheet(string $xlsx): array
{
    $path = tempnam(sys_get_temp_dir(), 'flw');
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

/** @return array<string, int|string> */
function flowMonth(int $month): array
{
    return ['year' => 2026, 'month' => $month, 'currency' => 'ILS'];
}

it('walks the monthly budget from a new fund and the month grid, through disbursements, the report and its carry-over, a correction and a revert, to the Excel', function () {
    $this->travelTo('2026-03-15 10:00:00');
    // Suites that truncate leave their rows behind, and every active line or old payment joins the sheet. Inside this
    // test's transaction the leftovers are switched off, their entries cleared and their payments moved past this
    // story, so the sheet holds exactly this story.
    Governorate::query()->update(['is_active' => false]);
    GovernorateBudgetEntry::query()->delete();
    CaseStudy::query()->whereNotNull('disbursed_at')->update(['disbursed_at' => '2099-01-01 00:00:00']);
    ExternalCase::query()->whereNotNull('disbursed_at')->update(['disbursed_at' => '2099-01-01 00:00:00']);
    Kit::seedFunds();
    BudgetFund::query()->whereNotIn('name', [Kit::CENTRAL, Kit::EMERGENCY])->update(['is_active' => false]);
    BudgetFund::query()->whereIn('name', [Kit::CENTRAL, Kit::EMERGENCY])->update(['is_active' => true]);
    $a = Governorate::factory()->create();
    $b = Governorate::factory()->create();
    $user = Ext::user([
        'budgets.view', 'budgets.manage', 'reports.export', 'disbursements.view', 'disbursements.approve', 'disbursements.revert',
    ], $a);
    $this->actingAs($user);

    // A new fund joins the sheet after the two seeded ones.
    $this->post(route('budgets.funds.store'), ['name' => 'بند تجريبي جديد'])->assertSessionHasNoErrors();
    $fund = BudgetFund::query()->where('name', 'بند تجريبي جديد')->sole();

    // The month grid of March: one monthly amount per line.
    $this->get(route('budgets.monthly.edit', flowMonth(3)))->assertInertia(fn (Assert $page) => $page
        ->component('budgets/monthly')->has('grid', Governorate::query()->where('is_active', true)->count() + BudgetFund::query()->where('is_active', true)->count()));
    $amounts = ['g'.$a->id => '500.00', 'g'.$b->id => '200.00', 'f'.$fund->id => '300.00'];
    $this->put(route('budgets.monthly.update'), flowMonth(3) + ['amounts' => $amounts])->assertSessionHasNoErrors();
    expect(GovernorateBudgetEntry::query()->count())->toBe(3);

    // An extra balance on the first governorate.
    $this->post(route('budgets.entries.store', $a), ['currency' => 'ILS', 'amount' => '100.00', 'entry_date' => '2026-03-15', 'note' => null])
        ->assertSessionHasNoErrors();

    // A study charged to the new fund, and a humanitarian case left on its governorate.
    $study = CaseStudy::factory()->create(['governorate_id' => $a->id]);
    $this->post(route('disbursements.approve', $study), ['amount' => '120.00', 'currency' => 'ILS', 'budget_fund_id' => $fund->id])
        ->assertSessionHasNoErrors();
    $batch = ExternalCaseBatch::factory()->create(['governorate_id' => $a->id]);
    // The person's factory would open a governorate of its own, and every active governorate is a row of the sheet.
    $case = ExternalCase::factory()->create([
        'external_person_id' => ExternalPerson::factory()->state(['governorate_id' => $a->id]),
        'governorate_id' => $a->id, 'batch_id' => $batch->id, 'status' => ExternalCaseStatus::InBatch, 'amount' => '40.00', 'currency' => Currency::Ils,
    ]);
    $this->post(route('external-disbursements.approve', $case))->assertSessionHasNoErrors();

    // March: rows are the governorates, then the funds, then the total.
    $this->get(route('budgets.index', flowMonth(3)))->assertInertia(fn (Assert $page) => $page
        ->component('budgets/index')
        ->where('report.rows.0', fn ($row) => $row['spent'] === '40.00' && $row['monthly'] === '500.00' && $row['extra'] === '100.00' && $row['remaining'] === '560.00')
        ->where('report.rows.1.remaining', '200.00')
        ->where('report.rows.4.name', 'بند تجريبي جديد')
        ->where('report.rows.4.spent', '120.00')
        ->where('report.rows.4.remaining', '180.00')
        ->where('report.total.spent', '160.00')
        ->where('report.total.monthly', '1000.00')
        ->where('report.total.remaining', '940.00'));

    // April carries March's balance forward and starts with no monthly amount.
    $this->get(route('budgets.index', flowMonth(4)))->assertInertia(fn (Assert $page) => $page
        ->where('report.rows.0.carried', '560.00')
        ->where('report.rows.0.monthly', '0.00')
        ->where('report.rows.4.carried', '180.00')
        ->where('report.total.carried', '940.00')
        ->where('report.total.remaining', '940.00'));

    // A changed amount needs a note; with one, only the difference is written.
    $this->put(route('budgets.monthly.update'), flowMonth(3) + ['amounts' => ['g'.$a->id => '450.00']])->assertSessionHasErrors('note');
    $this->put(route('budgets.monthly.update'), flowMonth(3) + ['amounts' => ['g'.$a->id => '450.00'], 'note' => 'تخفيض المبلغ الشهري'])
        ->assertSessionHasNoErrors();
    expect(GovernorateBudgetEntry::query()->count())->toBe(5);
    $this->get(route('budgets.index', flowMonth(4)))->assertInertia(fn (Assert $page) => $page->where('report.rows.0.carried', '510.00'));

    // Reverting the study returns its amount to the fund.
    $this->post(route('disbursements.revert', $study), ['reason' => 'سبب التراجع'])->assertSessionHasNoErrors();
    $this->get(route('budgets.index', flowMonth(3)))->assertInertia(fn (Assert $page) => $page
        ->where('report.rows.4.spent', '0.00')
        ->where('report.rows.4.remaining', '300.00')
        ->where('report.total.remaining', '1010.00'));

    // The Excel is the page: header, the five lines, the total.
    $response = $this->get(route('exports.download', ['type' => 'budget_report'] + flowMonth(3)));
    $rows = flowBudgetSheet($response->streamedContent());
    $response->assertOk();
    expect($rows[0][1])->toBe('المحافظة')
        ->and($rows)->toHaveCount(7)
        ->and($rows[1])->toBe(['1', $a->name, '40.00', '450.00', '0.00', '450.00', '100.00', '510.00'])
        ->and(end($rows))->toBe(['', 'المجموع الكلي', '40.00', '950.00', '0.00', '950.00', '100.00', '1010.00']);
});
