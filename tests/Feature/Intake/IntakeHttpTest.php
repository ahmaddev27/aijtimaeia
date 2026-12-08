<?php

use App\Enums\IntakeTicketStatus;
use App\Models\Governorate;
use App\Models\GovernorateIntakeQuota;
use App\Models\IntakeTicket;
use App\Support\IntakePeriod;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\RateLimiter;
use Spatie\Activitylog\Models\Activity;
use Tests\Support\FakeViteManifest;
use Tests\Support\IntakeTestKit;

uses(RefreshDatabase::class);

beforeEach(function () {
    FakeViteManifest::install();
    IntakeTestKit::useKey();
    $this->governorate = Governorate::factory()->create();
    $this->admin = IntakeTestKit::manager();
    $this->month = IntakePeriod::toMonth(IntakePeriod::current());
});

afterEach(fn () => FakeViteManifest::remove());

it('shows the overview page with the month and no ticket list until a governorate is picked', function () {
    $this->actingAs($this->admin)->get(route('admin.intake-tickets.index'))
        ->assertOk()
        ->assertInertia(fn ($page) => $page->component('admin/intake-tickets/index')
            ->where('period', $this->month)->where('tickets', null)->where('codeDigits', 10)->has('overview'));
});

it('lists the tickets of a governorate without ever sending a number', function () {
    IntakeTestKit::ticket($this->governorate, [], '42424200');

    $response = $this->actingAs($this->admin)
        ->get(route('admin.intake-tickets.index', ['governorate_id' => $this->governorate->id]));

    $response->assertOk()->assertInertia(fn ($page) => $page->has('tickets.data', 1));
    expect($response->getContent())->not->toContain('42424200');
});

it('sets a quota', function () {
    $this->actingAs($this->admin)
        ->put(route('admin.intake-tickets.quota'), ['governorate_id' => $this->governorate->id, 'period' => $this->month, 'quota' => 12])
        ->assertRedirect();

    expect(GovernorateIntakeQuota::query()->value('quota'))->toBe(12);
});

it('rejects a quota below what was generated with a field error', function () {
    IntakeTestKit::quota($this->governorate, 5);
    IntakeTestKit::ticket($this->governorate);
    IntakeTestKit::ticket($this->governorate);

    $this->actingAs($this->admin)
        ->putJson(route('admin.intake-tickets.quota'), ['governorate_id' => $this->governorate->id, 'period' => $this->month, 'quota' => 1])
        ->assertStatus(422)->assertJsonValidationErrors('quota');
});

it('generates tickets as no-store JSON and answers 422 beyond the quota', function () {
    IntakeTestKit::quota($this->governorate, 3);
    $body = ['governorate_id' => $this->governorate->id, 'period' => $this->month, 'count' => 3];

    $response = $this->actingAs($this->admin)->postJson(route('admin.intake-tickets.generate'), $body);

    $response->assertCreated()->assertJsonCount(3, 'codes');
    expect($response->headers->get('Cache-Control'))->toContain('no-store');
    $this->actingAs($this->admin)->postJson(route('admin.intake-tickets.generate'), $body)
        ->assertStatus(422)->assertJsonValidationErrors('count');
});

it('reveals a number as no-store JSON and refuses a revoked ticket', function () {
    $ticket = IntakeTestKit::ticket($this->governorate, [], '13579000');
    $dead = IntakeTestKit::ticket($this->governorate, ['status' => IntakeTicketStatus::Revoked]);

    $response = $this->actingAs($this->admin)->postJson(route('admin.intake-tickets.reveal', $ticket->id));

    $response->assertOk()->assertExactJson(['code' => '13579000']);
    expect($response->headers->get('Cache-Control'))->toContain('no-store')
        ->and(Activity::query()->get()->toJson())->not->toContain('13579000');
    $this->actingAs($this->admin)->postJson(route('admin.intake-tickets.reveal', $dead->id))
        ->assertStatus(422)->assertJsonValidationErrors('ticket');
});

it('throttles reveal per user', function () {
    $ticket = IntakeTestKit::ticket($this->governorate);
    RateLimiter::clear('intake-reveal');
    $status = null;

    foreach (range(1, 40) as $ignored) {
        $status = $this->actingAs($this->admin)->postJson(route('admin.intake-tickets.reveal', $ticket->id))->status();
        if ($status === 429) {
            break;
        }
    }

    expect($status)->toBe(429);
});

it('revokes one ticket, all of a month, and edits a note', function () {
    $one = IntakeTestKit::ticket($this->governorate);
    IntakeTestKit::ticket($this->governorate);
    IntakeTestKit::quota($this->governorate, 5);

    $this->actingAs($this->admin)->post(route('admin.intake-tickets.revoke', $one->id))->assertRedirect();
    $this->actingAs($this->admin)->patch(route('admin.intake-tickets.note', $one->id), ['note' => 'x'])->assertRedirect();
    $this->actingAs($this->admin)
        ->post(route('admin.intake-tickets.revoke-all'), ['governorate_id' => $this->governorate->id, 'period' => $this->month])
        ->assertRedirect();

    expect(IntakeTicket::query()->where('status', 'revoked')->count())->toBe(2)
        ->and($one->refresh()->note)->toBe('x');
});

it('forbids every ticket route without the manage permission', function () {
    $viewer = IntakeTestKit::userWith(['member_requests.view']);
    $ticket = IntakeTestKit::ticket($this->governorate);

    $this->actingAs($viewer)->get(route('admin.intake-tickets.index'))->assertForbidden();
    $this->actingAs($viewer)->postJson(route('admin.intake-tickets.reveal', $ticket->id))->assertForbidden();
    $this->actingAs($viewer)->postJson(route('admin.intake-tickets.generate'), [])->assertForbidden();
});

it('shows the switch page scoped to the user and flips only the own governorate', function () {
    $other = Governorate::factory()->create();
    $user = IntakeTestKit::userWith(['member_requests.toggle_intake'], $this->governorate);

    $this->actingAs($user)->get(route('admin.member-intake.index'))
        ->assertOk()->assertInertia(fn ($page) => $page->has('governorates', 1));

    $this->actingAs($user)->put(route('admin.member-intake.update', $this->governorate->id), ['open' => true])->assertRedirect();
    $this->actingAs($user)->put(route('admin.member-intake.update', $other->id), ['open' => true])->assertForbidden();

    expect($this->governorate->refresh()->intake_open)->toBeTrue()->and($other->refresh()->intake_open)->toBeFalse();
});

it('forbids the switch page without the toggle permission', function () {
    $this->actingAs(IntakeTestKit::userWith(['member_requests.view'], $this->governorate))
        ->get(route('admin.member-intake.index'))->assertForbidden();
});
