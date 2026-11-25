<?php

use App\Models\CaseStudy;
use App\Models\Person;
use App\Services\Reports\DashboardStatsCalculator;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

function disbursedStudy(string $currency, string $amount, string $at): CaseStudy
{
    return CaseStudy::factory()->disbursed()->create(['currency' => $currency, 'amount' => $amount, 'disbursed_at' => $at]);
}

it('sums dollars and shekels separately and counts people, pending and rejected on known data', function () {
    $this->travelTo('2026-03-15 10:00:00');
    Person::factory()->count(3)->create();
    CaseStudy::factory()->count(2)->create();
    disbursedStudy('USD', '100.50', '2026-03-02 09:00:00');
    disbursedStudy('USD', '49.50', '2026-03-10 09:00:00');
    disbursedStudy('ILS', '300.00', '2026-03-05 09:00:00');
    disbursedStudy('USD', '999.00', '2026-02-10 09:00:00');
    CaseStudy::factory()->rejected()->create(['rejected_at' => '2026-03-04 09:00:00']);
    CaseStudy::factory()->rejected()->create(['rejected_at' => '2026-02-04 09:00:00']);

    $stats = app(DashboardStatsCalculator::class)->compute();

    expect($stats['disbursed_month'])->toBe(['USD' => '150.00', 'ILS' => '300.00'])
        ->and($stats['pending'])->toBe(2)
        ->and($stats['rejected_month'])->toBe(1)
        ->and($stats['persons'])->toBe(3 + 2 + 4 + 2);
});

it('does not count a reverted study as disbursed', function () {
    $this->travelTo('2026-03-15 10:00:00');
    CaseStudy::factory()->create(['disbursed_at' => null, 'disbursed_by' => null]);

    $stats = app(DashboardStatsCalculator::class)->compute();

    expect($stats['disbursed_month'])->toBe(['USD' => '0.00', 'ILS' => '0.00'])->and($stats['pending'])->toBe(1);
});

it('draws month limits in Asia/Gaza: 23:30 UTC on 31 December already belongs to January', function () {
    $this->travelTo('2026-01-15 12:00:00');
    disbursedStudy('USD', '10.00', '2025-12-31 23:30:00');
    disbursedStudy('USD', '1.00', '2025-12-31 21:59:59'); // 23:59:59 in Gaza: December
    disbursedStudy('USD', '100.00', '2026-01-31 21:59:59'); // last second of January in Gaza
    disbursedStudy('USD', '1000.00', '2026-01-31 22:00:00'); // 00:00 on 1 February in Gaza

    expect(app(DashboardStatsCalculator::class)->compute()['disbursed_month']['USD'])->toBe('110.00');
});

it('uses the summer offset for the month limits too', function () {
    $this->travelTo('2026-07-15 12:00:00');
    disbursedStudy('ILS', '5.00', '2026-06-30 21:00:00'); // 00:00 on 1 July in Gaza (+3)
    disbursedStudy('ILS', '70.00', '2026-06-30 20:59:59'); // June

    expect(app(DashboardStatsCalculator::class)->compute()['disbursed_month']['ILS'])->toBe('5.00');
});
