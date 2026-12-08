<?php

use App\Models\Governorate;
use App\Models\GovernorateLetter;
use App\Models\MemberRequest;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\FakeViteManifest;
use Tests\Support\GovernorateTestKit as Kit;
use Tests\Support\IntakeTestKit;

uses(RefreshDatabase::class);

beforeEach(function () {
    FakeViteManifest::install();
    IntakeTestKit::useKey();
    $this->reader = Kit::manager(['governorate_letters.view', 'governorate_letters.print']);
});
afterEach(fn () => FakeViteManifest::remove());

it('lists the letters of every governorate with their status', function () {
    $new = GovernorateLetter::factory()->create();
    $open = GovernorateLetter::factory()->create(['opened_at' => now()]);
    MemberRequest::factory()->create(['letter_id' => $open->id, 'processed_at' => null]);
    $done = GovernorateLetter::factory()->create(['opened_at' => now()]);
    MemberRequest::factory()->create(['letter_id' => $done->id, 'processed_at' => now()]);

    $this->actingAs($this->reader)->get(route('incoming-letters.index'))->assertOk()
        ->assertInertia(fn ($page) => $page->where('letters.total', 3));

    foreach ([['new', $new], ['processing', $open], ['finished', $done]] as [$status, $letter]) {
        $this->get(route('incoming-letters.index', ['status' => $status]))
            ->assertInertia(fn ($page) => $page->where('letters.total', 1)->where('letters.data.0.id', $letter->id)->where('letters.data.0.status', $status));
    }
});

it('filters by governorate and by date', function () {
    $gov = Governorate::factory()->create();
    $mine = GovernorateLetter::factory()->create(['governorate_id' => $gov->id, 'created_at' => '2030-03-10 09:00:00']);
    GovernorateLetter::factory()->create(['created_at' => '2030-03-10 09:00:00']);
    $this->actingAs($this->reader);

    $this->get(route('incoming-letters.index', ['governorate_id' => $gov->id]))->assertInertia(fn ($page) => $page->where('letters.total', 1)->where('letters.data.0.id', $mine->id));
    $this->get(route('incoming-letters.index', ['date_from' => '2030-04-01']))->assertInertia(fn ($page) => $page->where('letters.total', 0));
});

it('records the first opening once and counts the unopened letters in the shared props', function () {
    $letter = GovernorateLetter::factory()->create();
    GovernorateLetter::factory()->create();

    $this->actingAs($this->reader)->get(route('incoming-letters.index'))->assertInertia(fn ($page) => $page->where('incomingLetters', 2));
    $this->get(route('incoming-letters.show', $letter->id))->assertOk();
    $firstOpen = $letter->fresh()->opened_at;
    $this->get(route('incoming-letters.show', $letter->id))->assertOk();

    expect($firstOpen)->not->toBeNull()->and($letter->fresh()->opened_at->equalTo($firstOpen))->toBeTrue()
        ->and($letter->fresh()->opened_by)->toBe($this->reader->id);
    $this->get(route('incoming-letters.index'))->assertInertia(fn ($page) => $page->where('incomingLetters', 1));
});

it('shows a request of the letter and 404 for a request outside it', function () {
    $letter = GovernorateLetter::factory()->create();
    $inside = MemberRequest::factory()->create(['letter_id' => $letter->id]);
    $outside = MemberRequest::factory()->create();

    $this->actingAs($this->reader)->get(route('incoming-letters.requests.show', [$letter->id, $inside->id]))->assertOk();
    $this->get(route('incoming-letters.requests.show', [$letter->id, $outside->id]))->assertNotFound();
});

it('prints a letter for the print permission only', function () {
    $letter = GovernorateLetter::factory()->create();

    $this->actingAs($this->reader)->get(route('incoming-letters.pdf', $letter->id))->assertOk();

    $this->flushSession();
    $this->actingAs(Kit::manager(['governorate_letters.view']))->get(route('incoming-letters.pdf', $letter->id))->assertForbidden();
});

it('answers 403 on every route without the view permission and shows no counter', function () {
    $letter = GovernorateLetter::factory()->create();
    $this->actingAs(Kit::manager(['users.manage']));

    $this->get(route('incoming-letters.index'))->assertForbidden();
    $this->get(route('incoming-letters.show', $letter->id))->assertForbidden();
    $this->get(route('profile.edit'))->assertInertia(fn ($page) => $page->where('incomingLetters', null));
});

it('keeps a governorate account out of the committee pages', function () {
    $letter = GovernorateLetter::factory()->create();

    $this->actingAs(Kit::account())->get(route('incoming-letters.show', $letter->id))->assertRedirect(route('governorate.member-requests.index'));
});
