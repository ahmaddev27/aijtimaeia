<?php

use App\Models\CaseStudy;
use App\Models\DocumentSequence;
use App\Models\Person;
use App\Services\OutgoingNumberService;
use Carbon\CarbonImmutable;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;

uses(RefreshDatabase::class);

function reserveAndSave(CarbonImmutable $moment, ?int $personId = null): CaseStudy
{
    return DB::transaction(function () use ($moment, $personId) {
        $reserved = app(OutgoingNumberService::class)->next($moment);

        return CaseStudy::factory()->create([
            'person_id' => $personId ?? Person::factory()->create()->id,
            'outgoing_number' => $reserved->number,
            'outgoing_year' => $reserved->year,
        ]);
    });
}

function lastNumber(int $year): ?int
{
    return DocumentSequence::query()->where('name', 'case_study_outgoing')->where('year', $year)->value('last_number');
}

it('gives the first study of a year the number 1 and then counts up', function () {
    $moment = CarbonImmutable::parse('2026-03-10 09:00:00', 'UTC');

    $numbers = [reserveAndSave($moment)->outgoing_number, reserveAndSave($moment)->outgoing_number, reserveAndSave($moment)->outgoing_number];

    expect($numbers)->toBe([1, 2, 3])->and(lastNumber(2026))->toBe(3);
});

it('starts a new year at 1 when the clock moves into it', function () {
    reserveAndSave(CarbonImmutable::parse('2026-12-20 10:00:00', 'UTC'));
    reserveAndSave(CarbonImmutable::parse('2026-12-21 10:00:00', 'UTC'));

    $first = reserveAndSave(CarbonImmutable::parse('2027-01-02 10:00:00', 'UTC'));

    expect($first->outgoing_number)->toBe(1)->and($first->outgoing_year)->toBe(2027)->and(lastNumber(2026))->toBe(2);
});

it('takes the year from the business zone date: 23:30 UTC on 31 December is already the new year', function () {
    $study = reserveAndSave(CarbonImmutable::parse('2026-12-31 23:30:00', 'UTC'));

    expect($study->outgoing_year)->toBe(2027)->and($study->outgoing_number)->toBe(1)->and(lastNumber(2026))->toBeNull();
});

it('keeps the old year until midnight in business time', function () {
    $study = reserveAndSave(CarbonImmutable::parse('2026-12-31 21:30:00', 'UTC'));

    expect($study->outgoing_year)->toBe(2026);
});

it('never reuses the number of a soft-deleted study', function () {
    $moment = CarbonImmutable::parse('2026-05-01 08:00:00', 'UTC');
    $first = reserveAndSave($moment);
    $first->delete();

    $next = reserveAndSave($moment);

    expect($next->outgoing_number)->toBeGreaterThan($first->outgoing_number)
        ->and(CaseStudy::withTrashed()->where('outgoing_year', 2026)->pluck('outgoing_number')->all())->toBe([1, 2]);
});

it('does not consume the number when the save fails after reserving it', function () {
    $moment = CarbonImmutable::parse('2026-05-01 08:00:00', 'UTC');
    reserveAndSave($moment);

    try {
        DB::transaction(function () use ($moment) {
            app(OutgoingNumberService::class)->next($moment);
            throw new RuntimeException('save failed');
        });
    } catch (RuntimeException) {
    }

    expect(lastNumber(2026))->toBe(1)->and(reserveAndSave($moment)->outgoing_number)->toBe(2);
});

it('refuses to hand out a number outside a transaction', function () {
    // RefreshDatabase wraps the test in a transaction, so step out of it for this one case.
    $level = DB::transactionLevel();
    for ($i = 0; $i < $level; $i++) {
        DB::rollBack();
    }

    try {
        expect(fn () => app(OutgoingNumberService::class)->next(CarbonImmutable::now()))->toThrow(LogicException::class);
    } finally {
        for ($i = 0; $i < $level; $i++) {
            DB::beginTransaction();
        }
    }
});

it('lets the unique key stop a duplicate number even when the sequence is bypassed', function () {
    $moment = CarbonImmutable::parse('2026-05-01 08:00:00', 'UTC');
    $study = reserveAndSave($moment);

    expect(fn () => CaseStudy::factory()->create([
        'outgoing_number' => $study->outgoing_number,
        'outgoing_year' => $study->outgoing_year,
    ]))->toThrow(QueryException::class);
});

it('allows the same number in different years', function () {
    $a = CaseStudy::factory()->create(['outgoing_number' => 7, 'outgoing_year' => 2026]);
    $b = CaseStudy::factory()->create(['outgoing_number' => 7, 'outgoing_year' => 2027]);

    expect($a->id)->not->toBe($b->id);
});

it('shows the number as number/year', function () {
    $reserved = DB::transaction(fn () => app(OutgoingNumberService::class)->next(CarbonImmutable::parse('2026-05-01', 'UTC')));

    expect($reserved->display())->toBe('1/2026');
});
