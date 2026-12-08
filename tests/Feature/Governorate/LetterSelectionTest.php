<?php

use App\Enums\MemberRequestStatus;
use App\Models\Governorate;
use App\Models\GovernorateLetter;
use App\Models\MemberRequest;
use App\Services\Governorate\GovernorateLetterPageService;
use App\Services\Lookups\LookupMapCache;
use Illuminate\Foundation\Testing\DatabaseTruncation;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Support\CommittedData;
use Tests\Support\FakeViteManifest;
use Tests\Support\GovernorateTestKit as Kit;
use Tests\Support\IntakeTestKit;

// InnoDB FULLTEXT only sees committed rows, so this cannot run inside a rolled-back transaction.
uses(DatabaseTruncation::class);

beforeEach(function () {
    CommittedData::track();
    FakeViteManifest::install();
    IntakeTestKit::useKey();
    app(LookupMapCache::class)->forgetAll();
});

afterEach(fn () => FakeViteManifest::remove());

afterAll(fn () => CommittedData::purge());

function approvedOf(int $governorateId, array $attributes = []): MemberRequest
{
    return MemberRequest::factory()->create(['governorate_id' => $governorateId, 'status' => MemberRequestStatus::Approved, ...$attributes]);
}

it('pages the approved requests so every one of them can be reached', function () {
    $account = Kit::account();
    foreach (range(1, 60) as $minutes) {
        approvedOf($account->governorate_id, ['created_at' => now()->subMinutes($minutes)]);
    }
    $oldest = MemberRequest::query()->orderBy('created_at')->value('id');
    $perPage = GovernorateLetterPageService::SELECTABLE_PER_PAGE;

    $this->actingAs($account)->get(route('governorate.letters.create'))
        ->assertInertia(fn (Assert $page) => $page->where('requests.total', 60)->where('requests.last_page', 3)->has('requests.data', $perPage));
    $this->get(route('governorate.letters.create', ['page' => 3]))
        ->assertInertia(fn (Assert $page) => $page->has('requests.data', 60 - 2 * $perPage)->where('requests.data.9.id', $oldest));
});

it('lists only approved requests that are in no letter, of the own governorate', function () {
    $account = Kit::account();
    $mine = approvedOf($account->governorate_id);
    approvedOf($account->governorate_id, ['letter_id' => GovernorateLetter::factory()->create(['governorate_id' => $account->governorate_id])->id]);
    MemberRequest::factory()->create(['governorate_id' => $account->governorate_id, 'status' => MemberRequestStatus::Pending]);
    approvedOf(Governorate::factory()->create()->id);

    $this->actingAs($account)->get(route('governorate.letters.create'))
        ->assertInertia(fn (Assert $page) => $page->where('requests.total', 1)->where('requests.data.0.id', $mine->id));
});

it('searches by name with the shared rules: letter variants, any word order, a short word by its start', function () {
    $account = Kit::account();
    $long = approvedOf($account->governorate_id, ['full_name' => 'أحمد محمود الخطيب']);
    $short = approvedOf($account->governorate_id, ['full_name' => 'علي سامر']);
    approvedOf($account->governorate_id, ['full_name' => 'خالد يوسف']);
    approvedOf(Governorate::factory()->create()->id, ['full_name' => 'أحمد محمود الخطيب']);

    $this->actingAs($account)->get(route('governorate.letters.create', ['q' => 'الخطيب احمد']))
        ->assertInertia(fn (Assert $page) => $page->where('requests.total', 1)->where('requests.data.0.id', $long->id)->where('filters.q', 'الخطيب احمد'));
    $this->get(route('governorate.letters.create', ['q' => 'عل']))
        ->assertInertia(fn (Assert $page) => $page->where('requests.total', 1)->where('requests.data.0.id', $short->id));
});

it('treats a blank search as no search and refuses a text that is too long', function () {
    $account = Kit::account();
    approvedOf($account->governorate_id);

    $this->actingAs($account)->get(route('governorate.letters.create', ['q' => '   ']))
        ->assertInertia(fn (Assert $page) => $page->where('requests.total', 1)->where('filters.q', ''));
    $this->get(route('governorate.letters.create', ['q' => str_repeat('أ', 101)]))->assertSessionHasErrors('q');
});

it('sends a letter with requests picked from different pages', function () {
    $account = Kit::account();
    $first = approvedOf($account->governorate_id, ['created_at' => now()]);
    $last = approvedOf($account->governorate_id, ['created_at' => now()->subYear()]);

    $this->actingAs($account)->post(route('governorate.letters.store'), ['request_ids' => [$first->id, $last->id]])->assertRedirect();

    expect($first->fresh()->letter_id)->not->toBeNull()->and($last->fresh()->letter_id)->toBe($first->fresh()->letter_id);
});
