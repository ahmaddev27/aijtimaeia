<?php

use App\Models\DocumentSequence;
use App\Models\ExternalCase;
use App\Models\ExternalCaseBatch;
use App\Models\Governorate;
use App\Services\OutgoingNumberService;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;

uses(RefreshDatabase::class);

function reserve(string $sequence, string $moment = '2026-03-10 09:00:00'): int
{
    return DB::transaction(fn (): int => app(OutgoingNumberService::class)->next(CarbonImmutable::parse($moment, 'UTC'), $sequence)->number);
}

function lastOf(string $sequence, int $year = 2026): ?int
{
    return DocumentSequence::query()->where('name', $sequence)->where('year', $year)->value('last_number');
}

it('keeps the three series under three different names', function () {
    expect(array_unique([
        OutgoingNumberService::SEQUENCE,
        OutgoingNumberService::EXTERNAL_CASE_SEQUENCE,
        OutgoingNumberService::EXTERNAL_BATCH_SEQUENCE,
    ]))->toHaveCount(3);
});

it('does not advance the case-study number when an external number is reserved', function () {
    reserve(OutgoingNumberService::SEQUENCE);
    reserve(OutgoingNumberService::SEQUENCE);

    $external = [reserve(OutgoingNumberService::EXTERNAL_CASE_SEQUENCE), reserve(OutgoingNumberService::EXTERNAL_CASE_SEQUENCE)];

    expect($external)->toBe([1, 2])
        ->and(lastOf(OutgoingNumberService::SEQUENCE))->toBe(2)
        ->and(reserve(OutgoingNumberService::SEQUENCE))->toBe(3);
});

it('does not advance the external number when a case-study number is reserved', function () {
    reserve(OutgoingNumberService::EXTERNAL_CASE_SEQUENCE);

    reserve(OutgoingNumberService::SEQUENCE);
    reserve(OutgoingNumberService::SEQUENCE);

    expect(lastOf(OutgoingNumberService::EXTERNAL_CASE_SEQUENCE))->toBe(1)
        ->and(reserve(OutgoingNumberService::EXTERNAL_CASE_SEQUENCE))->toBe(2);
});

it('counts batches on their own, apart from external letters', function () {
    reserve(OutgoingNumberService::EXTERNAL_CASE_SEQUENCE);
    reserve(OutgoingNumberService::EXTERNAL_CASE_SEQUENCE);

    expect(reserve(OutgoingNumberService::EXTERNAL_BATCH_SEQUENCE))->toBe(1)
        ->and(lastOf(OutgoingNumberService::EXTERNAL_CASE_SEQUENCE))->toBe(2);
});

it('starts every series at 1 in a new year', function () {
    reserve(OutgoingNumberService::EXTERNAL_CASE_SEQUENCE, '2026-12-20 10:00:00');

    expect(reserve(OutgoingNumberService::EXTERNAL_CASE_SEQUENCE, '2027-01-02 10:00:00'))->toBe(1)
        ->and(lastOf(OutgoingNumberService::EXTERNAL_CASE_SEQUENCE, 2026))->toBe(1);
});

it('gives the number back when the save rolls back', function () {
    try {
        DB::transaction(function () {
            app(OutgoingNumberService::class)->next(CarbonImmutable::parse('2026-03-10 09:00:00', 'UTC'), OutgoingNumberService::EXTERNAL_CASE_SEQUENCE);
            throw new RuntimeException('save failed');
        });
    } catch (RuntimeException) {
    }

    expect(reserve(OutgoingNumberService::EXTERNAL_CASE_SEQUENCE))->toBe(1);
});

it('refuses to hand out an external number outside a transaction', function () {
    $level = DB::transactionLevel();
    for ($i = 0; $i < $level; $i++) {
        DB::rollBack();
    }

    try {
        expect(fn () => app(OutgoingNumberService::class)->next(CarbonImmutable::now(), OutgoingNumberService::EXTERNAL_CASE_SEQUENCE))
            ->toThrow(LogicException::class);
    } finally {
        for ($i = 0; $i < $level; $i++) {
            DB::beginTransaction();
        }
    }
});

it('saves a request and a batch with their reserved numbers', function () {
    $governorate = Governorate::factory()->create();

    [$case, $batch] = DB::transaction(function () use ($governorate): array {
        $moment = CarbonImmutable::parse('2026-03-10 09:00:00', 'UTC');
        $letter = app(OutgoingNumberService::class)->next($moment, OutgoingNumberService::EXTERNAL_CASE_SEQUENCE);
        $sheet = app(OutgoingNumberService::class)->next($moment, OutgoingNumberService::EXTERNAL_BATCH_SEQUENCE);

        return [
            ExternalCase::factory()->create(['governorate_id' => $governorate->id, 'outgoing_number' => $letter->number, 'outgoing_year' => $letter->year]),
            ExternalCaseBatch::factory()->create(['governorate_id' => $governorate->id, 'batch_number' => $sheet->number, 'batch_year' => $sheet->year]),
        ];
    });

    expect($case->outgoing_number)->toBe(1)->and($case->outgoing_year)->toBe(2026)
        ->and($batch->batch_number)->toBe(1)->and($batch->batch_year)->toBe(2026);
});

it('refuses a sequence name it does not know', function () {
    expect(fn () => reserve('made_up_sequence'))->toThrow(InvalidArgumentException::class)
        ->and(DocumentSequence::query()->where('name', 'made_up_sequence')->exists())->toBeFalse();
});
