<?php

use App\Enums\IntakeTicketStatus;
use App\Models\Governorate;
use App\Models\GovernorateIntakeQuota;
use App\Models\IntakeTicket;
use App\Models\IntakeTicketBatch;
use App\Support\IntakePeriod;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Route;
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

it('sends the summary, the history newest first and the batch filter, with no quota in the page', function () {
    $this->actingAs($this->admin)->postJson(route('admin.intake-tickets.generate'), ['governorate_id' => $this->governorate->id, 'period' => $this->month, 'count' => 2])->assertCreated();
    $this->travel(5)->minutes();
    $this->actingAs($this->admin)->postJson(route('admin.intake-tickets.generate'), ['governorate_id' => $this->governorate->id, 'period' => $this->month, 'count' => 3])->assertCreated();

    $this->actingAs($this->admin)->get(route('admin.intake-tickets.index'))
        ->assertOk()
        ->assertInertia(fn ($page) => $page->has('batches', 2)
            ->where('batches.0.count', 3)->where('batches.1.count', 2)
            ->where('batches.0.created_by', $this->admin->name)
            ->has('overview.0', fn ($row) => $row->where('generated', 5)->where('allowance', null)->missing('quota')->etc()));
});

it('narrows the ticket list to one batch', function () {
    $this->actingAs($this->admin)->postJson(route('admin.intake-tickets.generate'), ['governorate_id' => $this->governorate->id, 'period' => $this->month, 'count' => 2]);
    $this->actingAs($this->admin)->postJson(route('admin.intake-tickets.generate'), ['governorate_id' => $this->governorate->id, 'period' => $this->month, 'count' => 3]);
    $batch = IntakeTicketBatch::query()->where('ticket_count', 3)->firstOrFail();

    $this->actingAs($this->admin)
        ->get(route('admin.intake-tickets.index', ['governorate_id' => $this->governorate->id, 'batch_id' => $batch->id]))
        ->assertOk()
        ->assertInertia(fn ($page) => $page->has('tickets.data', 3)->where('filters.batch_id', $batch->id));
});

it('generates tickets as no-store JSON, raising the quota to what was generated', function () {
    $body = ['governorate_id' => $this->governorate->id, 'period' => $this->month, 'count' => 3];

    $response = $this->actingAs($this->admin)->postJson(route('admin.intake-tickets.generate'), $body);

    $response->assertCreated()->assertJsonCount(3, 'codes');
    expect($response->headers->get('Cache-Control'))->toContain('no-store')
        ->and(GovernorateIntakeQuota::query()->value('quota'))->toBe(3);
    $this->actingAs($this->admin)->postJson(route('admin.intake-tickets.generate'), $body)->assertCreated();
    expect(GovernorateIntakeQuota::query()->value('quota'))->toBe(6);
});

it('answers 422 to a user without the quota permission beyond what an earlier quota leaves', function () {
    IntakeTestKit::quota($this->governorate, 3);
    $staff = IntakeTestKit::scopedManager($this->governorate);
    $body = ['governorate_id' => $this->governorate->id, 'period' => $this->month, 'count' => 3];

    $this->actingAs($staff)->postJson(route('admin.intake-tickets.generate'), $body)->assertCreated();
    $this->actingAs($staff)->postJson(route('admin.intake-tickets.generate'), $body)
        ->assertStatus(422)->assertJsonValidationErrors('count');
});

it('has no separate quota route any more', function () {
    expect(Route::has('admin.intake-tickets.quota'))->toBeFalse();
});

it('finds an issued 8-digit ticket by its number while new numbers have 10, and refuses other lengths', function () {
    $ticket = IntakeTestKit::ticket($this->governorate, [], '42424200');
    $url = fn (string $code) => route('admin.intake-tickets.index', ['governorate_id' => $this->governorate->id, 'code' => $code]);

    $this->actingAs($this->admin)->get($url('42424200'))->assertOk()
        ->assertInertia(fn ($page) => $page->has('tickets.data', 1)->where('tickets.data.0.id', $ticket->id));
    $this->get($url('1234567'))->assertSessionHasErrors('code');
    $this->get($url('12345678901'))->assertSessionHasErrors('code');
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
