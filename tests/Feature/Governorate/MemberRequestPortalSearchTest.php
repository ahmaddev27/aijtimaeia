<?php

use App\Models\Governorate;
use App\Models\MemberRequest;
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

// Truncation only runs before each test: leave the tables empty for the transaction-based suites that follow.
afterAll(fn () => CommittedData::purge());

it('searches by name with Arabic letter variants and only inside the own governorate', function () {
    $account = Kit::account();
    $mine = MemberRequest::factory()->create(['governorate_id' => $account->governorate_id, 'full_name' => 'أحمد محمود الخطيب']);
    MemberRequest::factory()->create(['governorate_id' => $account->governorate_id, 'full_name' => 'سامر يوسف']);
    MemberRequest::factory()->create(['governorate_id' => Governorate::factory()->create()->id, 'full_name' => 'أحمد محمود الخطيب']);

    $this->actingAs($account)->get(route('governorate.member-requests.index', ['q' => 'احمد الخطيب']))
        ->assertInertia(fn (Assert $page) => $page->where('requests.total', 1)->where('requests.data.0.id', $mine->id));
});

it('finds a short name word by its start', function () {
    $account = Kit::account();
    $mine = MemberRequest::factory()->create(['governorate_id' => $account->governorate_id, 'full_name' => 'علي سامر']);
    MemberRequest::factory()->create(['governorate_id' => $account->governorate_id, 'full_name' => 'خالد يوسف']);

    $this->actingAs($account)->get(route('governorate.member-requests.index', ['q' => 'عل']))
        ->assertInertia(fn (Assert $page) => $page->where('requests.total', 1)->where('requests.data.0.id', $mine->id));
});
