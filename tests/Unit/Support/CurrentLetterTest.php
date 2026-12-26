<?php

use App\Enums\CorrespondenceKind;
use App\Models\CaseStudy;
use App\Repositories\Contracts\CorrespondenceRepository;
use App\Support\CurrentLetter;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;

uses(RefreshDatabase::class);

function ruleMoment(?string $at): ?CarbonImmutable
{
    return $at === null ? null : CarbonImmutable::parse($at, 'UTC');
}

// One list for both forms of the rule, so the SQL statement and its PHP twin cannot drift apart.
dataset('current letters', [
    'no payment date' => [null, CorrespondenceKind::Group, '2026-12-05 09:00:00', '2026-12-05 09:00:00', true],
    'made after the payment' => ['2026-12-05 09:00:00', CorrespondenceKind::Group, '2026-12-05 09:05:00', '2026-12-05 09:05:00', true],
    'made at the payment' => ['2026-12-05 09:00:00', CorrespondenceKind::Group, '2026-12-05 09:00:00', '2026-12-05 09:00:00', true],
    'individual made before, never refreshed' => ['2026-12-10 12:00:00', CorrespondenceKind::Individual, '2026-12-05 09:00:00', '2026-12-05 09:00:00', false],
    'individual refreshed after the payment' => ['2026-12-10 12:00:00', CorrespondenceKind::Individual, '2026-12-05 09:00:00', '2026-12-26 08:00:00', true],
    'individual refreshed at the payment' => ['2026-12-10 12:00:00', CorrespondenceKind::Individual, '2026-12-05 09:00:00', '2026-12-10 12:00:00', true],
    'individual refreshed before a new payment' => ['2026-12-27 09:00:00', CorrespondenceKind::Individual, '2026-12-05 09:00:00', '2026-12-26 08:00:00', false],
    'group refreshed for a sibling' => ['2026-12-10 12:00:00', CorrespondenceKind::Group, '2026-12-05 09:00:00', '2026-12-26 08:00:00', false],
]);

it('says in PHP whether a letter is current', function (?string $paid, CorrespondenceKind $kind, string $created, string $updated, bool $current) {
    expect(CurrentLetter::covers(ruleMoment($paid), $kind, ruleMoment($created), ruleMoment($updated)))->toBe($current);
})->with('current letters');

it('says the same in SQL', function (?string $paid, CorrespondenceKind $kind, string $created, string $updated, bool $current) {
    $study = CaseStudy::factory()->create(['disbursed_at' => $paid]);
    $letterId = DB::table('correspondences')->insertGetId([
        'kind' => $kind->value, 'outgoing_number' => 1, 'outgoing_year' => 2026, 'letter_date' => '2026-12-05', 'currency' => 'ILS',
        'total_amount' => 100, 'studies_count' => 1, 'recipient_name' => 'x', 'signatory_name' => 'x',
        'created_at' => $created, 'updated_at' => $updated,
    ]);
    DB::table('correspondence_case_studies')->insert([
        'correspondence_id' => $letterId, 'case_study_id' => $study->id, 'amount' => 100, 'currency' => 'ILS', 'full_name' => 'x', 'national_id' => 'x',
    ]);

    expect(isset(app(CorrespondenceRepository::class)->currentLetters([(int) $study->id])[(int) $study->id]))->toBe($current);
})->with('current letters');
