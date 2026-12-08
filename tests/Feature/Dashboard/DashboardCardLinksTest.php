<?php

use App\Enums\Currency;
use App\Enums\DataReviewStatus;
use App\Enums\ExternalCaseStatus;
use App\Models\CaseStudy;
use App\Models\DataReview;
use App\Models\ExternalCase;
use App\Models\Person;
use App\Models\User;
use App\Services\Reports\DashboardStatsCalculator;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Spatie\Permission\Models\Permission;
use Tests\Support\FakeViteManifest;

uses(RefreshDatabase::class);

// Every dashboard card must open a list with exactly the rows the card counted. "This month" is March 2026 in the
// business zone, and the dates below sit on both sides of each boundary, so a list that cut by the letter date (or
// by UTC midnight) would show a different number.
beforeEach(function () {
    FakeViteManifest::install();
    Cache::flush();
    $this->travelTo('2026-03-15 10:00:00');
});
afterEach(fn () => FakeViteManifest::remove());

const MONTH = ['date_from' => '2026-03-01', 'date_to' => '2026-03-31'];

function cardViewer(string ...$permissions): User
{
    foreach ($permissions as $permission) {
        Permission::findOrCreate($permission, 'web');
    }

    return User::factory()->create()->givePermissionTo($permissions);
}

/** @return array<string, mixed> the props of the page the link opens */
function openedPage(string $route, array $query, string ...$permissions): array
{
    return test()->actingAs(cardViewer(...$permissions))->get(route($route, $query))->assertOk()->viewData('page')['props'];
}

function seedCardStudies(): void
{
    // Disbursed: two inside the month (one with a February letter), two outside (one with a March letter).
    CaseStudy::factory()->disbursed()->create(['amount' => 100, 'currency' => Currency::Usd, 'letter_date' => '2026-02-10', 'disbursed_at' => '2026-02-28 22:30:00']);
    CaseStudy::factory()->disbursed()->create(['amount' => 50, 'currency' => Currency::Ils, 'letter_date' => '2026-03-10', 'disbursed_at' => '2026-03-31 20:30:00']);
    CaseStudy::factory()->disbursed()->create(['amount' => 70, 'currency' => Currency::Usd, 'letter_date' => '2026-03-10', 'disbursed_at' => '2026-02-28 21:30:00']);
    CaseStudy::factory()->disbursed()->create(['amount' => 30, 'currency' => Currency::Usd, 'letter_date' => '2026-03-12', 'disbursed_at' => '2026-04-01 00:30:00']);
    // Rejected: one inside the month with a February letter, one outside with a March letter.
    CaseStudy::factory()->rejected()->create(['letter_date' => '2026-02-11', 'rejected_at' => '2026-03-05 09:00:00']);
    CaseStudy::factory()->rejected()->create(['letter_date' => '2026-03-11', 'rejected_at' => '2026-02-05 09:00:00', 'created_at' => '2026-02-05 08:00:00']);
    // Pending: one created this month with an old letter, one created in January with a March letter.
    CaseStudy::factory()->create(['letter_date' => '2026-01-05']);
    CaseStudy::factory()->create(['letter_date' => '2026-03-05', 'created_at' => '2026-01-20 09:00:00']);
}

it('opens the studies disbursed this month, with the same count and the same total per currency as the card', function () {
    seedCardStudies();
    $card = app(DashboardStatsCalculator::class)->compute()['disbursed_month'];

    $studies = openedPage('case-studies.index', ['status' => 'disbursed', 'date_basis' => 'disbursed_at', ...MONTH, 'per_page' => 100], 'case_studies.view')['studies'];
    $totals = collect($studies['data'])->groupBy('currency')->map(fn ($rows) => number_format($rows->sum(fn ($row) => (float) $row['amount']), 2, '.', ''));

    expect($card)->toBe(['USD' => '100.00', 'ILS' => '50.00'])
        ->and($studies['total'])->toBe(2)
        ->and($totals->all())->toBe($card);
});

it('shows a different set when the same period is read on the letter date, so the filter is what makes the numbers agree', function () {
    seedCardStudies();

    $byLetter = openedPage('case-studies.index', ['status' => 'disbursed', ...MONTH], 'case_studies.view')['studies']['total'];

    expect($byLetter)->toBe(3);
});

it('opens the studies rejected this month, with the card count', function () {
    seedCardStudies();
    $card = app(DashboardStatsCalculator::class)->compute()['rejected_month'];

    $page = openedPage('case-studies.index', ['status' => 'rejected', 'date_basis' => 'rejected_at', ...MONTH], 'case_studies.view');

    expect($card)->toBe(1)
        ->and($page['studies']['total'])->toBe($card)
        ->and($page['filters'])->toBe(['status' => 'rejected', 'date_from' => '2026-03-01', 'date_to' => '2026-03-31', 'date_basis' => 'rejected_at']);
});

it('opens the studies created this month, whatever their status, with the card count', function () {
    seedCardStudies();
    $card = app(DashboardStatsCalculator::class)->compute()['created_month'];

    $total = openedPage('case-studies.index', ['date_basis' => 'created_at', ...MONTH], 'case_studies.view')['studies']['total'];

    expect($card)->toBe(6)->and($total)->toBe($card);
});

it('opens the pending queue with the card count', function () {
    seedCardStudies();
    $card = app(DashboardStatsCalculator::class)->compute()['pending'];

    $total = openedPage('disbursements.pending', [], 'disbursements.view')['cases']['total'];

    expect($card)->toBe(2)->and($total)->toBe($card);
});

it('echoes the basis back to the page and omits the default one', function () {
    $page = openedPage('case-studies.index', ['date_basis' => 'letter_date', ...MONTH], 'case_studies.view');

    expect($page['filters'])->toBe(['date_from' => '2026-03-01', 'date_to' => '2026-03-31'])
        ->and(array_column($page['options']['date_bases'], 'value'))->toBe(['created_at', 'disbursed_at', 'rejected_at']);
});

it('refuses a date basis that is not on the allow-list', function (string $basis) {
    $this->actingAs(cardViewer('case_studies.view'))
        ->get(route('case-studies.index', ['date_basis' => $basis, ...MONTH]))
        ->assertSessionHasErrors('date_basis');
})->with(['updated_at', 'deleted_at', 'letter_date; drop table users', '1', 'status']);

it('opens the people with an open review, one row per person like the card counts them', function () {
    $first = Person::factory()->create();
    $second = Person::factory()->create();
    DataReview::factory()->count(2)->create(['person_id' => $first->id]);
    DataReview::factory()->create(['person_id' => $second->id]);
    DataReview::factory()->create(['person_id' => Person::factory()->create()->id, 'status' => DataReviewStatus::Resolved]);
    $card = app(DashboardStatsCalculator::class)->compute()['persons_needing_review'];

    $page = openedPage('persons.index', ['has_open_review' => '1'], 'persons.view');

    expect($card)->toBe(2)
        ->and($page['results']['total'])->toBe($card)
        ->and($page['filters'])->toBe(['has_open_review' => true]);
});

it('refuses a non-boolean review filter', function () {
    $this->actingAs(cardViewer('persons.view'))
        ->get(route('persons.index', ['has_open_review' => 'maybe']))
        ->assertSessionHasErrors('has_open_review');
});

it('opens the humanitarian stages and the month totals with the same counts as their cards', function () {
    ExternalCase::factory()->count(2)->create();
    ExternalCase::factory()->status(ExternalCaseStatus::InBatch)->create();
    ExternalCase::factory()->disbursed()->create(['letter_date' => '2026-02-02', 'disbursed_at' => '2026-02-28 22:30:00']);
    ExternalCase::factory()->disbursed()->create(['letter_date' => '2026-03-02', 'disbursed_at' => '2026-02-28 21:30:00']);
    ExternalCase::factory()->rejected()->create(['letter_date' => '2026-02-04', 'rejected_at' => '2026-03-04 09:00:00']);
    ExternalCase::factory()->rejected()->create(['letter_date' => '2026-03-04', 'rejected_at' => '2026-02-04 09:00:00']);
    $card = app(DashboardStatsCalculator::class)->compute()['external'];
    $total = fn (array $query) => openedPage('external-cases.index', $query, 'external_cases.view', 'external_cases.all_governorates')['cases']['total'];

    expect($total(['status' => 'pending_governorate']))->toBe($card['by_status']['pending_governorate'])
        ->and($total(['status' => 'in_batch']))->toBe($card['by_status']['in_batch'])
        ->and($total(['status' => 'disbursed', 'date_basis' => 'disbursed_at', ...MONTH]))->toBe(1)
        ->and($total(['status' => 'rejected', 'date_basis' => 'rejected_at', ...MONTH]))->toBe($card['rejected_month'])
        ->and($card['disbursed_month']['USD'])->not->toBe('0.00');
});

it('refuses a creation basis on the humanitarian list, which has no such card', function () {
    $this->actingAs(cardViewer('external_cases.view'))
        ->get(route('external-cases.index', ['date_basis' => 'created_at']))
        ->assertSessionHasErrors('date_basis');
});
