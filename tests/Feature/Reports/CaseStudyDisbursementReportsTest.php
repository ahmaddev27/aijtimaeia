<?php

use App\Enums\CaseStudyStatus;
use App\Enums\Currency;
use App\Models\CaseStudy;
use App\Models\Governorate;
use App\Services\Reports\CaseStudyReportFilters;
use App\Services\Reports\DisbursementReportService;
use App\Support\DataVersion;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Inertia\Testing\AssertableInertia as Assert;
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

it('counts a study by its disbursed_at in Asia/Gaza, not in UTC', function () {
    // 22:30 UTC on 9 February is 00:30 on 10 February in Gaza (UTC+2 in winter).
    disbursedAt('2026-02-09 22:30:00', ['amount' => 10]);
    $service = app(DisbursementReportService::class);

    $onTenth = $service->report(new CaseStudyReportFilters('2026-02-10', '2026-02-10'));
    $onNinth = $service->report(new CaseStudyReportFilters('2026-02-09', '2026-02-09'));

    expect($onTenth['totals']['count'])->toBe(1)->and($onNinth['totals']['count'])->toBe(0);
});

it('does not count a reverted, a rejected or a pending study, nor a soft-deleted one', function () {
    disbursedAt('2026-02-10 09:00:00', ['amount' => 10]);
    $reverted = disbursedAt('2026-02-10 09:00:00', ['amount' => 10]);
    $reverted->update(['status' => CaseStudyStatus::Pending, 'disbursed_at' => null, 'disbursed_by' => null]);
    CaseStudy::factory()->rejected()->create(['amount' => 10, 'rejected_at' => '2026-02-10 09:00:00']);
    studyOn('2026-02-10', ['amount' => 10]);
    disbursedAt('2026-02-10 09:00:00', ['amount' => 10])->delete();

    $report = app(DisbursementReportService::class)->report(new CaseStudyReportFilters('2026-02-01', '2026-02-28'));

    expect($report['totals']['count'])->toBe(1);
});

it('filters by governorate and currency and ignores a status filter', function () {
    $gaza = Governorate::factory()->create();
    disbursedAt('2026-02-10 09:00:00', ['governorate_id' => $gaza->id, 'amount' => 10, 'currency' => Currency::Usd]);
    disbursedAt('2026-02-10 09:00:00', ['governorate_id' => $gaza->id, 'amount' => 20, 'currency' => Currency::Ils]);
    disbursedAt('2026-02-10 09:00:00', ['amount' => 30, 'currency' => Currency::Usd]);

    $report = app(DisbursementReportService::class)->report(
        new CaseStudyReportFilters('2026-02-01', '2026-02-28', $gaza->id, CaseStudyStatus::Pending, Currency::Ils),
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

it('makes the cached report stale when a study is reverted', function () {
    $study = disbursedAt('2026-02-10 09:00:00', ['amount' => 10]);
    $service = app(DisbursementReportService::class);
    $filters = new CaseStudyReportFilters('2026-02-01', '2026-02-28');
    expect($service->report($filters)['totals']['count'])->toBe(1);

    $study->update(['status' => CaseStudyStatus::Pending, 'disbursed_at' => null, 'disbursed_by' => null]);
    DataVersion::bump();

    expect($service->report($filters)['totals']['count'])->toBe(0);
});
