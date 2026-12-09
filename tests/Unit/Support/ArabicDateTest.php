<?php

use App\Support\ArabicDate;
use Carbon\CarbonImmutable;

it('names every weekday in Arabic', function (string $date, string $day) {
    expect(ArabicDate::dayName(CarbonImmutable::parse($date.' 09:00:00', 'Europe/Bucharest')))->toBe($day);
})->with([
    ['2026-03-01', 'الأحد'], ['2026-03-02', 'الاثنين'], ['2026-03-03', 'الثلاثاء'],
    ['2026-03-04', 'الأربعاء'], ['2026-03-05', 'الخميس'], ['2026-03-06', 'الجمعة'],
    ['2026-03-07', 'السبت'],
]);

it('formats the date as dd-mm-yyyy', function () {
    expect(ArabicDate::date(CarbonImmutable::parse('2026-03-05 09:00:00', 'Europe/Bucharest')))->toBe('05-03-2026');
});

it('moves to the next day after midnight business time (winter, 22:30 UTC)', function () {
    $moment = CarbonImmutable::parse('2026-01-10 22:30:00', 'UTC');

    expect(ArabicDate::date($moment))->toBe('11-01-2026')
        ->and(ArabicDate::dayName($moment))->toBe('الأحد');
});

it('stays on the same day just before midnight business time', function () {
    $moment = CarbonImmutable::parse('2026-01-10 21:59:00', 'UTC');

    expect(ArabicDate::date($moment))->toBe('10-01-2026')
        ->and(ArabicDate::dayName($moment))->toBe('السبت');
});

it('uses summer time offset in July (21:30 UTC is already the next day)', function () {
    $moment = CarbonImmutable::parse('2026-07-10 21:30:00', 'UTC');

    expect(ArabicDate::date($moment))->toBe('11-07-2026');
});
