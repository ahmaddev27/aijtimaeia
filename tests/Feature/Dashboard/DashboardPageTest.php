<?php

use App\Models\CaseStudy;
use App\Models\Person;
use App\Models\User;
use App\Services\Reports\DashboardStatsService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;
use Spatie\Permission\Models\Permission;
use Tests\Support\FakeViteManifest;

uses(RefreshDatabase::class);

beforeEach(function () {
    FakeViteManifest::install();
    Cache::flush();
});
afterEach(fn () => FakeViteManifest::remove());

function userWith(string ...$permissions): User
{
    foreach ($permissions as $permission) {
        Permission::findOrCreate($permission, 'web');
    }

    return User::factory()->create()->givePermissionTo($permissions);
}

it('shows the numbers, the computed-at time and the shortcuts to a user with reports.view', function () {
    CaseStudy::factory()->count(2)->create();
    $this->actingAs(userWith('reports.view', 'persons.view'));

    $this->get(route('dashboard'))->assertOk()->assertInertia(fn (Assert $page) => $page
        ->component('dashboard')
        ->where('stats.stats.pending', 2)
        ->where('stats.stats.persons', 2)
        ->where('stats.stats.disbursed_month', ['USD' => '0.00', 'ILS' => '0.00'])
        ->has('stats.meta.computed_at')
        ->where('shortcuts.0.key', 'persons.view'));
});

it('sends shortcuts only, and no numbers at all, to a user without reports.view', function () {
    CaseStudy::factory()->create();
    $this->actingAs(userWith('persons.view'));

    $this->get(route('dashboard'))->assertOk()->assertInertia(fn (Assert $page) => $page
        ->where('stats', null)
        ->has('shortcuts', 1)
        ->where('shortcuts.0.href', route('persons.index', absolute: false)));

    expect(Cache::has('stats:dashboard'))->toBeFalse();
});

it('lists no shortcut for screens the user may not open', function () {
    $this->actingAs(User::factory()->create());

    $this->get(route('dashboard'))->assertInertia(fn (Assert $page) => $page->has('shortcuts', 0)->where('stats', null));
});

it('opens with a warm cache without any aggregate query', function () {
    Person::factory()->count(2)->create();
    app(DashboardStatsService::class)->refresh();
    $this->actingAs(userWith('reports.view'));

    DB::enableQueryLog();
    $this->get(route('dashboard'))->assertOk();
    $tables = collect(DB::getQueryLog())->pluck('query')->filter(fn (string $sql): bool => str_contains($sql, 'case_studies') || str_contains($sql, '`persons`'));

    expect($tables)->toBeEmpty();
});

it('computes the numbers once on a cold start and stores both permanent keys', function () {
    $this->actingAs(userWith('reports.view'));

    $this->get(route('dashboard'))->assertOk();

    expect(Cache::get('stats:dashboard'))->toBeArray()->toHaveKey('persons')
        ->and(Cache::get('stats:dashboard:meta'))->toHaveKeys(['computed_at', 'data_version']);
});

it('serves the stats route as no-store JSON to reports.view and answers 403 without it', function () {
    $this->actingAs(User::factory()->create());
    $this->getJson(route('dashboard.stats'))->assertForbidden();

    $this->actingAs(userWith('reports.view'));
    $response = $this->getJson(route('dashboard.stats'))->assertOk()->assertJsonStructure(['stats' => ['persons', 'pending', 'disbursed_month', 'rejected_month'], 'meta']);

    expect($response->headers->get('Cache-Control'))->toContain('no-store');
});
