<?php

use App\Support\BusinessTime;
use Carbon\CarbonImmutable;

afterEach(fn () => CarbonImmutable::setTestNow());

function freezeUtc(string $utc): void
{
    CarbonImmutable::setTestNow(CarbonImmutable::parse($utc, 'UTC'));
}

it('stores in UTC and uses the configured business zone for business dates', function () {
    expect(config('app.timezone'))->toBe('UTC')
        ->and(BusinessTime::zone())->toBe(config('app.business_timezone'))
        ->and(BusinessTime::zone())->not->toBe('UTC');
});

it('accepts a valid IANA zone', function () {
    BusinessTime::assertConfigured();

    expect(true)->toBeTrue();
});

it('refuses a missing or invalid zone and never names a zone in the message', function (mixed $zone) {
    config(['app.business_timezone' => $zone]);

    expect(fn () => BusinessTime::assertConfigured())
        ->toThrow(InvalidArgumentException::class, 'APP_BUSINESS_TIMEZONE must be set to a valid IANA time zone identifier.');
})->with([[null], [''], ['Not/AZone'], [3]]);

it('is already the next day in winter at 22:30 UTC', function () {
    freezeUtc('2025-01-10 22:30:00');

    expect(BusinessTime::now()->utcOffset())->toBe(120)
        ->and(BusinessTime::today()->toDateString())->toBe('2025-01-11');
});

it('is still the same day in winter at 21:30 UTC', function () {
    freezeUtc('2025-01-10 21:30:00');

    expect(BusinessTime::today()->toDateString())->toBe('2025-01-10');
});

it('is already the next day in summer at 21:30 UTC', function () {
    freezeUtc('2025-07-10 21:30:00');

    expect(BusinessTime::now()->utcOffset())->toBe(180)
        ->and(BusinessTime::today()->toDateString())->toBe('2025-07-11');
});

it('is still the same day in summer at 20:59 UTC', function () {
    freezeUtc('2025-07-10 20:59:00');

    expect(BusinessTime::today()->toDateString())->toBe('2025-07-10');
});

it('rolls the month at the boundary', function () {
    freezeUtc('2025-01-31 22:30:00');

    expect(BusinessTime::month())->toBe(2)
        ->and(BusinessTime::year())->toBe(2025);
});

it('rolls the year at the boundary', function () {
    freezeUtc('2025-12-31 22:30:00');

    expect(BusinessTime::month())->toBe(1)
        ->and(BusinessTime::year())->toBe(2026);
});

it('converts a stored UTC moment to the business zone', function () {
    $local = BusinessTime::fromUtc(CarbonImmutable::parse('2025-01-10 22:30:00', 'UTC'));

    expect($local->toDateString())->toBe('2025-01-11')
        ->and($local->format('H:i'))->toBe('00:30');
});

it('rolls the day at the DST start in spring', function () {
    freezeUtc('2025-04-11 22:30:00');

    expect(BusinessTime::today()->toDateString())->toBe('2025-04-12');
});

it('rolls the day in the last summer days before the DST end', function () {
    freezeUtc('2025-10-24 21:30:00');

    expect(BusinessTime::today()->toDateString())->toBe('2025-10-25');
});

it('rolls the day at 22:00 UTC once winter time is back', function () {
    freezeUtc('2025-10-27 21:30:00');

    expect(BusinessTime::today()->toDateString())->toBe('2025-10-27');

    freezeUtc('2025-10-27 22:30:00');

    expect(BusinessTime::today()->toDateString())->toBe('2025-10-28');
});

it('converts a stored UTC moment in summer', function () {
    $local = BusinessTime::fromUtc(CarbonImmutable::parse('2025-07-10 21:30:00', 'UTC'));

    expect($local->toDateString())->toBe('2025-07-11')
        ->and($local->format('H:i'))->toBe('00:30');
});

it('takes midday of a day in the business zone, and now when midday has not come', function (string $now, string $day, string $expected) {
    freezeUtc($now);

    $moment = CarbonImmutable::instance(BusinessTime::middayOrNow($day))->utc();

    expect($moment->toDateTimeString())->toBe($expected);
})->with([
    'a past day in winter' => ['2025-01-20 08:00:00', '2025-01-10', '2025-01-10 10:00:00'],
    'a past day in summer' => ['2025-07-20 08:00:00', '2025-07-10', '2025-07-10 09:00:00'],
    'today before midday' => ['2025-01-10 06:30:00', '2025-01-10', '2025-01-10 06:30:00'],
    'today after midday' => ['2025-01-10 15:00:00', '2025-01-10', '2025-01-10 10:00:00'],
    'already the next business day' => ['2025-01-10 22:30:00', '2025-01-11', '2025-01-10 22:30:00'],
]);
