<?php

use App\Enums\MemberRequestStatus;
use App\Models\GovernorateLetter;
use App\Models\MemberRequest;
use App\Services\Governorate\GovernorateLetterService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Tests\Support\FakeViteManifest;
use Tests\Support\GovernorateTestKit as Kit;
use Tests\Support\IntakeTestKit;

uses(RefreshDatabase::class);

beforeEach(function () {
    FakeViteManifest::install();
    IntakeTestKit::useKey();
});
afterEach(fn () => FakeViteManifest::remove());

function approved(int $governorateId, array $attributes = []): MemberRequest
{
    return MemberRequest::factory()->create(['governorate_id' => $governorateId, 'status' => MemberRequestStatus::Approved, ...$attributes]);
}

it('sends a letter: numbered, ties the requests and freezes the names', function () {
    $account = Kit::account();
    $one = approved($account->governorate_id, ['full_name' => 'اسم أول']);
    $two = approved($account->governorate_id, ['full_name' => 'اسم ثانٍ']);

    $this->actingAs($account)->post(route('governorate.letters.store'), Kit::letterInput([$one->id, $two->id], ['note' => 'ملاحظة']))->assertRedirect();

    $letter = GovernorateLetter::query()->sole();
    expect($letter->letter_number)->toBe(1)->and($letter->requests_count)->toBe(2)->and($letter->note)->toBe('ملاحظة')
        ->and($letter->account_name)->toBe($account->name)
        ->and(array_column($letter->snapshot, 'name'))->toBe(['اسم أول', 'اسم ثانٍ'])
        ->and($one->fresh()->letter_id)->toBe($letter->id);
});

it('counts the letters of each governorate in its own series', function () {
    $a = Kit::account();
    $b = Kit::account();
    $service = app(GovernorateLetterService::class);

    $service->send($a, [approved($a->governorate_id)->id], null, Kit::proposals(1));
    $second = $service->send($a, [approved($a->governorate_id)->id], null, Kit::proposals(1));
    $other = $service->send($b, [approved($b->governorate_id)->id], null, Kit::proposals(1));

    expect($second->letter_number)->toBe(2)->and($other->letter_number)->toBe(1);
});

it('keeps the names of a reprint even when the member data changes', function () {
    $account = Kit::account();
    $request = approved($account->governorate_id, ['full_name' => 'الاسم القديم']);
    $letter = app(GovernorateLetterService::class)->send($account, [$request->id], null, Kit::proposals(1));

    $request->update(['full_name' => 'اسم جديد']);

    expect($letter->fresh()->snapshot[0]['name'])->toBe('الاسم القديم');
});

it('refuses a request already in a letter, so only one of two sends wins', function () {
    $account = Kit::account();
    $request = approved($account->governorate_id);
    $service = app(GovernorateLetterService::class);
    $service->send($account, [$request->id], null, Kit::proposals(1));

    expect(fn () => $service->send($account, [$request->id], null, Kit::proposals(1)))->toThrow(ValidationException::class);
    expect(GovernorateLetter::query()->count())->toBe(1);
});

it('refuses a rejected, pending or foreign request and saves nothing', function () {
    $account = Kit::account();
    $good = approved($account->governorate_id);
    $service = app(GovernorateLetterService::class);

    foreach ([
        MemberRequest::factory()->create(['governorate_id' => $account->governorate_id, 'status' => MemberRequestStatus::Rejected]),
        MemberRequest::factory()->create(['governorate_id' => $account->governorate_id]),
        approved(Kit::account()->governorate_id),
    ] as $bad) {
        expect(fn () => $service->send($account, [$good->id, $bad->id], null, Kit::proposals(2)))->toThrow(ValidationException::class);
    }

    expect(GovernorateLetter::query()->count())->toBe(0)->and($good->fresh()->letter_id)->toBeNull();
});

it('refuses an empty selection and more than the maximum', function () {
    $account = Kit::account();

    $this->actingAs($account)->post(route('governorate.letters.store'), Kit::letterInput([]))->assertSessionHasErrors('request_ids');
    $this->post(route('governorate.letters.store'), Kit::letterInput(range(1, 101)))->assertSessionHasErrors('request_ids');
});

it('lists only the own letters and shows one with its names', function () {
    $account = Kit::account();
    $mine = GovernorateLetter::factory()->create(['governorate_id' => $account->governorate_id, 'snapshot' => [['request_id' => 1, 'name' => 'اسم', 'national_id' => '1', 'phone' => '2', 'region' => 'م', 'summary' => 'ملخص']]]);
    GovernorateLetter::factory()->create();

    $this->actingAs($account)->get(route('governorate.letters.index'))->assertOk()
        ->assertInertia(fn ($page) => $page->where('letters.total', 1)->where('letters.data.0.id', $mine->id));
    $this->get(route('governorate.letters.show', $mine->id))->assertOk()
        ->assertInertia(fn ($page) => $page->where('letter.names.0.name', 'اسم'));
});

it('answers 404 for the letter and the pdf of another governorate', function () {
    $account = Kit::account();
    $other = GovernorateLetter::factory()->create();

    $this->actingAs($account)->get(route('governorate.letters.show', $other->id))->assertNotFound();
    $this->get(route('governorate.letters.pdf', $other->id))->assertNotFound();
});

it('streams the pdf with no-store and audits the print', function () {
    $account = Kit::account();
    $letter = app(GovernorateLetterService::class)->send($account, [approved($account->governorate_id)->id], null, Kit::proposals(1));

    $response = $this->actingAs($account)->get(route('governorate.letters.pdf', $letter->id))->assertOk();

    // The print is audited once the stream was sent, so the content is read first.
    expect(substr($response->streamedContent(), 0, 5))->toBe('%PDF-')
        ->and($response->headers->get('Cache-Control'))->toContain('no-store')
        ->and($response->headers->get('Content-Type'))->toBe('application/pdf');
    $this->assertDatabaseHas('activity_log', ['event' => 'exported']);
});

it('answers 403 on the letter routes without the send permission', function () {
    $account = Kit::account();
    $account->syncRoles([]);
    $account->givePermissionTo('member_requests.view');

    $this->actingAs($account->refresh())->get(route('governorate.letters.index'))->assertForbidden();
    $this->post(route('governorate.letters.store'), Kit::letterInput([1]))->assertForbidden();
    $this->post(route('governorate.member-requests.approve', 1))->assertForbidden();
});
