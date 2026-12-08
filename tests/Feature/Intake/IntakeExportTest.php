<?php

use App\Enums\IntakeTicketStatus;
use App\Models\Governorate;
use App\Support\IntakePeriod;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\RateLimiter;
use Spatie\Activitylog\Models\Activity;
use Tests\Support\IntakeTestKit;

uses(RefreshDatabase::class);

beforeEach(function () {
    IntakeTestKit::useKey();
    RateLimiter::clear('export');
    $this->governorate = Governorate::factory()->create();
    $this->month = IntakePeriod::toMonth(IntakePeriod::current());
    $this->query = ['type' => 'intake_tickets', 'governorate_id' => $this->governorate->id, 'period' => $this->month];
});

it('exports only the active, unexpired numbers and audits the export without them', function () {
    IntakeTestKit::ticket($this->governorate, ['note' => 'north desk'], '111111');
    IntakeTestKit::ticket($this->governorate, [], '222222');
    IntakeTestKit::ticket($this->governorate, ['status' => IntakeTicketStatus::Used], '333333');
    IntakeTestKit::ticket($this->governorate, ['status' => IntakeTicketStatus::Revoked], '444444');
    IntakeTestKit::ticket($this->governorate, ['expires_at' => now()->subDay()], '555555');

    $response = $this->actingAs(IntakeTestKit::manager())->get(route('exports.download', $this->query));
    $rows = IntakeTestKit::sheetRows($response->streamedContent());
    $text = json_encode($rows, JSON_UNESCAPED_UNICODE);

    $response->assertOk();
    expect($text)->toContain('111111')->and($text)->toContain('222222')->and($text)->toContain('north desk')
        ->and($text)->not->toContain('333333')->and($text)->not->toContain('444444')->and($text)->not->toContain('555555');
    $audit = Activity::query()->get()->toJson();
    expect($audit)->not->toContain('111111')->and($audit)->not->toContain('222222')
        ->and(Activity::query()->count())->toBeGreaterThan(0);
});

it('keeps six-digit numbers with leading zeros as text', function () {
    IntakeTestKit::ticket($this->governorate, [], '004217');

    $rows = IntakeTestKit::sheetRows($this->actingAs(IntakeTestKit::manager())->get(route('exports.download', $this->query))->streamedContent());

    expect(json_encode($rows))->toContain('004217');
});

it('forbids the export without the manage permission', function () {
    $this->actingAs(IntakeTestKit::userWith(['member_requests.view']))
        ->get(route('exports.download', $this->query))->assertForbidden();
});

it('validates the month of the export', function () {
    $this->actingAs(IntakeTestKit::manager())
        ->getJson(route('exports.download', ['type' => 'intake_tickets', 'governorate_id' => $this->governorate->id, 'period' => 'nope']))
        ->assertStatus(422)->assertJsonValidationErrors('period');
});
