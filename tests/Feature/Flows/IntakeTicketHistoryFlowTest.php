<?php

use App\Models\IntakeTicket;
use App\Models\IntakeTicketBatch;
use App\Support\IntakePeriod;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\RateLimiter;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Support\FakeNationalId;
use Tests\Support\FakeViteManifest;
use Tests\Support\IntakeTestKit;
use Tests\Support\PublicIntakeKit as Kit;

uses(RefreshDatabase::class);

beforeEach(function () {
    FakeViteManifest::install();
    RateLimiter::clear('intake-verify-ip');
    RateLimiter::clear('export');
});

afterEach(fn () => FakeViteManifest::remove());

// The story of one ticket, told by the screens of the staff: generated in a batch, its number shown, a wrong id typed on
// the public link, a member's request, and the log, the timeline and the export that report all of it.
it('records who generated, revealed, failed on, used and revoked a ticket, and shows it in the list, the timeline and the export', function () {
    ['governorate' => $governorate, 'person' => $person] = Kit::make();
    $admin = IntakeTestKit::userWith(['intake_tickets.manage', 'intake_tickets.set_quota', 'member_requests.all_governorates', 'persons.view']);
    $month = IntakePeriod::toMonth(IntakePeriod::current());

    $codes = $this->actingAs($admin)->postJson(route('admin.intake-tickets.generate'), ['governorate_id' => $governorate->id, 'period' => $month, 'count' => 2])
        ->assertCreated()->json('codes');
    $batch = IntakeTicketBatch::query()->latest('id')->firstOrFail();
    $list = fn (array $query = []) => $this->actingAs($admin)->get(route('admin.intake-tickets.index', ['governorate_id' => $governorate->id, 'batch_id' => $batch->id, ...$query]));
    [$first, $second] = IntakeTicket::query()->where('batch_id', $batch->id)->orderBy('id')->pluck('id')->all();
    $this->actingAs($admin)->postJson(route('admin.intake-tickets.reveal', $first))->assertOk();

    $this->post(Kit::url('verify'), ['code' => $codes[0], 'national_id' => FakeNationalId::withChecksum()])->assertSessionHasErrors('verification');
    $this->post(Kit::url('verify'), ['code' => $codes[0], 'national_id' => $person->national_id])->assertRedirect(Kit::url('request'));
    $this->withSession(['intake.verified' => session('intake.verified')])->post(Kit::url('request'), Kit::form())->assertRedirect(Kit::url('done'));
    url()->forceRootUrl(Kit::MAIN_HOST);
    $this->actingAs($admin)->post(route('admin.intake-tickets.revoke', $second))->assertRedirect();

    $list()->assertInertia(fn (Assert $page) => $page->has('tickets.data', 2)
        ->where('tickets.data.1.generated.by', $admin->name)->where('tickets.data.1.failed_attempts', 1)->has('tickets.data.1.last_failed_at')
        ->where('tickets.data.1.used.person.national_id', $person->national_id)->where('tickets.data.1.used.request_id', fn ($id) => $id > 0)
        ->where('tickets.data.0.revoked.by', $admin->name));
    $list(['person' => $person->national_id])->assertInertia(fn (Assert $page) => $page->has('tickets.data', 1)->where('tickets.data.0.id', $first));

    $list(['ticket_id' => $first])->assertInertia(fn (Assert $page) => $page->loadDeferredProps('timeline', fn (Assert $props) => $props->has('timeline', 4)
        ->where('timeline.0.kind', 'generated')->where('timeline.1.kind', 'viewed')
        ->where('timeline.2.kind', 'failed_attempts')->where('timeline.3.kind', 'used')));

    $sheet = IntakeTestKit::sheetRows($this->actingAs($admin)->get(route('exports.download', [
        'type' => 'intake_ticket_log', 'governorate_id' => $governorate->id, 'period' => $month, 'batch_id' => $batch->id,
    ]))->streamedContent());
    expect($sheet)->toHaveCount(3)->and(json_encode($sheet, JSON_UNESCAPED_UNICODE))->toContain($person->national_id)->not->toContain($codes[0])->not->toContain($codes[1]);
});
