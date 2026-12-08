<?php

use App\Enums\MemberRequestStatus;
use App\Models\GovernorateLetter;
use App\Models\MemberRequest;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Activitylog\Models\Activity;
use Tests\Support\FakeViteManifest;
use Tests\Support\GovernorateTestKit as Kit;
use Tests\Support\IntakeTestKit;

uses(RefreshDatabase::class);

beforeEach(function () {
    FakeViteManifest::install();
    IntakeTestKit::useKey();
});
afterEach(fn () => FakeViteManifest::remove());

it('accepts a pending request of the own governorate and audits it', function () {
    $account = Kit::account();
    $request = MemberRequest::factory()->create(['governorate_id' => $account->governorate_id]);

    $this->actingAs($account)->post(route('governorate.member-requests.approve', $request))->assertRedirect();

    $fresh = $request->fresh();
    expect($fresh->status)->toBe(MemberRequestStatus::Approved)
        ->and($fresh->reviewed_by)->toBe($account->id)
        ->and($fresh->active_person_id)->toBe($fresh->person_id)
        ->and(Activity::query()->where('subject_type', MemberRequest::class)->where('subject_id', $request->id)->count())->toBe(1);
});

it('rejects with a reason, keeps the identity taken and audits it', function () {
    $account = Kit::account();
    $request = MemberRequest::factory()->create(['governorate_id' => $account->governorate_id]);

    $this->actingAs($account)->post(route('governorate.member-requests.reject', $request), ['reason' => 'بيانات ناقصة'])->assertRedirect();

    $fresh = $request->fresh();
    expect($fresh->status)->toBe(MemberRequestStatus::Rejected)
        ->and($fresh->rejection_reason)->toBe('بيانات ناقصة')
        ->and($fresh->active_person_id)->toBe($fresh->person_id)
        ->and(Activity::query()->where('subject_type', MemberRequest::class)->where('subject_id', $request->id)->count())->toBe(1);
});

it('requires a reason to reject', function () {
    $account = Kit::account();
    $request = MemberRequest::factory()->create(['governorate_id' => $account->governorate_id]);

    $this->actingAs($account)->post(route('governorate.member-requests.reject', $request), ['reason' => ''])->assertSessionHasErrors('reason');
    expect($request->fresh()->status)->toBe(MemberRequestStatus::Pending);
});

it('decides a request only once', function () {
    $account = Kit::account();
    $request = MemberRequest::factory()->create(['governorate_id' => $account->governorate_id, 'status' => MemberRequestStatus::Approved]);

    $this->actingAs($account)->post(route('governorate.member-requests.reject', $request), ['reason' => 'سبب كافٍ'])->assertSessionHasErrors('decision');
    expect($request->fresh()->status)->toBe(MemberRequestStatus::Approved);
});

it('refuses to change a request that was sent in a letter', function () {
    $account = Kit::account();
    $letter = GovernorateLetter::factory()->create(['governorate_id' => $account->governorate_id]);
    $request = MemberRequest::factory()->create(['governorate_id' => $account->governorate_id, 'letter_id' => $letter->id]);

    $this->actingAs($account)->post(route('governorate.member-requests.approve', $request))->assertSessionHasErrors('decision');
});

it('answers 404 for a request of another governorate', function () {
    $account = Kit::account();
    $other = MemberRequest::factory()->create();

    $this->actingAs($account)->post(route('governorate.member-requests.approve', $other))->assertNotFound();
    $this->post(route('governorate.member-requests.reject', $other), ['reason' => 'سبب كافٍ'])->assertNotFound();
    expect($other->fresh()->status)->toBe(MemberRequestStatus::Pending);
});
