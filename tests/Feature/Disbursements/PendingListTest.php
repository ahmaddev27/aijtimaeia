<?php

use App\Enums\Currency;
use App\Models\CaseStudy;
use App\Models\Governorate;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Support\FakeViteManifest;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->seed(RolesAndPermissionsSeeder::class);
    FakeViteManifest::install();
});

afterEach(fn () => FakeViteManifest::remove());

function approver(): User
{
    return tap(User::factory()->create())->givePermissionTo('disbursements.view');
}

/** @return list<int> the ids of the rows the page shows, in order */
function listedIds(array $query = []): array
{
    $ids = [];
    test()->actingAs(approver())->get(route('disbursements.pending', $query))
        ->assertOk()
        ->assertInertia(function (Assert $page) use (&$ids) {
            $ids = collect($page->toArray()['props']['cases']['data'])->pluck('id')->all();
        });

    return $ids;
}

it('answers 403 without disbursements.view and sends a guest to the login page', function () {
    $this->actingAs(User::factory()->create())->get(route('disbursements.pending'))->assertForbidden();

    auth()->logout();
    $this->get(route('disbursements.pending'))->assertRedirect(route('login'));
});

it('lists only live pending studies, oldest first, with the id as the tie breaker', function () {
    $second = CaseStudy::factory()->create(['created_at' => now()->subDays(2)]);
    $first = CaseStudy::factory()->create(['created_at' => now()->subDays(3)]);
    $tieA = CaseStudy::factory()->create(['created_at' => now()->subDay()->startOfSecond()]);
    $tieB = CaseStudy::factory()->create(['created_at' => $tieA->created_at]);
    CaseStudy::factory()->disbursed()->create(['created_at' => now()->subDays(9)]);
    CaseStudy::factory()->rejected()->create(['created_at' => now()->subDays(8)]);
    CaseStudy::factory()->create(['created_at' => now()->subDays(7)])->delete();

    expect(listedIds())->toBe([$first->id, $second->id, $tieA->id, $tieB->id]);
});

it('shows the number, the snapshot name, the amount with its currency, the governorate and the creator', function () {
    $governorate = Governorate::factory()->create();
    $creator = User::factory()->create();
    $study = CaseStudy::factory()->create([
        'outgoing_number' => 12, 'outgoing_year' => 2026, 'amount' => 250, 'currency' => Currency::Ils,
        'governorate_id' => $governorate->id, 'created_by' => $creator->id,
        'person_snapshot' => ['full_name' => 'اسم من اللقطة'],
    ]);

    $this->actingAs(approver())->get(route('disbursements.pending'))->assertInertia(fn (Assert $page) => $page
        ->component('disbursements/pending')
        ->where('cases.total', 1)
        ->where('cases.data.0.id', $study->id)
        ->where('cases.data.0.number', '12/2026')
        ->where('cases.data.0.person_name', 'اسم من اللقطة')
        ->where('cases.data.0.amount', '250.00')
        ->where('cases.data.0.currency.value', 'ILS')
        ->where('cases.data.0.governorate', $governorate->name)
        ->where('cases.data.0.creator', $creator->name)
        ->where('cases.data.0.href', route('disbursements.show', $study->id, false)));
});

it('filters by governorate, currency and creator', function () {
    [$gazaGov, $otherGov] = Governorate::factory()->count(2)->create();
    $creator = User::factory()->create();
    $match = CaseStudy::factory()->create(['governorate_id' => $gazaGov->id, 'currency' => Currency::Ils, 'created_by' => $creator->id]);
    CaseStudy::factory()->create(['governorate_id' => $otherGov->id, 'currency' => Currency::Ils, 'created_by' => $creator->id]);
    CaseStudy::factory()->create(['governorate_id' => $gazaGov->id, 'currency' => Currency::Usd, 'created_by' => $creator->id]);
    CaseStudy::factory()->create(['governorate_id' => $gazaGov->id, 'currency' => Currency::Ils, 'created_by' => User::factory()->create()->id]);

    expect(listedIds(['governorate_id' => $gazaGov->id, 'currency' => 'ILS', 'created_by' => $creator->id]))->toBe([$match->id]);
});

it('filters the period by Gaza days: the boundaries are converted to UTC', function () {
    config(['app.business_timezone' => 'Asia/Gaza']);
    // 2026-03-10 22:30 UTC is already 2026-03-11 in Gaza (UTC+2 in winter).
    $inside = CaseStudy::factory()->create(['created_at' => '2026-03-10 22:30:00']);
    $before = CaseStudy::factory()->create(['created_at' => '2026-03-10 21:30:00']);
    $after = CaseStudy::factory()->create(['created_at' => '2026-03-11 22:30:00']);

    expect(listedIds(['from' => '2026-03-11', 'to' => '2026-03-11']))->toBe([$inside->id])
        ->and(listedIds(['from' => '2026-03-11']))->toBe([$inside->id, $after->id])
        ->and(listedIds(['to' => '2026-03-10']))->toBe([$before->id]);
});

it('rejects a bad filter, a reversed period and a page size above 100', function (array $query, string $field) {
    $this->actingAs(approver())->getJson(route('disbursements.pending', $query))
        ->assertStatus(422)->assertJsonValidationErrors($field);
})->with([
    'currency' => [['currency' => 'EUR'], 'currency'],
    'reversed period' => [['from' => '2026-03-11', 'to' => '2026-03-10'], 'to'],
    'date format' => [['from' => '11/03/2026'], 'from'],
    'page size' => [['per_page' => 101], 'per_page'],
]);

it('pages the queue and keeps the order across pages', function () {
    $ids = collect(range(1, 5))->map(fn (int $i) => CaseStudy::factory()->create(['created_at' => now()->subDays(10 - $i)])->id)->all();

    $this->actingAs(approver())->get(route('disbursements.pending', ['per_page' => 2, 'page' => 2]))
        ->assertInertia(fn (Assert $page) => $page
            ->where('cases.current_page', 2)
            ->where('cases.last_page', 3)
            ->where('cases.total', 5)
            ->where('cases.data.0.id', $ids[2])
            ->where('cases.data.1.id', $ids[3]));
});

it('clamps a page beyond the last one to the last page', function () {
    CaseStudy::factory()->count(3)->create();

    $this->actingAs(approver())->get(route('disbursements.pending', ['per_page' => 2, 'page' => 99]))
        ->assertInertia(fn (Assert $page) => $page->where('cases.current_page', 2)->has('cases.data', 1));
});

it('offers export only to a user who also holds case_studies.export', function () {
    $this->actingAs(approver())->get(route('disbursements.pending'))->assertInertia(fn (Assert $page) => $page->where('canExport', false));

    $both = approver()->givePermissionTo('case_studies.export');
    $this->actingAs($both)->get(route('disbursements.pending'))->assertInertia(fn (Assert $page) => $page->where('canExport', true));
});

it('reads the list in a constant number of queries however many rows it shows', function () {
    CaseStudy::factory()->count(30)->create(['created_by' => User::factory()->create()->id]);
    $this->actingAs(approver());
    DB::enableQueryLog();

    $this->get(route('disbursements.pending', ['per_page' => 30]))->assertOk();

    $selects = collect(DB::getQueryLog())->pluck('query')->filter(fn (string $sql) => str_contains($sql, 'case_studies') || str_contains($sql, '`users`'));
    expect($selects->count())->toBeLessThanOrEqual(8);
});
