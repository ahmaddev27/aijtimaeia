<?php

use App\Enums\MemberRequestSource;
use App\Models\Governorate;
use App\Models\MemberRequest;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Support\FakeViteManifest;
use Tests\Support\GovernorateTestKit as Kit;
use Tests\Support\IntakeTestKit;

uses(RefreshDatabase::class);

beforeEach(function () {
    FakeViteManifest::install();
    IntakeTestKit::useKey();
});
afterEach(fn () => FakeViteManifest::remove());

// The numbers of the home page (#281) open this list by where a request came from, so the same filter must narrow it.
it('narrows the list by where the request came from and offers the three sources', function () {
    $account = Kit::account();
    $link = MemberRequest::factory()->create(['governorate_id' => $account->governorate_id]);
    $manual = MemberRequest::factory()->added()->create(['governorate_id' => $account->governorate_id]);
    MemberRequest::factory()->added(MemberRequestSource::Import)->create(['governorate_id' => $account->governorate_id]);
    $this->actingAs($account);

    $this->get(route('governorate.member-requests.index', ['source' => 'link']))
        ->assertInertia(fn (Assert $page) => $page->where('requests.total', 1)->where('requests.data.0.id', $link->id)
            ->where('filters.source', 'link')->has('sources', 3));
    $this->get(route('governorate.member-requests.index', ['source' => 'manual']))
        ->assertInertia(fn (Assert $page) => $page->where('requests.total', 1)->where('requests.data.0.id', $manual->id));
    $this->get(route('governorate.member-requests.index'))->assertInertia(fn (Assert $page) => $page->where('requests.total', 3));
});

it('refuses an unknown source', function () {
    $this->actingAs(Kit::account())->get(route('governorate.member-requests.index', ['source' => 'nope']))->assertSessionHasErrors('source');
});

it('refuses a period that ends before it starts with a message the page can show', function () {
    $this->actingAs(Kit::account())->get(route('governorate.member-requests.index', ['date_from' => '2026-05-10', 'date_to' => '2026-05-01']))
        ->assertSessionHasErrors(['date_to']);
});

it('never lists a request of another governorate that has the same source', function () {
    $account = Kit::account();
    $mine = MemberRequest::factory()->create(['governorate_id' => $account->governorate_id]);
    MemberRequest::factory()->create(['governorate_id' => Governorate::factory()->create()->id]);
    MemberRequest::factory()->added()->create(['governorate_id' => Governorate::factory()->create()->id]);
    $this->actingAs($account);

    $this->get(route('governorate.member-requests.index', ['source' => 'link']))
        ->assertInertia(fn (Assert $page) => $page->where('requests.total', 1)->where('requests.data.0.id', $mine->id));
});
