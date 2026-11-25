<?php

use App\Enums\Currency;
use App\Services\CaseStudies\PendingQueueFilters;

beforeEach(fn () => config(['app.business_timezone' => 'Asia/Gaza']));

it('builds the filters from validated input, ignoring blanks', function () {
    $filters = PendingQueueFilters::fromInput(['governorate_id' => '3', 'currency' => 'ILS', 'created_by' => '', 'from' => '2026-03-01']);

    expect($filters->governorateId)->toBe(3)
        ->and($filters->currency)->toBe(Currency::Ils)
        ->and($filters->createdBy)->toBeNull()
        ->and($filters->to)->toBeNull()
        ->and($filters->toQuery())->toBe(['governorate_id' => 3, 'currency' => 'ILS', 'from' => '2026-03-01']);
});

it('turns the business days into a UTC range with an exclusive upper bound', function () {
    $filters = new PendingQueueFilters(from: '2026-03-11', to: '2026-03-11');

    expect($filters->createdFrom()->format('Y-m-d H:i:s'))->toBe('2026-03-10 22:00:00')
        ->and($filters->createdBefore()->format('Y-m-d H:i:s'))->toBe('2026-03-11 22:00:00');
});

it('has no bounds without a period', function () {
    $filters = new PendingQueueFilters;

    expect($filters->createdFrom())->toBeNull()->and($filters->createdBefore())->toBeNull();
});
