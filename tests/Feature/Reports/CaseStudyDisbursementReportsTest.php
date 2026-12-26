<?php

use App\Enums\CaseStudyStatus;
use App\Enums\Currency;
use App\Models\CaseStudy;
use App\Models\Governorate;
use App\Services\DisbursementService;
use App\Services\Reports\CaseStudyReportFilters;
use App\Services\Reports\DisbursementReportService;
use App\Support\DataVersion;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Support\AuthorizationHelpers;
use Tests\Support\EditStudyKit as Edit;
use Tests\Support\FakeViteManifest;

require_once __DIR__.'/CaseStudyReportHelpers.php';

uses(RefreshDatabase::class);

beforeEach(function () {
    FakeViteManifest::install();
    Cache::flush();
});

afterEach(fn () => FakeViteManifest::remove());

it('totals what was disbursed per currency and keeps the currencies apart', function () {
    disbursedAt('2026-02-10 09:00:00', ['amount' => 100, 'currency' => Currency::Usd]);
    disbursedAt('2026-02-11 09:00:00', ['amount' => 50.5, 'currency' => Currency::Usd]);
    disbursedAt('2026-02-12 09:00:00', ['amount' => 300, 'currency' => Currency::Ils]);

    $report = app(DisbursementReportService::class)->report(new CaseStudyReportFilters('2026-02-01', '2026-02-28'));

    expect($report['totals']['count'])->toBe(3)
        ->and(currencyTotals($report['totals']['currencies']))->toBe([
            'USD' => ['count' => 2, 'total' => '150.50'],
            'ILS' => ['count' => 1, 'total' => '300.00'],
        ]);
});

it('counts a study by its disbursed_at in the business zone, not in UTC', function () {
    // 22:30 UTC on 9 February is 00:30 on 10 February in business time (UTC+2 in winter).
    disbursedAt('2026-02-09 22:30:00', ['amount' => 10]);
    $service = app(DisbursementReportService::class);

    $onTenth = $service->report(new CaseStudyReportFilters('2026-02-10', '2026-02-10'));
    $onNinth = $service->report(new CaseStudyReportFilters('2026-02-09', '2026-02-09'));

    expect($onTenth['totals']['count'])->toBe(1)->and($onNinth['totals']['count'])->toBe(0);
});

it('does not count a rejected or a pending study, nor a soft-deleted one', function () {
    disbursedAt('2026-02-10 09:00:00', ['amount' => 10]);
    CaseStudy::factory()->rejected()->create(['amount' => 10, 'rejected_at' => '2026-02-10 09:00:00']);
    studyOn('2026-02-10', ['amount' => 10]);
    disbursedAt('2026-02-10 09:00:00', ['amount' => 10])->delete();

    $report = app(DisbursementReportService::class)->report(new CaseStudyReportFilters('2026-02-01', '2026-02-28'));

    expect($report['totals']['count'])->toBe(1);
});

it('filters by governorate and currency and ignores a status filter', function () {
    $alpha = Governorate::factory()->create();
    disbursedAt('2026-02-10 09:00:00', ['governorate_id' => $alpha->id, 'amount' => 10, 'currency' => Currency::Usd]);
    disbursedAt('2026-02-10 09:00:00', ['governorate_id' => $alpha->id, 'amount' => 20, 'currency' => Currency::Ils]);
    disbursedAt('2026-02-10 09:00:00', ['amount' => 30, 'currency' => Currency::Usd]);

    $report = app(DisbursementReportService::class)->report(
        new CaseStudyReportFilters('2026-02-01', '2026-02-28', $alpha->id, CaseStudyStatus::Pending, Currency::Ils),
    );

    expect($report['totals']['count'])->toBe(1)
        ->and(currencyTotals($report['totals']['currencies'])['ILS'])->toBe(['count' => 1, 'total' => '20.00'])
        ->and($report['by_governorate'])->toHaveCount(1);
});

it('serves the page to reports.view and hides the status choice', function () {
    disbursedAt('2026-02-10 09:00:00', ['amount' => 10]);

    $this->actingAs(reporter('reports.view'))
        ->get(route('reports.disbursements', ['from' => '2026-02-01', 'to' => '2026-02-28']))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('reports/case-studies/disbursements')
            ->where('report.totals.count', 1)
            ->missing('options.statuses'));
});

it('does not count a study reverted through the disbursement service, and drops it from the cached report', function () {
    $study = studyOn('2026-02-10', ['amount' => 10]);
    $actor = AuthorizationHelpers::superAdmin();
    $disbursements = app(DisbursementService::class);
    $service = app(DisbursementReportService::class);
    $filters = new CaseStudyReportFilters(now()->subDay()->toDateString(), now()->addDay()->toDateString());

    $disbursements->approve($study->id, $actor, '10.00', 'USD');
    expect($service->report($filters)['totals']['count'])->toBe(1);

    $disbursements->revert($study->id, $actor, 'سبب التراجع');

    expect($service->report($filters)['totals']['count'])->toBe(0);
});

it('shows the corrected amount in the cached report after a disbursed study is edited', function () {
    $study = CaseStudy::factory()->disbursed()->create(['amount' => 100]);
    $admin = AuthorizationHelpers::superAdmin();
    $service = app(DisbursementReportService::class);
    $filters = new CaseStudyReportFilters(now()->subDay()->toDateString(), now()->addDay()->toDateString());
    expect($service->report($filters)['totals']['count'])->toBe(1);
    $before = DataVersion::current();

    Edit::save($admin, $study, Edit::money($admin, $study, ['amount' => '200']))->assertSessionHasNoErrors();

    expect(DataVersion::current())->toBeGreaterThan($before)
        ->and((string) json_encode($service->report($filters)))->toContain('200.00')->not->toContain('100.00');
});
