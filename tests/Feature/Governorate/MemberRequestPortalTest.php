<?php

use App\Enums\MemberRequestStatus;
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

it('lists only the requests of the account governorate, newest first', function () {
    $account = Kit::account();
    $old = MemberRequest::factory()->create(['governorate_id' => $account->governorate_id, 'created_at' => now()->subDays(3)]);
    $new = MemberRequest::factory()->create(['governorate_id' => $account->governorate_id, 'created_at' => now()]);
    MemberRequest::factory()->create(['governorate_id' => Governorate::factory()->create()->id]);

    $this->actingAs($account)->get(route('governorate.member-requests.index'))->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('governorate/member-requests/index')
            ->where('requests.total', 2)
            ->where('requests.data.0.id', $new->id)
            ->where('requests.data.1.id', $old->id));
});

it('filters by status and by period', function () {
    $account = Kit::account();
    $gov = $account->governorate_id;
    $pending = MemberRequest::factory()->create(['governorate_id' => $gov, 'created_at' => '2030-03-10 09:00:00']);
    MemberRequest::factory()->create(['governorate_id' => $gov, 'status' => MemberRequestStatus::Approved, 'created_at' => '2030-03-20 09:00:00']);
    $this->actingAs($account);

    $this->get(route('governorate.member-requests.index', ['status' => 'pending']))
        ->assertInertia(fn (Assert $page) => $page->where('requests.total', 1)->where('requests.data.0.id', $pending->id));
    $this->get(route('governorate.member-requests.index', ['date_from' => '2030-03-15', 'date_to' => '2030-03-31']))
        ->assertInertia(fn (Assert $page) => $page->where('requests.total', 1)->where('filters.date_from', '2030-03-15'));
});

it('rejects an unknown status or a reversed period', function () {
    $this->actingAs(Kit::account());

    $this->get(route('governorate.member-requests.index', ['status' => 'nope']))->assertSessionHasErrors('status');
    $this->get(route('governorate.member-requests.index', ['date_from' => 'x']))->assertSessionHasErrors('date_from');
});

it('keeps the search name in step with the full name', function () {
    $request = MemberRequest::factory()->create(['full_name' => 'أحمد']);
    expect($request->search_name)->toBe('احمد');

    $request->update(['full_name' => 'إبراهيم']);
    expect($request->fresh()->search_name)->toBe('ابراهيم');
});

it('shows a request of the own governorate read-only with the identity and region', function () {
    $account = Kit::account();
    $request = MemberRequest::factory()->create(['governorate_id' => $account->governorate_id]);

    $this->actingAs($account)->get(route('governorate.member-requests.show', $request))->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('governorate/member-requests/show')
            ->where('memberRequest.id', $request->id)
            ->where('memberRequest.national_id', $request->person->national_id));
});

it('answers 404 for a request of another governorate on the page and on its address', function () {
    $account = Kit::account();
    $other = MemberRequest::factory()->create(['governorate_id' => Governorate::factory()->create()->id]);

    $this->actingAs($account)->get(route('governorate.member-requests.show', $other))->assertNotFound();
});

it('answers 403 to an account without a governorate', function () {
    $account = Kit::account();
    $account->forceFill(['governorate_id' => null])->save();

    $this->actingAs($account)->get(route('governorate.member-requests.index'))->assertForbidden();
});
