<?php

use App\Enums\CaseStudyStatus;
use App\Enums\MemberRequestStatus;
use App\Models\CaseStudy;
use App\Models\GovernorateLetter;
use App\Models\MemberRequest;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\AuthorizationHelpers;
use Tests\Support\FakeViteManifest;
use Tests\Support\GovernorateTestKit as Kit;
use Tests\Support\IntakeTestKit;

uses(RefreshDatabase::class);

beforeEach(function () {
    FakeViteManifest::install();
    IntakeTestKit::useKey();
});
afterEach(fn () => FakeViteManifest::remove());

it('walks a request from the governorate decision to the letter the committee prints', function () {
    $this->seed(RolesAndPermissionsSeeder::class);
    $account = User::factory()->governorateAccount()->create()->assignRole('governorate_staff');
    $accept = MemberRequest::factory()->create(['governorate_id' => $account->governorate_id, 'full_name' => 'اسم مقبول']);
    $reject = MemberRequest::factory()->create(['governorate_id' => $account->governorate_id]);

    // The governorate decides: accepts one and rejects the other with a reason.
    $this->actingAs($account);
    $this->post(route('governorate.member-requests.approve', $accept))->assertSessionHasNoErrors();
    $this->post(route('governorate.member-requests.reject', $reject), ['reason' => 'بيانات ناقصة'])->assertSessionHasNoErrors();

    // Only the accepted request can travel in the letter.
    $this->post(route('governorate.letters.store'), Kit::letterInput([$reject->id]))->assertSessionHasErrors('request_ids');
    $this->post(route('governorate.letters.store'), Kit::letterInput([$accept->id], ['note' => 'للمعالجة']))->assertSessionHasNoErrors();
    $letter = GovernorateLetter::query()->sole();
    expect($accept->fresh()->letter_id)->toBe($letter->id);
    $study = CaseStudy::query()->sole();
    expect($accept->fresh()->case_study_id)->toBe($study->id)
        ->and($study->status)->toBe(CaseStudyStatus::Pending)
        ->and($study->sender_governorate_id)->toBe($account->governorate_id);
    $this->post(route('governorate.letters.store'), Kit::letterInput([$accept->id]))->assertSessionHasErrors('request_ids');
    $this->get(route('governorate.letters.pdf', $letter->id))->assertOk();

    // The committee sees it new, opens it, and prints the same names.
    $this->flushSession();
    $this->actingAs(AuthorizationHelpers::superAdmin());
    $this->get(route('incoming-letters.index', ['status' => 'new']))->assertInertia(fn ($page) => $page->where('letters.total', 1)->where('incomingLetters', 1));
    $this->get(route('incoming-letters.show', $letter->id))->assertInertia(fn ($page) => $page->where('letter.names.0.name', 'اسم مقبول')->where('letter.names.0.processed', true)->where('letter.status', 'finished'));
    $this->get(route('incoming-letters.requests.show', [$letter->id, $accept->id]))->assertOk();
    expect(substr($this->get(route('incoming-letters.pdf', $letter->id))->streamedContent(), 0, 5))->toBe('%PDF-');

    // The study waits in the committee's pending list, with its own outgoing number.
    $this->get(route('disbursements.pending'))->assertOk();
    expect($accept->fresh()->status)->toBe(MemberRequestStatus::Approved);
});
