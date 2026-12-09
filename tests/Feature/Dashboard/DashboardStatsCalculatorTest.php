<?php

use App\Enums\DataReviewStatus;
use App\Enums\DataReviewType;
use App\Models\CaseStudy;
use App\Models\DataReview;
use App\Models\Governorate;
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

it('draws month limits in the business zone: 23:30 UTC on 31 December already belongs to January', function () {
    $this->travelTo('2026-01-15 12:00:00');
    disbursedStudy('USD', '10.00', '2025-12-31 23:30:00');
    disbursedStudy('USD', '1.00', '2025-12-31 21:59:59'); // 23:59:59 in business time: December
    disbursedStudy('USD', '100.00', '2026-01-31 21:59:59'); // last second of January in business time
    disbursedStudy('USD', '1000.00', '2026-01-31 22:00:00'); // 00:00 on 1 February in business time

    expect(app(DashboardStatsCalculator::class)->compute()['disbursed_month']['USD'])->toBe('110.00');
});

it('uses the summer offset for the month limits too', function () {
    $this->travelTo('2026-07-15 12:00:00');
    disbursedStudy('ILS', '5.00', '2026-06-30 21:00:00'); // 00:00 on 1 July in business time (+3)
    disbursedStudy('ILS', '70.00', '2026-06-30 20:59:59'); // June

    expect(app(DashboardStatsCalculator::class)->compute()['disbursed_month']['ILS'])->toBe('5.00');
});

it('counts the studies created and the amounts disbursed in each of the last 12 months, oldest first', function () {
    $this->travelTo('2026-03-15 10:00:00');
    CaseStudy::factory()->count(2)->create(['created_at' => '2026-03-02 09:00:00']);
    CaseStudy::factory()->create(['created_at' => '2026-02-28 21:59:59']); // 23:59:59 in business time: February
    CaseStudy::factory()->create(['created_at' => '2026-02-28 22:00:00']); // 00:00 on 1 March in business time
    CaseStudy::factory()->create(['created_at' => '2025-04-10 09:00:00']); // the oldest month shown
    CaseStudy::factory()->create(['created_at' => '2025-03-10 09:00:00']); // 13 months back: not shown
    disbursedStudy('USD', '10.00', '2026-03-02 09:00:00');
    disbursedStudy('ILS', '70.00', '2026-03-03 09:00:00');
    disbursedStudy('USD', '5.50', '2026-01-03 09:00:00');

    $stats = app(DashboardStatsCalculator::class)->compute();
    $created = collect($stats['created_by_month'])->pluck('total', 'month');
    $disbursed = collect($stats['disbursed_by_month'])->keyBy('month');

    expect($stats['created_by_month'])->toHaveCount(12)
        ->and($stats['created_by_month'][0]['month'])->toBe('2025-04')
        ->and($stats['created_by_month'][11]['month'])->toBe('2026-03')
        ->and($created['2026-03'])->toBe(2 + 1 + 3 /* the three disbursed studies are created now */)
        ->and($created['2026-02'])->toBe(1)
        ->and($created['2025-04'])->toBe(1)
        ->and($stats['created_month'])->toBe($created['2026-03'])
        ->and($disbursed['2026-03']['USD'])->toBe('10.00')
        ->and($disbursed['2026-03']['ILS'])->toBe('70.00')
        ->and($disbursed['2026-01'])->toMatchArray(['USD' => '5.50', 'ILS' => '0.00'])
        ->and($disbursed['2026-02'])->toMatchArray(['USD' => '0.00', 'ILS' => '0.00']);
});

it('keeps every currency in its own column of the monthly series', function () {
    $this->travelTo('2026-03-15 10:00:00');
    disbursedStudy('USD', '1.00', '2026-03-02 09:00:00');
    disbursedStudy('ILS', '2.00', '2026-03-02 10:00:00');

    $row = app(DashboardStatsCalculator::class)->compute()['disbursed_by_month'][11];

    expect($row)->toBe(['month' => '2026-03', 'USD' => '1.00', 'ILS' => '2.00']);
});

it('splits the studies by status and counts the oldest pending one', function () {
    $this->travelTo('2026-03-15 10:00:00');
    CaseStudy::factory()->count(2)->create(['created_at' => '2026-03-01 08:00:00']);
    CaseStudy::factory()->create(['created_at' => '2026-02-01 08:00:00']);
    disbursedStudy('USD', '1.00', '2026-03-02 09:00:00');
    CaseStudy::factory()->rejected()->create();

    $stats = app(DashboardStatsCalculator::class)->compute();

    expect($stats['by_status'])->toBe(['pending' => 3, 'disbursed' => 1, 'rejected' => 1])
        ->and($stats['oldest_pending_at'])->toBe('2026-02-01T08:00:00+00:00');
});

it('has no oldest pending date when nothing is pending', function () {
    expect(app(DashboardStatsCalculator::class)->compute()['oldest_pending_at'])->toBeNull();
});

it('counts the people by governorate (biggest first, without those with none) and the people with an open review', function () {
    $big = Governorate::factory()->create(['name' => 'محافظة أ']);
    $small = Governorate::factory()->create(['name' => 'محافظة ب']);
    Person::factory()->count(3)->create(['governorate_id' => $big->id]);
    Person::factory()->create(['governorate_id' => $small->id]);
    Person::factory()->create(['governorate_id' => null]);
    Person::factory()->create(['governorate_id' => $small->id])->delete();
    $reviewed = Person::factory()->create();
    DataReview::factory()->count(2)->create(['person_id' => $reviewed->id]);
    DataReview::factory()->create(['person_id' => Person::factory()->create()->id, 'type' => DataReviewType::PhoneConflict]);
    DataReview::factory()->create(['person_id' => Person::factory()->create()->id, 'status' => DataReviewStatus::Resolved]);

    $stats = app(DashboardStatsCalculator::class)->compute();

    expect($stats['persons_by_governorate'])->toBe([
        ['id' => $big->id, 'name' => 'محافظة أ', 'total' => 3],
        ['id' => $small->id, 'name' => 'محافظة ب', 'total' => 1],
    ])->and($stats['persons_needing_review'])->toBe(2)
        ->and($stats['open_reviews_by_type'])->toBe([
            ['type' => 'name_conflict', 'label' => DataReviewType::NameConflict->label(), 'total' => 2],
            ['type' => 'phone_conflict', 'label' => DataReviewType::PhoneConflict->label(), 'total' => 1],
        ]);
});
