<?php

use App\Models\CaseStudy;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Spatie\Permission\Models\Permission;
use Tests\Support\FakeViteManifest;

uses(RefreshDatabase::class);

beforeEach(fn () => FakeViteManifest::install());
afterEach(fn () => FakeViteManifest::remove());

function overviewUser(): User
{
    Permission::findOrCreate('disbursements.view', 'web');

    return tap(User::factory()->create())->givePermissionTo('disbursements.view');
}

it('shows the queue size and today\'s latest disbursements before anything is searched', function () {
    CaseStudy::factory()->count(2)->create();
    CaseStudy::factory()->disbursed()->count(7)->create();
    CaseStudy::factory()->disbursed()->create(['disbursed_at' => now()->subDays(3)]);

    $this->actingAs(overviewUser())
        ->get(route('disbursements.index'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('searched', false)
            ->where('overview.pending', 2)
            ->has('overview.today', 5)
            ->has('overview.today.0', fn (Assert $row) => $row
                ->where('status.value', 'disbursed')
                ->etc()));
});

it('leaves the overview out once a search was made', function () {
    $this->actingAs(overviewUser())
        ->get(route('disbursements.index', ['number' => '15/2026']))
        ->assertInertia(fn (Assert $page) => $page->where('overview', null));
});
