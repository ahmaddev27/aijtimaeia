<?php

use App\Enums\Currency;
use App\Models\CaseStudy;
use App\Models\DataReview;
use App\Models\Person;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Spatie\Permission\Models\Permission;
use Tests\Support\FakeViteManifest;

uses(RefreshDatabase::class);

beforeEach(function () {
    FakeViteManifest::install();
    Cache::flush();
    $this->travelTo('2026-03-15 10:00:00');
});
afterEach(fn () => FakeViteManifest::remove());

function flowUser(string ...$permissions): User
{
    foreach ($permissions as $permission) {
        Permission::findOrCreate($permission, 'web');
    }

    return User::factory()->create()->givePermissionTo($permissions);
}

it('walks from the dashboard to every card\'s list and finds the number the card showed', function () {
    CaseStudy::factory()->disbursed()->create(['amount' => 100, 'currency' => Currency::Usd, 'letter_date' => '2026-02-10', 'disbursed_at' => '2026-03-02 09:00:00']);
    CaseStudy::factory()->disbursed()->create(['amount' => 80, 'currency' => Currency::Usd, 'letter_date' => '2026-03-10', 'disbursed_at' => '2026-02-02 09:00:00']);
    CaseStudy::factory()->rejected()->create(['letter_date' => '2026-02-11', 'rejected_at' => '2026-03-05 09:00:00']);
    CaseStudy::factory()->create(['letter_date' => '2026-01-05']);
    DataReview::factory()->create(['person_id' => Person::factory()->create()->id]);
    $month = ['date_from' => '2026-03-01', 'date_to' => '2026-03-31'];

    $this->actingAs(flowUser('persons.view', 'case_studies.view', 'reports.view', 'disbursements.view'));
    $stats = $this->get(route('dashboard'))->assertOk()->viewData('page')['props']['stats']['stats'];

    $studies = fn (array $query) => $this->get(route('case-studies.index', $query))->assertOk()->viewData('page')['props']['studies']['total'];

    expect($this->get(route('persons.index', ['has_open_review' => 1]))->assertOk()->viewData('page')['props']['results']['total'])->toBe($stats['persons_needing_review'])
        ->and($this->get(route('disbursements.pending'))->assertOk()->viewData('page')['props']['cases']['total'])->toBe($stats['pending'])
        ->and($studies(['status' => 'disbursed', 'date_basis' => 'disbursed_at', ...$month]))->toBe(1)
        ->and($stats['disbursed_month']['USD'])->toBe('100.00')
        ->and($studies(['status' => 'rejected', 'date_basis' => 'rejected_at', ...$month]))->toBe($stats['rejected_month'])
        ->and($studies(['date_basis' => 'created_at', ...$month]))->toBe($stats['created_month']);
});

it('leaves the list closed to a user who sees the number but lacks the list permission', function () {
    $this->actingAs(flowUser('reports.view'));

    $this->get(route('dashboard'))->assertOk()->assertInertia(fn ($page) => $page->has('stats.stats.rejected_month'));
    $this->get(route('case-studies.index', ['status' => 'rejected', 'date_basis' => 'rejected_at']))->assertForbidden();
});
