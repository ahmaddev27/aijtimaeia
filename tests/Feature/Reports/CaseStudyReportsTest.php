<?php

use App\Enums\CaseStudyStatus;
use App\Enums\Currency;
use App\Models\CaseStudy;
use App\Models\Governorate;
use App\Models\User;
use App\Repositories\Contracts\CaseStudyListRepository;
use App\Services\CaseStudies\CaseStudyListFilters;
use App\Services\Reports\CaseStudyReportFilters;
use App\Services\Reports\CaseStudyReportService;
use App\Support\BusinessTime;
use App\Support\DataVersion;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\RateLimiter;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Support\FakeViteManifest;

require_once __DIR__.'/CaseStudyReportHelpers.php';

uses(RefreshDatabase::class);

beforeEach(function () {
    FakeViteManifest::install();
    Cache::flush();
    RateLimiter::clear('export');
});
afterEach(fn () => FakeViteManifest::remove());

it('totals each currency on its own and never adds dollars to shekels', function () {
    disbursedStudyOn('2026-03-10', ['amount' => 100.50, 'currency' => Currency::Usd]);
    disbursedStudyOn('2026-03-11', ['amount' => 100.50, 'currency' => Currency::Usd]);
    disbursedStudyOn('2026-03-12', ['amount' => 40.25, 'currency' => Currency::Ils]);
    studyOn('2026-03-13');

    $report = app(CaseStudyReportService::class)->report(new CaseStudyReportFilters('2026-03-01', '2026-03-31'));

    expect($report['totals']['count'])->toBe(4)
        ->and(currencyTotals($report['totals']['currencies']))->toBe([
            'USD' => ['count' => 2, 'total' => '201.00'],
            'ILS' => ['count' => 1, 'total' => '40.25'],
        ]);
});

it('leaves out the money an old pending or rejected study still holds', function () {
    disbursedStudyOn('2026-03-10', ['amount' => 100, 'currency' => Currency::Usd]);
    studyOn('2026-03-11', ['amount' => 900, 'currency' => Currency::Usd]);
    CaseStudy::factory()->rejected()->create(['letter_date' => '2026-03-12', 'amount' => 700, 'currency' => Currency::Ils]);

    $report = app(CaseStudyReportService::class)->report(new CaseStudyReportFilters('2026-03-01', '2026-03-31'));

    expect($report['totals']['count'])->toBe(3)
        ->and(currencyTotals($report['totals']['currencies']))->toBe([
            'USD' => ['count' => 1, 'total' => '100.00'],
            'ILS' => ['count' => 0, 'total' => '0.00'],
        ]);
});

it('breaks the studies down by status and by governorate, each with its own currency totals', function () {
    $alpha = Governorate::factory()->create();
    $north = Governorate::factory()->create();
    disbursedStudyOn('2026-03-10', ['governorate_id' => $alpha->id, 'amount' => 10, 'currency' => Currency::Usd]);
    disbursedStudyOn('2026-03-10', ['governorate_id' => $alpha->id, 'amount' => 20, 'currency' => Currency::Ils]);
    studyOn('2026-03-10', ['governorate_id' => $north->id, 'status' => CaseStudyStatus::Rejected]);
    studyOn('2026-03-10', ['governorate_id' => null]);

    $report = app(CaseStudyReportService::class)->report(new CaseStudyReportFilters('2026-03-01', '2026-03-31'));

    $byStatus = collect($report['by_status'])->keyBy('status');
    $byGovernorate = collect($report['by_governorate']);
    $alphaRow = $byGovernorate->firstWhere('governorate_id', $alpha->id);
    $unassigned = $byGovernorate->first(fn (array $row): bool => $row['governorate_id'] === null);

    expect($byStatus['pending']['count'])->toBe(1)
        ->and($byStatus['rejected']['count'])->toBe(1)
        ->and($byStatus['disbursed']['count'])->toBe(2)
        ->and(currencyTotals($alphaRow['currencies']))->toBe(['USD' => ['count' => 1, 'total' => '10.00'], 'ILS' => ['count' => 1, 'total' => '20.00']])
        ->and($byGovernorate->firstWhere('governorate_id', $north->id)['name'])->toBe($north->name)
        ->and($unassigned['name'])->toBe(__('reports_cases.no_governorate'));
});

it('applies the period, the governorate, the status and the currency', function () {
    $alpha = Governorate::factory()->create();
    disbursedStudyOn('2026-03-10', ['governorate_id' => $alpha->id, 'amount' => 10, 'currency' => Currency::Usd]);
    disbursedStudyOn('2026-03-10', ['governorate_id' => $alpha->id, 'amount' => 10, 'currency' => Currency::Ils]);
    studyOn('2026-03-10', ['governorate_id' => $alpha->id, 'status' => CaseStudyStatus::Rejected]);
    disbursedStudyOn('2026-03-10', ['amount' => 10, 'currency' => Currency::Usd]);
    disbursedStudyOn('2026-04-01', ['governorate_id' => $alpha->id, 'amount' => 10, 'currency' => Currency::Usd]);
    $service = app(CaseStudyReportService::class);

    $period = $service->report(new CaseStudyReportFilters('2026-03-10', '2026-03-10'));
    $narrow = $service->report(new CaseStudyReportFilters('2026-03-01', '2026-03-31', $alpha->id, CaseStudyStatus::Disbursed, Currency::Usd));
    $rejected = $service->report(new CaseStudyReportFilters('2026-03-01', '2026-03-31', $alpha->id, CaseStudyStatus::Rejected));
    $pendingInUsd = $service->report(new CaseStudyReportFilters('2026-03-01', '2026-03-31', $alpha->id, CaseStudyStatus::Pending, Currency::Usd));

    expect($period['totals']['count'])->toBe(4)
        ->and($rejected['totals']['count'])->toBe(1)
        ->and($pendingInUsd['totals']['count'])->toBe(0)
        ->and($narrow['totals']['count'])->toBe(1)
        ->and(currencyTotals($narrow['totals']['currencies']))->toBe(['USD' => ['count' => 1, 'total' => '10.00'], 'ILS' => ['count' => 0, 'total' => '0.00']]);
});

it('leaves out a soft-deleted study', function () {
    studyOn('2026-03-10', ['amount' => 10]);
    studyOn('2026-03-10', ['amount' => 10])->delete();

    $report = app(CaseStudyReportService::class)->report(new CaseStudyReportFilters('2026-03-01', '2026-03-31'));

    expect($report['totals']['count'])->toBe(1);
});

it('defaults to the current month in the business zone when no period is given', function () {
    $today = BusinessTime::today();
    studyOn($today->toDateString(), ['amount' => 10]);
    studyOn($today->subMonths(2)->toDateString(), ['amount' => 10]);

    $filters = CaseStudyReportFilters::fromInput([]);

    expect($filters->from)->toBe($today->startOfMonth()->toDateString())
        ->and($filters->to)->toBe($today->toDateString())
        ->and(app(CaseStudyReportService::class)->report($filters)['totals']['count'])->toBe(1);
});

it('serves the page to reports.view with the totals, the filters and the options', function () {
    studyOn('2026-03-10', ['amount' => 10, 'currency' => Currency::Usd]);

    $this->actingAs(reporter('reports.view'))
        ->get(route('reports.case-studies', ['from' => '2026-03-01', 'to' => '2026-03-31']))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('reports/case-studies/index')
            ->where('report.totals.count', 1)
            ->where('filters.from', '2026-03-01')
            ->has('options.statuses', 3)
            ->where('canExport', false));
});

it('shows the export buttons only to a user who may export', function () {
    $this->actingAs(reporter('reports.view', 'reports.export'))
        ->get(route('reports.disbursements'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->component('reports/case-studies/disbursements')->where('canExport', true)->missing('options.statuses'));
});

it('rejects a period that ends before it starts', function () {
    $this->actingAs(reporter('reports.view'))
        ->getJson(route('reports.case-studies', ['from' => '2026-03-10', 'to' => '2026-03-01']))
        ->assertStatus(422)->assertJsonValidationErrors('to');
});

it('rejects a governorate that does not exist, on both reports', function (string $route) {
    $this->actingAs(reporter('reports.view'))
        ->getJson(route($route, ['governorate_id' => 999999]))
        ->assertStatus(422)->assertJsonValidationErrors('governorate_id');
})->with(['reports.case-studies', 'reports.disbursements']);

it('answers 403 to a user without reports.view', function (string $route) {
    $this->actingAs(User::factory()->create())->get(route($route))->assertForbidden();
})->with(['reports.case-studies', 'reports.disbursements']);

it('refreshes the cached report after a data version bump and not before', function () {
    $service = app(CaseStudyReportService::class);
    $filters = new CaseStudyReportFilters('2026-03-01', '2026-03-31');
    studyOn('2026-03-10', ['amount' => 10]);
    expect($service->report($filters)['totals']['count'])->toBe(1);

    studyOn('2026-03-11', ['amount' => 10]);
    expect($service->report($filters)['totals']['count'])->toBe(1);

    DataVersion::bump();
    expect($service->report($filters)['totals']['count'])->toBe(2);
});

it('matches the case-study list: the same filters give the same count and the same total per currency', function (array $listInput) {
    $alpha = Governorate::factory()->create();
    $north = Governorate::factory()->create();
    foreach ([[$alpha, 'USD', 10.10, 'disbursed'], [$alpha, 'ILS', 20.20, 'disbursed'], [$alpha, null, null, 'rejected'], [$north, 'USD', 40.40, 'disbursed'], [null, null, null, 'pending']] as [$governorate, $currency, $amount, $status]) {
        studyOn('2026-03-10', ['governorate_id' => $governorate?->id, 'currency' => $currency === null ? null : Currency::from($currency), 'amount' => $amount, 'status' => CaseStudyStatus::from($status)]);
    }
    studyOn('2026-04-10', ['governorate_id' => $alpha->id, 'amount' => 99]);
    studyOn('2026-03-11', ['governorate_id' => $alpha->id, 'amount' => 99])->delete();
    $input = ['date_from' => '2026-03-01', 'date_to' => '2026-03-31', ...array_map(fn ($value) => $value === 'alpha' ? $alpha->id : $value, $listInput)];

    $listFilters = CaseStudyListFilters::fromInput($input);
    $list = app(CaseStudyListRepository::class);
    $expected = $list->stream($listFilters)->groupBy(fn ($study) => $study->currency?->value ?? '')
        ->map(fn ($studies) => ['count' => $studies->count(), 'cents' => $studies->sum(fn ($study) => (int) round((float) $study->amount * 100))]);

    $report = app(CaseStudyReportService::class)->report(CaseStudyReportFilters::fromInput([
        'from' => $input['date_from'], 'to' => $input['date_to'], 'governorate_id' => $input['governorate_id'] ?? null,
        'status' => $input['status'] ?? null, 'currency' => $input['currency'] ?? null,
    ]));

    expect($report['totals']['count'])->toBe($list->paginate($listFilters, 'id', 'desc', 15)->total())
        ->and($report['totals']['count'])->toBe($expected->sum('count'));
    foreach ($report['totals']['currencies'] as $row) {
        expect($row['count'])->toBe($expected->get($row['currency'])['count'] ?? 0)
            ->and($row['total'])->toBe(number_format(($expected->get($row['currency'])['cents'] ?? 0) / 100, 2, '.', ''));
    }
})->with([
    'period only' => [[]],
    'governorate' => [['governorate_id' => 'alpha']],
    'status' => [['status' => 'pending']],
    'status disbursed' => [['status' => 'disbursed']],
    'governorate, status and currency' => [['governorate_id' => 'alpha', 'status' => 'disbursed', 'currency' => 'USD']],
]);
